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

    // --- Audit fixes (2026-12-25): security + correctness regressions ---

    public function test_login_is_throttled_and_email_case_is_normalized(): void
    {
        $this->postJson('/api/register', ['name' => 'Case', 'email' => 'Mixed@Example.COM', 'password' => 'password123'])
            ->assertCreated()->assertJsonPath('data.user.email', 'mixed@example.com');
        // Same email in another case is a duplicate, not a second account.
        $this->postJson('/api/register', ['name' => 'Case2', 'email' => 'MIXED@example.com', 'password' => 'password123'])
            ->assertUnprocessable();
        $this->postJson('/api/login', ['email' => 'MIXED@EXAMPLE.COM', 'password' => 'password123'])->assertOk();
        // Credential guessing is rate limited (10/min on auth routes).
        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/api/login', ['email' => 'mixed@example.com', 'password' => 'wrong-password']);
        }
        $this->postJson('/api/login', ['email' => 'mixed@example.com', 'password' => 'wrong-password'])
            ->assertStatus(429);
    }

    public function test_every_document_endpoint_is_owner_only(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $doc = $this->upload($owner, extra: ['tags' => 'private-tag']);
        $this->actingAs($other, 'sanctum')->patchJson("/api/documents/{$doc->id}", ['title' => 'Hacked'])->assertNotFound();
        $this->actingAs($other, 'sanctum')->postJson("/api/documents/{$doc->id}/ask", ['question' => 'What is this?'])->assertNotFound();
        $this->actingAs($other, 'sanctum')->getJson("/api/documents/{$doc->id}/search?q=Laravel")->assertNotFound();
        $this->actingAs($other, 'sanctum')->get("/api/documents/{$doc->id}/export-summary")->assertNotFound();
        $this->actingAs($other, 'sanctum')->get("/api/documents/{$doc->id}/download")->assertNotFound();
        $this->actingAs($other, 'sanctum')->getJson('/api/tags')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other, 'sanctum')->getJson('/api/documents')->assertOk()->assertJsonCount(0, 'data.data');
        $this->assertSame('Guide', $doc->fresh()->title);
    }

    public function test_download_original_and_delete_removes_file_and_chunks(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user);
        $this->assertNotNull($doc->file_path);
        Storage::disk('local')->assertExists($doc->file_path);
        $this->actingAs($user, 'sanctum')->get("/api/documents/{$doc->id}/download")
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=guide.txt');
        $this->actingAs($user, 'sanctum')->deleteJson("/api/documents/{$doc->id}")->assertOk();
        Storage::disk('local')->assertMissing($doc->file_path);
        $this->assertDatabaseMissing('documents', ['id' => $doc->id]);
        $this->assertDatabaseMissing('document_chunks', ['document_id' => $doc->id]);
    }

    public function test_real_mime_type_decides_extraction_not_file_name(): void
    {
        $user = User::factory()->create();
        // PDF bytes named .txt must be extracted as PDF, not stored as binary text.
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n2 0 obj<</Length 90>>stream\nBT (Spoofed name still extracts pdf text properly) Tj ET\nendstream\nendobj\n%%EOF";
        // Real UploadedFile (not the fake, which guesses MIME from the name).
        $pdfPath = tempnam(sys_get_temp_dir(), 'docmind');
        file_put_contents($pdfPath, $pdf);
        Storage::fake('local');
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/documents', [
            'file' => new UploadedFile($pdfPath, 'notes.txt', null, null, true),
        ])->assertCreated();
        $doc = Document::findOrFail($response->json('data.id'));
        $this->assertSame('pdf', $doc->extension);
        $this->assertStringContainsString('Spoofed name still extracts', $doc->extracted_text);
        // Invalid UTF-8 bytes in a text file are dropped, never stored raw
        // (PostgreSQL/MySQL would reject the insert).
        $doc2 = $this->upload($user, 'messy.txt', "Readable sentence about document tools and chunks here. \xC3\x28 More readable text follows after the bad bytes.");
        $this->assertTrue(mb_check_encoding($doc2->extracted_text, 'UTF-8'));
    }

    public function test_docx_zip_bomb_and_pdf_stream_bomb_are_rejected(): void
    {
        $user = User::factory()->create();
        Storage::fake('local');
        // document.xml expands past the 20 MB cap but compresses to almost nothing.
        $docxPath = tempnam(sys_get_temp_dir(), 'docmind') . '.docx';
        $zip = new ZipArchive(); $zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>' . str_repeat('a', 21_000_000) . '</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $this->actingAs($user, 'sanctum')->postJson('/api/documents', [
            'file' => new UploadedFile($docxPath, 'bomb.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true),
        ])->assertStatus(422);
        // PDF stream that inflates past the cap yields no readable text.
        $stream = gzcompress(str_repeat('(bomb text) Tj ', 1_500_000));
        $pdf = "%PDF-1.4\n2 0 obj<</Length " . strlen($stream) . "/Filter/FlateDecode>>stream\n" . $stream . "\nendstream\nendobj\n%%EOF";
        $this->actingAs($user, 'sanctum')->postJson('/api/documents', [
            'file' => UploadedFile::fake()->createWithContent('bomb.pdf', $pdf),
        ])->assertStatus(422);
        $this->assertSame(0, Document::count());
    }

    public function test_search_wildcards_are_literal_and_case_insensitive(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user, 'coverage.txt', 'Coverage reached 100% for the document chunk search feature today. Laravel queues are covered too.');
        $this->upload($user, 'other.txt', 'Completely different notes about cooking rice and vegetables at home.');
        // "%" alone must not match every document.
        $this->actingAs($user, 'sanctum')->getJson('/api/documents?search=' . urlencode('%'))
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $doc->id);
        $this->actingAs($user, 'sanctum')->getJson("/api/documents/{$doc->id}/search?q=" . urlencode('LARAVEL'))
            ->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($user, 'sanctum')->getJson("/api/documents/{$doc->id}/search?q=" . urlencode('%%'))
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_bengali_and_long_tags_stay_filterable(): void
    {
        $user = User::factory()->create();
        $long = str_repeat('x', 200);
        $doc = $this->upload($user, extra: ['tags' => 'বাংলা, ' . $long]);
        $slugs = $doc->tags->pluck('slug');
        $this->assertCount(2, $slugs);
        $this->assertTrue($slugs->every(fn ($s) => $s !== '' && mb_strlen($s) <= 50));
        $this->actingAs($user, 'sanctum')->getJson('/api/documents?tag=' . $slugs[0])
            ->assertOk()->assertJsonPath('data.data.0.id', $doc->id);
    }

    public function test_title_update_and_empty_title_rejected(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user);
        $this->actingAs($user, 'sanctum')->patchJson("/api/documents/{$doc->id}", ['title' => 'New Title'])
            ->assertOk()->assertJsonPath('data.title', 'New Title');
        $this->actingAs($user, 'sanctum')->patchJson("/api/documents/{$doc->id}", ['title' => ''])
            ->assertUnprocessable();
    }

    public function test_upload_size_limit_comes_from_config(): void
    {
        config(['ai.max_upload_kb' => 1]);
        $user = User::factory()->create();
        Storage::fake('local');
        $this->actingAs($user, 'sanctum')->postJson('/api/documents', [
            'file' => UploadedFile::fake()->createWithContent('big.txt', str_repeat('word ', 500)),
        ])->assertUnprocessable();
        $this->actingAs($user, 'sanctum')->getJson('/api/dashboard')
            ->assertOk()->assertJsonPath('data.max_upload_kb', 1);
    }

    public function test_library_pagination_meta(): void
    {
        $user = User::factory()->create();
        for ($i = 1; $i <= 25; $i++) {
            $user->documents()->create([
                'title' => "Doc {$i}", 'original_name' => "doc{$i}.txt", 'extension' => 'txt',
                'status' => 'ready', 'word_count' => 10,
            ]);
        }
        $this->actingAs($user, 'sanctum')->getJson('/api/documents')
            ->assertOk()->assertJsonCount(24, 'data.data')->assertJsonPath('data.meta.last_page', 2);
        $this->actingAs($user, 'sanctum')->getJson('/api/documents?page=2')
            ->assertOk()->assertJsonCount(1, 'data.data');
    }

    public function test_remote_provider_requires_https_except_loopback(): void
    {
        $user = User::factory()->create();
        $doc = $this->upload($user);
        // Plain HTTP to a remote host would leak the API key: never called.
        config(['ai.provider' => 'openai_compatible', 'ai.api_key' => 'test-key', 'ai.base_url' => 'http://example.com/v1']);
        Http::fake([
            'example.com/*' => Http::response('must not be called', 500),
            '127.0.0.1:11434/*' => Http::response(['choices' => [['message' => ['content' => 'Loopback summary.']]]]),
        ]);
        $this->actingAs($user, 'sanctum')->postJson("/api/documents/{$doc->id}/summarize")
            ->assertOk()->assertJsonPath('data.provider', 'local');
        Http::assertNothingSent();
        // Loopback HTTP is allowed for a local model server (e.g. Ollama).
        config(['ai.base_url' => 'http://127.0.0.1:11434/v1']);
        $this->actingAs($user, 'sanctum')->postJson("/api/documents/{$doc->id}/summarize")
            ->assertOk()->assertJsonPath('data.provider', 'openai_compatible')
            ->assertJsonPath('data.summary', 'Loopback summary.');
    }
}
