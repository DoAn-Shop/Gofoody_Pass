<?php

namespace Database\Seeders;

use App\Enums\BatchStatus;
use App\Enums\StockMovementType;
use App\Models\Batch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class BatchSeeder extends Seeder
{
    // Hạn dùng (ngày) theo danh mục
    private const SHELF_DAYS = [
        'rau-cu' => 7, 'trai-cay' => 10, 'thit-ca' => 6, 'trung-sua' => 20,
        'do-kho' => 365, 'mi-an-lien' => 180, 'do-uong' => 270, 'banh-an-vat' => 30,
    ];

    // Lô cũ còn 1–3 ngày hết hạn: demo cảnh báo hạn dùng và FEFO
    private const NEAR_EXPIRY = ['TS04' => 2, 'TS07' => 1, 'BA01' => 1, 'BA03' => 1, 'TH08' => 3, 'RC09' => 2];

    // Có thêm 1 lô đã hết hạn (status expired, không bán)
    private const EXPIRED = ['TS05' => 1, 'TH02' => 2, 'TC02' => 3, 'RC07' => 1, 'BA02' => 5];

    // Lô cũ bị khóa chờ kiểm tra chất lượng
    private const LOCKED = ['TH06', 'DK08', 'DU03'];

    // Ngày tính theo lúc seed → cần seed lại sát buổi bảo vệ để số ngày còn hạn đúng kịch bản demo
    public function run(): void
    {
        $importers = User::whereIn('email', ['staff01@gofoody.test', 'staff02@gofoody.test'])->pluck('id')->all();
        $today = today();

        foreach (Product::with('category')->orderBy('sku')->get() as $i => $product) {
            $sku = $product->sku;
            $shelf = self::SHELF_DAYS[$product->category->slug];
            $special = isset(self::NEAR_EXPIRY[$sku]) || in_array($sku, self::LOCKED, true);
            $importer = $importers[$i % count($importers)];

            if (isset(self::EXPIRED[$sku])) {
                $exp = $today->copy()->subDays(self::EXPIRED[$sku]);
                $this->import($product, $exp->copy()->subDays($shelf), $exp, 10 + $i % 15, BatchStatus::Expired, $importer, 'Đã hết hạn, chờ tiêu hủy');
            }

            // Lô cũ
            $exp = isset(self::NEAR_EXPIRY[$sku])
                ? $today->copy()->addDays(self::NEAR_EXPIRY[$sku])
                : $today->copy()->subDays(intdiv($shelf, 3))->addDays($shelf);
            $locked = in_array($sku, self::LOCKED, true);
            $this->import($product, $exp->copy()->subDays($shelf), $exp, 20 + ($i * 7) % 41,
                $locked ? BatchStatus::Locked : BatchStatus::Active, $importer, $locked ? 'Chờ kiểm tra chất lượng' : null);

            // Lô mới (một nửa sản phẩm và các sản phẩm có lô đặc biệt)
            if ($i % 2 === 1 || $special) {
                $this->import($product, $today->copy(), $today->copy()->addDays($shelf), 15 + ($i * 11) % 30, BatchStatus::Active, $importer, null);
            }
        }
    }

    private function import(Product $product, Carbon $importedAt, Carbon $exp, int $quantity, BatchStatus $status, int $importerId, ?string $note): void
    {
        $batch = new Batch([
            'product_id' => $product->id,
            'batch_code' => 'LO'.$importedAt->format('ymd').'-'.($product->batches()->count() + 1),
            'exp_date' => $exp,
            'quantity_imported' => $quantity,
            'import_price' => (int) round($product->price * 0.75, -2),
            'imported_at' => $importedAt,
            'status' => $status,
            'note' => $note,
            'imported_by' => $importerId,
        ]);
        $batch->forceFill(['quantity_available' => $quantity])->save(); // không fillable

        (new StockMovement([
            'batch_id' => $batch->id,
            'user_id' => $importerId,
            'type' => StockMovementType::Import,
            'quantity' => $quantity,
            'available_after' => $quantity,
            'note' => 'Nhập kho ban đầu (seed)',
        ]))->forceFill(['created_at' => $importedAt])->save();
    }
}
