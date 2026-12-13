<?php

namespace App\Services\Catalog;

use App\Enums\OrderStatus;
use App\Enums\SettingType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// "Gợi ý cho bạn" (for_you trong GET /home), chỉ cho Customer. Không dùng AI.
// Điểm = Σ trọng số (recommendation_weights trong settings) × tiêu chí đã chuẩn hóa 0–1:
//   category      = tương tác (SL mua + lượt xem + yêu thích) trong danh mục của SP ÷ danh mục cao nhất
//   purchase      = SL khách đã mua SP này ÷ SL mua lớn nhất (giữ SP đã mua: thực phẩm hay mua lại)
//   favorite_view = 1 nếu đang yêu thích, ngược lại lượt xem SP ÷ lượt xem lớn nhất
//   popularity    = sold_count ÷ sold_count lớn nhất trong ứng viên
// Mua (đơn completed, theo completed_at) và xem tính trong 90 ngày; yêu thích là trạng thái hiện tại.
// Không có điểm > 0 hoặc trọng số hỏng → dự phòng best_sellers → on_sale → new_arrivals; thiếu thì bổ sung từ dự phòng.
class RecommendationService
{
    public const LIMIT = 10;

    public const HISTORY_DAYS = 90;

    public const WEIGHT_KEYS = ['category', 'purchase', 'favorite_view', 'popularity'];

    /**
     * @param  array{on_sale: Collection, best_sellers: Collection, new_arrivals: Collection}  $sections  kết quả CatalogService::homeSections()
     */
    public function forYou(User $viewer, array $sections): Collection
    {
        $fallback = $sections['best_sellers']->concat($sections['on_sale'])->concat($sections['new_arrivals'])
            ->unique('id')->values();

        $weights = $this->weights();
        $ranked = $weights === null ? [] : $this->rankedIds($viewer, $weights);

        $picked = new Collection;
        if ($ranked !== []) {
            $position = array_flip($ranked);
            $picked = Product::forCard($viewer)->visible()->inStock()->whereIn('products.id', $ranked)->get()
                ->sortBy(fn (Product $p) => $position[$p->id])->values();
        }

        return $picked->concat($fallback)->unique('id')->take(self::LIMIT)->values();
    }

    // Trọng số hợp lệ: đủ 4 key, mỗi số 0–1, tổng = 1 (±0,001, như UpdateSettingsRequest).
    // Hỏng → null + cảnh báo, không 500 (chỉ riêng gợi ý sản phẩm). Đọc trực tiếp, không bắt exception chung.
    /** @return array<string, float>|null */
    private function weights(): ?array
    {
        $setting = Setting::where('key', 'recommendation_weights')->first();
        $raw = $setting?->type === SettingType::Json ? json_decode($setting->value, true) : null;

        $weights = [];
        foreach (self::WEIGHT_KEYS as $key) {
            $value = is_array($raw) ? ($raw[$key] ?? null) : null;
            if ((! is_int($value) && ! is_float($value)) || $value < 0 || $value > 1) {
                Log::warning('UC44: recommendation_weights thiếu hoặc không hợp lệ, dùng danh sách dự phòng');

                return null;
            }
            $weights[$key] = (float) $value;
        }

        if (abs(array_sum($weights) - 1) > 0.001) {
            Log::warning('UC44: tổng recommendation_weights khác 1, dùng danh sách dự phòng');

            return null;
        }

        return $weights;
    }

    // Tối đa LIMIT id SP có điểm > 0, đã xếp: điểm giảm dần → sold_count giảm dần → id giảm dần.
    /** @param  array<string, float>  $w @return list<int> */
    private function rankedIds(User $viewer, array $w): array
    {
        $since = now()->subDays(self::HISTORY_DAYS);

        // Ba truy vấn tổng hợp: mỗi dòng là một SP, không tải lịch sử thô. Join products (kể cả đã ẩn/xóa) để lấy danh mục.
        $purchases = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.user_id', $viewer->id)
            ->where('orders.status', OrderStatus::Completed->value)
            ->where('orders.completed_at', '>=', $since)
            ->groupBy('order_items.product_id', 'products.category_id')
            ->get(['order_items.product_id', 'products.category_id', DB::raw('SUM(order_items.quantity) AS n')]);

        $views = DB::table('product_views')
            ->join('products', 'products.id', '=', 'product_views.product_id')
            ->where('product_views.user_id', $viewer->id)
            ->where('product_views.viewed_at', '>=', $since)
            ->groupBy('product_views.product_id', 'products.category_id')
            ->get(['product_views.product_id', 'products.category_id', DB::raw('COUNT(*) AS n')]);

        $favorites = DB::table('favorites')
            ->join('products', 'products.id', '=', 'favorites.product_id')
            ->where('favorites.user_id', $viewer->id)
            ->get(['favorites.product_id', 'products.category_id']);

        $bought = $purchases->mapWithKeys(fn ($r) => [(int) $r->product_id => (int) $r->n])->all();
        $viewed = $views->mapWithKeys(fn ($r) => [(int) $r->product_id => (int) $r->n])->all();
        $favorite = $favorites->mapWithKeys(fn ($r) => [(int) $r->product_id => true])->all();

        $byCategory = [];
        foreach ([$purchases, $views, $favorites] as $rows) {
            foreach ($rows as $row) {
                $byCategory[(int) $row->category_id] = ($byCategory[(int) $row->category_id] ?? 0) + (int) ($row->n ?? 1);
            }
        }

        // Ứng viên: chỉ cột cần chấm điểm, cùng điều kiện hiển thị/còn hàng với các khối Home.
        // shortcut: chấm điểm toàn bộ SP còn bán trong PHP, đủ cho quy mô cửa hàng demo; vài nghìn SP thì chuyển phần này sang SQL.
        $candidates = Product::query()->visible()->inStock()->toBase()
            ->get(['products.id', 'products.category_id', 'products.sold_count']);

        $maxCategory = max([0, ...array_values($byCategory)]);
        $maxBought = max([0, ...array_values($bought)]);
        $maxViewed = max([0, ...array_values($viewed)]);
        $maxSold = (int) $candidates->max('sold_count');

        $scored = [];
        foreach ($candidates as $c) {
            $id = (int) $c->id;
            $sold = (int) $c->sold_count;
            $score = $w['category'] * ($maxCategory ? ($byCategory[(int) $c->category_id] ?? 0) / $maxCategory : 0)
                + $w['purchase'] * ($maxBought ? ($bought[$id] ?? 0) / $maxBought : 0)
                + $w['favorite_view'] * (isset($favorite[$id]) ? 1 : ($maxViewed ? ($viewed[$id] ?? 0) / $maxViewed : 0))
                + $w['popularity'] * ($maxSold ? $sold / $maxSold : 0);

            if ($score > 0) {
                $scored[] = ['id' => $id, 'score' => round($score, 6), 'sold' => $sold];
            }
        }

        usort($scored, fn ($a, $b) => [$b['score'], $b['sold'], $b['id']] <=> [$a['score'], $a['sold'], $a['id']]);

        return array_column(array_slice($scored, 0, self::LIMIT), 'id');
    }
}
