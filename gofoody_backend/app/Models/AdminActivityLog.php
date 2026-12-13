<?php

namespace App\Models;

use App\Enums\AdminAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nhật ký chỉ ghi thêm. Gọi record() bên trong transaction của thao tác nên rollback thì không còn dòng.
// $changes do nơi gọi tự liệt kê (allowlist), không bao giờ truyền cả request hay model.
#[Fillable(['actor_id', 'action', 'subject_type', 'subject_id', 'changes'])]
class AdminActivityLog extends Model
{
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['action' => AdminAction::class, 'changes' => 'array'];
    }

    public static function record(User $actor, AdminAction $action, string $subjectType, ?int $subjectId, ?array $changes = null): self
    {
        return self::create(['actor_id' => $actor->id, 'action' => $action, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'changes' => $changes]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
