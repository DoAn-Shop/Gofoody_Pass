<?php

namespace App\Services\Address;

use App\Exceptions\BusinessException;
use App\Models\Address;
use App\Models\User;
use App\Services\Shipping\ShippingFeeService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Địa chỉ giao hàng. Mỗi khách luôn có đúng 1 địa chỉ mặc định khi còn địa chỉ.
// Địa chỉ của người khác → 404 (lọc theo chủ sở hữu trong truy vấn). Xóa mềm: đơn đã lưu snapshot địa chỉ.
class AddressService
{
    public const MAX_PER_USER = 10;

    public function __construct(private readonly ShippingFeeService $shipping) {}

    public function list(User $user): Collection
    {
        return $user->addresses()->orderByDesc('is_default')->latest('id')->get();
    }

    // Phí ước tính cho AddressResource (không subtotal → chưa áp miễn phí giao hàng).
    public function quote(Address $address): array
    {
        return $this->shipping->quote($address->lat, $address->lng);
    }

    public function create(User $user, array $data): Address
    {
        return DB::transaction(function () use ($user, $data) {
            $this->lockUser($user);
            $count = $user->addresses()->count();
            if ($count >= self::MAX_PER_USER) {
                throw ValidationException::withMessages(['address' => __('api.address.limit', ['max' => self::MAX_PER_USER])]);
            }
            $this->ensureInRange($data);

            $default = $count === 0 || ! empty($data['is_default']); // địa chỉ đầu tiên luôn là mặc định
            if ($default) {
                $this->clearDefault($user);
            }

            return $user->addresses()->create(['is_default' => $default] + $data);
        });
    }

    // PUT đủ form, luôn kiểm lại bán kính. Không bỏ được mặc định bằng is_default=false: chọn địa chỉ khác làm mặc định.
    public function update(User $user, int $id, array $data): Address
    {
        return DB::transaction(function () use ($user, $id, $data) {
            $this->lockUser($user);
            $address = $user->addresses()->findOrFail($id);
            $this->ensureInRange($data);

            $default = $address->is_default || ! empty($data['is_default']);
            if ($default && ! $address->is_default) {
                $this->clearDefault($user);
            }
            $address->update(['is_default' => $default] + $data);

            return $address;
        });
    }

    // Xóa địa chỉ mặc định → địa chỉ sửa gần nhất (rồi id lớn nhất) lên thay.
    public function delete(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id) {
            $this->lockUser($user);
            $address = $user->addresses()->findOrFail($id);
            $address->delete();

            if ($address->is_default) {
                $user->addresses()->latest('updated_at')->latest('id')->first()?->update(['is_default' => true]);
            }
        });
    }

    // Khóa dòng users (không khóa addresses): khách chưa có địa chỉ thì không có dòng nào để khóa,
    // hai request "địa chỉ đầu tiên" song song sẽ cùng thành mặc định / vượt giới hạn.
    private function lockUser(User $user): void
    {
        User::whereKey($user->id)->lockForUpdate()->first();
    }

    private function clearDefault(User $user): void
    {
        $user->addresses()->where('is_default', true)->update(['is_default' => false]);
    }

    private function ensureInRange(array $data): void
    {
        $quote = $this->shipping->quote((float) $data['lat'], (float) $data['lng']);
        if (! $quote['in_range']) {
            throw new BusinessException('OUT_OF_DELIVERY_RANGE', 422, errors: [
                'distance_km' => $quote['distance_km'],
                'max_radius_km' => $quote['max_radius_km'],
            ]);
        }
    }
}
