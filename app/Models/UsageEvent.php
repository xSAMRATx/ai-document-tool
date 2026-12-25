<?php
namespace App\Models;
use App\Enums\UsageType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
#[Fillable(['user_id','document_id','type','provider','units'])]
class UsageEvent extends Model
{
 protected function casts(): array { return ['type'=>UsageType::class,'units'=>'integer']; }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function document(): BelongsTo { return $this->belongsTo(Document::class); }
}
