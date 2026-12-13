<?php

namespace App\Services\Inventory;

use App\Enums\AdminAction;
use App\Enums\AllocationState;
use App\Enums\BatchStatus;
use App\Enums\OrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\BusinessException;
use App\Models\AdminActivityLog;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItemBatch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\SafeLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

// Tồn kho theo lô.
// Bất biến: imported + adjusted = available + reserved + sold. Không đụng products.sold_count (module đơn hàng tăng khi completed).
class InventoryService
{
    public function availableQuantity(Product $product): int
    {
        return (int) $product->batches()->sellable()->sum('quantity_available');
    }

    // Giữ tồn FEFO cho mọi dòng của đơn (đơn + dòng đơn đã tạo trong transaction của OrderService).
    // Thiếu hàng → 409 OUT_OF_STOCK liệt kê mọi dòng thiếu, transaction rollback cả đơn.
    // Gọi lặp (đơn đã có phân bổ, bất kỳ state) → 409 INVALID_TRANSITION, không đổi CSDL.
    public function reserve(Order $order): void
    {
        DB::transaction(function () use ($order) {
            Order::whereKey($order->id)->lockForUpdate()->first();
            if (OrderItemBatch::whereIn('order_item_id', $order->items()->select('id'))->exists()) {
                throw new BusinessException('INVALID_TRANSITION', 409);
            }

            $items = $order->items()->get();

            // Một câu SELECT … FOR UPDATE sắp theo id: mọi request khóa theo cùng thứ tự → không deadlock giữa các lượt đặt.
            $batches = Batch::sellable()
                ->whereIn('product_id', $items->pluck('product_id')->unique())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->sortBy([['exp_date', 'asc'], ['id', 'asc']]) // FEFO làm trong PHP sau khi đã khóa
                ->groupBy('product_id');

            $left = $batches->map(fn ($pool) => $pool->sum('quantity_available'));
            $short = [];
            foreach ($items as $item) {
                $available = $left[$item->product_id] ?? 0;
                if ($available < $item->quantity) {
                    $short[] = ['product_id' => $item->product_id, 'name' => $item->product_name, 'requested' => $item->quantity, 'available' => $available];
                } else {
                    $left[$item->product_id] = $available - $item->quantity;
                }
            }
            if ($short) {
                throw new BusinessException('OUT_OF_STOCK', 409, errors: ['items' => $short]);
            }

            foreach ($items as $item) {
                $need = $item->quantity;
                foreach ($batches[$item->product_id] as $batch) {
                    $take = min($need, $batch->quantity_available);
                    if ($take === 0) {
                        continue;
                    }
                    $batch->quantity_available -= $take;
                    $batch->quantity_reserved += $take;
                    $this->record($batch, StockMovementType::Reserve, $take, $order->id);
                    $item->batchAllocations()->create(['batch_id' => $batch->id, 'quantity' => $take, 'state' => AllocationState::Reserved]);
                    if (($need -= $take) === 0) {
                        break;
                    }
                }
            }
        });
    }

    // reserved → sold (COD xác nhận, VNPay IPN thành công)
    public function commit(Order $order, ?User $by = null): void
    {
        $this->settle($order, AllocationState::Reserved, AllocationState::Sold, StockMovementType::Sell, $by);
    }

    // reserved → available (hủy trước khi chốt, thanh toán thất bại/quá hạn)
    public function release(Order $order, ?User $by = null): void
    {
        $this->settle($order, AllocationState::Reserved, AllocationState::Released, StockMovementType::Release, $by);
    }

    // sold → available, về đúng lô cũ
    public function returnSold(Order $order, ?User $by = null): void
    {
        $this->settle($order, AllocationState::Sold, AllocationState::Returned, StockMovementType::Return, $by);
    }

    /**
     * Form Request kiểm định dạng; Service gán bộ đếm và trạng thái.
     *
     * @param  array{product_id: int, quantity_imported: int, exp_date: string, batch_code?: ?string, mfg_date?: ?string, import_price?: ?int, imported_at?: ?string, note?: ?string}  $data
     */
    public function importBatch(array $data, User $by): Batch
    {
        $importedAt = $data['imported_at'] ?? today()->toDateString();
        // Lớp bảo vệ cuối (Form Request vẫn bắt buộc): sai → 422, chưa ghi gì.
        Validator::make([...$data, 'imported_at' => $importedAt], [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity_imported' => ['required', 'integer', 'min:1'],
            'imported_at' => ['required', 'date'],
            'exp_date' => ['required', 'date', 'after:imported_at'],
        ])->validate();

        $batch = new Batch([...$data, 'imported_at' => $importedAt, 'status' => BatchStatus::Active, 'imported_by' => $by->id]);
        $batch->forceFill(['quantity_available' => $data['quantity_imported']]);

        try {
            DB::transaction(function () use ($batch, $data, $importedAt, $by) {
                // Khóa dòng SP: các lượt nhập cùng SP chạy tuần tự, đọc được mã của lượt trước đã commit.
                // SP vừa bị xóa mềm sau bước validation: chặn để không phát sinh tồn trên SP đã xóa.
                if (! Product::whereKey($data['product_id'])->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['product_id' => __('api.batch.product_deleted')]);
                }
                if (! ($data['batch_code'] ?? null)) {
                    $prefix = 'LO'.date('ymd', strtotime($importedAt)).'-';
                    $max = Batch::where('product_id', $data['product_id'])->where('batch_code', 'like', $prefix.'%')->pluck('batch_code')
                        ->map(fn ($code) => substr($code, strlen($prefix)))->filter(fn ($n) => ctype_digit($n))->map(fn ($n) => (int) $n)->max();
                    $batch->batch_code = $prefix.(($max ?? 0) + 1);
                }
                $batch->save();
                $this->record($batch, StockMovementType::Import, $batch->quantity_imported, null, $by);
            });
        } catch (UniqueConstraintViolationException) {
            // Mã nhập tay trùng mã đã có: UK (product_id, batch_code) chặn → 422.
            throw ValidationException::withMessages(['batch_code' => __('validation.unique', ['attribute' => __('validation.attributes.batch_code')])]);
        }

        return $batch;
    }

    // Chỉ giảm (hỏng/mất), không vượt available, bắt buộc lý do.
    public function adjust(Batch $batch, int $quantity, string $reason, User $by): Batch
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('validation.required', ['attribute' => __('validation.attributes.reason')])]);
        }

        return DB::transaction(function () use ($batch, $quantity, $reason, $by) {
            $batch = Batch::lockForUpdate()->findOrFail($batch->id);
            if ($quantity < 1 || $quantity > $batch->quantity_available) {
                throw ValidationException::withMessages(['quantity' => __('validation.between.numeric', ['attribute' => __('validation.attributes.quantity'), 'min' => 1, 'max' => $batch->quantity_available])]);
            }
            $batch->quantity_available -= $quantity;
            $batch->quantity_adjusted -= $quantity;
            $this->record($batch, StockMovementType::Adjust, $quantity, null, $by, $reason);

            return $batch;
        });
    }

    // Khóa chỉ chặn lượt giữ mới (sellable() lọc status); đơn đã giữ vẫn commit được.
    public function setLocked(Batch $batch, bool $locked): Batch
    {
        return DB::transaction(function () use ($batch, $locked) {
            $batch = Batch::lockForUpdate()->findOrFail($batch->id);
            $from = $locked ? [BatchStatus::Active, BatchStatus::SoldOut] : [BatchStatus::Locked];
            if (! in_array($batch->status, $from, true)) {
                throw new BusinessException('INVALID_TRANSITION', 409);
            }
            $batch->status = $locked ? BatchStatus::Locked : BatchStatus::Active;
            $this->refreshStatus($batch);
            $batch->save();

            return $batch;
        });
    }

    // Lưu trữ được lô hết hạn (kể cả còn hàng) hoặc lô không còn hàng; trả mã lỗi api.errors hoặc null.
    // Lưu trữ = status archived (trạng thái kết thúc), không xóa dòng: stock_movements chỉ ghi thêm và đơn cũ trỏ tới lô qua order_item_batches.
    public function archiveBlocker(Batch $batch): ?string
    {
        return match (true) {
            $batch->status === BatchStatus::Archived => 'INVALID_TRANSITION',
            $batch->quantity_reserved > 0 || (! $batch->isExpired() && $batch->quantity_available > 0) => 'BATCH_HAS_STOCK',
            // Đơn chưa kết thúc còn có thể hủy và hoàn hàng về đúng lô này (returnSold).
            OrderItemBatch::where('order_item_batches.batch_id', $batch->id)
                ->whereIn('order_item_batches.state', [AllocationState::Reserved, AllocationState::Sold])
                ->join('order_items', 'order_items.id', '=', 'order_item_batches.order_item_id')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereIn('orders.status', OrderStatus::group('active'))
                ->exists() => 'BATCH_IN_OPEN_ORDER',
            default => null,
        };
    }

    // $expectedDisposal = số lượng Admin đã xác nhận trong hộp thoại: lệch với tồn hiện tại sau khi khóa → 409, không ghi gì.
    public function archive(Batch $batch, User $by, int $expectedDisposal): Batch
    {
        return DB::transaction(function () use ($batch, $by, $expectedDisposal) {
            $batch = Batch::lockForUpdate()->findOrFail($batch->id);
            if ($code = $this->archiveBlocker($batch)) {
                throw new BusinessException($code, 409);
            }
            if ($batch->quantity_available !== $expectedDisposal) {
                throw new BusinessException('BATCH_STATE_CHANGED', 409);
            }
            $from = $batch->status;
            $disposed = $batch->quantity_available;
            if ($disposed > 0) {
                // Lô hết hạn còn hàng: trừ phần còn lại như Giảm tồn để giữ bất biến và lịch sử kho.
                $batch->quantity_available = 0;
                $batch->quantity_adjusted -= $disposed;
                $this->record($batch, StockMovementType::Adjust, $disposed, null, $by, __('api.batch.archive_disposal'));
            }
            $batch->status = BatchStatus::Archived;
            $batch->save();
            AdminActivityLog::record($by, AdminAction::BatchArchived, 'batch', $batch->id, array_filter([
                'batch_code' => $batch->batch_code,
                'status' => ['from' => $from->value, 'to' => BatchStatus::Archived->value],
                'disposed' => $disposed ?: null,
            ]));

            return $batch;
        });
    }

    // Danh sách lô web quản trị: HSD gần nhất trước. $filters đã qua Form Request.
    public function adminBatches(array $filters, int $warningDays): LengthAwarePaginator
    {
        $today = today();
        // Cùng điều kiện Batch::isExpired(). Lọc status theo tình trạng thực tế khớp nhãn hiển thị: lô quá HSD luôn thuộc nhóm hết hạn dù scheduler chưa quét.
        $expired = fn ($q) => $q->where(fn ($w) => $w
            ->where('status', BatchStatus::Expired)->orWhere('exp_date', '<=', $today->toDateString()));

        return Batch::with(['product' => fn ($q) => $q->withTrashed()->select('id', 'name_vi', 'sku', 'is_active', 'deleted_at')])
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            // Lô đã lưu trữ (archived) không còn trong danh sách vận hành; tra cứu qua Nhật ký thao tác / Lịch sử kho.
            ->where('status', '<>', BatchStatus::Archived)
            ->when($filters['status'] ?? null, fn ($q, $status) => match ($status) {
                BatchStatus::Expired->value => $expired($q),
                default => $q->where('status', $status)->where('exp_date', '>', $today->toDateString()),
            })
            ->when(($filters['expiry'] ?? null) === 'expired', $expired)
            ->when(($filters['expiry'] ?? null) === 'soon', fn ($q) => $q->expiringSoon($warningDays))
            // Chỉ khi trạng thái và hạn dùng đều "Tất cả" mới xếp theo nhóm tình trạng hiển thị (cùng quy tắc nhãn),
            // TRƯỚC khi phân trang: 0 Đang bán → 1 Tạm khóa → 2 Hết hàng → 3 Hết hạn (status expired hoặc exp_date <= hôm nay).
            // Trong nhóm còn hạn: HSD gần nhất trước (FEFO); nhóm hết hạn: hết hạn gần đây nhất trước. Cuối cùng theo id.
            // Có lọc trạng thái/hạn dùng: giữ thứ tự cũ (HSD tăng dần, id).
            ->when(
                empty($filters['status']) && empty($filters['expiry']),
                fn ($q) => $q
                    ->orderByRaw(
                        'CASE WHEN status = ? OR exp_date <= ? THEN 3 WHEN status = ? THEN 0 WHEN status = ? THEN 1 ELSE 2 END',
                        [BatchStatus::Expired->value, $today->toDateString(), BatchStatus::Active->value, BatchStatus::Locked->value],
                    )
                    ->orderByRaw('CASE WHEN status <> ? AND exp_date > ? THEN exp_date END ASC', [BatchStatus::Expired->value, $today->toDateString()])
                    ->orderByDesc('exp_date')->orderBy('id'),
                fn ($q) => $q->orderBy('exp_date')->orderBy('id'),
            )
            ->paginate(20)->withQueryString();
    }

    public function adminBatchDetail(int $id): Batch
    {
        return Batch::with([
            'product' => fn ($q) => $q->withTrashed()->select('id', 'name_vi', 'sku', 'is_active', 'deleted_at'),
            'importer' => fn ($q) => $q->withTrashed()->select('id', 'name'),
        ])->findOrFail($id);
    }

    // Đơn đang giữ hàng ở lô: phân bổ state reserved, gộp theo đơn.
    public function heldOrders(Batch $batch): Collection
    {
        return OrderItemBatch::where('order_item_batches.batch_id', $batch->id)
            ->where('order_item_batches.state', AllocationState::Reserved)
            ->join('order_items', 'order_items.id', '=', 'order_item_batches.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->groupBy('orders.id', 'orders.code', 'orders.status')
            ->orderBy('orders.id')
            ->get(['orders.id as order_id', 'orders.code', 'orders.status as order_status', DB::raw('SUM(order_item_batches.quantity) as held_quantity')]);
    }

    // Lịch sử kho: mới nhất trước. Từ khóa tìm theo mã lô hoặc mã đơn.
    public function adminMovements(array $filters): LengthAwarePaginator
    {
        $keyword = $filters['q'] ?? null;
        $like = '%'.addcslashes((string) $keyword, '%_\\').'%';

        return StockMovement::with([
            'batch:id,product_id,batch_code',
            'batch.product' => fn ($q) => $q->withTrashed()->select('id', 'name_vi', 'deleted_at'),
            'order:id,code',
            'user' => fn ($q) => $q->withTrashed()->select('id', 'name'),
        ])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['batch_id'] ?? null, fn ($q, $id) => $q->where('batch_id', $id))
            ->when($keyword, fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('batch', fn ($b) => $b->where('batch_code', 'like', $like))
                ->orWhereHas('order', fn ($o) => $o->where('code', 'like', $like))))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();
    }

    // Scheduler batches:expire: lô active/locked/sold_out có exp_date <= hôm nay (ngày PHP) → expired.
    // Mỗi lô 1 transaction; lỗi một lô → log, chạy tiếp.
    public function expireDueBatches(): array
    {
        $today = today()->toDateString();
        $ids = Batch::whereIn('status', [BatchStatus::Active, BatchStatus::Locked, BatchStatus::SoldOut])
            ->where('exp_date', '<=', $today)->orderBy('id')->pluck('id');

        $result = ['expired' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($ids as $id) {
            try {
                $result[$this->expireBatch($id, $today) ? 'expired' : 'skipped']++;
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::error('batches:expire lỗi', ['batch_id' => $id] + SafeLog::exception($e));
            }
        }

        return $result;
    }

    // Không đổi số lượng (bất biến giữ nguyên); phần đang giữ để nguyên, chỉ cảnh báo kèm mã đơn (xác nhận đơn sẽ bị chặn).
    // false = lô đã expired / đổi hạn trước khi khóa → bỏ qua.
    public function expireBatch(int $id, string $today): bool
    {
        return DB::transaction(function () use ($id, $today) {
            // Kiểm lại sau khi khóa: danh sách id đọc ngoài transaction có thể đã cũ.
            $batch = Batch::lockForUpdate()->find($id);
            if (! $batch || $batch->status === BatchStatus::Expired || $batch->exp_date->toDateString() > $today) {
                return false;
            }

            $batch->status = BatchStatus::Expired;
            $this->record($batch, StockMovementType::Expire, $batch->quantity_available, null);

            if ($batch->quantity_reserved > 0) {
                $codes = OrderItemBatch::where('order_item_batches.batch_id', $batch->id)
                    ->where('order_item_batches.state', AllocationState::Reserved)
                    ->join('order_items', 'order_items.id', '=', 'order_item_batches.order_item_id')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->distinct()->orderBy('orders.code')->pluck('orders.code')->all();
                Log::warning('batches:expire: lô hết hạn còn hàng đang giữ', [
                    'batch_id' => $batch->id, 'batch_code' => $batch->batch_code,
                    'quantity_reserved' => $batch->quantity_reserved, 'orders' => $codes,
                ]);
            }

            return true;
        }, 3);
    }

    // Chỉ xử lý phân bổ đang ở $from → gọi lần 2 (VNPay IPN gửi lại) không trừ/cộng lần 2, không ghi movement.
    private function settle(Order $order, AllocationState $from, AllocationState $to, StockMovementType $type, ?User $by): void
    {
        DB::transaction(function () use ($order, $from, $to, $type, $by) {
            // Khóa dòng đơn (khóa theo PK, không khóa khoảng) làm điểm tuần tự cho các lượt gọi trùng, rồi mới khóa lô.
            Order::whereKey($order->id)->lockForUpdate()->first();

            $allocations = OrderItemBatch::whereIn('order_item_id', $order->items()->select('id'))
                ->where('state', $from)
                ->get();
            if ($allocations->isEmpty()) {
                return;
            }

            $batches = Batch::whereKey($allocations->pluck('batch_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($allocations as $allocation) {
                $batch = $batches[$allocation->batch_id];
                $qty = $allocation->quantity;
                match ($type) {
                    StockMovementType::Sell => [$batch->quantity_reserved -= $qty, $batch->quantity_sold += $qty],
                    StockMovementType::Release => [$batch->quantity_reserved -= $qty, $batch->quantity_available += $qty],
                    StockMovementType::Return => [$batch->quantity_sold -= $qty, $batch->quantity_available += $qty],
                };
                $allocation->update(['state' => $to]);
                $this->record($batch, $type, $qty, $order->id, $by);
            }
        });
    }

    // Lưu lô (kèm trạng thái) + ghi một dòng lịch sử với số dư sau thao tác.
    private function record(Batch $batch, StockMovementType $type, int $quantity, ?int $orderId, ?User $by = null, ?string $note = null): void
    {
        $this->refreshStatus($batch);
        $batch->save();
        $batch->stockMovements()->create([
            'order_id' => $orderId,
            'user_id' => $by?->id,
            'type' => $type,
            'quantity' => $quantity,
            'available_after' => $batch->quantity_available,
            'note' => $note,
        ]);
    }

    // active ↔ sold_out theo số lượng; locked/expired giữ nguyên (lô hết hạn được hoàn kho vẫn expired).
    private function refreshStatus(Batch $batch): void
    {
        $empty = $batch->quantity_available === 0 && $batch->quantity_reserved === 0;
        if ($batch->status === BatchStatus::Active && $empty) {
            $batch->status = BatchStatus::SoldOut;
        } elseif ($batch->status === BatchStatus::SoldOut && ! $empty) {
            $batch->status = BatchStatus::Active;
        }
    }
}
