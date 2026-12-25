<?php
namespace App\Http\Controllers\Api;
use App\Enums\AiProvider;
use App\Enums\DocumentExtension;
use App\Enums\DocumentStatus;
use App\Enums\UsageType;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\DocumentQuestion;
use App\Models\Tag;
use App\Models\UsageEvent;
use App\Services\AiService;
use App\Services\DocumentProcessor;
use App\Services\TextExtractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentController extends ApiController
{
 public function __construct(
  private TextExtractor $extractor,
  private DocumentProcessor $processor,
  private AiService $ai,
 ) {}

 public function index(Request $request): JsonResponse
 {
  $data = $request->validate([
   'search' => ['nullable','string','max:200'],
   'tag' => ['nullable','string','max:100'],
  ]);
  $query = $request->user()->documents()->with('tags')->withCount('chunks')->latest();
  if ($search = trim((string) ($data['search'] ?? ''))) {
   // lower() + escaped wildcards: case-insensitive on SQLite/MySQL/PostgreSQL
   // alike (plain LIKE is case-sensitive on PostgreSQL), and a typed % or _
   // searches literally instead of matching everything.
   $pattern = '%' . str_replace(['!','%','_'], ['!!','!%','!_'], Str::lower($search)) . '%';
   $query->where(fn ($q) => $q->whereRaw("lower(title) like ? escape '!'", [$pattern])
    ->orWhereRaw("lower(original_name) like ? escape '!'", [$pattern])
    ->orWhereRaw("lower(extracted_text) like ? escape '!'", [$pattern]));
  }
  if ($tag = $data['tag'] ?? null) {
   $query->whereHas('tags', fn ($q) => $q->where('slug', $tag));
  }
  return $this->ok(DocumentResource::collection($query->paginate(max(1, (int) config('ai.documents_per_page'))))->response()->getData(true));
 }

 public function store(StoreDocumentRequest $request): JsonResponse
 {
  $file = $request->file('file');
  // The real MIME type decides the type, never the client file name: a PDF
  // named .txt is extracted as a PDF, not stored as binary "text".
  $extension = DocumentExtension::tryFrom(strtolower((string) $file->guessExtension()));
  if ($extension === null) {
   return $this->ok(null, 'Only PDF, DOCX and TXT files are supported.', 422);
  }
  try {
   $text = $this->extractor->extract($file, $extension);
  } catch (RuntimeException $e) {
   return $this->ok(null, $e->getMessage(), 422);
  }
  // Server-generated hash name on the private local disk: the original name
  // is only display data, so it can never traverse a path.
  $path = $file->store('documents/' . $request->user()->id, 'local');
  try {
   $document = DB::transaction(function () use ($request, $file, $extension, $path, $text) {
    $document = $request->user()->documents()->create([
     'title' => $request->input('title') ?: Str::headline(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)),
     'original_name' => $file->getClientOriginalName(),
     'mime_type' => $file->getMimeType(),
     'extension' => $extension->value,
     'file_path' => $path,
     'file_size' => $file->getSize(),
     'status' => DocumentStatus::Ready,
    ]);
    $this->processor->chunkAndStore($document, $text);
    $this->syncTags($request, $document, $request->input('tags'));
    $this->usage($request, $document, UsageType::Upload, AiProvider::Local, $document->word_count);
    return $document;
   });
  } catch (Throwable $e) {
   Storage::disk('local')->delete($path);
   throw $e;
  }
  return $this->ok(new DocumentResource($document->load('tags')->loadCount('chunks')), 'Document ready', 201);
 }

 public function show(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  return $this->ok([
   'document' => new DocumentResource($document->load('tags')->loadCount('chunks')),
   // First page of chunks only: a huge document must not ship every chunk
   // on open. Chunk search finds the rest.
   'chunks' => $document->chunks()->limit(max(1, (int) config('ai.show_chunks_limit')))->get(['id','position','content','word_count']),
   'chunks_total' => $document->chunks()->count(),
   'questions' => $document->questions()->limit(20)->get(),
   'provider' => $this->ai->provider()->value,
  ]);
 }

 public function update(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  $data = $request->validate(['title' => ['sometimes','required','string','max:190'], 'tags' => ['nullable','string','max:500']]);
  if (isset($data['title'])) $document->update(['title' => trim($data['title'])]);
  if ($request->has('tags')) $this->syncTags($request, $document, $data['tags'] ?? null);
  return $this->ok(new DocumentResource($document->fresh()->load('tags')->loadCount('chunks')), 'Saved');
 }

 public function destroy(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  if ($document->file_path) Storage::disk('local')->delete($document->file_path);
  $document->delete();
  return $this->ok(null, 'Document deleted');
 }

 public function download(Request $request, Document $document): StreamedResponse
 {
  $this->own($request, $document);
  abort_if(!$document->file_path || !Storage::disk('local')->exists($document->file_path), 404);
  return Storage::disk('local')->download($document->file_path, $document->original_name);
 }

 public function summarize(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  $result = $this->ai->summarize($document);
  $document->update(['summary' => $result['text'], 'summary_provider' => $result['provider']->value]);
  $this->usage($request, $document, UsageType::Summarize, $result['provider']);
  return $this->ok(['summary' => $result['text'], 'provider' => $result['provider']->value], 'Summary ready');
 }

 public function ask(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  $data = $request->validate(['question' => ['required','string','min:3','max:500']]);
  $document->load('chunks');
  $result = $this->ai->answer($document, $data['question']);
  $question = $document->questions()->create([
   'user_id' => $request->user()->id, 'question' => $data['question'],
   'answer' => $result['answer'], 'provider' => $result['provider']->value, 'citations' => $result['citations'],
  ]);
  $this->usage($request, $document, UsageType::Ask, $result['provider']);
  return $this->ok($question, 'Answer ready');
 }

 public function askLibrary(Request $request): JsonResponse
 {
  $data = $request->validate(['question' => ['required','string','min:3','max:500']]);
  $result = $this->ai->answerLibrary($request->user(), $data['question']);
  // document_id null = library-wide question; citations name each source.
  $question = DocumentQuestion::create([
   'document_id' => null, 'user_id' => $request->user()->id, 'question' => $data['question'],
   'answer' => $result['answer'], 'provider' => $result['provider']->value, 'citations' => $result['citations'],
  ]);
  $this->usage($request, null, UsageType::Ask, $result['provider']);
  return $this->ok($question, 'Answer ready');
 }

 public function libraryQuestions(Request $request): JsonResponse
 {
  return $this->ok(DocumentQuestion::where('user_id', $request->user()->id)
   ->whereNull('document_id')->latest()->limit(20)->get());
 }

 public function searchChunks(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  $data = $request->validate(['q' => ['required','string','min:2','max:200']]);
  $pattern = '%' . str_replace(['!','%','_'], ['!!','!%','!_'], Str::lower(trim($data['q']))) . '%';
  $chunks = $document->chunks()->whereRaw("lower(content) like ? escape '!'", [$pattern])->limit(20)
   ->get(['id','position','content','word_count']);
  $this->usage($request, $document, UsageType::Search, AiProvider::Local);
  return $this->ok($chunks);
 }

 public function exportSummary(Request $request, Document $document): Response
 {
  $this->own($request, $document);
  if (!$document->summary) {
   $result = $this->ai->summarize($document);
   $document->update(['summary' => $result['text'], 'summary_provider' => $result['provider']->value]);
  }
  $provider = AiProvider::tryFrom((string) $document->summary_provider) ?? AiProvider::Local;
  $this->usage($request, $document, UsageType::Export, $provider);
  $keywords = implode(', ', $document->keywords ?? []);
  $body = "# {$document->title}\n\n"
   . "- Source file: {$document->original_name}\n- Words: {$document->word_count}\n"
   . "- Summary provider: {$provider->value}\n- Keywords: {$keywords}\n\n"
   . "## Summary\n\n{$document->summary}\n";
  return response($body, 200, [
   'Content-Type' => 'text/markdown; charset=UTF-8',
   'Content-Disposition' => 'attachment; filename="' . (Str::slug($document->title) ?: 'document') . '-summary.md"',
  ]);
 }

 public function tags(Request $request): JsonResponse
 {
  return $this->ok(Tag::where('user_id', $request->user()->id)->withCount('documents')->orderBy('name')->get());
 }

 public function dashboard(Request $request): JsonResponse
 {
  $user = $request->user();
  $usage = UsageEvent::where('user_id', $user->id)
   ->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');
  return $this->ok([
   'documents' => $user->documents()->count(),
   'words' => (int) $user->documents()->sum('word_count'),
   'tags' => Tag::where('user_id', $user->id)->count(),
   'questions' => DocumentQuestion::where('user_id', $user->id)->count(),
   'usage' => collect(UsageType::cases())->mapWithKeys(fn ($t) => [$t->value => (int) ($usage[$t->value] ?? 0)]),
   'provider' => $this->ai->provider()->value,
   'remote_configured' => $this->ai->remoteConfigured(),
   // Center of truth for the upload limit, so the UI never hardcodes it.
   'max_upload_kb' => (int) config('ai.max_upload_kb'),
  ]);
 }

 private function own(Request $request, Document $document): void
 {
  abort_if($document->user_id !== $request->user()->id, 404);
 }

 private function syncTags(Request $request, Document $document, ?string $raw): void
 {
  $names = collect(explode(',', (string) $raw))
   ->map(fn ($n) => mb_substr(trim($n), 0, 50))->filter()->unique()->take(10);
  $ids = $names->map(function (string $name) use ($request) {
   // Str::slug drops non-Latin scripts (e.g. Bengali) to an empty string;
   // fall back to a stable hash so every tag stays filterable and unique.
   $slug = Str::slug($name) ?: 'tag-' . substr(md5(Str::lower($name)), 0, 8);
   return Tag::firstOrCreate(
    ['user_id' => $request->user()->id, 'slug' => mb_substr($slug, 0, 50)],
    ['name' => $name]
   )->id;
  });
  $document->tags()->sync($ids);
 }

 private function usage(Request $request, ?Document $document, UsageType $type, AiProvider $provider, int $units = 1): void
 {
  UsageEvent::create([
   'user_id' => $request->user()->id, 'document_id' => $document?->id,
   'type' => $type, 'provider' => $provider->value, 'units' => $units,
  ]);
 }
}
