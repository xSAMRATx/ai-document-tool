<?php
namespace Tests\Feature;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Workflow: upload two documents -> ask across the whole library -> answer
// cites the right source document -> history saved owner-only -> another
// user's documents never leak into the answer.
class DocMindLibraryAskTest extends TestCase
{
    use RefreshDatabase;

    private function upload(User $user, string $name, string $content): Document
    {
        Storage::fake('local');
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/documents', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ])->assertCreated();

        return Document::findOrFail($response->json('data.id'));
    }

    public function test_library_ask_cites_source_documents_and_saves_history(): void
    {
        $user = User::factory()->create();
        $queues = $this->upload($user, 'queues.txt',
            'Laravel queues move slow work into background jobs so web requests stay fast and reliable for users.');
        $this->upload($user, 'cooking.txt',
            'Cooking rice needs clean water, a covered pot, low heat and enough resting time before serving dinner.');

        $answer = $this->actingAs($user, 'sanctum')->postJson('/api/ask', [
            'question' => 'What do queues do with background jobs?',
        ])->assertOk()
            ->assertJsonPath('data.document_id', null)
            ->assertJsonPath('data.provider', 'local');

        $this->assertStringContainsStringIgnoringCase('queues', $answer->json('data.answer'));
        $citations = $answer->json('data.citations');
        $this->assertNotEmpty($citations);
        $this->assertSame($queues->id, $citations[0]['document_id']);
        $this->assertSame($queues->title, $citations[0]['document_title']);

        // History: library questions only, newest first.
        $history = $this->actingAs($user, 'sanctum')->getJson('/api/ask')->assertOk()->json('data');
        $this->assertCount(1, $history);
        $this->assertSame('What do queues do with background jobs?', $history[0]['question']);

        // No match anywhere: honest empty answer, no citations.
        $this->actingAs($user, 'sanctum')->postJson('/api/ask', [
            'question' => 'What about quantum chromodynamics?',
        ])->assertOk()->assertJsonPath('data.citations', []);
    }

    public function test_library_ask_never_reads_another_users_documents(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->upload($owner, 'secret.txt',
            'The private launch codeword is falconbridge and it must never appear in another user library answer.');

        $answer = $this->actingAs($other, 'sanctum')->postJson('/api/ask', [
            'question' => 'What is the launch codeword falconbridge?',
        ])->assertOk()->assertJsonPath('data.citations', []);
        $this->assertStringNotContainsString('falconbridge and it must', $answer->json('data.answer'));
        $this->actingAs($other, 'sanctum')->getJson('/api/ask')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($owner, 'sanctum')->getJson('/api/ask')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_show_returns_first_chunk_page_with_total(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user, 'long.txt', str_repeat(
            'Chunking splits a long document into searchable pieces so questions can cite exact excerpts. ', 40
        ));
        config(['ai.show_chunks_limit' => 1]);

        $detail = $this->actingAs($user, 'sanctum')->getJson("/api/documents/{$doc->id}")->assertOk()->json('data');
        $this->assertCount(1, $detail['chunks']);
        $this->assertGreaterThan(1, $detail['chunks_total']);
    }
}
