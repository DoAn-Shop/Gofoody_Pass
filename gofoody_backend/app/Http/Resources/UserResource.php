<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Trường user của người đăng nhập. Chỉ trả cho CHÍNH người đăng nhập (AuthController, MeController),
// nên được mang birth_date/personal_address. Không dùng resource này cho danh sách/chi tiết người khác.
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'customer_type' => $this->customer_type?->value,
            'avatar_url' => $this->avatar_url,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            // Shipper không có địa chỉ cá nhân (kể cả dữ liệu còn lại từ lúc là Staff).
            'personal_address' => $this->when($this->role !== UserRole::Shipper, $this->personal_address),
            'locale' => $this->locale,
        ];
    }
}
