<?php
namespace Tests\Feature;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

// Workflow: register/login -> upload (extract + chunk) -> summarize -> ask with
// citations -> search chunks -> tags/library -> export -> dashboard usage.
// Local AI is the default provider, so no API key is needed anywhere here.
class DocMindTest extends TestCase
{
    use RefreshDatabase;

    private string $text = 'Laravel queues move slow work into background jobs so requests stay fast. '
        .'Laravel routing maps URLs to controllers with expressive syntax. '
        .'React components build reusable user interfaces with TypeScript types. '
        .'Tailwind utility classes style interfaces without custom CSS files. '
        .'Document chunking splits long text into searchable pieces for questions. '
        .'Extractive summarization selects the most important original sentences from a document.';

    private function upload(User $user, string $name = 'guide.txt', ?string $content = null, array $extra = []): Document
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent($name, $content ?? $this->text);
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/documents', ['file' => $file, ...$extra]);
        $response->assertCreated();
        return Document::findOrFail($response->json('data.id'));
    }

    public function test_register_login_and_me(): void
    {
        $this->postJson('/api/register', ['name' => 'Aziz', 'email' => 'aziz@example.com', 'password' => 'password123'])
            ->assertCreated()->assertJsonPath('data.user.email', 'aziz@example.com')->assertJsonStructure(['data' => ['token']]);
        $token = $this->postJson('/api/login', ['email' => 'aziz@example.com', 'password' => 'password123'])
            ->assertOk()->json('data.token');
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.name', 'Aziz');
        $this->postJson('/api/login', ['email' => 'aziz@example.com', 'password' => 'wrong-password'])->assertUnprocessable();
    }

    public function test_upload_txt_extracts_chunks_keywords_and_tags(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user, extra: ['tags' => 'Study, Laravel']);
        $this->assertGreaterThan(0, $doc->word_count);
        $this->assertGreaterThanOrEqual(1, $doc->chunks()->count());
        $this->assertContains('laravel', $doc->keywords);
        $this->assertEqualsCanonicalizing(['laravel', 'study'], $doc->tags->pluck('slug')->all());
        $this->actingAs($user, 'sanctum')->getJson('/api/documents?search=queues')->assertOk()
            ->assertJsonPath('data.data.0.id', $doc->id);
        $this->actingAs($user, 'sanctum')->getJson('/api/documents?tag=study')->assertOk()
            ->assertJsonPath('data.data.0.id', $doc->id);
    }

    public function test_upload_docx_and_pdf_extract_text(): void
    {
        $user = User::factory()->create();
        // Minimal DOCX: a zip with word/document.xml.
        $docxPath = tempnam(sys_get_temp_dir(), 'docmind') . '.docx';
        $zip = new ZipArchive(); $zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Docx extraction works for document tools and searchable chunks.</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        Storage::fake('local');
        $this->actingAs($user, 'sanctum')->postJson('/api/documents', [
            'file' => new UploadedFile($docxPath, 'notes.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true),
        ])->assertCreated();
        $this->assertStringContainsString('Docx extraction works', Document::latest()->first()->extracted_text);

        // Minimal uncompressed PDF with a Tj text operator.
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n2 0 obj<</Length 90>>stream\nBT (Pdf extraction works for document tools and chunks) Tj ET\nendstream\nendobj\n%%EOF";
        $doc = $this->upload($user, 'paper.pdf', $pdf);
        $this->assertStringContainsString('Pdf extraction works', $doc->extracted_text);
    }

    public function test_summarize_and_ask_use_local_provider_with_citations(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user);
        $this->actingAs($user, 'sanctum')->postJson("/api/documents/{$doc->id}/summarize")
            ->assertOk()->assertJsonPath('data.provider', 'local')
            ->assertJson(fn ($json) => $json->whereType('data.summary', 'string')->etc());
        $this->assertNotEmpty($doc->fresh()->summary);

        $answer = $this->actingAs($user, 'sanctum')->postJson("/api/documents/{$doc->id}/ask", [
            'question' => 'What do Laravel queues do?',
        ])->assertOk()->assertJsonPath('data.provider', 'local');
        $this->assertStringContainsStringIgnoringCase('queues', $answer->json('data.answer'));
        $this->assertNotEmpty($answer->json('data.citations'));

        $this->actingAs($user, 'sanctum')->postJson("/api/documents/{$doc->id}/ask", [
            'question' => 'What about quantum chromodynamics?',
        ])->assertOk()->assertJsonPath('data.citations', []);
    }

    public function test_chunk_search_export_and_dashboard_usage(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user);
        $this->actingAs($user, 'sanctum')->getJson("/api/documents/{$doc->id}/search?q=Tailwind")
            ->assertOk()->assertJsonCount(1, 'data');
        $export = $this->actingAs($user, 'sanctum')->get("/api/documents/{$doc->id}/export-summary");
        $export->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
        $this->assertStringContainsString('## Summary', $export->getContent());
        $this->actingAs($user, 'sanctum')->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.documents', 1)
            ->assertJsonPath('data.provider', 'local')
            ->assertJsonPath('data.usage.upload', 1)
            ->assertJsonPath('data.usage.search', 1)
            ->assertJsonPath('data.usage.export', 1);
    }

    public function test_documents_are_private_to_their_owner(): void
    {
        $this->getJson('/api/documents')->assertUnauthorized();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $doc = $this->upload($owner);
        $this->actingAs($other, 'sanctum')->getJson("/api/documents/{$doc->id}")->assertNotFound();
        $this->actingAs($other, 'sanctum')->postJson("/api/documents/{$doc->id}/summarize")->assertNotFound();
        $this->actingAs($other, 'sanctum')->deleteJson("/api/documents/{$doc->id}")->assertNotFound();
    }

    public function test_remote_provider_is_optional_and_falls_back_to_local(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user);
        // Provider selected but no key: still local, never an error.
        config(['ai.provider' => 'openai_compatible', 'ai.api_key' => null]);
        $this->actingAs($user, 'sanctum')->postJson("/api/documents/{$doc->id}/summarize")
            ->assertOk()->assertJsonPath('data.provider', 'local');
        // Provider configured but the endpoint fails: silent local fallback.
        config(['ai.api_key' => 'test-key', 'ai.base_url' => 'https://example.invalid/v1']);
        Http::fakeSequence()->push('nope', 500)->push(['choices' => [['message' => ['content' => 'Remote summary text.']]]]);
        $this->actingAs($user, 'sanctum')->postJson("/api/documents/{$doc->id}/summarize")
            ->assertOk()->assertJsonPath('data.provider', 'local');
        // Provider configured and healthy: remote answer is used.
        $this->actingAs($user, 'sanctum')->postJson("/api/documents/{$doc->id}/summarize")
            ->assertOk()->assertJsonPath('data.provider', 'openai_compatible')
            ->assertJsonPath('data.summary', 'Remote summary text.');
    }

    public function test_invalid_upload_is_rejected(): void
    {
        $user = User::factory()->create();
        Storage::fake('local');
        $this->actingAs($user, 'sanctum')->postJson('/api/documents', [
            'file' => UploadedFile::fake()->createWithContent('empty.txt', 'hi'),
        ])->assertStatus(422);
        $this->actingAs($user, 'sanctum')->postJson('/api/documents', [
            'file' => UploadedFile::fake()->create('photo.png', 10, 'image/png'),
        ])->assertUnprocessable();
    }
}
