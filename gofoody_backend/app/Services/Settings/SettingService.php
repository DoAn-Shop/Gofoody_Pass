<?php

namespace App\Services\Settings;

use App\Enums\AdminAction;
use App\Enums\SettingType;
use App\Exceptions\BusinessException;
use App\Models\AdminActivityLog;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SettingService
{
    // Key Admin được sửa và kiểu bắt buộc trong CSDL. Không có trong danh sách → không bao giờ bị ghi.
    public const EDITABLE = [
        'store_name' => SettingType::String,
        'store_address' => SettingType::String,
        'store_lat' => SettingType::Decimal,
        'store_lng' => SettingType::Decimal,
        'store_hours' => SettingType::Json,
        'shipping_base_fee' => SettingType::Int,
        'shipping_fee_per_km' => SettingType::Int,
        'shipping_free_km' => SettingType::Int,
        'shipping_max_radius_km' => SettingType::Int,
        'shipping_free_threshold' => SettingType::Int,
        'reserve_minutes_vnpay' => SettingType::Int,
        'auto_complete_hours' => SettingType::Int,
        'expiry_warning_days' => SettingType::Int,
        'store_policies' => SettingType::String,
        'recommendation_weights' => SettingType::Json,
        // Ngưỡng hạng VIP (VNĐ), 0 < Bạc < Vàng < Kim cương.
        'vip_silver_min_spend' => SettingType::Int,
        'vip_gold_min_spend' => SettingType::Int,
        'vip_diamond_min_spend' => SettingType::Int,
    ];

    // Hiển thị chỉ đọc trên trang cấu hình, không nhận từ form.
    public const READ_ONLY = ['distance_factor', 'otp_ttl_minutes', 'otp_max_attempts', 'otp_lock_minutes'];

    // Nhãn tiếng Việt + đơn vị cho UI quản trị (nhật ký thao tác), không lộ tên key.
    public const LABELS = [
        'store_name' => ['Tên cửa hàng', null], 'store_address' => ['Địa chỉ cửa hàng', null],
        'store_lat' => ['Vĩ độ', null], 'store_lng' => ['Kinh độ', null], 'store_hours' => ['Giờ mở cửa', null],
        'shipping_base_fee' => ['Phí giao cơ bản', '₫'], 'shipping_free_km' => ['Số km đã gồm trong phí cơ bản', 'km'],
        'shipping_fee_per_km' => ['Phí mỗi km tiếp theo', '₫'], 'shipping_max_radius_km' => ['Bán kính giao tối đa', 'km'],
        'shipping_free_threshold' => ['Giá miễn phí giao', '₫'], 'reserve_minutes_vnpay' => ['Thời gian giữ hàng thanh toán trực tuyến', 'phút'],
        'auto_complete_hours' => ['Tự hoàn thành đơn sau khi giao', 'giờ'], 'expiry_warning_days' => ['Cảnh báo lô sắp hết hạn trước', 'ngày'],
        'store_policies' => ['Chính sách cửa hàng', null], 'recommendation_weights' => ['Trọng số gợi ý sản phẩm', null],
        'vip_silver_min_spend' => ['Chi tiêu tối thiểu hạng Bạc', '₫'], 'vip_gold_min_spend' => ['Chi tiêu tối thiểu hạng Vàng', '₫'],
        'vip_diamond_min_spend' => ['Chi tiêu tối thiểu hạng Kim cương', '₫'],
    ];

    private const WEIGHT_LABELS = ['category' => 'Danh mục quan tâm', 'purchase' => 'Đã mua', 'favorite_view' => 'Yêu thích/đã xem', 'popularity' => 'Phổ biến'];

    public static function label(string $key): string
    {
        return self::LABELS[$key][0] ?? 'Cấu hình khác';
    }

    // Giá trị dễ đọc theo key: tiền có dấu chấm + ₫, km/phút/giờ/ngày, giờ mở cửa "07:00–21:00", nội dung dài không in ra.
    public static function displayValue(string $key, mixed $value): string
    {
        $unit = self::LABELS[$key][1] ?? null;

        return match (true) {
            $value === null || $value === '' => '—',
            $key === 'store_policies' => 'nội dung đã cập nhật',
            $key === 'store_hours' && is_array($value) => ($value['open'] ?? '?').'–'.($value['close'] ?? '?'),
            $key === 'recommendation_weights' && is_array($value) => collect($value)->map(fn ($w, $k) => (self::WEIGHT_LABELS[$k] ?? 'Khác').' '.$w)->implode(', '),
            is_array($value) => 'đã cập nhật',
            $unit === '₫' => number_format((int) $value, 0, ',', '.').' ₫',
            $unit !== null => $value.' '.$unit,
            default => Str::limit((string) $value, 80),
        };
    }

    // Không cache: settings đọc trực tiếp mỗi request nên Admin sửa là có hiệu lực ngay cho request mới.
    /** @return array<string, mixed> */
    public function publicSettings(): array
    {
        return Setting::where('is_public', true)->orderBy('key')->get()
            ->mapWithKeys(fn (Setting $setting) => [$setting->key => $this->typedValue($setting)])
            ->all();
    }

    // Giá trị đã ép kiểu theo key. Thiếu key → lỗi 500 có log, không tự dùng giá trị mặc định.
    /** @param  array<string>  $keys @return array<string, mixed> */
    public function values(array $keys): array
    {
        $settings = Setting::whereIn('key', $keys)->get()->keyBy('key');

        $values = [];
        foreach ($keys as $key) {
            $setting = $settings->get($key) ?? throw new RuntimeException("Thiếu setting '{$key}'");
            $values[$key] = $this->typedValue($setting);
        }

        return $values;
    }

    // Trang cấu hình Admin: giá trị đã ép kiểu của EDITABLE + READ_ONLY; key thiếu hoặc sai kiểu → null (view báo, không 500).
    /** @return array<string, mixed> */
    public function adminValues(): array
    {
        $settings = Setting::whereIn('key', [...array_keys(self::EDITABLE), ...self::READ_ONLY])->get()->keyBy('key');

        $values = [];
        foreach ([...array_keys(self::EDITABLE), ...self::READ_ONLY] as $key) {
            $setting = $settings->get($key);
            $valid = $setting && (! isset(self::EDITABLE[$key]) || $setting->type === self::EDITABLE[$key]);
            $values[$key] = $valid ? $this->typedValue($setting) : null;
        }

        return $values;
    }

    /**
     * Ghi value của các key EDITABLE (đã validate ở UpdateSettingsRequest), trong transaction và khóa dòng.
     * Không tạo key mới, không đổi type/is_public. Thiếu key hoặc sai kiểu → BusinessException, không ghi gì.
     *
     * @param  array<string, mixed>  $input
     * @return array<string> key thực sự thay đổi
     */
    public function updateEditable(array $input, User $by): array
    {
        $input = array_intersect_key($input, self::EDITABLE);

        return DB::transaction(function () use ($input, $by) {
            $settings = Setting::whereIn('key', array_keys($input))->lockForUpdate()->get()->keyBy('key');
            $bad = array_filter(array_keys($input), fn ($key) => $settings->get($key)?->type !== self::EDITABLE[$key]);
            if ($bad) {
                throw new BusinessException('SETTING_MISSING', 409, __('api.setting.missing', ['keys' => implode(', ', $bad)]));
            }

            $changed = [];
            $diff = [];
            foreach ($input as $key => $value) {
                $setting = $settings->get($key);
                $stored = $this->storedValue(self::EDITABLE[$key], $value);
                if ($stored !== $setting->value) {
                    $from = $this->typedValue($setting);
                    $setting->update(['value' => $stored]);
                    $changed[] = $key;
                    $diff[$key] = ['from' => $from, 'to' => $this->typedValue($setting)];
                }
            }
            // Chỉ key EDITABLE thực sự đổi (không chứa bí mật – bí mật nằm ở .env); không đổi gì thì không ghi.
            if ($diff) {
                AdminActivityLog::record($by, AdminAction::SettingsUpdated, 'setting', null, $diff);
            }

            return $changed;
        });
    }

    // Chuỗi lưu vào cột value, cùng dạng seeder ghi (json không escape Unicode).
    private function storedValue(SettingType $type, mixed $value): string
    {
        return match ($type) {
            SettingType::Int => (string) (int) $value,
            SettingType::Decimal => (string) (float) $value,
            SettingType::Json => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
            SettingType::Bool => $value ? '1' : '0',
            SettingType::String => (string) $value,
        };
    }

    // Banner trang chủ. Phần tử sai định dạng, trỏ tới danh mục không nằm trong $visibleCategoryIds hoặc SP khách không mở được, bị bỏ qua (không 500).
    /** @param  array<int>  $visibleCategoryIds */
    public function homeBanners(array $visibleCategoryIds): array
    {
        $setting = Setting::find('home_banners');
        $items = $setting?->type === SettingType::Json ? $this->typedValue($setting) : null;
        if (! is_array($items) || ! array_is_list($items)) {
            return [];
        }

        $visibleProductIds = $this->visibleBannerProductIds($items);
        $banners = [];
        foreach ($items as $item) {
            if ($this->bannerIssue($item, $visibleCategoryIds, $visibleProductIds) !== null) {
                continue;
            }

            $banners[] = [
                'title' => $this->bannerText($item, 'title'),
                'subtitle' => $this->bannerText($item, 'subtitle'),
                'image_url' => $this->bannerImageUrl($item['image_url'] ?? null),
                'target' => ['type' => $item['target']['type'], 'id' => $item['target']['id'] ?? null],
            ];
        }

        return $banners;
    }

    // Id SP đích mà khách mở được chi tiết (cùng điều kiện visible() của findProduct; hết hàng vẫn tính). Một query cho mọi banner.
    /** @return array<int> */
    public function visibleBannerProductIds(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $target = is_array($item) ? ($item['target'] ?? null) : null;
            if (is_array($target) && ($target['type'] ?? null) === 'product' && is_int($target['id'] ?? null)) {
                $ids[] = $target['id'];
            }
        }

        return $ids === [] ? [] : Product::visible()->whereKey($ids)->pluck('products.id')->all();
    }

    // Lý do một phần tử home_banners không hiện trên app, null = hiện. Trang quản lý banner dùng chung để báo cho Admin.
    // is_active thiếu (dữ liệu cũ) = đang bật; chỉ false mới tắt.
    /**
     * @param  array<int>  $visibleCategoryIds
     * @param  array<int>  $visibleProductIds  kết quả visibleBannerProductIds()
     */
    public function bannerIssue(mixed $item, array $visibleCategoryIds, array $visibleProductIds): ?string
    {
        $target = is_array($item) ? ($item['target'] ?? null) : null;
        if (! is_array($target) || $this->bannerText($item, 'title') === null) {
            return 'invalid';
        }

        $type = $target['type'] ?? null;
        $id = $target['id'] ?? null;
        $valid = match ($type) {
            'category', 'product' => is_int($id) && $id > 0,
            'on_sale', 'none' => $id === null,
            default => false,
        };

        return match (true) {
            ! $valid => 'invalid',
            $type === 'category' && ! in_array($id, $visibleCategoryIds) => 'category_hidden',
            $type === 'product' && ! in_array($id, $visibleProductIds) => 'product_hidden',
            ($item['is_active'] ?? true) === false => 'inactive',
            default => null,
        };
    }

    // Chỉ nhận URL http(s) hợp lệ; javascript:, ftp:, chuỗi rỗng... → null (app không mở link lạ).
    private function bannerImageUrl(mixed $url): ?string
    {
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : null;
    }

    // Giống HasLocalizedFields: locale en và có _en thì dùng _en, ngược lại _vi; _vi trống → null.
    private function bannerText(array $item, string $field): ?string
    {
        $vi = $item[$field.'_vi'] ?? null;
        if (! is_string($vi) || trim($vi) === '') {
            return null;
        }
        $en = app()->getLocale() === 'en' ? ($item[$field.'_en'] ?? null) : null;

        return is_string($en) && trim($en) !== '' ? $en : $vi;
    }

    // Tiền lưu kiểu int (VNĐ); decimal chỉ dùng cho tọa độ / hệ số.
    private function typedValue(Setting $setting): mixed
    {
        return match ($setting->type) {
            SettingType::Int => (int) $setting->value,
            SettingType::Decimal => (float) $setting->value,
            SettingType::Bool => filter_var($setting->value, FILTER_VALIDATE_BOOL),
            SettingType::Json => json_decode($setting->value, true),
            SettingType::String => $setting->value,
        };
    }
}
