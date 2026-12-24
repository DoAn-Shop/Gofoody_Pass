<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Services\Media\CloudinaryService;
use Illuminate\Validation\ValidationException;
use Throwable;

// $changes: remove_images (id ảnh cần gỡ), primary_image (id ảnh cũ hoặc "new:n" = ảnh mới thứ n, từ 0). SP xóa mềm giữ nguyên ảnh (Q6).
class ProductImageService
{
    public const MAX_IMAGES = 5;

    public function __construct(private CloudinaryService $cloudinary) {}

    // Upload hết trước, ngoài transaction để không giữ khóa CSDL lúc chờ mạng, rồi mới gọi $save. Lỗi ở bất kỳ bước nào → dọn ảnh vừa upload.
    public function withUploads(int $productId, array $files, callable $save): mixed
    {
        // Kiểm sớm để khỏi upload vô ích; kiểm lại trong transaction vì có thể có lượt thêm song song.
        if ($files && (int) ini_get('max_execution_time') !== 0) {
            set_time_limit(30 + 35 * count($files));
        }

        $uploaded = [];
        try {
            foreach (array_values($files) as $i => $file) {
                try {
                    $uploaded[] = $this->cloudinary->upload($file, 'products/'.$productId);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['images' => 'Ảnh mới thứ '.($i + 1).': '.$e->getMessage()]);
                }
            }
        // Upload ngoài transaction để không giữ khóa CSDL trong lúc chờ mạng.
            return $save($uploaded);
        } catch (Throwable $e) {
            foreach ($uploaded as $image) {
                $this->cloudinary->discard($image['public_id']);
            }
            throw $e;
        }
    }

    // Chỉ gỡ liên kết, không gọi Cloudinary để URL snapshot của đơn luôn còn sống, kể cả đơn đặt đúng lúc đang gỡ.
    // shortcut: tệp không còn tham chiếu vẫn nằm trên Cloudinary và tốn dung lượng, cần dọn định kỳ khi dung lượng hoặc chi phí đáng kể.
    public function apply(Product $product, array $uploaded, array $changes): void
    {
        [$kept, $primary] = $this->plan($product, count($uploaded), $changes);

        $product->images()->whereKeyNot($kept->modelKeys())->delete();
        $kept->each(fn ($image) => $image->update(['is_primary' => (string) $image->id === $primary]));
        $next = $kept->isEmpty() ? 0 : $kept->max('sort_order') + 1;
        foreach ($uploaded as $i => $image) {
            $product->images()->create([
                'url' => $image['url'],
                'public_id' => $image['public_id'],
                'is_primary' => $primary === "new:$i",
                'sort_order' => $next + $i,
            ]);
        }
    }

    // Kiểm thay đổi mà chưa ghi gì; trả [ảnh giữ lại, ảnh chính]. Dùng cả trước khi upload (khỏi upload vô ích) lẫn sau khi khóa.
    public function plan(Product $product, int $adding, array $changes): array
    {
        $current = $product->images()->orderBy('sort_order')->orderBy('id')->get();
        $new = array_map(fn ($i) => "new:$i", array_keys(array_fill(0, $adding, null)));
        $ids = fn ($images) => array_map(strval(...), $images->modelKeys());

        $remove = array_map(strval(...), $changes['remove_images'] ?? []);
        $primary = $changes['primary_image'] ?? null;
        if (array_diff([...$remove, ...($primary === null ? [] : [$primary])], [...$ids($current), ...$new])) {
            throw ValidationException::withMessages(['images' => __('api.image.stale')]);
        }

        $kept = $current->except($remove);
        if ($kept->count() + $adding > self::MAX_IMAGES) {
            throw ValidationException::withMessages(['images' => __('api.image.limit', ['max' => self::MAX_IMAGES])]);
        }

        // Ảnh được chọn làm chính lại bị gỡ, hoặc không chọn: giữ ảnh chính hiện tại, không còn thì lấy ảnh đầu tiên.
        $choices = [...$ids($kept), ...$new];
        if (! in_array($primary, $choices, true)) {
            $primary = $ids($kept->where('is_primary', true))[0] ?? $choices[0] ?? null;
        }

        return [$kept, $primary];
    }
}
