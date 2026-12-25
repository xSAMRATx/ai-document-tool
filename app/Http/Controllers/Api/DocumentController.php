<?php
namespace App\Http\Controllers\Api;
use App\Enums\DocumentStatus;
use App\Enums\UsageType;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\Tag;
use App\Models\UsageEvent;
use App\Services\AiService;
use App\Services\DocumentProcessor;
use App\Services\TextExtractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DocumentController extends ApiController
{
 public function __construct(
  private TextExtractor $extractor,
  private DocumentProcessor $processor,
  private AiService $ai,
 ) {}

 public function index(Request $request): JsonResponse
 {
  $query = $request->user()->documents()->with('tags')->withCount('chunks')->latest();
  if ($search = trim((string) $request->query('search'))) {
   $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
    ->orWhere('original_name', 'like', "%{$search}%")
    ->orWhere('extracted_text', 'like', "%{$search}%"));
  }
  if ($tag = $request->query('tag')) {
   $query->whereHas('tags', fn ($q) => $q->where('slug', $tag));
  }
  return $this->ok(DocumentResource::collection($query->paginate(24))->response()->getData(true));
 }

 public function store(Request $request): JsonResponse
 {
  $request->validate([
   'file' => ['required','file','max:' . config('ai.max_upload_kb'),'mimes:pdf,docx,txt,md'],
   'title' => ['nullable','string','max:190'],
   'tags' => ['nullable','string','max:500'],
  ]);
  $file = $request->file('file');
  $extension = strtolower($file->getClientOriginalExtension());
  try {
   $text = $this->extractor->extract($file, $extension);
  } catch (RuntimeException $e) {
   return $this->ok(null, $e->getMessage(), 422);
  }
  $path = $file->store('documents/' . $request->user()->id, 'local');
  $document = $request->user()->documents()->create([
   'title' => $request->input('title') ?: Str::headline(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)),
   'original_name' => $file->getClientOriginalName(),
   'mime_type' => $file->getMimeType(),
   'extension' => $extension,
   'file_path' => $path,
   'file_size' => $file->getSize(),
   'status' => DocumentStatus::Ready,
  ]);
  $this->processor->chunkAndStore($document, $text);
  $this->syncTags($request, $document, $request->input('tags'));
  $this->usage($request, $document, UsageType::Upload, 'local', $document->word_count);
  return $this->ok(new DocumentResource($document->load('tags')->loadCount('chunks')), 'Document ready', 201);
 }

 public function show(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  return $this->ok([
   'document' => new DocumentResource($document->load('tags')->loadCount('chunks')),
   'chunks' => $document->chunks()->get(['id','position','content','word_count']),
   'questions' => $document->questions()->limit(20)->get(),
   'provider' => $this->ai->providerName(),
  ]);
 }

 public function update(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  $data = $request->validate(['title' => ['sometimes','string','max:190'], 'tags' => ['nullable','string','max:500']]);
  if (isset($data['title'])) $document->update(['title' => $data['title']]);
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

 public function summarize(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  $result = $this->ai->summarize($document);
  $document->update(['summary' => $result['text'], 'summary_provider' => $result['provider']]);
  $this->usage($request, $document, UsageType::Summarize, $result['provider']);
  return $this->ok(['summary' => $result['text'], 'provider' => $result['provider']], 'Summary ready');
 }

 public function ask(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  $data = $request->validate(['question' => ['required','string','min:3','max:500']]);
  $document->load('chunks');
  $result = $this->ai->answer($document, $data['question']);
  $question = $document->questions()->create([
   'user_id' => $request->user()->id, 'question' => $data['question'],
   'answer' => $result['answer'], 'provider' => $result['provider'], 'citations' => $result['citations'],
  ]);
  $this->usage($request, $document, UsageType::Ask, $result['provider']);
  return $this->ok($question, 'Answer ready');
 }

 public function searchChunks(Request $request, Document $document): JsonResponse
 {
  $this->own($request, $document);
  $data = $request->validate(['q' => ['required','string','min:2','max:200']]);
  $chunks = $document->chunks()->where('content', 'like', '%' . $data['q'] . '%')->limit(20)
   ->get(['id','position','content','word_count']);
  $this->usage($request, $document, UsageType::Search, 'local');
  return $this->ok($chunks);
 }

 public function exportSummary(Request $request, Document $document): Response
 {
  $this->own($request, $document);
  if (!$document->summary) {
   $result = $this->ai->summarize($document);
   $document->update(['summary' => $result['text'], 'summary_provider' => $result['provider']]);
  }
  $this->usage($request, $document, UsageType::Export, $document->summary_provider ?? 'local');
  $keywords = implode(', ', $document->keywords ?? []);
  $body = "# {$document->title}\n\n"
   . "- Source file: {$document->original_name}\n- Words: {$document->word_count}\n"
   . "- Summary provider: {$document->summary_provider}\n- Keywords: {$keywords}\n\n"
   . "## Summary\n\n{$document->summary}\n";
  return response($body, 200, [
   'Content-Type' => 'text/markdown; charset=UTF-8',
   'Content-Disposition' => 'attachment; filename="' . Str::slug($document->title) . '-summary.md"',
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
   'questions' => $user->documents()->withCount('questions')->get()->sum('questions_count'),
   'usage' => collect(UsageType::cases())->mapWithKeys(fn ($t) => [$t->value => (int) ($usage[$t->value] ?? 0)]),
   'provider' => $this->ai->providerName(),
   'remote_configured' => $this->ai->remoteConfigured(),
   'recent' => DocumentResource::collection($user->documents()->with('tags')->withCount('chunks')->latest()->limit(6)->get()),
  ]);
 }

 private function own(Request $request, Document $document): void
 {
  abort_if($document->user_id !== $request->user()->id, 404);
 }

 private function syncTags(Request $request, Document $document, ?string $raw): void
 {
  $names = collect(explode(',', (string) $raw))->map(fn ($n) => trim($n))->filter()->unique()->take(10);
  $ids = $names->map(fn ($name) => Tag::firstOrCreate(
   ['user_id' => $request->user()->id, 'slug' => Str::slug($name)],
   ['name' => $name]
  )->id);
  $document->tags()->sync($ids);
 }

 private function usage(Request $request, Document $document, UsageType $type, string $provider, int $units = 1): void
 {
  UsageEvent::create([
   'user_id' => $request->user()->id, 'document_id' => $document->id,
   'type' => $type, 'provider' => $provider, 'units' => $units,
  ]);
 }
}
