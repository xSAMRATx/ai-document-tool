<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
#[Fillable(['document_id','position','content','word_count'])]
class DocumentChunk extends Model
{
 protected function casts(): array { return ['position'=>'integer','word_count'=>'integer']; }
 public function document(): BelongsTo { return $this->belongsTo(Document::class); }
}
