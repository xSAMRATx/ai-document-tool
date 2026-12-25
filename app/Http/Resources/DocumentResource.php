<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class DocumentResource extends JsonResource
{
 public function toArray(Request $request): array
 {
  return [
   'id' => $this->id, 'title' => $this->title, 'original_name' => $this->original_name,
   'extension' => $this->extension, 'file_size' => $this->file_size, 'status' => $this->status->value,
   'has_file' => filled($this->file_path),
   'word_count' => $this->word_count, 'summary' => $this->summary, 'summary_provider' => $this->summary_provider,
   'keywords' => $this->keywords ?? [],
   'chunks_count' => $this->whenCounted('chunks'),
   'tags' => $this->whenLoaded('tags', fn () => $this->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug])->values()),
   'created_at' => $this->created_at?->toIso8601String(),
   'updated_at' => $this->updated_at?->toIso8601String(),
  ];
 }
}
