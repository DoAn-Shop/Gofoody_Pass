<?php

namespace App\Models;

use App\Enums\BatchStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// quantity_imported lấy từ form nhập lô; quantity_available/reserved/sold/adjusted do Service tồn kho gán
#[Fillable(['product_id', 'batch_code', 'mfg_date', 'exp_date', 'quantity_imported', 'import_price', 'imported_at', 'status', 'note', 'imported_by'])]
class Batch extends Model
{
    protected function casts(): array
    {
        return [
            'mfg_date' => 'date',
            'exp_date' => 'date',
            'imported_at' => 'date',
            'import_price' => 'integer',
            'quantity_imported' => 'integer',
            'quantity_available' => 'integer',
            'quantity_reserved' => 'integer',
            'quantity_sold' => 'integer',
            'quantity_adjusted' => 'integer',
            'status' => BatchStatus::class,
        ];
    }

    // Lô còn bán được: active, exp_date > hôm nay (lô hết hạn hôm nay không bán), còn hàng.
    // Ngày lấy từ PHP chứ không dùng CURDATE() của MariaDB. Giỏ hàng/Đặt hàng (FEFO) dùng lại scope này.
    public function scopeSellable(Builder $query): void
    {
        $query->where('batches.status', BatchStatus::Active)
            ->where('batches.exp_date', '>', today()->toDateString())
            ->where('batches.quantity_available', '>', 0);
    }

    // Lô sắp hết hạn: còn active/locked, HSD trong (hôm nay, hôm nay + $warningDays]. Lô đã quá HSD không tính.
    public function scopeExpiringSoon(Builder $query, int $warningDays): void
    {
        $today = today();
        $query->whereIn('batches.status', [BatchStatus::Active, BatchStatus::Locked])
            ->where('batches.exp_date', '>', $today->toDateString())
            ->where('batches.exp_date', '<=', $today->copy()->addDays($warningDays)->toDateString());
    }

    // Bản PHP của scopeSellable cho màn hình quản trị: khóa/hết hạn → không bán, số lượng thực tế không đổi.
    public function isSellable(): bool
    {
        return $this->status === BatchStatus::Active && $this->exp_date->gt(today()) && $this->quantity_available > 0;
    }

    // Scheduler có thể chưa quét nên status còn active: exp_date <= hôm nay cũng tính là hết hạn.
    public function isExpired(): bool
    {
        return $this->status === BatchStatus::Expired || $this->exp_date->lte(today());
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
