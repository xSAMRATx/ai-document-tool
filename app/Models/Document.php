<?php
namespace App\Models;
use App\Enums\DocumentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
#[Fillable(['user_id','title','original_name','mime_type','extension','file_path','file_size','status','extracted_text','word_count','summary','summary_provider','keywords','error_message'])]
class Document extends Model
{
 protected function casts(): array { return ['status'=>DocumentStatus::class,'keywords'=>'array','file_size'=>'integer','word_count'=>'integer']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function chunks(): HasMany { return $this->hasMany(DocumentChunk::class)->orderBy('position'); }
 public function tags(): BelongsToMany { return $this->belongsToMany(Tag::class)->withTimestamps(); }
 public function questions(): HasMany { return $this->hasMany(DocumentQuestion::class)->latest(); }
}
