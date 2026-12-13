<?php

namespace App\Services\Settings;

use App\Enums\AdminAction;
use App\Enums\SettingType;
use App\Exceptions\BusinessException;
use App\Models\AdminActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Media\CloudinaryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Quản lý banner trang chủ cho Admin: lưu ở settings.home_banners (JSON), không bảng riêng.
 * Thứ tự mảng = thứ tự hiển thị. Phần tử thêm 2 trường tùy chọn: is_active (thiếu = bật), image_public_id.
 * Chống ghi đè khi hai Admin sửa cùng lúc: form gửi kèm version (sha1 của value lúc mở trang), lệch → 409.
 * Ảnh cũ không bị xóa trên Cloudinary khi thay/gỡ (giống ảnh danh mục).
 */
class HomeBannerService
{
    public const KEY = 'home_banners';

    public const MAX = 5;

    public const TARGETS = ['category', 'product', 'on_sale', 'none'];

    public function __construct(private readonly CloudinaryService $cloudinary) {}

    /**
     * Dữ liệu cho trang quản lý. malformed = value không phải mảng JSON hợp lệ → trang chỉ đọc, không ghi đè.
     *
     * @return array{items: array<int, mixed>, version: string, malformed: bool}
     */
    public function state(): array
    {
        $setting = Setting::find(self::KEY);
        $items = $this->decode($setting);

        return ['items' => $items ?? [], 'version' => $this->version($setting), 'malformed' => $items === null];
    }

    /**
     * Thêm ($index = null) hoặc sửa banner. Ảnh mới upload trước transaction; lưu lỗi → bỏ ảnh vừa upload.
     *
     * @param  array<string, mixed>  $data  đã validate ở SaveBannerRequest
     */
    public function save(?int $index, array $data, ?UploadedFile $image, string $version, User $by): void
    {
        $this->guardBeforeUpload($index, $version);
        $uploaded = $image ? $this->cloudinary->upload($image, 'banners') : null;

        try {
            $this->mutate($version, $by, function (array $items) use ($index, $data, $uploaded) {
                $old = $index === null ? [] : $this->itemAt($items, $index);
                if ($index === null && count($items) >= self::MAX) {
                    throw new BusinessException('BANNER_LIMIT', 422, __('api.banner.limit', ['max' => self::MAX]));
                }

                $item = [
                    'title_vi' => $data['title_vi'],
                    'title_en' => $data['title_en'] ?? null,
                    'subtitle_vi' => $data['subtitle_vi'] ?? null,
                    'subtitle_en' => $data['subtitle_en'] ?? null,
                    'image_url' => $old['image_url'] ?? null,
                    'image_public_id' => $old['image_public_id'] ?? null,
                    'target' => [
                        'type' => $data['target_type'],
                        'id' => in_array($data['target_type'], ['category', 'product'], true) ? (int) $data['target_id'] : null,
                    ],
                    'is_active' => (bool) ($data['is_active'] ?? false),
                ];
                if ($uploaded) {
                    [$item['image_url'], $item['image_public_id']] = [$uploaded['url'], $uploaded['public_id']];
                } elseif (! empty($data['remove_image'])) {
                    [$item['image_url'], $item['image_public_id']] = [null, null];
                }

                if ($index === null) {
                    $items[] = $item;
                } else {
                    $items[$index] = $item;
                }

                return $items;
            });
        } catch (Throwable $e) {
            if ($uploaded) {
                $this->cloudinary->discard($uploaded['public_id']);
            }
            throw $e;
        }
    }

    public function toggle(int $index, string $version, User $by): bool
    {
        $active = false;
        $this->mutate($version, $by, function (array $items) use ($index, &$active) {
            $item = $this->itemAt($items, $index);
            $active = ($item['is_active'] ?? true) === false;
            $items[$index]['is_active'] = $active;

            return $items;
        });

        return $active;
    }

    public function move(int $index, string $direction, string $version, User $by): void
    {
        $this->mutate($version, $by, function (array $items) use ($index, $direction) {
            $this->itemAt($items, $index);
            $to = $direction === 'up' ? $index - 1 : $index + 1;
            if (! array_key_exists($to, $items)) {
                return $items; // đã ở đầu/cuối: không đổi gì
            }
            [$items[$index], $items[$to]] = [$items[$to], $items[$index]];

            return $items;
        });
    }

    public function delete(int $index, string $version, User $by): void
    {
        $this->mutate($version, $by, function (array $items) use ($index) {
            $this->itemAt($items, $index);
            array_splice($items, $index, 1);

            return $items;
        });
    }

    // Kiểm tra rẻ trước khi upload để không đẩy ảnh lên Cloudinary rồi mới báo lỗi (vẫn kiểm lại trong transaction).
    private function guardBeforeUpload(?int $index, string $version): void
    {
        $state = $this->state();
        if ($state['malformed']) {
            throw new BusinessException('BANNER_MALFORMED', 409, __('api.banner.malformed'));
        }
        if ($state['version'] !== $version) {
            throw new BusinessException('BANNER_CONFLICT', 409, __('api.banner.conflict'));
        }
        if ($index === null && count($state['items']) >= self::MAX) {
            throw new BusinessException('BANNER_LIMIT', 422, __('api.banner.limit', ['max' => self::MAX]));
        }
        if ($index !== null) {
            $this->itemAt($state['items'], $index);
        }
    }

    /** @param  callable(array<int, mixed>): array<int, mixed>  $change */
    private function mutate(string $version, User $by, callable $change): void
    {
        DB::transaction(function () use ($version, $by, $change) {
            $setting = Setting::whereKey(self::KEY)->lockForUpdate()->first();
            $items = $this->decode($setting);
            if ($items === null) {
                throw new BusinessException('BANNER_MALFORMED', 409, __('api.banner.malformed'));
            }
            if ($this->version($setting) !== $version) {
                throw new BusinessException('BANNER_CONFLICT', 409, __('api.banner.conflict'));
            }

            $next = array_values($change($items));
            if ($next === $items) {
                return;
            }
            $value = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
            if ($setting) {
                $setting->update(['value' => $value]);
            } else {
                // Thiếu dòng (CSDL chưa seed): tạo đúng như SettingSeeder, không công khai qua GET /settings.
                Setting::create(['key' => self::KEY, 'value' => $value, 'type' => SettingType::Json, 'is_public' => false]);
            }
            AdminActivityLog::record($by, AdminAction::SettingsUpdated, 'setting', null, [
                self::KEY => ['from' => $this->summary($items), 'to' => $this->summary($next)],
            ]);
        });
    }

    // Nhật ký thao tác: chỉ tiêu đề + trạng thái tắt, đủ đọc trong cột 80 ký tự; không chép cả JSON.
    private function summary(array $items): string
    {
        return implode(' | ', array_map(
            fn ($i) => (is_array($i) ? (string) ($i['title_vi'] ?? '?') : '?').(is_array($i) && ($i['is_active'] ?? true) === false ? ' (tắt)' : ''),
            $items,
        )) ?: '(trống)';
    }

    /** @return array<int, mixed>|null null = dữ liệu hỏng (không phải mảng JSON dạng list, hoặc sai kiểu) */
    private function decode(?Setting $setting): ?array
    {
        if ($setting === null) {
            return [];
        }
        $items = $setting->type === SettingType::Json ? json_decode((string) $setting->value, true) : null;

        return is_array($items) && array_is_list($items) ? $items : null;
    }

    private function version(?Setting $setting): string
    {
        return sha1((string) $setting?->value);
    }

    /** @return array<string, mixed> */
    private function itemAt(array $items, int $index): array
    {
        if (! array_key_exists($index, $items)) {
            throw new BusinessException('BANNER_NOT_FOUND', 404, __('api.banner.not_found'));
        }

        return is_array($items[$index]) ? $items[$index] : [];
    }
}
