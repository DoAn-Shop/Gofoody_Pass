<?php

namespace App\Services\Coupon;

use App\Enums\CouponScope;
use App\Exceptions\BusinessException;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// tham chiếu thì khóa code/type/value/starts_at. Mọi thao tác ghi khóa dòng coupons trước, cùng khóa mà đặt đơn
// (CouponService::evaluate lock) giữ trước khi tạo order: hai bên chạy lần lượt, kiểm "đã có đơn" dưới khóa là chính xác.
class AdminCouponService
{
    public const LOCKED_WHEN_USED = ['code', 'type', 'value', 'starts_at'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $state = $filters['state'] ?? null;
        $keyword = trim((string) ($filters['q'] ?? ''));
        $like = '%'.addcslashes($keyword, '%_\\').'%';
        $now = now();

        // Cờ ẩn nút Xóa, tính trong cùng truy vấn (không N+1). used_count = 0 chưa đủ: đơn hủy đã hoàn lượt vẫn giữ orders.coupon_id.
        return Coupon::query()
            ->addSelect(['has_orders' => Order::selectRaw('1')->where(fn ($q) => $q->whereColumn('orders.coupon_id', 'coupons.id')->orWhereColumn('orders.shipping_coupon_id', 'coupons.id'))->limit(1)])
            ->withExists('usages as has_usages')
            ->when($state === 'running', fn ($q) => $q->where('is_active', true)->where('starts_at', '<=', $now)->where('ends_at', '>=', $now))
            ->when($state === 'upcoming', fn ($q) => $q->where('is_active', true)->where('starts_at', '>', $now))
            ->when($state === 'expired', fn ($q) => $q->where('ends_at', '<', $now))
            ->when($state === 'inactive', fn ($q) => $q->where('is_active', false))
            // Cùng quy tắc với Coupon::program().
            ->when(($filters['program'] ?? null) === 'general', fn ($q) => $q->whereNull('owner_user_id')->whereNull('min_tier'))
            ->when(($filters['program'] ?? null) === 'vip', fn ($q) => $q->whereNull('owner_user_id')->whereNotNull('min_tier'))
            ->when(($filters['program'] ?? null) === 'minigame', fn ($q) => $q->whereNotNull('owner_user_id'))
            ->with('owner:id,name')
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();
    }

    // Mã mới luôn ở trạng thái tắt để admin kiểm lại rồi mới bật (cùng cách danh mục/sản phẩm). used_count không nhận từ form.
    public function create(array $data): Coupon
    {
        try {
            return Coupon::create([...$this->clean($data), 'is_active' => false]);
        } catch (UniqueConstraintViolationException) {
            // Hai lượt tạo cùng mã song song cùng qua rule unique.
            throw ValidationException::withMessages(['code' => __('api.coupon.code_taken')]);
        }
    }

    public function update(int $id, array $data): Coupon
    {
        return DB::transaction(function () use ($id, $data) {
            $coupon = Coupon::lockForUpdate()->findOrFail($id);
            // Mã cá nhân do Minigame phát đã tính vào ngân sách – không sửa giá trị, chỉ được Tắt.
            if ($coupon->owner_user_id !== null) {
                throw new BusinessException('COUPON_PERSONAL_LOCKED', 409);
            }

            if ($this->isReferenced($coupon->id)) {
                $changed = $this->changedLockedFields($coupon, $data);
                if ($changed) {
                    throw ValidationException::withMessages(array_fill_keys($changed, __('api.coupon.field_locked')));
                }
                // Không ghi lại trường khóa: starts_at trên form chỉ tới phút, ghi lại sẽ làm mất giây đã lưu.
                $data = array_diff_key($data, array_flip(self::LOCKED_WHEN_USED));
            }
            // used_count đọc dưới khóa (đơn mới không chen vào được) nên so sánh này đúng tại thời điểm ghi.
            if (($data['usage_limit'] ?? null) !== null && (int) $data['usage_limit'] < (int) $coupon->used_count) {
                throw ValidationException::withMessages(['usage_limit' => __('api.coupon.limit_below_used', ['used' => $coupon->used_count])]);
            }

            try {
                $coupon->update($this->clean($data));
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['code' => __('api.coupon.code_taken')]);
            }

            return $coupon;
        });
    }

    public function setActive(int $id, bool $active): Coupon
    {
        return DB::transaction(function () use ($id, $active) {
            $coupon = Coupon::lockForUpdate()->findOrFail($id);
            if ($active && $coupon->owner_user_id !== null) {
                throw new BusinessException('COUPON_PERSONAL_LOCKED', 409);
            }

            $coupon->update(['is_active' => $active]);

            return $coupon;
        });
    }

    // Xóa thật (bảng không có xóa mềm). Đơn đã hủy vẫn giữ coupon_id làm lịch sử nên cũng chặn xóa; muốn ngừng thì Tắt.
    public function delete(int $id): Coupon
    {
        return DB::transaction(function () use ($id) {
            $coupon = Coupon::lockForUpdate()->findOrFail($id);
            if ($coupon->owner_user_id !== null) {
                throw new BusinessException('COUPON_PERSONAL_LOCKED', 409);
            }
            if ($this->isReferenced($coupon->id) || CouponUsage::where('coupon_id', $coupon->id)->exists()) {
                throw new BusinessException('COUPON_IN_USE', 409);
            }
            $coupon->delete();

            return $coupon;
        });
    }

    public function isReferenced(int $couponId): bool
    {
        return Order::where(fn ($q) => $q->where('coupon_id', $couponId)->orWhere('shipping_coupon_id', $couponId))->exists(); // cả hai ô
    }

    /** @return list<string> */
    private function changedLockedFields(Coupon $coupon, array $data): array
    {
        $current = [
            'code' => $coupon->code,
            'type' => $coupon->type->value,
            'value' => (int) $coupon->value,
            'starts_at' => $coupon->starts_at->format('Y-m-d H:i'),
        ];
        $incoming = [
            'code' => $data['code'] ?? $current['code'],
            'type' => $data['type'] ?? $current['type'],
            'value' => (int) ($data['value'] ?? $current['value']),
            'starts_at' => isset($data['starts_at']) ? Carbon::parse($data['starts_at'])->format('Y-m-d H:i') : $current['starts_at'],
        ];

        return array_keys(array_diff_assoc($incoming, $current));
    }

    // Backend tự đặt scope/category_id, không phụ thuộc form.
    private function clean(array $data): array
    {
        unset($data['scope'], $data['category_id'], $data['is_active'], $data['used_count']);

        return [...$data, 'scope' => CouponScope::All, 'category_id' => null];
    }
}
