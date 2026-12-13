<?php

namespace App\Services\Ai;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Str;

// Tìm SP thật (còn hàng, khách thấy được) làm ứng viên cho chatbot: chuẩn hóa + đồng nghĩa, ràng buộc đơn vị, "hỏi cả
// danh mục", bổ sung theo danh mục. Chỉ đọc CSDL; không gọi AI, không biết hội thoại hay người dùng.
class ChatbotProductMatcher
{
    private const MAX_CANDIDATES = 15;

    // Từ đồng nghĩa chỉ cho chatbot (Catalog không đổi). Chỉ dùng cụm hai chữ đã bỏ dấu; từ đơn bỏ dấu
    // rất mơ hồ ("lon" lợn/lon nước, "dua" dứa/dưa/đũa, "ngo" ngô/ngò) nên không đưa vào.
    // shortcut: danh sách cố định trong code; khi Admin cần tự sửa thì chuyển sang settings.
    private const SYNONYMS = [
        ['thit heo', 'thit lon'],
        ['ba roi', 'ba chi'],
        ['hanh la', 'hanh hoa'],
    ];

    private const MAX_SEARCH_KEYWORDS = 16;

    // Đơn vị đo (đã bỏ dấu): đứng sau số là kích cỡ ("5 kg"), không phải dạng đóng gói.
    private const SIZE_UNIT_WORDS = ['kg', 'lit', 'liter'];

    // Từ hỏi (đã bỏ dấu) được phép đứng quanh tên danh mục mà vẫn coi là "hỏi cả danh mục". Không có "va"/"voi":
    // câu nối thêm món khác ("trứng sữa và mì") không bị khóa vào danh mục.
    // shortcut: danh sách cố định, câu dùng từ ngoài danh sách thì rơi về điều kiện theo keywords AI.
    private const CATEGORY_QUESTION_WORDS = [
        'co', 'khong', 'ko', 'nao', 'gi', 'san', 'pham', 'mat', 'hang', 'loai', 'cac', 'nhung', 'danh', 'muc', 'nhom',
        'cua', 'shop', 'ban', 'dang', 'con', 'hien', 'nay', 'xem', 'tim', 'mua', 'muon', 'can', 'cho', 'toi', 'minh', 'em',
        'oi', 'a', 'vay', 'nhe', 'the', 've', 'thuoc', 'any', 'have', 'you', 'do', 'what', 'show', 'me', 'products', 'items',
    ];

    /**
     * Ứng viên cho một câu hỏi có intent `product_search` hoặc `recipe`.
     * Trả [SP, id danh mục khách hỏi trọn ([] = tìm tự do theo từ khóa)].
     * Danh mục đang hoạt động đọc tối đa một lần cho cả câu hỏi (biến cục bộ, không giữ giữa các câu hay người dùng).
     *
     * @return array{0: Collection, 1: array<int>}
     */
    public function forIntent(string $intent, array $keywords, string $content): array
    {
        $categories = $intent === 'product_search' ? $this->categoryPhrases() : null;
        $categoryIds = $categories !== null ? $this->requestedCategoryIds($content, $keywords, $categories) : [];
        if ($categoryIds !== []) {
            return [$this->sellable()->whereIn('products.category_id', $categoryIds)->limit(self::MAX_CANDIDATES)->get(), $categoryIds];
        }

        return [$this->candidates($keywords, $content, $intent === 'recipe', $categories), []];
    }

    // Tối đa 15 SP khách thấy được, còn hàng. Ưu tiên SP khớp trực tiếp tên/tag (gồm biến thể đồng nghĩa; từ khóa có
    // đơn vị khách nêu thì chỉ khớp đúng đơn vị – unitConstraints); còn chỗ mới bổ sung SP thuộc danh mục trùng tên với
    // từ khóa, nên danh mục rộng không đẩy SP khớp trực tiếp ra ngoài.
    // $categories: danh mục đã đọc trong cùng câu hỏi (null = đọc khi cần).
    public function candidates(array $keywords, string $content, bool $recipe = false, ?BaseCollection $categories = null): Collection
    {
        $keywords = $this->withSynonyms($keywords);
        if ($keywords === []) {
            return new Collection;
        }
        [$keywords, $constraints] = $this->unitConstraints($keywords, $content);
        $match = fn (Builder $q, string $term) => $recipe ? $q->matchingKeyword($term) : $this->matchingDirectly($q, $term);
        $direct = $this->sellable()
            ->where(function (Builder $q) use ($keywords, $constraints, $match) {
                foreach ($keywords as $keyword) {
                    $q->orWhere(function (Builder $w) use ($keyword, $constraints, $match) {
                        if (! isset($constraints[$keyword])) {
                            $match($w, $keyword);

                            return;
                        }
                        [$name, $unitIds, $unitWords] = $constraints[$keyword];
                        foreach ($unitWords as $word) {
                            $w->orWhere(fn (Builder $v) => $match($v, "$name $word")); // tên có sẵn đơn vị
                        }
                        $w->orWhere(fn (Builder $v) => $match($v, $name)->whereIn('products.unit_id', $unitIds));
                    });
                }
            })
            ->limit(self::MAX_CANDIDATES)
            ->get();

        // Từ khóa có đơn vị không mở rộng sang cả danh mục ("đồ uống chai" không lấy mọi đồ uống).
        $free = array_values(array_filter($keywords, fn (string $k) => ! isset($constraints[$k])));
        $categoryIds = $direct->count() < self::MAX_CANDIDATES ? $this->matchingCategoryIds($free, $categories) : [];
        if ($categoryIds === []) {
            return $direct;
        }

        return $direct->concat($this->sellable()
            ->whereIn('products.category_id', $categoryIds)
            ->whereNotIn('products.id', $direct->modelKeys())
            ->limit(self::MAX_CANDIDATES - $direct->count())
            ->get());
    }

    // Đơn vị tính khách nêu NGAY SAU tên mặt hàng trong câu gốc ("nước ngọt chai", "nước ngọt 2 chai", "nước ngọt chai
    // hoặc lon") ràng buộc từ khóa của mặt hàng đó, kể cả khi AI bỏ chữ đơn vị ("nuoc ngot") hay gộp vào ("nuoc ngot chai").
    // So trên câu gốc giữ dấu: "thịt bò" không thành "thịt" + "bó"; đơn vị ở chỗ khác ("thịt bò và bó rau") không ràng buộc
    // mặt hàng khác; cụm đồng nghĩa ("thit lon") không bị tách. Từ khóa chỉ là chữ đơn vị đã dùng để ràng buộc thì bỏ
    // (không tìm "chai" trong tên SP). Trả [từ khóa còn lại, [từ khóa => [tên, id đơn vị, chữ đơn vị đã bỏ dấu]]].
    private function unitConstraints(array $keywords, string $content): array
    {
        $normalized = class_exists(\Normalizer::class) ? (\Normalizer::normalize($content) ?: $content) : $content;
        // Dấu câu giữ thành token riêng để cắt ngang "tên + đơn vị": "Trứng, 2 hộp sữa" → hộp không thuộc trứng.
        preg_match_all('/[\p{L}\p{M}\p{N}]+|[^\p{L}\p{M}\p{N}\s]+/u', Str::lower($normalized), $m);
        $orig = $m[0];
        $units = [];
        foreach (Unit::get(['id', 'name_vi', 'name_en']) as $unit) {
            foreach ([$unit->name_vi, $unit->name_en] as $unitName) {
                $unitName = Str::lower(trim((string) $unitName));
                if ($unitName !== '' && in_array($unitName, $orig, true)) {
                    $units[$unitName][] = $unit->id;
                }
            }
        }
        if ($units === []) {
            return [$keywords, []];
        }
        $asc = array_map(fn (string $t) => Str::lower(Str::ascii($t)), $orig);
        $synonyms = array_merge(...self::SYNONYMS);
        $constraints = [];
        $usedWords = [];
        foreach ($keywords as $keyword) {
            $words = explode(' ', $keyword);
            // Tên = cả từ khóa, hoặc bỏ chữ cuối khi AI gộp đơn vị vào từ khóa.
            foreach (count($words) > 1 ? [$words, array_slice($words, 0, -1)] : [$words] as $name) {
                for ($i = 0; $i + count($name) <= count($asc); $i++) {
                    if (array_slice($asc, $i, count($name)) !== $name) {
                        continue;
                    }
                    $sized = ctype_digit($orig[$i + count($name)] ?? '');
                    $j = $i + count($name) + ($sized ? 1 : 0);
                    $ids = [];
                    $unitWords = [];
                    while (isset($orig[$j])) {
                        // "gạo 5 kg", "sữa 1 lít": số + kg/lít là kích cỡ, không phải dạng đóng gói → không ràng buộc.
                        if (isset($units[$orig[$j]]) && ! ($sized && in_array($asc[$j], self::SIZE_UNIT_WORDS, true))) {
                            array_push($ids, ...$units[$orig[$j]]);
                            $unitWords[] = $asc[$j++];
                        } elseif (isset($units[$orig[$j + 1] ?? '']) && (in_array($asc[$j], ['hoac', 'hay'], true)
                            // "/" và "," chỉ nối khi đã có đơn vị trước đó ("chai/lon"); "Nước ngọt, lon" không ràng buộc.
                            || ($unitWords !== [] && ($asc[$j] === '/'
                                || ($asc[$j] === ',' && $this->endsUnitList($asc[$j + 2] ?? '', isset($units[$orig[$j + 2] ?? '']))))))) {
                            $j++;
                        } else {
                            break;
                        }
                    }
                    $text = implode(' ', $name);
                    if ($unitWords !== [] && ($name === $words || end($words) === $unitWords[0])
                        && ! array_filter($synonyms, fn (string $p) => str_ends_with(" $text {$unitWords[0]}", " $p"))) {
                        $constraints[$keyword] = [$text, array_values(array_unique($ids)), array_values(array_unique($unitWords))];
                        array_push($usedWords, ...$unitWords);
                        break 2;
                    }
                }
            }
        }

        return [array_values(array_filter($keywords, fn (string $k) => isset($constraints[$k]) || ! in_array($k, $usedWords, true))), $constraints];
    }

    // "chai, lon" là liệt kê đơn vị khi sau "lon" là hết câu, dấu câu, đơn vị khác, "hoặc/hay" hay "không"; còn sau đó là
    // chữ khác ("lon, chai trà xanh") thì "chai" mở đầu mặt hàng mới.
    private function endsUnitList(string $next, bool $nextIsUnit): bool
    {
        return $next === '' || $nextIsUnit || ! preg_match('/[\p{L}\p{N}]/u', $next) || in_array($next, ['hoac', 'hay', 'khong'], true);
    }

    // Tìm SP (không phải công thức): khớp tên, tag trùng nguyên từ khóa, hoặc cụm nhiều chữ nằm trọn trong tag theo ranh
    // giới "-"; từ khóa một chữ không khớp một phần tag món ăn ("rau" trong "rau-muong-xao-toi"). Điều kiện nằm trong SQL
    // nên xét trước limit; không đổi Product::scopeMatchingKeyword (dùng chung Catalog, công thức vẫn dùng).
    private function matchingDirectly(Builder $query, string $term): Builder
    {
        $slug = addcslashes(Str::slug($term), '%_\\');
        if ($slug === '') {
            return $query->whereRaw('1 = 0');
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        // Tags dạng "a,b-c": bỏ khoảng trắng, bọc dấu phẩy để so nguyên tag (collation không phân biệt hoa/thường).
        $tags = "CONCAT(',', REPLACE(products.tags, ' ', ''), ',') LIKE ?";
        $patterns = str_contains($slug, '-') ? ["%,$slug,%", "%,$slug-%", "%-$slug,%", "%-$slug-%"] : ["%,$slug,%"];

        return $query->where(function (Builder $w) use ($like, $tags, $patterns) {
            $w->where('products.name_search', 'like', $like)->orWhere('products.name_en', 'like', $like);
            foreach ($patterns as $pattern) {
                $w->orWhereRaw($tags, [$pattern]);
            }
        });
    }

    // SP khách thấy được, còn hàng (lô Active, còn hạn, còn số lượng), bán chạy trước.
    private function sellable(): Builder
    {
        return Product::forCard()->visible()->inStock()->orderByDesc('products.sold_count')->orderBy('products.id');
    }

    // Khách hỏi cả danh mục → chỉ lấy SP đúng danh mục, không lấy SP khác chỉ vì tên chứa "trứng"/"sữa".
    // Điều kiện: câu nêu rõ tên một danh mục đang hoạt động (khớp nguyên cụm theo ranh giới từ, vd "trung-sua" trong
    // "co-san-pham-trung-sua-nao") VÀ một trong hai:
    // (1) phần còn lại của câu chỉ là từ hỏi (CATEGORY_QUESTION_WORDS) → quyết định theo câu, bỏ qua keywords AI;
    // (2) mọi chữ trong keywords AI đều thuộc tên danh mục đó (câu có thêm từ hỏi ngoài danh sách).
    // Còn lại (câu/keywords có nội dung khác như "mì", "cà phê") là tìm tự do: không tự khẳng định khách hỏi danh mục.
    private function requestedCategoryIds(string $content, array $keywords, BaseCollection $categories): array
    {
        $text = '-'.Str::slug($content).'-';
        $mentioned = $categories
            ->map(fn (array $phrases) => array_filter($phrases, fn (string $p) => str_contains($text, "-$p-")))
            ->filter();
        if ($mentioned->isEmpty()) {
            return [];
        }
        $rest = str_replace($mentioned->flatten()->map(fn (string $p) => "-$p-")->all(), '-', $text);
        if (array_diff(array_filter(explode('-', $rest)), self::CATEGORY_QUESTION_WORDS) === []) {
            return $mentioned->keys()->all();
        }
        $tokens = array_filter(explode('-', implode('-', array_map(fn (string $k) => Str::slug($k), $keywords))));
        $words = $categories->only($mentioned->keys())->flatten()->flatMap(fn (string $p) => explode('-', $p))->all();

        return $tokens !== [] && array_diff($tokens, $words) === [] ? $mentioned->keys()->all() : [];
    }

    // id danh mục đang hoạt động (SoftDeletes tự loại danh mục đã xóa) → slug và tên vi/en đã slug hóa.
    private function categoryPhrases(): BaseCollection
    {
        return Category::where('is_active', true)->get(['id', 'slug', 'name_vi', 'name_en'])
            ->mapWithKeys(fn (Category $c) => [$c->id => array_values(array_unique(array_filter(
                [$c->slug, Str::slug((string) $c->name_vi), Str::slug((string) $c->name_en)])))])
            ->toBase();
    }

    // Chuẩn hóa như name_search (chữ thường, bỏ dấu) rồi thêm biến thể đồng nghĩa khi từ khóa chứa nguyên cụm (theo ranh giới từ).
    // Từ khóa gốc đứng trước biến thể; loại trùng; tối đa MAX_SEARCH_KEYWORDS.
    private function withSynonyms(array $keywords): array
    {
        $originals = [];
        $variants = [];
        foreach ($keywords as $keyword) {
            $keyword = trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii((string) $keyword))));
            if ($keyword === '') {
                continue;
            }
            $originals[] = $keyword;
            foreach (self::SYNONYMS as $group) {
                foreach ($group as $phrase) {
                    $pattern = '/(?<![a-z0-9])'.preg_quote($phrase, '/').'(?![a-z0-9])/';
                    if (preg_match($pattern, $keyword)) {
                        foreach (array_diff($group, [$phrase]) as $other) {
                            $variants[] = preg_replace($pattern, $other, $keyword);
                        }
                    }
                }
            }
        }

        return array_slice(array_values(array_unique([...$originals, ...$variants])), 0, self::MAX_SEARCH_KEYWORDS);
    }

    // Danh mục đang hoạt động có slug hoặc tên vi/en, sau khi slug hóa, trùng KHỚP NGUYÊN với một từ khóa.
    // Không dùng LIKE: "ca" sẽ khớp nhầm "trai-cay". $categories null → đọc khi thật sự cần (có từ khóa).
    private function matchingCategoryIds(array $keywords, ?BaseCollection $categories): array
    {
        $slugs = array_filter(array_map(fn (string $k) => Str::slug($k), $keywords));
        if ($slugs === []) {
            return [];
        }

        return ($categories ?? $this->categoryPhrases())->filter(fn (array $phrases) => array_intersect($phrases, $slugs) !== [])->keys()->all();
    }
}
