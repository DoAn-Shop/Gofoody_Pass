<?php

namespace App\Services\Catalog;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductView;
use App\Models\SearchLog;
use App\Models\User;
use App\Services\Review\ReviewService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

// Danh mục + sản phẩm cho app khách. Route công khai, viewer tùy chọn.
class CatalogService
{
    private const RELATED_LIMIT = 6;

    public function __construct(private readonly ReviewService $reviews) {}

    private const HOME_LIMIT = 10;

    // Chỉ khách hàng đang hoạt động mới có is_favorite và được ghi log tìm kiếm/lượt xem.
    public static function viewerFrom(?User $user): ?User
    {
        return $user?->role === UserRole::Customer && $user->status === UserStatus::Active ? $user : null;
    }

    public function categories(): Collection
    {
        return Category::where('is_active', true)
            ->withCount(['products' => fn (Builder $p) => $p->where('is_active', true)])
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    public function paginateProducts(array $filters, ?User $viewer): LengthAwarePaginator
    {
        $query = Product::forCard($viewer)->visible();

        $keyword = null;
        $terms = null;
        if (isset($filters['q'])) {
            $keyword = Str::lower(Str::ascii(trim($filters['q']))); // giữ nguyên dạng ghi search_logs
            $terms = self::searchTerms($filters['q']);
            $this->matchCatalogKeyword($query, $terms['folded']);
        }

        if (isset($filters['category_id'])) {
            $query->where('products.category_id', $filters['category_id']);
        }
        $query->currentPriceBetween($filters['min_price'] ?? null, $filters['max_price'] ?? null);
        if ($filters['on_sale'] ?? false) {
            $query->onSale();
        }
        if ($filters['in_stock'] ?? true) {
            $query->inStock();
        }

        // Mặc định relevance; không có từ khóa thì relevance = newest.
        match ($filters['sort'] ?? 'relevance') {
            'relevance' => $terms !== null
                ? $this->orderByRelevance($query, $terms)->orderByDesc('products.created_at')
                : $query->orderByDesc('products.created_at'),
            'price_asc' => $query->orderByCurrentPrice('asc'),
            'price_desc' => $query->orderByCurrentPrice('desc'),
            'best_selling' => $query->orderByDesc('products.sold_count'),
            'rating' => $query->orderByDesc('products.avg_rating')->orderByDesc('products.review_count'),
            'newest' => $query->orderByDesc('products.created_at'),
            default => $query->orderByDesc('products.created_at'),
        };
        $page = $query->orderByDesc('products.id')->paginate($filters['per_page'] ?? 20);

        // Ghi log 1 lần cho mỗi lượt tìm (trang 1), sau khi trả response.
        if ($keyword !== null && $keyword !== '' && $viewer && $page->currentPage() === 1) {
            defer(fn () => SearchLog::create(['user_id' => $viewer->id, 'keyword' => mb_substr($keyword, 0, 100)]));
        }

        return $page;
    }

    // Các khối SP của GET /home: chỉ SP thấy được và còn hàng, mỗi khối tối đa HOME_LIMIT. for_you dùng lại kết quả này làm dự phòng.
    /** @return array{on_sale: Collection, best_sellers: Collection, new_arrivals: Collection} */
    public function homeSections(?User $viewer): array
    {
        $base = fn () => Product::forCard($viewer)->visible()->inStock()->limit(self::HOME_LIMIT);

        return [
            // KM sắp hết lên trước, KM không thời hạn xếp sau (MariaDB không có NULLS LAST)
            'on_sale' => $base()->onSale()->orderByRaw('products.sale_end_at IS NULL')->orderBy('products.sale_end_at')
                ->orderByDesc('products.id')->get(),
            // Chỉ SP đã bán được; chưa có đơn hoàn tất thì rỗng để app ẩn khối
            'best_sellers' => $base()->where('products.sold_count', '>', 0)->orderByDesc('products.sold_count')
                ->orderByDesc('products.id')->get(),
            'new_arrivals' => $base()->orderByDesc('products.created_at')->orderByDesc('products.id')->get(),
        ];
    }

    public function findProduct(int $id, ?User $viewer): Product
    {
        $product = Product::forCard($viewer)
            ->with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')])
            ->withMin(['batches as nearest_exp_date' => fn (Builder $b) => $b->sellable()], 'exp_date')
            ->visible()
            ->findOrFail($id);

        $product->setRelation('related', Product::forCard($viewer)->visible()->inStock()
            ->where('products.category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->orderByDesc('products.sold_count')->orderByDesc('products.id')
            ->limit(self::RELATED_LIMIT)
            ->get());
        // Thuộc tính tạm cho ProductDetailResource, không phải cột, không bao giờ save.
        $product->setAttribute('rating_breakdown', $this->reviews->breakdown($product->id));

        if ($viewer) {
            defer(fn () => $this->recordView($viewer, $product->id));
        }

        return $product;
    }

    // Tối đa 1 lượt xem/người/sản phẩm/giờ để bảng product_views không phình (gợi ý sản phẩm dùng dữ liệu này).
    private function recordView(User $viewer, int $productId): void
    {
        $recent = ProductView::where('user_id', $viewer->id)->where('product_id', $productId)
            ->where('viewed_at', '>=', now()->subHour())->exists();

        if (! $recent) {
            ProductView::forceCreate(['user_id' => $viewer->id, 'product_id' => $productId, 'viewed_at' => now()]);
        }
    }

    /**
     * Hai dạng của từ khóa. Mọi ký tự không phải chữ/số (khoảng trắng, gạch nối, dấu câu, ngoặc) là ranh giới từ.
     * - exact: chữ thường, giữ dấu (NFC nếu có intl) – chỉ để xếp hạng "đúng dấu".
     * - folded: bỏ dấu như name_search (đ → d) – dùng để lọc; chỉ còn [a-z0-9] nên không mang ký tự đặc biệt nào vào REGEXP.
     *
     * @return array{exact: list<string>, folded: list<string>}
     */
    private static function searchTerms(string $q): array
    {
        $exact = class_exists(\Normalizer::class) ? (\Normalizer::normalize($q) ?: $q) : $q;

        return [
            'exact' => preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($exact), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            'folded' => preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($q)), -1, PREG_SPLIT_NO_EMPTY) ?: [],
        ];
    }

    // Token 1–2 ký tự phải là nguyên từ; từ 3 ký tự được khớp tiền tố của từ; không bao giờ khớp giữa từ.
    private static function tokenPattern(string $token): string
    {
        return strlen($token) <= 2 ? '\b'.$token.'\b' : '\b'.$token;
    }

    // Catalog chỉ tìm theo tên – tên Việt (name_search) hoặc tên Anh, mỗi nhánh phải khớp ĐỦ mọi token.
    // Không dùng tags/description (khác Product::matchingKeyword mà Chatbot và Admin vẫn dùng). Không còn token → 0 kết quả.
    private function matchCatalogKeyword(Builder $query, array $tokens): void
    {
        if ($tokens === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $w) use ($tokens) {
            foreach (['products.name_search', 'products.name_en'] as $column) {
                $w->orWhere(function (Builder $all) use ($tokens, $column) {
                    foreach ($tokens as $token) {
                        $all->whereRaw("$column REGEXP ?", [self::tokenPattern($token)]);
                    }
                });
            }
        });
    }

    /**
     * Chỉ xếp hạng SP đã qua matchCatalogKeyword. Bậc nhỏ đứng trước; cùng bậc created_at DESC, id DESC.
     * 0–2 tên Việt đúng dấu: trùng cả tên → đầu tên → cụm từ trong tên. (*UCP): \b hiểu chữ có dấu.
     * 3–5 như trên nhưng không dấu (name_search). 6 tên Việt có đủ các nguyên từ. 7 tên Việt khớp tiền tố từ.
     * 8 chỉ tên Anh, có nguyên cụm từ. 9 chỉ tên Anh. Không dùng tags, lượt xem hay search_logs.
     */
    private function orderByRelevance(Builder $query, array $terms): Builder
    {
        if ($terms['folded'] === []) {
            return $query; // matchCatalogKeyword đã trả 0 kết quả; tránh CASE rỗng
        }
        $exact =implode('\W+', array_map(fn (string $t) => preg_quote($t), $terms['exact']));
        $folded = implode('\W+', $terms['folded']);
        $conditions = [];
        $bindings = [];
        $add = function (string $sql, array $values) use (&$conditions, &$bindings) {
            $conditions[] = $sql;
            array_push($bindings, ...$values);
        };

        // Bậc 0–2 luôn có chỗ để số bậc cố định; không có token giữ dấu thì điều kiện luôn sai.
        foreach (['^\W*%s\W*$', '^\W*%s\b', '\b%s\b'] as $shape) {
            $exact === ''
                ? $add('1 = 0', [])
                : $add('products.name_vi REGEXP ?', ['(*UCP)'.sprintf($shape, $exact)]);
        }
        foreach (['^\W*%s\W*$', '^\W*%s\b', '\b%s\b'] as $shape) {
            $add('products.name_search REGEXP ?', [sprintf($shape, $folded)]);
        }
        $add(implode(' AND ', array_fill(0, count($terms['folded']), 'products.name_search REGEXP ?')),
            array_map(fn (string $t) => '\b'.$t.'\b', $terms['folded']));
        $add(implode(' AND ', array_fill(0, count($terms['folded']), 'products.name_search REGEXP ?')),
            array_map(self::tokenPattern(...), $terms['folded']));
        $add('products.name_en REGEXP ?', ['\b'.$folded.'\b']);

        $sql = 'CASE';
        foreach ($conditions as $tier => $condition) {
            $sql .= " WHEN $condition THEN $tier";
        }

        return $query->orderByRaw($sql.' ELSE '.count($conditions).' END', $bindings);
    }
}
