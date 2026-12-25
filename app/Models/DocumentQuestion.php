<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
#[Fillable(['document_id','user_id','question','answer','provider','citations'])]
class DocumentQuestion extends Model
{
 protected function casts(): array { return ['citations'=>'array']; }
 public function document(): BelongsTo { return $this->belongsTo(Document::class); }
}
