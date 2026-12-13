<?php

namespace App\Models;

use App\Enums\CustomerType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

// role, status không fillable: Service gán tường minh
#[Fillable(['name', 'email', 'phone', 'password', 'customer_type', 'avatar_url', 'avatar_public_id', 'birth_date', 'personal_address', 'locale', 'fcm_token', 'last_login_at'])]
#[Hidden(['password', 'remember_token', 'fcm_token', 'avatar_public_id', 'google_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'customer_type' => CustomerType::class,
            'status' => UserStatus::class,
            'last_login_at' => 'datetime',
            'birth_date' => 'date:Y-m-d', // ngày thuần, không giờ/múi giờ
            'invitation_pending_at' => 'datetime', // khác null = đang chờ nhận lời mời
            'authz_version' => 'integer', // chỉ AccountSecuritySync tăng (không fillable)
        ];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class);
    }

    public function deliveryAssignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class, 'shipper_id');
    }

    // Bảng favorites chỉ có created_at nên không dùng withTimestamps()
    public function favoriteProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'favorites')->withPivot('created_at');
    }

    // Không đặt tên notifications(): tên đó thuộc trait Notifiable
    public function appNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    // Ngôn ngữ dựng thông báo/push cho chính người này; giá trị lạ hoặc rỗng → vi.
    public function notificationLocale(): string
    {
        return in_array($this->locale, ['vi', 'en'], true) ? $this->locale : 'vi';
    }
}
