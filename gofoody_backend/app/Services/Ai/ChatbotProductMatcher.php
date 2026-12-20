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
    // Danh sách cố định trong code; khi Admin cần tự sửa thì chuyển sang settings.
    private const SYNONYMS = [
        ['thit heo', 'thit lon'],
        ['ba roi', 'ba chi'],
        ['hanh la', 'hanh hoa'],
        ['ca qua', 'ca loc'], // tên vùng miền; cụm đồng nghĩa nên "quả" trong tên cá không bị hiểu là đơn vị
    ];

    private const MAX_SEARCH_KEYWORDS = 16;

    // SP đọc tối đa cho mỗi nhóm nguyên liệu recipe (chỉ cột nhẹ, không eager load), xếp hạng trong bộ nhớ rồi mới
    // chọn 15. Thứ tự SQL trước LIMIT (recipePool) đưa tên trùng đúng chính tả cụm AI viết vào trước SP chỉ trùng khi bỏ dấu.
    // Hơn 30 SP cùng hạng SQL (vd. từ đơn gõ không dấu "ca" với > 30 "Cà phê…" bán chạy hơn) thì SP bán ít nhất
    // cùng hạng có thể bị bỏ; nâng cấp khi cần: truy vấn riêng cho hạng chỉ trùng khi bỏ dấu.
    private const RECIPE_POOL = 30;

    // Hạng độ phù hợp (nhỏ = tốt): trùng cả tên, tên bắt đầu bằng cụm (đúng chính tả), đồng nghĩa ở đầu tên, cụm không
    // dấu chỉ trùng khi bỏ dấu ("me" ↔ "Mè đen"), cụm ở giữa tên, tag/tên en.
    private const TIER_EXACT = 0;

    private const TIER_HEAD = 1;

    private const TIER_SYNONYM = 2;

    private const TIER_LOOSE = 3;

    private const TIER_WORD = 4;

    private const TIER_WEAK = 5;

    // Phần tên SP sau cụm nguyên liệu được phép khi XÁC NHẬN (coveredBy), trên chữ bỏ dấu: chỉ quy cách
    // số/khối lượng và vài từ mô tả trung tính. Khác loại/dạng chế biến ("viên chiên", "khô", "hộp", "ớt", "bi") không xác nhận.
    private const NEUTRAL_REST = '/^( (\d+(g|gr|gram|gam|kg|mg|ml|l|lit)?|g|gr|gram|gam|kg|ml|l|lit|tuoi|sach|lam sach|nguyen con|fresh|clean|cleaned|whole))*$/';

    // Chữ (bỏ dấu) ngay sau tên nguyên liệu cho biết sản phẩm là dạng chế biến khác, không phải nguyên liệu
    // tươi cùng tên khách đã có ("Cá viên chiên", "Cá khô", "Cá hộp").
    private const PROCESSED_FORMS = ['vien', 'kho', 'hop', 'chien', 'xong', 'sot', 'nuong', 'say', 'uop', 'ran', 'que', 'bot'];

    // Đơn vị đo (đã bỏ dấu): đứng sau số là kích cỡ ("5 kg"), không phải dạng đóng gói.
    private const SIZE_UNIT_WORDS = ['kg', 'lit', 'liter'];

    // Từ hỏi (đã bỏ dấu) được phép đứng quanh tên danh mục mà vẫn coi là "hỏi cả danh mục". Không có "va"/"voi":
    // câu nối thêm món khác ("trứng sữa và mì") không bị khóa vào danh mục.
    // Danh sách cố định, câu dùng từ ngoài danh sách thì rơi về điều kiện theo keywords AI.
    private const CATEGORY_QUESTION_WORDS = [
        'co', 'khong', 'ko', 'nao', 'gi', 'san', 'pham', 'mat', 'hang', 'loai', 'cac', 'nhung', 'danh', 'muc', 'nhom',
        'cua', 'shop', 'ban', 'dang', 'con', 'hien', 'nay', 'xem', 'tim', 'mua', 'muon', 'can', 'cho', 'toi', 'minh', 'em',
        'oi', 'a', 'vay', 'nhe', 'the', 've', 'thuoc', 'any', 'have', 'you', 'do', 'what', 'show', 'me', 'products', 'items',
    ];

    // Phủ định (bỏ dấu) an toàn khi so không dấu, và dạng chỉ nhận khi có dấu ("chua" = chưa/chua, "hong" =
    // hông/hồng). "don't" tách thành "don" + "t" (negates()).
    private const NEGATIONS = ['khong', 'ko', 'k', 'kh', 'khg', 'hok', 'not', 'never', 'dont', 'doesnt', 'didnt'];

    private const NEGATIONS_MARKED = ['chưa', 'chẳng', 'đừng', 'hông', 'hổng'];

    // Động từ/từ đệm giữa phủ định và tên mặt hàng: "không MUỐN MUA cá quả", "ko CẦN", "không ĂN ĐƯỢC", "don't WANT TO BUY".
    private const WANT_WORDS = ['mua', 'muon', 'can', 'lay', 'dat', 'an', 'thich', 'chon', 'dung', 'them', 'nua', 'duoc',
        'want', 'need', 'buy', 'get', 'like', 'order', 'any', 'more', 'to'];

    // Từ loại trừ đứng ngay trước tên (bỏ qua WANT_WORDS): "ngoài cá quả", "trừ cá quả", "except", "other than".
    private const EXCLUDERS = ['ngoai', 'tru', 'except', 'besides', 'without', 'excluding'];

    // Từ được phép đứng sau "không" cuối câu hỏi ("còn cá quả không ạ", "không bạn").
    private const QUESTION_TAIL = ['a', 'vay', 'nhe', 'the', 'oi', 'shop', 'em', 'minh', 'ban'];

    // Từ bỏ qua sau tên trước phủ định: "cá quả THÌ (mình) không cần".
    private const TOPIC_WORDS = ['thi', 'la', 'toi', 'minh', 'em', 'tui'];

    // Liên từ nối hai mặt hàng cùng chịu một phủ định ("không mua cá basa và cá quả").
    private const CONJUNCTIONS = ['va', 'voi', 'hoac', 'hay', 'lan', 'and', 'or', 'nor'];

    /**
     * Ứng viên cho một câu hỏi có intent `product_search` hoặc `recipe`.
     * Trả [SP, id danh mục khách hỏi trọn ([] = tìm tự do theo từ khóa)].
     * Danh mục đang hoạt động đọc tối đa một lần cho cả câu hỏi (biến cục bộ, không giữ giữa các câu hay người dùng).
     * $terms: từ khóa recipe còn giữ dấu (chữ thường, NFC) để phân biệt cá/cà, me/mè; rỗng thì dùng $keywords.
     *
     * @return array{0: Collection, 1: array<int>}
     */
    public function forIntent(string $intent, array $keywords, string $content, array $terms = [], int $limit = self::MAX_CANDIDATES): array
    {
        if ($intent === 'recipe') {
            // $limit > 15 chỉ cho lượt tổng hợp thực đơn nhiều món (ChatbotService); product_search giữ 15.
            return [$this->recipeCandidates($terms !== [] ? $terms : $keywords, $content, $limit), []];
        }
        $categories = $intent === 'product_search' ? $this->categoryPhrases() : null;
        $categoryIds = $categories !== null ? $this->requestedCategoryIds($content, $keywords, $categories) : [];
        if ($categoryIds !== []) {
            return [$this->sellable()->whereIn('products.category_id', $categoryIds)->limit(self::MAX_CANDIDATES)->get(), $categoryIds];
        }

        return [$this->candidates($keywords, $content, $categories), []];
    }

    // Tối đa 15 SP khách thấy được, còn hàng. Ưu tiên SP khớp trực tiếp tên/tag (gồm biến thể đồng nghĩa; từ khóa có
    // đơn vị khách nêu thì chỉ khớp đúng đơn vị – unitConstraints); còn chỗ mới bổ sung SP thuộc danh mục trùng tên với
    // từ khóa, nên danh mục rộng không đẩy SP khớp trực tiếp ra ngoài.
    // $categories: danh mục đã đọc trong cùng câu hỏi (null = đọc khi cần). Recipe dùng recipeCandidates.
    public function candidates(array $keywords, string $content, ?BaseCollection $categories = null): Collection
    {
        $keywords = $this->withSynonyms($keywords);
        if ($keywords === []) {
            return new Collection;
        }
        [$keywords, $constraints] = $this->unitConstraints($keywords, $content);
        [$free, $terms] = $this->bindSynonymsToUnits($keywords, $constraints);
        $direct = $this->sellable()
            ->where(fn (Builder $q) => $this->matching($q, $free, $constraints, $terms, fn (Builder $w, string $t) => $this->matchingDirectly($w, $t)))
            ->limit(self::MAX_CANDIDATES)
            ->get();

        return $this->withCategoryFill($direct, $free, $categories);
    }

    // Từ khóa tự do OR các cụm ràng buộc đơn vị (tên có sẵn chữ đơn vị, hoặc đúng id đơn vị).
    private function matching(Builder $q, array $free, array $constraints, array $terms, \Closure $match): void
    {
        foreach ($free as $keyword) {
            $q->orWhere(fn (Builder $w) => $match($w, $keyword));
        }
        foreach ($constraints as $keyword => [, $unitIds, $unitWords]) {
            foreach ($terms[$keyword] as $term) {
                $q->orWhere(function (Builder $w) use ($term, $unitIds, $unitWords, $match) {
                    foreach ($unitWords as $word) {
                        $w->orWhere(fn (Builder $v) => $match($v, "$term $word")); // tên có sẵn đơn vị
                    }
                    $w->orWhere(fn (Builder $v) => $match($v, $term)->whereIn('products.unit_id', $unitIds));
                });
            }
        }
    }

    // Còn chỗ thì bổ sung SP thuộc danh mục trùng tên từ khóa tự do. Từ khóa có đơn vị (kể cả đồng nghĩa của nó)
    // không mở rộng sang cả danh mục ("đồ uống chai" không lấy mọi đồ uống).
    private function withCategoryFill(Collection $direct, array $free, ?BaseCollection $categories, int $limit = self::MAX_CANDIDATES): Collection
    {
        $categoryIds = $direct->count() < $limit ? $this->matchingCategoryIds($free, $categories) : [];
        if ($categoryIds === []) {
            return $direct;
        }

        return $direct->concat($this->sellable()
            ->whereIn('products.category_id', $categoryIds)
            ->whereNotIn('products.id', $direct->modelKeys())
            ->limit($limit - $direct->count())
            ->get());
    }

    /**
     * Ứng viên recipe theo độ bao phủ nguyên liệu. Mỗi nhóm = một từ khóa AI + biến thể đồng nghĩa (đồng nghĩa không
     * chiếm suất riêng). Mỗi nhóm một truy vấn nhẹ riêng (số nhóm ≤ số từ khóa ≤ 8; "cá" và "cà" là hai nhóm, hai pool) chỉ
     * cột tên/tag/sold_count, tối đa RECIPE_POOL, SQL xếp tên trùng đúng chính tả trước rồi mới bán chạy → xếp hạng trong bộ
     * nhớ (rank, quy tắc dấu theo TỪNG cụm) → chia lượt: mỗi nhóm có SP phù hợp nhận một chỗ trước khi nhóm nào nhận chỗ thứ
     * hai; mỗi SP chỉ thuộc nhóm nó khớp tốt nhất → ≤ 15, không trùng id → một truy vấn forCard theo id → bổ sung danh mục
     * như cũ. Vẫn visible/inStock và ràng buộc đơn vị như trước.
     */
    private function recipeCandidates(array $terms, string $content, int $limit = self::MAX_CANDIDATES): Collection
    {
        $groups = $this->recipeGroups($terms, $content);
        $keywords = $this->withSynonyms(array_column($groups, 'term'));
        if ($keywords === []) {
            return new Collection;
        }
        [$keywords, $constraints] = $this->unitConstraints($keywords, $content);
        [$free, $bound] = $this->bindSynonymsToUnits($keywords, $constraints);

        $byGroup = [];
        foreach ($groups as $gi => $group) {
            $canon = $group['canon'];
            $groupFree = array_values(array_filter($free, fn (string $k) => $this->canonical($k) === $canon));
            $groupConstraints = array_filter($constraints, fn (string $k) => $this->canonical($k) === $canon, ARRAY_FILTER_USE_KEY);
            if ($groupFree === [] && $groupConstraints === []) {
                continue; // tên đã được tìm theo đơn vị qua nhóm đồng nghĩa khác (bindSynonymsToUnits)
            }
            $phrases = $group['phrases'];
            foreach ([...$groupFree, ...array_merge([], ...array_values(array_intersect_key($bound, $groupConstraints)))] as $extra) {
                $extra = implode(' ', $this->tokens($extra)[1]);
                if ($extra !== '' && ! in_array($extra, array_column($phrases, 1), true)) {
                    $phrases[] = [$this->markedPrefix($group['phrases'], $extra), $extra];
                }
            }
            // Pool riêng từng nhóm: dùng chung theo dạng chuẩn thì "cà" nhận pool dựng theo cụm "cá" của nhóm trước.
            $byGroup[$gi] = [$phrases, $this->recipePool($groupFree, $groupConstraints, $bound, $phrases)];
        }
        $picked = $this->allocate($byGroup, $limit);

        $direct = $picked === [] ? new Collection : $this->sellable()->whereIn('products.id', $picked)->get()
            ->sortBy(fn (Product $p) => array_search($p->id, $picked, true))->values();

        return $this->withCategoryFill($direct, $free, null, $limit);
    }

    /**
     * Các cụm recipe THẬT SỰ được đưa vào tra cứu cho $terms (nhóm hiệu lực sau recipeGroups + biến thể đồng nghĩa),
     * dạng [[chữ có dấu | null, chuỗi bỏ dấu], ...]. Tính trong bộ nhớ, không truy vấn; dùng để tách "đã tra mà chưa tìm
     * thấy" với "chưa tra cứu" (wasSearched).
     */
    public function searchedPhrases(array $terms, string $content): array
    {
        $phrases = [];
        foreach ($this->recipeGroups($terms, $content) as $group) {
            foreach ($group['phrases'] as [$words, $ascii]) {
                $phrases[] = [$words, $ascii];
                foreach ($this->synonymVariants($ascii) as $variant) {
                    $phrases[] = [null, $variant];
                }
            }
        }

        return $phrases;
    }

    // $item (tên nguyên liệu AI ghi) thuộc phạm vi đã tra: cụm đã tra là phần đầu của $item hoặc ngược lại, theo chữ
    // ("tỏi" ~ "Tỏi băm", "cá quả kg" ~ "Cá quả"). Cụm có dấu so giữ dấu ("me" đã tra ≠ "Mè rang" khi AI viết "me" có
    // dấu khác); cụm không dấu/đồng nghĩa so bỏ dấu (khớp lỏng như rank()).
    public function wasSearched(string $item, array $phrases): bool
    {
        [$words, $asc] = $this->tokens($item);
        if ($words === []) {
            return false;
        }
        $prefix = fn (array $a, array $b) => ($n = min(count($a), count($b))) > 0 && array_slice($a, 0, $n) === array_slice($b, 0, $n);
        $plain = $words === $asc; // AI viết không dấu ("ca chua"): chỉ so được bỏ dấu
        foreach ($phrases as [$marked, $ascii]) {
            $marked = ! $plain && $marked !== null && implode(' ', $marked) !== $ascii ? $marked : null;
            if ($marked !== null ? $prefix($words, $marked) : $prefix($asc, explode(' ', $ascii))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tên SP/nguyên liệu $name nói về nguyên liệu $item của khách (đã có hoặc không dùng), so theo chữ giữ dấu (cá ≠
     * cà, me ≠ mè, dứa ≠ dưa ≠ dừa); $item không dấu ≥ 2 chữ so bỏ dấu; biến thể SYNONYMS (≥ 2 chữ) so bỏ dấu.
     * $headOnly (đã có): $item phải đứng đầu tên ("Cá basa phi lê" là cá; "Nước mắm cá" không phải), trừ khi chữ ngay sau
     * là dạng chế biến khác ("Cá viên chiên", "Cá khô", "Cá hộp" không phải cá tươi khách có). Không headOnly (không dùng):
     * $item ở bất kỳ đâu trong tên ("Nước ép dứa" chứa dứa), thận trọng hơn với nguyên liệu khách không ăn được.
     */
    public function namesItem(string $name, string $item, bool $headOnly): bool
    {
        [$orig, $asc] = $this->tokens($name);
        [$iw, $ia] = $this->tokens($item);
        if ($iw === [] || $orig === []) {
            return false;
        }
        $needles = [[$iw, $orig]];
        if (implode(' ', $iw) === implode(' ', $ia) && count($ia) >= 2) {
            $needles[] = [$ia, $asc];
        }
        foreach ($this->synonymVariants(implode(' ', $ia)) as $variant) {
            $needles[] = [explode(' ', $variant), $asc];
        }
        foreach ($needles as [$needle, $hay]) {
            for ($i = 0; $i + count($needle) <= count($hay) && ($i === 0 || ! $headOnly); $i++) {
                if (array_slice($hay, $i, count($needle)) !== $needle) {
                    continue;
                }
                if (! $headOnly || ! in_array($asc[count($needle)] ?? '', self::PROCESSED_FORMS, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Chọn ≤ MAX_CANDIDATES id từ [nhóm => [cụm, SP đã đọc]] (trong bộ nhớ, không truy vấn). Hạng theo rank(); SP
     * không có bằng chứng bị bỏ.
     *
     * @param  array<int, array{0: array, 1: iterable<Product>}>  $groups
     * @return list<int>
     */
    private function allocate(array $groups, int $limit = self::MAX_CANDIDATES): array
    {
        $lists = [];
        foreach ($groups as $gi => [$phrases, $rows]) {
            foreach ($rows as $row) {
                $rank = $this->rank($row, $phrases);
                if ($rank !== null) {
                    $lists[$row->id][$gi] = $rank + [2 => $row];
                }
            }
        }

        // Mỗi SP thuộc nhóm khớp tốt nhất (hạng, rồi cụm dài hơn: "Cà chua" thuộc "cà chua", không thuộc "cà"), rồi nhóm trước.
        $byGroup = [];
        foreach ($lists as $ranks) {
            uksort($ranks, fn (int $a, int $b) => [$ranks[$a][0], -$ranks[$a][1], $a] <=> [$ranks[$b][0], -$ranks[$b][1], $b]);
            $gi = array_key_first($ranks);
            $byGroup[$gi][] = [$ranks[$gi][0], $ranks[$gi][2]];
        }
        ksort($byGroup);
        foreach ($byGroup as &$items) {
            usort($items, fn (array $a, array $b) => [$a[0], -(int) $a[1]->sold_count, $a[1]->id] <=> [$b[0], -(int) $b[1]->sold_count, $b[1]->id]);
        }
        unset($items);

        $picked = [];
        for ($round = 0; count($picked) < $limit; $round++) {
            $batch = [];
            foreach ($byGroup as $gi => $items) {
                if (isset($items[$round])) {
                    $batch[] = [$items[$round][0], $gi, $items[$round][1]->id];
                }
            }
            if ($batch === []) {
                break;
            }
            sort($batch); // cùng lượt: hạng tốt trước, rồi thứ tự nhóm
            foreach (array_slice($batch, 0, $limit - count($picked)) as $item) {
                $picked[] = $item[2];
            }
        }

        return $picked;
    }

    // Nhóm theo từ khóa AI (còn dấu). Hai từ khóa cùng dạng chuẩn đồng nghĩa gộp một nhóm ("cá quả" + "cá lóc"), trừ
    // khi trùng chuỗi bỏ dấu mà khác dấu ("cá" ≠ "cà": hai nhóm). bản không dấu trùng chuỗi với một từ khóa có
    // dấu ("ca" cạnh "cá"/"cà") không thêm thông tin nên bị bỏ, bất kể thứ tự; quy tắc dấu nằm ở từng cụm (rank), không ở
    // nhóm hay cả câu. phrases: [[chữ như AI viết, chuỗi bỏ dấu], ...].
    // Ngoại lệ khi tin nhắn khách viết nguyên văn (nguyên từ) cả bản không dấu lẫn bản có dấu ("mua me và mè"):
    // đó là hai nguyên liệu, giữ hai nhóm. Khách chỉ viết một dạng (hoặc gõ không dấu cả câu) thì vẫn bỏ bản không dấu.
    private function recipeGroups(array $terms, string $content = ''): array
    {
        $parsed = [];
        foreach ($terms as $term) {
            $marked = trim(preg_replace('/\s+/u', ' ', mb_strtolower($this->nfc((string) $term))) ?? '');
            $ascii = trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($marked))) ?? '');
            if ($ascii !== '') {
                $parsed[$marked] = $ascii;
            }
        }
        $said = ' '.trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($this->nfc($content))) ?? '').' ';
        $spoken = fn (string $phrase) => str_contains($said, " $phrase ");
        $accented = array_filter($parsed, fn (string $ascii, int|string $marked) => (string) $marked !== $ascii, ARRAY_FILTER_USE_BOTH);

        $groups = [];
        foreach ($parsed as $marked => $ascii) {
            $marked = (string) $marked;
            $twins = array_keys($accented, $ascii, true);
            if ($marked === $ascii && $twins !== []
                && ! ($spoken($marked) && array_filter($twins, fn (int|string $twin) => $spoken((string) $twin)) !== [])) {
                continue;
            }
            $canon = $this->canonical($ascii);
            // Cụm xếp hạng tách chữ như tên SP (bỏ dấu câu: "i-ốt" → "i ốt"); SQL vẫn dùng chuỗi gốc như Catalog.
            [$words, $asc] = $this->tokens($marked);
            $phrase = [$words, implode(' ', $asc)];
            foreach ($groups as $i => $group) {
                if ($group['canon'] === $canon && ! array_filter($group['phrases'], fn (array $p) => $p[1] === $phrase[1] && $p[0] !== $phrase[0])) {
                    $groups[$i]['phrases'][] = $phrase;

                    continue 2;
                }
            }
            $groups[] = ['term' => $marked, 'canon' => $canon, 'phrases' => [$phrase]];
        }

        return $groups;
    }

    // Cụm bỏ dấu là phần đầu (theo chữ) của một từ khóa có dấu cùng nhóm ("ca qua" của "cá quả kg" sau khi tách đơn vị)
    // → lấy lại các chữ có dấu tương ứng; còn lại (biến thể đồng nghĩa) null = chỉ so không dấu.
    private function markedPrefix(array $phrases, string $ascii): ?array
    {
        $words = explode(' ', $ascii);
        foreach ($phrases as [$marked, $phraseAscii]) {
            if ($marked !== null && array_slice(explode(' ', $phraseAscii), 0, count($words)) === $words) {
                return array_slice($marked, 0, count($words));
            }
        }

        return null;
    }

    // Một truy vấn có giới hạn cho một nhóm; LIKE chuỗi con như Catalog (matchingKeyword) chỉ để lọc thô, thứ tự SQL
    // trước LIMIT: tên trùng đúng chính tả cụm AI viết (so nhị phân, cả cụm không dấu: "me" ↔ "Me chua", không ↔ "Mè") bằng
    // cụm → bắt đầu bằng cụm → tên bỏ dấu bằng cụm → bắt đầu bằng cụm → cụm nguyên từ trong tên → còn lại; cùng hạng thì bán
    // chạy. Bảo đảm: SP trùng đúng chính tả không bị SP chỉ trùng khi bỏ dấu hay chỉ chứa chuỗi con đẩy ra, dù bán ít hơn.
    // Không eager load (forCard chỉ chạy cho ≤ 15 id được chọn).
    private function recipePool(array $free, array $constraints, array $bound, array $phrases): Collection
    {
        $whens = [];
        $bindings = [];
        foreach ($phrases as [$words, $ascii]) {
            if ($words !== null) {
                $m = addcslashes(implode(' ', $words), '%_\\');
                $whens[0][] = 'LOWER(products.name_vi) LIKE BINARY ?';
                $bindings[0][] = $m;
                $whens[1][] = 'LOWER(products.name_vi) LIKE BINARY ?';
                $bindings[1][] = "$m %";
            }
            $a = addcslashes($ascii, '%_\\');
            $whens[2][] = 'products.name_search = ?';
            $bindings[2][] = $ascii;
            $whens[3][] = 'products.name_search LIKE ?';
            $bindings[3][] = "$a %";
            $whens[4][] = "CONCAT(' ', products.name_search, ' ') LIKE ?";
            $bindings[4][] = "% $a %";
        }
        ksort($whens);
        $sql = 'CASE';
        $values = [];
        foreach ($whens as $tier => $conditions) {
            $sql .= ' WHEN '.implode(' OR ', $conditions)." THEN $tier";
            array_push($values, ...$bindings[$tier]);
        }

        return Product::query()->visible()->inStock()
            ->where(fn (Builder $q) => $this->matching($q, $free, $constraints, $bound, fn (Builder $w, string $t) => $w->matchingKeyword($t)))
            ->orderByRaw("$sql ELSE 5 END", $values)
            ->orderByDesc('products.sold_count')->orderBy('products.id')
            ->limit(self::RECIPE_POOL)
            ->get(['products.id', 'products.name_vi', 'products.name_en', 'products.tags', 'products.sold_count']);
    }

    /**
     * Hạng của SP với một nhóm, [hạng, số chữ của cụm khớp] hoặc null (không phải bằng chứng nguyên liệu). Đây là
     * bằng chứng TÌM KIẾM (đưa vào danh sách ứng viên), lỏng hơn bằng chứng XÁC NHẬN (coveredBy).
     * Khớp theo nguyên từ trên tên vi: LIKE chuỗi con ("ca" trong "Cam", "me" trong "Mè") không tính. quy tắc
     * dấu theo TỪNG cụm, không phụ thuộc từ khóa khác: cụm có dấu phải trùng dấu từng chữ ("cá" ≠ "Cà phê"; tên chứa cụm bỏ
     * dấu nhưng khác dấu là phản chứng, tag/tên en không cứu được). Cụm không dấu: trùng đúng chính tả ("me" ↔ "Me chua")
     * xếp như khớp đầu tên; chỉ trùng khi bỏ dấu ("me" ↔ "Mè đen", "ca chua" ↔ "Cà chua") vẫn là ứng viên nhưng hạng thấp
     * hơn (TIER_LOOSE), không tự đoán. Biến thể đồng nghĩa (bỏ dấu) so không dấu. Tag (cụm trọn trong một tag theo "-") và
     * tên en (chỉ khi nhóm không có cụm có dấu) là bằng chứng yếu.
     */
    private function rank(Product $row, array $phrases): ?array
    {
        [$orig, $asc] = $this->tokens((string) $row->name_vi);
        $best = null;
        $contradicted = false;
        $accented = false;
        foreach ($phrases as [$words, $ascii]) {
            $marked = $words !== null && implode(' ', $words) !== $ascii;
            $accented = $accented || $marked;
            foreach ($this->spansOf($asc, [$ascii]) as [$at, $len]) {
                $literal = $words !== null && array_slice($orig, $at, $len) === $words;
                if ($marked && ! $literal) {
                    $contradicted = true;

                    continue;
                }
                $tier = match (true) {
                    $at > 0 => self::TIER_WORD,
                    $words === null => self::TIER_SYNONYM,
                    ! $literal => self::TIER_LOOSE,
                    $len === count($asc) => self::TIER_EXACT,
                    default => self::TIER_HEAD,
                };
                if ($best === null || [$tier, -$len] < [$best[0], -$best[1]]) {
                    $best = [$tier, $len];
                }
            }
        }
        if ($best !== null || $contradicted) {
            return $best;
        }
        $tags = array_map(fn (string $t) => explode('-', $t), explode(',', Str::lower(str_replace(' ', '', (string) $row->tags))));
        if (! $accented) {
            $tags[] = $this->tokens((string) $row->name_en)[1];
        }
        foreach ($phrases as [$words, $ascii]) {
            // Một chữ có dấu ("cá") chỉ tính khi trùng trọn một tag: tag bỏ dấu "ca-phe" không chứng minh cá.
            $whole = $words !== null && count($words) === 1 && $words[0] !== $ascii;
            foreach ($tags as $tag) {
                if ($whole ? $tag === [$ascii] : $this->spanOf($tag, [$ascii]) !== null) {
                    return [self::TIER_WEAK, count(explode(' ', $ascii))];
                }
            }
        }

        return null;
    }

    /**
     * Bằng chứng XÁC NHẬN (chặt hơn bằng chứng tìm kiếm rank()): SP trong danh sách đủ căn cứ là đúng nguyên liệu $item,
     * dùng để bỏ mục missing_ingredients và phát hiện lời đáp phủ nhận SP đang có. Tên (vi hoặc en) phải BẮT ĐẦU bằng nguyên
     * cụm $item, so từng chữ giữ dấu ("Me chua" ↔ "Me chua 100g"; "Cà chua" không chứng minh "Cá"; "Nước mắm cá lóc" không
     * chứng minh "cá lóc"), hoặc bằng biến thể đồng nghĩa của $item (so không dấu, cụm ≥ 2 chữ: "Cá quả" ↔ "Cá lóc làm sạch").
     * Phần tên còn lại chỉ được là quy cách số/khối lượng hoặc từ mô tả trung tính (NEUTRAL_REST): "Cá" không
     * được chứng minh bởi "Cá viên chiên", "Cá hộp", "Cá khô" hay cả "Cá lóc làm sạch" (khác loại/dạng); "Muối" không bởi
     * "Muối ớt"; "Cá lóc phi lê 500g" không bởi "Cá lóc làm sạch". Từ đơn gõ không dấu ("me", "ca") mơ hồ: không xác nhận.
     * Không đủ căn cứ → null (giữ là chưa xác minh). Chỉ đọc dữ liệu đã nạp, không truy vấn.
     */
    public function coveredBy(string $item, Collection $products): ?Product
    {
        [$words, $ascii] = $this->tokens($item);
        if ($words === [] || (count($words) === 1 && $words === $ascii)) {
            return null;
        }
        $variants = array_map(fn (string $v) => explode(' ', $v), $this->synonymVariants(implode(' ', $ascii)));
        $rest = fn (array $asc, int $from) => preg_match(self::NEUTRAL_REST, implode('', array_map(fn (string $w) => " $w", array_slice($asc, $from)))) === 1;

        return $products->first(function (Product $p) use ($words, $variants, $rest) {
            foreach ([$p->name_vi, $p->name_en] as $name) {
                [$orig, $asc] = $this->tokens((string) $name);
                if ((array_slice($orig, 0, count($words)) === $words && $rest($asc, count($words)))
                    || array_filter($variants, fn (array $v) => array_slice($asc, 0, count($v)) === $v && $rest($asc, count($v)))) {
                    return true;
                }
            }

            return false;
        });
    }

    private function nfc(string $text): string
    {
        return class_exists(\Normalizer::class) ? (\Normalizer::normalize($text) ?: $text) : $text;
    }

    /**
     * Bằng chứng tên cho product_search, tính trong bộ nhớ trên ứng viên ĐÃ nạp (không truy vấn, không giữ trạng thái).
     * Nhóm = các từ khóa AI cùng dạng chuẩn đồng nghĩa (canonical) cộng biến thể SYNONYMS của chúng. Nhóm chỉ được xét khi
     * khách thật sự viết nguyên một cụm của nhóm trong câu (ranh giới từ, so trên bản bỏ dấu). SP khớp tên khi tên vi hoặc
     * en (bỏ dấu) BẮT ĐẦU bằng một cụm của nhóm: trùng cụm khách viết là khớp trực tiếp, cụm khác cùng nhóm là khớp đồng
     * nghĩa. Khớp tag, bổ sung theo danh mục hay cụm nằm giữa tên ("Nước mắm cá lóc") không tính là khớp tên.
     * aliases: SP khớp đồng nghĩa: CHỈ là thông tin tên gọi, không phải bằng chứng SP đáp ứng yêu cầu (quy cách, khối
     * lượng...) – bước reply chỉ coi là đúng thứ khách hỏi khi có confirmed.
     * confirmed: chỉ khi đủ chắc để backend tự xác nhận: đúng một nhóm từ khóa, cụm khách viết có ít nhất 2 chữ (từ đơn
     * bỏ dấu mơ hồ), phần còn lại của câu chỉ là từ hỏi (CATEGORY_QUESTION_WORDS: không số, đơn vị, quy cách, so sánh)
     * và không có phủ định trừ "không" cuối câu hỏi (plainQuestion), đúng một ứng viên khớp tên và tồn ≥ 1.
     * alias = cụm khách viết khi SP khớp qua đồng nghĩa; terms = các cụm (bỏ dấu) của nhóm, để kiểm lời đáp/thiếu.
     * excluded/rejected: khách từ chối hoặc loại trừ cụm của nhóm (refuses): id SP khớp tên nhóm đó (bỏ khỏi danh
     * sách gửi AI và kết quả) và cụm khách viết. Có từ chối thì không xác nhận, không gửi đồng nghĩa của nhóm đó.
     * Phủ định xét theo từng vế câu; mỗi SP chỉ thuộc nhóm có cụm khớp đầu tên dài nhất; loại theo cụm khách viết
     * cần dấu không mâu thuẫn (accentAgrees).
     *
     * @return array{aliases: list<array{id: int, customer_term: string, same_as: string}>, confirmed: ?array{product: Product, alias: ?string, terms: list<string>}, excluded: list<int>, rejected: list<string>}
     */
    public function nameEvidence(array $keywords, string $content, Collection $candidates): array
    {
        [$said, $saidAsc, $clause] = $this->tokens($content);
        $groups = [];
        foreach ($keywords as $keyword) {
            $keyword = trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii((string) $keyword))));
            if ($keyword !== '') {
                $canonical = $this->canonical($keyword);
                $groups[$canonical] = array_values(array_unique([...($groups[$canonical] ?? []), $keyword, ...$this->synonymVariants($keyword)]));
            }
        }

        // Mọi lần khách viết cụm của nhóm; lần nằm trong cụm DÀI hơn của nhóm khác thuộc về nhóm đó ("cà" trong
        // "cà chua", "dưa" trong "dưa hấu").
        $spans = [];
        foreach ($groups as $key => $phrases) {
            foreach ($this->spansOf($saidAsc, $phrases) as $span) {
                $spans[] = $span + [3 => $key];
            }
        }
        $spans = array_values(array_filter($spans, fn (array $s) => ! array_filter($spans, fn (array $o) => $o[3] !== $s[3]
            && $o[1] > $s[1] && $o[0] <= $s[0] && $s[0] + $s[1] <= $o[0] + $o[1])));
        usort($spans, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $asked = [];
        $refusedSpan = [];
        $rejected = [];
        foreach ($spans as $span) {
            $asked[$span[3]] ??= $span;
            if (! isset($refusedSpan[$span[3]]) && $this->refuses($said, $saidAsc, $clause, $span, $spans)) {
                $refusedSpan[$span[3]] = $span;
                $rejected[] = implode(' ', array_slice($said, $span[0], $span[1]));
            }
        }

        $aliases = [];
        $matched = [];
        $excluded = [];
        foreach ($candidates as $product) {
            // SP thuộc nhóm có cụm khớp đầu tên DÀI nhất ("Dưa hấu" thuộc "dưa hấu", không thuộc "dứa").
            $best = null;
            foreach (array_keys($asked) as $key) {
                foreach ([$product->name_vi, $product->name_en] as $name) {
                    [$orig, $asc] = $this->tokens((string) $name);
                    $head = $this->spanOf($asc, $groups[$key], headOnly: true);
                    if ($head !== null && ($best === null || $head[1] > $best[1][1])) {
                        $best = [$key, $head, $orig];
                    }
                }
            }
            if ($best === null) {
                continue;
            }
            [$key, $head, $orig] = $best;
            if (isset($refusedSpan[$key])) {
                // Khớp đúng cụm khách viết: chỉ loại khi dấu không mâu thuẫn ("cá" ≠ "Cà"); từ đơn gõ không dấu thì chưa đủ
                // căn cứ để loại. Khớp qua cụm đồng nghĩa (luôn ≥ 2 chữ) thì loại.
                $refused = $refusedSpan[$key];
                if ($head[2] !== $refused[2] || $this->accentAgrees(array_slice($said, $refused[0], $refused[1]), array_slice($orig, 0, $head[1]))) {
                    $excluded[] = $product->id;
                }

                continue;
            }
            $term = implode(' ', array_slice($said, $asked[$key][0], $asked[$key][1]));
            $synonym = $head[2] !== $asked[$key][2];
            $matched[$product->id] = ['product' => $product, 'alias' => $synonym ? $term : null];
            if ($synonym) {
                $aliases[] = ['id' => $product->id, 'customer_term' => $term, 'same_as' => implode(' ', array_slice($orig, 0, $head[1]))];
            }
        }

        $asked = count($asked) === 1 ? reset($asked) : null;
        $confirmed = null;
        if ($rejected === [] && count($groups) === 1 && $asked !== null && $asked[1] >= 2 && count($matched) === 1
            && $this->plainQuestion($said, $saidAsc, $asked)) {
            $only = reset($matched);
            if ((int) $only['product']->stock >= 1) {
                $confirmed = $only + ['terms' => reset($groups)];
            }
        }

        return ['aliases' => $aliases, 'confirmed' => $confirmed, 'excluded' => $excluded, 'rejected' => $rejected];
    }

    // Câu chỉ hỏi/mua đúng mặt hàng: phần còn lại là từ hỏi, không phủ định nào trước tên ("không có cá quả à"),
    // phủ định sau tên chỉ là đuôi câu hỏi ("còn cá quả không ạ"; "cá quả không cần" bị loại).
    private function plainQuestion(array $said, array $asc, array $span): bool
    {
        $end = $span[0] + $span[1];
        if (array_diff([...array_slice($asc, 0, $span[0]), ...array_slice($asc, $end)], self::CATEGORY_QUESTION_WORDS) !== []) {
            return false;
        }
        foreach (array_keys($asc) as $i) {
            if (($i < $span[0] || $i >= $end) && $this->negates($said, $asc, $i)
                && ($i < $span[0] || array_diff(array_slice($asc, $i + 1), self::QUESTION_TAIL) !== [])) {
                return false;
            }
        }

        return true;
    }

    // Khách từ chối/loại trừ cụm ở $span. (1) Lùi từ trước cụm qua WANT_WORDS, gặp phủ định ("tôi không muốn mua
    // cá quả", "ko cần", "don't want") hoặc từ loại trừ ("ngoài", "other than"). (2) Sau cụm, bỏ qua TOPIC_WORDS, gặp phủ
    // định ngay trước một WANT_WORDS ("cá quả thì không cần"). "Không có cá quả à", "cá quả không?" không phải từ chối.
    // Chỉ xét trong cùng mệnh đề ($clause, tách theo dấu câu); "không mua A và B" → B kế thừa từ chối của A khi
    // liên từ đứng ngay trước B; phủ định sau cụm mà có tân ngữ là mặt hàng khác ("mua cá quả không mua cá basa") thuộc về
    // mặt hàng đó, không áp ngược.
    private function refuses(array $said, array $asc, array $clause, array $span, array $spans): bool
    {
        $in = fn (int $k) => $k >= 0 && $k < count($asc) && $clause[$k] === $clause[$span[0]];
        $i = $span[0] - 1;
        if ($in($i) && in_array($asc[$i], self::CONJUNCTIONS, true)) {
            foreach ($spans as $prev) {
                if ($prev[3] !== $span[3] && $i === $prev[0] + $prev[1] && $clause[$prev[0]] === $clause[$i]) {
                    return $this->refuses($said, $asc, $clause, $prev, $spans);
                }
            }
        }
        // "đừng" bỏ dấu trùng "dùng" (WANT_WORDS): phủ định được xét trước.
        for (; $in($i) && in_array($asc[$i], self::WANT_WORDS, true) && ! $this->negates($said, $asc, $i); $i--);
        if ($in($i) && ($this->negates($said, $asc, $i) || in_array($asc[$i], self::EXCLUDERS, true)
            || ($asc[$i] === 'than' && ($asc[$i - 1] ?? '') === 'other'))) {
            return true;
        }
        for ($j = $span[0] + $span[1]; $in($j) && in_array($asc[$j], self::TOPIC_WORDS, true); $j++);
        if (! ($in($j) && $this->negates($said, $asc, $j) && $in($j + 1) && in_array($asc[$j + 1], self::WANT_WORDS, true))) {
            return false;
        }
        for ($k = $j + 1; $in($k) && in_array($asc[$k], self::WANT_WORDS, true); $k++);

        return ! $in($k) || ! array_filter($spans, fn (array $s) => $s[3] !== $span[3] && $s[0] === $k);
    }

    // Từ có dấu của khách phải trùng từ tương ứng trong tên SP; cần ít nhất một từ có dấu hoặc cụm ≥ 2 chữ.
    private function accentAgrees(array $customer, array $product): bool
    {
        $marked = false;
        foreach ($customer as $k => $word) {
            if ($word !== Str::lower(Str::ascii($word))) {
                if ($word !== ($product[$k] ?? null)) {
                    return false;
                }
                $marked = true;
            }
        }

        return $marked || count($customer) >= 2;
    }

    private function negates(array $said, array $asc, int $i): bool
    {
        return in_array($asc[$i], self::NEGATIONS, true) || in_array($said[$i], self::NEGATIONS_MARKED, true)
            || ($asc[$i] === 't' && in_array($asc[$i - 1] ?? '', ['don', 'doesn', 'didn'], true));
    }

    // Chữ/số của văn bản (NFC, chữ thường; dấu câu bị bỏ), bản bỏ dấu và số thứ tự mệnh đề (tách theo , . ; : ! ? … ( ) xuống
    // dòng) cùng chỉ số.
    private function tokens(string $text): array
    {
        $text = class_exists(\Normalizer::class) ? (\Normalizer::normalize($text) ?: $text) : $text;
        preg_match_all('/[\p{L}\p{M}\p{N}]+|[,.;:!?…()\n]/u', Str::lower($text), $m);
        $words = [];
        $clause = [];
        $n = 0;
        foreach ($m[0] as $t) {
            if (preg_match('/^[,.;:!?…()\n]$/u', $t)) {
                $n++;
            } else {
                $words[] = $t;
                $clause[] = $n;
            }
        }

        return [$words, array_map(fn (string $t) => Str::lower(Str::ascii($t)), $words), $clause];
    }

    // Mọi vị trí các cụm (đã bỏ dấu) xuất hiện nguyên vẹn: [[chỉ số, số chữ, cụm], ...].
    private function spansOf(array $asc, array $phrases): array
    {
        $found = [];
        foreach ($phrases as $phrase) {
            $words = explode(' ', $phrase);
            for ($i = 0; $i + count($words) <= count($asc); $i++) {
                if (array_slice($asc, $i, count($words)) === $words) {
                    $found[] = [$i, count($words), $phrase];
                }
            }
        }

        return $found;
    }

    // Vị trí đầu tiên một cụm (đã bỏ dấu) xuất hiện nguyên vẹn trong dãy chữ; headOnly: chỉ xét ở đầu dãy.
    // Trả [chỉ số, số chữ, cụm] hoặc null.
    private function spanOf(array $asc, array $phrases, bool $headOnly = false): ?array
    {
        foreach ($phrases as $phrase) {
            $words = explode(' ', $phrase);
            for ($i = 0; $i + count($words) <= count($asc) && ($i === 0 || ! $headOnly); $i++) {
                if (array_slice($asc, $i, count($words)) === $words) {
                    return [$i, count($words), $phrase];
                }
            }
        }

        return null;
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

    // Câu gốc chỉ có một tên trong nhóm đồng nghĩa nên unitConstraints chỉ thấy đơn vị sau tên đó. Từ khóa không
    // ràng buộc nhưng đồng nghĩa với một tên đã ràng buộc ("cá lóc"/"cá lóc kg" khi khách viết "cá quả kg") được tìm
    // theo đơn vị của tên đó, không tìm tự do. Chỉ dùng từ khóa có trong danh sách đã cắt MAX_SEARCH_KEYWORDS (không
    // sinh lại biến thể đã bị cắt). Tên khách tự ghi đơn vị riêng ("cá quả kg và cá lóc khay") không bị mở rộng chéo.
    // Trả [từ khóa tìm tự do, [từ khóa ràng buộc => tên tìm theo đơn vị của nó]].
    private function bindSynonymsToUnits(array $keywords, array $constraints): array
    {
        $names = array_column($constraints, 0);
        $terms = array_map(fn (array $c) => [$c[0]], $constraints);
        $free = [];
        foreach ($keywords as $keyword) {
            if (isset($constraints[$keyword])) {
                continue;
            }
            $term = null;
            foreach ($constraints as $bound => [$name]) {
                if ($this->canonical($keyword) === $this->canonical($name)) {
                    $term = $keyword;
                } elseif ($bound !== $name && $this->canonical($keyword) === $this->canonical($bound)) {
                    $term = implode(' ', array_slice(explode(' ', $keyword), 0, -1)); // bỏ chữ đơn vị cuối như tên gốc
                } else {
                    continue;
                }
                if (! in_array($term, $names, true) && ! in_array($term, $terms[$bound], true)) {
                    $terms[$bound][] = $term;
                }
                break;
            }
            if ($term === null) {
                $free[] = $keyword;
            }
        }

        return [$free, $terms];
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
            array_push($variants, ...$this->synonymVariants($keyword));
        }

        return array_slice(array_values(array_unique([...$originals, ...$variants])), 0, self::MAX_SEARCH_KEYWORDS);
    }

    // Các cách viết khác của chuỗi đã bỏ dấu: thay một cụm đồng nghĩa (theo ranh giới từ) bằng cụm cùng nhóm.
    private function synonymVariants(string $text): array
    {
        $variants = [];
        foreach (self::SYNONYMS as $group) {
            foreach ($group as $phrase) {
                $pattern = self::phrasePattern($phrase);
                if (preg_match($pattern, $text)) {
                    foreach (array_diff($group, [$phrase]) as $other) {
                        $variants[] = preg_replace($pattern, $other, $text);
                    }
                }
            }
        }

        return $variants;
    }

    // Dạng chuẩn để so hai từ khóa đồng nghĩa ("ca loc" và "ca qua" → "ca qua"): mọi cụm đổi về cụm đầu nhóm.
    private function canonical(string $text): string
    {
        foreach (self::SYNONYMS as $group) {
            foreach (array_slice($group, 1) as $phrase) {
                $text = preg_replace(self::phrasePattern($phrase), $group[0], $text);
            }
        }

        return $text;
    }

    private static function phrasePattern(string $phrase): string
    {
        return '/(?<![a-z0-9])'.preg_quote($phrase, '/').'(?![a-z0-9])/';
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
