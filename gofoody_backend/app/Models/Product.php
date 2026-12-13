<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

// sold_count, avg_rating, review_count do Service cập nhật, không fillable
#[Fillable(['category_id', 'unit_id', 'sku', 'name_vi', 'name_en', 'slug', 'description_vi', 'description_en', 'price', 'sale_price', 'sale_start_at', 'sale_end_at', 'tags', 'is_active'])]
class Product extends Model
{
    use HasLocalizedFields, SoftDeletes;

    protected static function booted(): void
    {
        // Tên không dấu, chữ thường cho tìm kiếm
        static::saving(fn (Product $p) => $p->name_search = Str::lower(Str::ascii($p->name_vi)));
    }

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'sale_price' => 'integer',
            'sale_start_at' => 'datetime',
            'sale_end_at' => 'datetime',
            'is_active' => 'boolean',
            'avg_rating' => 'float',
        ];
    }

    // Điều kiện KM bản SQL, khớp isOnSale(); bind now() hai lần (giờ lấy từ PHP).
    private const ON_SALE_SQL = 'products.sale_price IS NOT NULL'
        .' AND (products.sale_start_at IS NULL OR products.sale_start_at <= ?)'
        .' AND (products.sale_end_at IS NULL OR products.sale_end_at >= ?)';

    private const CURRENT_PRICE_SQL = 'CASE WHEN '.self::ON_SALE_SQL.' THEN products.sale_price ELSE products.price END';

    // Giá KM khi now ∈ [sale_start_at, sale_end_at]; mốc NULL coi như không giới hạn phía đó
    public function isOnSale(): bool
    {
        return $this->sale_price !== null
            && ($this->sale_start_at === null || $this->sale_start_at->lte(now()))
            && ($this->sale_end_at === null || $this->sale_end_at->gte(now()));
    }

    protected function currentPrice(): Attribute
    {
        return Attribute::get(fn () => $this->isOnSale() ? $this->sale_price : $this->price);
    }

    // Còn bán trên app: chưa ẩn, chưa xóa mềm, danh mục còn hoạt động. Cần nạp sẵn category.
    public function isAvailable(): bool
    {
        return $this->is_active && ! $this->trashed() && $this->category?->is_active === true;
    }

    // Sản phẩm khách thấy được: đang bán + danh mục đang bán và chưa xóa mềm.
    public function scopeVisible(Builder $query): void
    {
        $query->where('products.is_active', true)
            ->whereHas('category', fn (Builder $c) => $c->where('is_active', true));
    }

    public function scopeOnSale(Builder $query): void
    {
        $now = now();
        $query->whereRaw(self::ON_SALE_SQL, [$now, $now]);
    }

    public function scopeCurrentPriceBetween(Builder $query, ?int $min, ?int $max): void
    {
        $now = now();
        if ($min !== null) {
            $query->whereRaw(self::CURRENT_PRICE_SQL.' >= ?', [$now, $now, $min]);
        }
        if ($max !== null) {
            $query->whereRaw(self::CURRENT_PRICE_SQL.' <= ?', [$now, $now, $max]);
        }
    }

    public function scopeOrderByCurrentPrice(Builder $query, string $direction = 'asc'): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $now = now();
        $query->orderByRaw(self::CURRENT_PRICE_SQL.' '.$direction, [$now, $now]);
    }

    // stock = tổng quantity_available của các lô còn bán (Batch::sellable)
    public function scopeWithStock(Builder $query): void
    {
        $query->withSum(['batches as stock' => fn (Builder $b) => $b->sellable()], 'quantity_available');
    }

    // Từ khóa đã chuẩn hóa (chữ thường, không dấu): LIKE trên name_search, name_en, tags dạng slug. Dùng chung Catalog + chatbot.
    // shortcut: LIKE '%x%' quét toàn bảng, đủ cho vài trăm SP; nhiều hơn thì FULLTEXT.
    public function scopeMatchingKeyword(Builder $query, string $keyword): void
    {
        if ($keyword === '') {
            $query->whereRaw('1 = 0');

            return;
        }

        $like = '%'.addcslashes($keyword, '%_\\').'%';
        $tag = Str::slug($keyword);

        $query->where(function (Builder $w) use ($like, $tag) {
            $w->where('products.name_search', 'like', $like)
                ->orWhere('products.name_en', 'like', $like);
            if ($tag !== '') {
                $w->orWhere('products.tags', 'like', '%'.addcslashes($tag, '%_\\').'%');
            }
        });
    }

    public function scopeInStock(Builder $query): void
    {
        $query->whereHas('batches', fn (Builder $b) => $b->sellable());
    }

    // Đủ dữ liệu cho ProductCardResource trong một lượt eager load; viewer null → is_favorite không truy vấn.
    public function scopeForCard(Builder $query, ?User $viewer = null): void
    {
        $query->withStock()->with([
            'unit',
            'category',
            'images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')->limit(1),
        ]);

        if ($viewer) {
            $query->withExists(['favoritedBy as is_favorite' => fn (Builder $u) => $u->whereKey($viewer->id)]);
        }
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites');
    }
}
