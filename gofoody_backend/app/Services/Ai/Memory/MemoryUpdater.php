<?php

namespace App\Services\Ai\Memory;

use Illuminate\Support\Str;

// Cập nhật ConversationMemory theo CÂU KHÁCH VỪA GỬI. Hai nguồn thao tác: memory_ops do bước intent trả về (không
// thêm lời gọi AI) và bộ phát hiện quy tắc của backend cho ràng buộc rõ ràng AI có thể bỏ sót (đã có/hết/không ăn/ăn lại
// được, số người, ngân sách, thời gian, chế độ ăn). Mọi thao tác, kể cả của bộ phát hiện, phải qua cùng một bước kiểm:
// allowlist, kiểu, giới hạn, có chữ tương ứng trong câu khách (không phải câu hỏi/giả định), đúng chiều phủ định, phạm vi
// món. Sai thì chỉ bỏ thao tác đó; không bao giờ để AI ghi đè cả state. Hàm thuần, không truy vấn, không log.
// Quy tắc từ vựng theo mệnh đề (không phân tích cú pháp); câu diễn đạt lạ có thể không được ghi nhận (an toàn:
// state giữ nguyên), không bị ghi nhận sai chiều.
final class MemoryUpdater
{
    public const MAX_OPS = 10;

    private const OPS = ['add_dish', 'remove_dish', 'replace_dish', 'focus_dish', 'set_servings', 'set_budget', 'add_available',
        'remove_available', 'add_excluded', 'remove_excluded', 'confirm_substitution', 'set_cook_time', 'add_diet', 'shopping_list', 'recall',
        'remove_budget', 'remove_cook_time', 'remove_diet'];

    // Thao tác ràng buộc (không món) – dùng khi intent hỏng (constraintsOnly).
    private const CONSTRAINT_OPS = ['add_available', 'remove_available', 'add_excluded', 'remove_excluded', 'confirm_substitution', 'set_servings',
        'set_budget', 'set_cook_time', 'add_diet', 'remove_budget', 'remove_cook_time', 'remove_diet'];

    // Chữ đầu không thể là tên nguyên liệu (trạng từ, chủ ngữ phụ, số đếm, chế độ ăn, đơn vị tiền/thời gian/số
    // người, khái niệm ngân sách). "ba" không có vì "ba chỉ/ba rọi" là nguyên liệu.
    private const NOT_ITEM_HEAD = ['chỉ', 'cũng', 'đều', 'vừa', 'mới', 'hơi', 'rất', 'sẽ', 'cần', 'phải', 'muốn', 'bị', 'dị', 'chay', 'cay',
        'giới', 'ngân', 'tiền', 'thời', 'phút', 'tiếng', 'giờ', 'người', 'suất', 'phần', 'bước', 'công', 'yêu', 'chế', 'bữa', 'lúc', 'hôm', 'khi',
        'ngày', 'một', 'hai', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín', 'mười', 'nửa', 'mấy', 'vài', 'gì', 'nào', 'hạn', 'budget'];

    // Chữ ở bất kỳ đâu trong cụm làm cụm không phải nguyên liệu (đơn vị thời gian, số người, tiền).
    private const NOT_ITEM_ANY = ['phút', 'tiếng', 'người', 'suất', 'đồng', 'nghìn', 'ngàn', 'triệu', 'ngân', 'giới'];

    // Hủy chính yêu cầu: "không cần/không còn/thôi/bỏ/hủy/khỏi" (chữ "không" trơn chỉ khi đứng ngay trước danh từ).
    private const CANCEL = '(?:(?:bỏ|hủy|thôi|khỏi|không cần|không còn|chẳng cần|không muốn|không quan tâm)(?:\s+\S+){0,2}?\s+|không\s+)';

    private const BUDGET_NOUN = '(?:giới hạn|ngân sách|budget|hạn mức)(?!\s+(?:thời gian|phút|giờ|tiếng))';

    private const TIME_NOUN = '(?:giới hạn thời gian|thời gian|nấu nhanh|làm nhanh|gấp|vội)';

    private const NEG = ['không', 'chưa', 'chẳng', 'chả', 'ko', 'k', 'hông', 'hổng', 'đâu', 'khong', 'chua', 'chang'];

    // Câu gõ có dấu: bỏ dạng không dấu trùng chữ khác ("chua" trong "cà chua", "chang").
    private const NEG_MARKED = ['không', 'chưa', 'chẳng', 'chả', 'ko', 'k', 'hông', 'hổng', 'đâu'];

    private const SUBJECT = ['nhà', 'mình', 'tôi', 'em', 'tui', 'tớ', 'tao', 'bọn', 'chúng', 'nha', 'minh', 'toi'];

    private const STORE = ['cửa hàng', 'shop', 'bên bạn', 'bên mình', 'bên shop', 'bên em', 'siêu thị', 'gofoody', 'cua hang', 'sieu thi'];

    private const QUESTION_TAIL = ['không', 'chưa', 'ko', 'k', 'hả', 'à', 'nhỉ', 'sao', 'chứ', 'khong', 'chua'];

    private const QUESTION_WORDS = ['gì', 'nào', 'gi', 'nao'];

    private const HYPOTHETICAL = ['nếu', 'giả sử', 'lỡ', 'phòng khi', 'trường hợp', 'neu', 'gia su'];

    private const NUMBERS = ['một' => 1, 'hai' => 2, 'ba' => 3, 'bốn' => 4, 'tư' => 4, 'năm' => 5, 'sáu' => 6, 'bảy' => 7, 'tám' => 8,
        'chín' => 9, 'mười' => 10];

    private const DIETS = ['ăn chay', 'không cay', 'ít cay', 'ít đường', 'không đường', 'ít dầu', 'ít muối', 'ít béo', 'ăn kiêng'];

    // Từ đứng sau tên nguyên liệu (bộ phát hiện dừng tại đây).
    private const ITEM_STOP = ['rồi', 'nhé', 'nha', 'ạ', 'thôi', 'đi', 'nữa', 'được', 'đâu', 'sẵn', 'ở', 'trong', 'nhà', 'luôn', 'đủ', 'cả',
        'hết', 'mà', 'thì', 'là', 'này', 'đó', 'kia', 'lắm', 'nên', 'vì', 'để', 'cho', 'nấu', 'làm', 'roi', 'nhe', 'thoi', 'duoc', 'luon', 'nhiều',
        'ra', 'giùm', 'giúp', 'dùm', 'vào', 'vô'];

    // Chữ đầu tên món (không phải nguyên liệu): "bỏ canh chua" là bỏ món, không phải không ăn được "canh chua".
    private const DISH_HEAD = ['món', 'canh', 'lẩu', 'cháo', 'gỏi', 'súp', 'nộm', 'mon', 'lau', 'chao', 'goi', 'sup'];

    private const ITEM_JOIN = ['và', 'với', 'hoặc', 'hay', 'cùng', 'va', 'voi'];

    /**
     * @return array{0: ConversationMemory, 1: array{aggregate: bool, recall: bool, recall_first: bool, pending_add: bool, received: int, applied: int, rejected: int, detected: int}}
     */
    public function apply(ConversationMemory $m, mixed $rawOps, string $content, ?string $intentDish, bool $constraintsOnly = false): array
    {
        $s = $this->sentence($content);
        $stats = ['received' => 0, 'applied' => 0, 'rejected' => 0, 'detected' => 0];
        $flags = ['aggregate' => false, 'recall' => false, 'recall_first' => false, 'pending_add' => false];

        $ops = [];
        foreach (is_array($rawOps) && array_is_list($rawOps) ? array_slice($rawOps, 0, self::MAX_OPS) : [] as $op) {
            $stats['received']++;
            if (is_array($op) && in_array($op['op'] ?? null, self::OPS, true)) {
                $ops[] = $op;
            } else {
                $stats['rejected']++;
            }
        }
        $stats['received'] += is_array($rawOps) && array_is_list($rawOps) ? max(0, count($rawOps) - self::MAX_OPS) : 0;
        $stats['rejected'] += is_array($rawOps) && array_is_list($rawOps) ? max(0, count($rawOps) - self::MAX_OPS) : 0;
        foreach ($this->detect($s, $m) as $op) {
            if (! $this->covered($op, $ops)) {
                $ops[] = $op + ['detected' => true];
                $stats['detected']++;
            }
        }
        if ($constraintsOnly) {
            $ops = array_values(array_filter($ops, fn (array $o) => in_array($o['op'], self::CONSTRAINT_OPS, true)));
        }

        // Món trước (để thao tác số người/ngân sách theo món tham chiếu đúng món), rồi ràng buộc theo thứ tự trong câu.
        usort($ops, fn (array $a, array $b) => (int) ! str_contains($a['op'], 'dish') <=> (int) ! str_contains($b['op'], 'dish'));
        $dishOp = false;
        foreach ($ops as $op) {
            $before = $m;
            $ok = $this->applyOne($m, $op, $s, $flags) && $this->fits($m);
            if (! $ok) {
                $m = $before;
            }
            $dishOp = $dishOp || ($ok && str_contains($op['op'], 'dish'));
            if (! isset($op['detected'])) {
                $stats[$ok ? 'applied' : 'rejected']++;
            }
        }
        if (! $constraintsOnly && ! $dishOp && ! $flags['pending_add']) {
            $next = $this->fromIntentDish($m, $intentDish, $s);
            $m = $this->fits($next) ? $next : $m;
        }
        if (! $constraintsOnly && $this->has($s, '/(*UCP)\b(cần mua|mua (những )?gì|mua những|danh sách (mua|đi chợ)|tổng hợp|đi chợ|cả (hai|2|ba|3|các|mấy|bốn|4) món|tất cả (các )?món)\b/u')) {
            $flags['aggregate'] = true;
        }
        if (! $constraintsOnly && $this->has($s, '/(*UCP)\b(nhắc lại|xem lại|công thức (lúc nãy|vừa rồi|vừa nãy|trước|ban đầu|cũ|đó|kia)|quay lại|trở lại|món (đầu tiên|ban đầu|lúc đầu|trước đó|lúc nãy|vừa rồi))\b/u')) {
            $flags['recall'] = true;
        }
        $flags['recall_first'] = $flags['recall'] && $this->has($s, '/(*UCP)\b(đầu tiên|ban đầu|lúc đầu)\b/u');

        return [$m, $flags + $stats];
    }

    /**
     * Sau bước reply: món Bếp AI chọn theo yêu cầu "thêm một món", tham chiếu công thức của lượt này, từ khóa đã tra của món.
     * $recipeName: tên công thức hợp lệ đã hiển thị (null = không có); $terms: từ khóa nguyên liệu của riêng câu này.
     */
    public function afterReply(ConversationMemory $m, array $flags, ?string $recipeName, array $terms, bool $aggregate): ConversationMemory
    {
        $terms = array_values(array_slice(array_unique(array_filter(array_map(fn ($t) => $this->item((string) $t), $terms))), 0, ConversationMemory::MAX_TERMS));
        $name = $recipeName === null ? null : $this->dishName($recipeName);
        $dishes = $m->dishes;
        $target = $name === null ? null : $this->resolve($m, $this->words($name), true);
        if ($flags['pending_add'] && $name !== null && $target === null) {
            [$m, $key] = $this->addDish($m, $name, 'ai_on_request');
            if ($key === null) {
                return $m;
            }
            $dishes = $m->dishes;
            $target = $key;
        } elseif ($target === null && ! $aggregate && $name === null) {
            // Chỉ lượt không có tên công thức mới quy về món đang chọn; công thức mang tên món khác (không khớp món
            // nào) đi nhánh trên với $target null nên không ghi đè recipe_ref/terms của món đang chọn.
            $target = $m->focusDish()['key'] ?? null;
        }
        foreach ($dishes as $i => $d) {
            if ($d['key'] !== $target) {
                continue;
            }
            if ($name !== null) {
                $dishes[$i]['recipe_ref'] = ConversationMemory::THIS_MESSAGE;
            }
            if ($terms !== [] && (! $aggregate || $flags['pending_add'])) {
                $dishes[$i]['terms'] = $terms;
            }
        }
        $next = $m->with(['dishes' => $dishes]);

        return $this->fits($next) ? $next : $m;
    }

    // State sau thao tác vẫn đọc lại được (ConversationMemory::MAX_BYTES); không thì từ chối thao tác, giữ state cũ.
    private function fits(ConversationMemory $m): bool
    {
        return strlen((string) json_encode($m->toArray(), JSON_UNESCAPED_UNICODE)) <= ConversationMemory::MAX_BYTES;
    }

    // Tên đã chuẩn hóa để lưu/so: chữ thường NFC, một dấu cách, không ký tự điều khiển; null nếu không hợp lệ.
    public function item(string $text): ?string
    {
        $t = trim(preg_replace(['/[\p{Cc}\p{Cf}]+/u', '/[^\p{L}\p{M}\p{N}\s\-]+/u', '/\s+/u'], ['', ' ', ' '], $this->lower($text)) ?? '');

        return $t === '' || mb_strlen($t) > ConversationMemory::MAX_TEXT || preg_match('/^(\d|(món|mon|công thức)\b)/u', $t)
            || count(explode(' ', $t)) > 5 ? null : $t;
    }

    // Tên nguyên liệu (đã có/không dùng): như item() nhưng loại cụm bắt đầu bằng trạng từ/số đếm/chế độ ăn hoặc chứa đơn vị
    // thời gian/tiền/số người ("chỉ", "dị", "chay", "giới hạn", "một phần tư tiếng"). Không giới hạn theo catalog.
    private function ingredient(string $text): ?string
    {
        $t = $this->item($text);
        $w = $t === null ? [] : explode(' ', $t);

        $head = in_array($w[0] ?? '', self::NOT_ITEM_HEAD, true) && ! ($w[0] === 'cần' && ($w[1] ?? '') === 'tây'); // "cần tây" là rau

        return $t === null || $head || array_intersect($w, self::NOT_ITEM_ANY) !== [] ? null : $t;
    }

    private function applyOne(ConversationMemory &$m, array $op, array $s, array &$flags): bool
    {
        switch ($op['op']) {
            case 'add_available':
            case 'remove_available':
            case 'add_excluded':
            case 'remove_excluded':
                $item = is_string($op['item'] ?? null) ? $this->ingredient($op['item']) : null;
                if ($item === null || ! $this->stated($s, $item, $op['op'])) {
                    return false;
                }
                $field = str_contains($op['op'], 'available') ? 'available' : 'excluded';
                if (str_starts_with($op['op'], 'remove')) {
                    $kept = array_values(array_filter($m->$field, fn (string $x) => ! $this->sameItem($x, $item)));
                    if ($kept === $m->$field) {
                        return false;
                    }
                    $m = $m->with([$field => $kept]);

                    return true;
                }
                if (in_array($item, $m->$field, true)) {
                    return true;
                }
                if (count($m->$field) >= ConversationMemory::MAX_ITEMS) {
                    return false;
                }
                $m = $m->with([$field => [...$m->$field, $item]]);

                return true;

            case 'confirm_substitution':
                $from = is_string($op['from'] ?? null) ? $this->item($op['from']) : null;
                $to = is_string($op['to'] ?? null) ? $this->item($op['to']) : null;
                if ($from === null || $to === null || $from === $to || ! $this->substitutionStated($s, $from, $to)) {
                    return false;
                }
                $subs = array_values(array_filter($m->substitutions, fn (array $x) => ! $this->sameItem($x['from'], $from)));
                if (count($subs) >= ConversationMemory::MAX_ITEMS) {
                    return false;
                }
                $m = $m->with(['substitutions' => [...$subs, ['from' => $from, 'to' => $to]]]);

                return true;

            case 'set_servings':
                $value = $this->int($op['value'] ?? null);
                if ($value === null || ! in_array($value, $this->servingsIn($s), true)) {
                    return false;
                }

                return $this->scoped($m, $op, $s, 'servings', $value);

            case 'set_budget':
                $amount = $this->int($op['amount'] ?? null);
                $found = $amount === null ? null : ($this->budgetsIn($s)[$amount] ?? null);
                if ($found === null) {
                    return false;
                }

                return $this->scoped($m, $op, $s, 'budget', ['amount' => $amount, 'strict' => $found]); // chiều so từ câu khách, không từ AI

            case 'set_cook_time':
                $minutes = $this->int($op['minutes'] ?? null);
                if ($minutes === null || ! in_array($minutes, $this->minutesIn($s), true)) {
                    return false;
                }
                $m = $m->with(['cookMinutes' => $minutes]);

                return true;

            case 'add_diet':
                $value = is_string($op['value'] ?? null) ? $this->item($op['value']) : null;
                if ($value === null || ! in_array($value, self::DIETS, true) || ! $this->dietStated($s, $value)) {
                    return false;
                }
                if (! in_array($value, $m->diet, true)) {
                    if (count($m->diet) >= ConversationMemory::MAX_ITEMS) {
                        return false;
                    }
                    $m = $m->with(['diet' => [...$m->diet, $value]]);
                }

                return true;

                // Hủy yêu cầu chỉ khi câu khách thật sự hủy (không hỏi/giả định); chỉ xóa đúng yêu cầu đó.
            case 'remove_diet':
                $value = is_string($op['value'] ?? null) ? $this->item($op['value']) : null;
                if ($value === null || ! in_array($value, $m->diet, true) || ! $this->dietCancelled($s, $value)) {
                    return false;
                }
                $m = $m->with(['diet' => array_values(array_diff($m->diet, [$value]))]);

                return true;

            case 'remove_cook_time':
                if (! $this->cancels($s, self::TIME_NOUN)) {
                    return false;
                }
                $m = $m->with(['cookMinutes' => null]);

                return true;

            case 'remove_budget':
                if (! $this->cancels($s, self::BUDGET_NOUN)) {
                    return false;
                }
                // Ngân sách riêng: món khách nhắc tên (hoặc "riêng" khi chỉ một món có ngân sách riêng); còn lại là ngân sách chung.
                $key = $this->budgetDish($m, $s, is_string($op['dish'] ?? null) ? $op['dish'] : null);
                if ($key !== null) {
                    $m = $m->with(['dishes' => array_map(fn (array $d) => $d['key'] === $key ? ['budget' => null] + $d : $d, $m->dishes)]);

                    return true;
                }
                $m = $m->with(['budget' => null]);

                return true;

            case 'shopping_list':
                $flags['aggregate'] = true;

                return true;

            case 'recall':
                $flags['recall'] = true;

                return true;

            default:
                return $this->applyDishOp($m, $op, $s, $flags);
        }
    }

    private function applyDishOp(ConversationMemory &$m, array $op, array $s, array &$flags): bool
    {
        $name = is_string($op['name'] ?? null) ? $this->dishName($op['name']) : null;
        switch ($op['op']) {
            case 'add_dish':
                if ($name === null) {
                    // "Thêm một món xào nữa đi": khách nhờ Bếp AI chọn; tên lấy từ công thức hợp lệ sau bước reply.
                    if (! $this->addCue($s)) {
                        return false;
                    }
                    $flags['pending_add'] = true;

                    return true;
                }
                if (! $this->grounded($s, $name)) {
                    return $this->addCue($s) && ($flags['pending_add'] = true);
                }
                $key = $this->resolve($m, $this->words($name), true);
                if ($key !== null) {
                    $m = $this->activate($m, $key);

                    return true;
                }
                [$m, $key] = $this->addDish($m, $name, 'user');

                return $key !== null;

            case 'remove_dish':
                $key = $name === null ? null : $this->resolve($m, $this->words($name), false);
                if ($key === null || ! $this->mentionsDish($s, $m->dish($key)) || ! $this->has($s, '/(*UCP)\b(bỏ|thôi|không nấu|khỏi|hủy|bớt|xóa)\b/u')) {
                    return false;
                }
                $m = $this->deactivate($m, $key);

                return true;

            case 'replace_dish':
                $to = is_string($op['to'] ?? null) ? $this->dishName($op['to']) : null;
                $fromName = is_string($op['from'] ?? null) ? $this->dishName($op['from']) : null;
                $from = $fromName !== null ? $this->resolve($m, $this->words($fromName), false) : ($m->focusDish()['key'] ?? null);
                if ($to === null || $from === null || ! $this->grounded($s, $to) || ! $this->has($s, '/(*UCP)\b(đổi|thay|chuyển|nấu .{0,20}thay)\b/u')) {
                    return false;
                }
                $m = $this->deactivate($m, $from);
                $existing = $this->resolve($m, $this->words($to), true);
                if ($existing !== null) {
                    $m = $this->activate($m, $existing);

                    return true;
                }
                [$m, $key] = $this->addDish($m, $to, 'user');

                return $key !== null;

            case 'focus_dish':
                $key = $name === null ? null : $this->resolve($m, $this->words($name), true);
                if ($key === null || ! $this->mentionsDish($s, $m->dish($key))) {
                    return false;
                }
                $dish = $m->dish($key);
                if ($dish['status'] === 'removed' && ! $this->has($s, '/(*UCP)\b(quay lại|trở lại|nấu lại|lại món|làm lại)\b/u')) {
                    return false;
                }
                $m = $this->activate($m, $key);
                $flags['recall'] = true;

                return true;
        }

        return false;
    }

    // Không có thao tác món nào được áp: dùng tên món của bước intent khi khách thật sự viết tên đó.
    private function fromIntentDish(ConversationMemory $m, ?string $intentDish, array $s): ConversationMemory
    {
        $name = $intentDish === null ? null : $this->dishName($intentDish);
        if ($name === null || ! $this->grounded($s, $name)) {
            return $m;
        }
        $key = $this->resolve($m, $this->words($name), true);
        if ($key !== null) {
            $dish = $m->dish($key);

            return $dish['status'] === 'active' || $this->has($s, '/(*UCP)\b(quay lại|trở lại|nấu lại|lại món|làm lại)\b/u')
                ? $this->activate($m, $key) : $m;
        }
        // Chưa có món nào, hoặc khách nói thêm món → thêm; còn lại là đổi sang món khác (món cũ chuyển "đã bỏ", vẫn quay lại được).
        if ($m->activeDishes() !== [] && ! $this->has($s, '/(*UCP)\b(thêm|nữa|kèm)\b/u')) {
            foreach ($m->activeDishes() as $d) {
                $m = $this->deactivate($m, $d['key']);
            }
        }

        return $this->addDish($m, $name, 'user')[0];
    }

    /** @return array{0: ConversationMemory, 1: ?string} */
    private function addDish(ConversationMemory $m, string $name, string $source): array
    {
        if (count($m->activeDishes()) >= ConversationMemory::MAX_ACTIVE) {
            return [$m, null];
        }
        $dishes = $m->dishes;
        if (count($dishes) >= ConversationMemory::MAX_DISHES) {
            // Chỉ nhường chỗ bằng món ĐÃ BỎ cũ nhất (không phải ràng buộc); không có thì từ chối.
            $old = array_key_first(array_filter($dishes, fn (array $d) => $d['status'] === 'removed'));
            if ($old === null) {
                return [$m, null];
            }
            array_splice($dishes, $old, 1);
        }
        $seq = $m->seq + 1;
        $key = 'd'.$seq;
        $dishes[] = ['key' => $key, 'name' => $name, 'status' => 'active', 'source' => $source, 'servings' => null, 'budget' => null,
            'terms' => [], 'recipe_ref' => null];

        return [$m->with(['dishes' => $dishes, 'focus' => $key, 'seq' => $seq]), $key];
    }

    private function activate(ConversationMemory $m, string $key): ConversationMemory
    {
        $dish = $m->dish($key);
        if ($dish['status'] !== 'active' && count($m->activeDishes()) >= ConversationMemory::MAX_ACTIVE) {
            return $m;
        }

        return $m->with(['dishes' => array_map(fn (array $d) => $d['key'] === $key ? ['status' => 'active'] + $d : $d, $m->dishes), 'focus' => $key]);
    }

    private function deactivate(ConversationMemory $m, string $key): ConversationMemory
    {
        $dishes = array_map(fn (array $d) => $d['key'] === $key ? ['status' => 'removed'] + $d : $d, $m->dishes);
        $m = $m->with(['dishes' => $dishes]);
        if ($m->focus === $key) {
            $active = $m->activeDishes();
            $m = $m->with(['focus' => $active === [] ? null : end($active)['key']]);
        }

        return $m;
    }

    // Số người/ngân sách: riêng một món khi AI nêu món, món đó còn nấu, khách nhắc tên món và thực đơn có ≥ 2 món; còn lại
    // áp cả thực đơn (số người chung thay mọi số người riêng).
    private function scoped(ConversationMemory &$m, array $op, array $s, string $field, mixed $value): bool
    {
        $dishName = is_string($op['dish'] ?? null) ? $this->dishName($op['dish']) : null;
        $key = $dishName === null ? null : $this->resolve($m, $this->words($dishName), false);
        if ($key !== null && count($m->activeDishes()) >= 2 && $this->mentionsDish($s, $m->dish($key))) {
            $m = $m->with(['dishes' => array_map(fn (array $d) => $d['key'] === $key ? [$field => $value] + $d : $d, $m->dishes)]);

            return true;
        }
        $changes = [$field => $value];
        if ($field === 'servings') {
            $changes['dishes'] = array_map(fn (array $d) => ['servings' => null] + $d, $m->dishes);
        }
        $m = $m->with($changes);

        return true;
    }

    // Món có ngân sách riêng mà câu hủy nhắm tới; null = ngân sách chung.
    private function budgetDish(ConversationMemory $m, array $s, ?string $aiDish): ?string
    {
        $owned = array_values(array_filter($m->dishes, fn (array $d) => $d['budget'] !== null));
        foreach ($owned as $d) {
            if ($this->mentionsDish($s, $d)) {
                return $d['key'];
            }
        }

        return count($owned) === 1 && ($this->has($s, '/(*UCP)\briêng\b/u') || ($aiDish !== null && $this->mentionsDish($s, $owned[0])))
            ? $owned[0]['key'] : null;
    }

    // ---------- Bộ phát hiện ràng buộc rõ ràng (khi AI bỏ sót thao tác) ----------

    private function detect(array $s, ConversationMemory $m): array
    {
        $ops = [];
        foreach ($s['clauses'] as $c) {
            if ($c['question'] || $c['hypo'] || $c['store']) {
                continue;
            }
            $subject = array_intersect($c['words'], self::SUBJECT) !== [];
            foreach ($this->segments($c['words'], $s['marked']) as $seg) {
                $op = $seg['cue'];
                // "Đã có" từ quy tắc chỉ khi khách nói về mình ("nhà/mình/tôi… có") hoặc "có sẵn"; ăn lại được chỉ áp cho
                // nguyên liệu đang bị loại trừ (xử lý riêng bên dưới).
                if ($op === null || $op === 'remove_excluded' || ($op === 'add_available' && ! $subject && ! in_array('sẵn', $seg['words'], true))) {
                    continue;
                }
                foreach ($this->segmentItems($seg, $s['marked']) as $item) {
                    if ($this->namesDish($item, $m)) {
                        continue; // bỏ/đổi món do thao tác món (AI) xử lý, không ghi thành nguyên liệu
                    }
                    $ops[] = ['op' => $op, 'item' => $item];
                }
            }
            foreach ($m->excluded as $x) {
                if ($this->stated(['marked' => $s['marked'], 'clauses' => [$c]], $x, 'remove_excluded')) {
                    $ops[] = ['op' => 'remove_excluded', 'item' => $x];
                }
            }
            // "Dùng/lấy/cho X thay (cho/vì) Y", "thay Y bằng X" (khẳng định, không phủ định).
            $w = $c['words'];
            if (array_intersect($w, $this->negs($s['marked'])) === [] && ($t = array_search('thay', $w, true)) !== false) {
                $by = array_search('bằng', $w, true);
                [$to, $from] = $by !== false && $by > $t
                    ? [$this->itemsFrom(array_slice($w, $by + 1), $s['marked']), $this->itemsFrom(array_slice($w, $t + 1, $by - $t - 1), $s['marked'])]
                    : [in_array($w[0] ?? '', ['dùng', 'lấy', 'cho'], true) ? $this->itemsFrom(array_slice($w, 1, $t - 1), $s['marked']) : [],
                        $this->itemsFrom(array_slice($w, $t + 1 + (in_array($w[$t + 1] ?? '', ['cho', 'vì'], true) ? 1 : 0)), $s['marked'])];
                if ($to !== [] && $from !== []) {
                    $ops[] = ['op' => 'confirm_substitution', 'from' => $from[0], 'to' => $to[0]];
                }
            }
        }
        $servings = $this->servingsIn($s);
        if (count(array_unique($servings)) === 1) {
            $ops[] = ['op' => 'set_servings', 'value' => $servings[0]];
        }
        // Hủy trước, đặt mới sau ("bỏ giới hạn 80k, tối đa 100k thôi").
        if ($this->cancels($s, self::BUDGET_NOUN)) {
            $ops[] = ['op' => 'remove_budget'];
        }
        $budgets = $this->budgetsIn($s);
        if (count($budgets) === 1) {
            $ops[] = ['op' => 'set_budget', 'amount' => array_key_first($budgets), 'dish' => $this->scopedDish($m, $s)];
        }
        if ($this->cancels($s, self::TIME_NOUN)) {
            $ops[] = ['op' => 'remove_cook_time'];
        }
        $minutes = $this->minutesIn($s);
        if (count(array_unique($minutes)) === 1) {
            $ops[] = ['op' => 'set_cook_time', 'minutes' => $minutes[0]];
        }
        foreach (self::DIETS as $diet) {
            if ($this->dietCancelled($s, $diet)) {
                $ops[] = ['op' => 'remove_diet', 'value' => $diet];
            } elseif ($this->dietStated($s, $diet)) {
                $ops[] = ['op' => 'add_diet', 'value' => $diet];
            }
        }

        return $ops;
    }

    // Tên món (đang nấu, thực đơn ≥ 2 món) mà câu khách nhắc đúng một món: ngân sách/số người khách nói riêng cho món đó.
    private function scopedDish(ConversationMemory $m, array $s): ?string
    {
        $active = $m->activeDishes();
        // Chặt hơn mentionsDish(): chữ đầu tên món + ≥ 2 chữ của tên ("có tỏi rồi" không phải nói về "Rau muống xào tỏi").
        $named = count($active) >= 2 ? array_values(array_filter($active, function (array $d) use ($s) {
            $words = array_values(array_diff($this->words($d['name']), ['món', 'mon']));
            $hits = array_filter($words, fn (string $w) => in_array($this->fold($w, $s), $s['set'], true));

            return $words !== [] && isset($hits[0]) && count($hits) >= min(2, count($words));
        })) : [];

        return count($named) === 1 ? $named[0]['name'] : null;
    }

    private function covered(array $op, array $ops): bool
    {
        foreach ($ops as $o) {
            if ($o['op'] !== $op['op']) {
                continue;
            }
            $field = ['set_servings' => 'value', 'set_budget' => 'amount', 'set_cook_time' => 'minutes'][$op['op']] ?? null;
            if ($field !== null) {
                // AI nêu đúng con số thì không cần thêm; số khác (có thể sai, sẽ bị bước kiểm bỏ) thì vẫn giữ số của câu khách.
                return $this->int($o[$field] ?? null) === $op[$field];
            }
            if (isset($op['item']) && is_string($o['item'] ?? null) && ($i = $this->item($o['item'])) !== null && $this->sameItem($i, $op['item'])) {
                return true;
            }
            if (isset($op['value']) && ($o['value'] ?? null) === $op['value']) {
                return true;
            }
        }

        return false;
    }

    // Tên nguyên liệu của một đoạn: sau từ tín hiệu ("có cá", "không ăn được dứa"); không có thì phần trước tín hiệu
    // ("dứa thì không ăn được"). Tối đa 4 chữ/tên, dừng ở từ đệm/phủ định/chữ số.
    private function segmentItems(array $seg, bool $marked): array
    {
        $w = $seg['words'];
        $after = array_slice($w, $seg['at']);
        $items = $this->itemsFrom($after, $marked);
        // Phần trước tín hiệu chỉ khi sau tín hiệu không còn nội dung nào ("dứa thì không ăn được"); "Tôi chỉ có 50.000 đồng"
        // có nội dung (số tiền) sau "có" nên "chỉ" không bị lấy làm nguyên liệu.
        $tail = array_diff($after, self::ITEM_STOP, $this->negs($marked), ['được', 'nổi', 'lại', 'sẵn', 'nữa', 'duoc', 'lai', 'san']);
        if ($items === [] && $seg['cue_at'] !== null && $tail === []) {
            $head = array_values(array_diff(array_slice($w, 0, $seg['cue_at']), self::SUBJECT, self::ITEM_STOP, $this->negs($marked), ['đã', 'vẫn', 'thì', 'là', 'còn', 'giờ', 'đang', 'ăn', 'uống', 'dang', 'an', 'dị', 'bị']));
            $items = count($head) <= 4 ? $this->itemsFrom($head, $marked) : [];
        }

        return $items;
    }

    private function itemsFrom(array $w, bool $marked): array
    {
        $items = [];
        $cur = [];
        foreach ($w as $word) {
            if ($cur === [] && in_array($word, ['sẵn', 'được', 'nổi', 'luôn', 'cả', 'đủ', 'thêm', 'lại', 'với'], true)) {
                continue;
            }
            if (in_array($word, self::ITEM_STOP, true) || in_array($word, $this->negs($marked), true) || preg_match('/^\d/u', $word) || count($cur) >= 4) {
                break;
            }
            $cur[] = $word;
        }

        return $cur === [] ? [] : array_values(array_filter([$this->ingredient(implode(' ', $cur))]));
    }

    /**
     * Tách mệnh đề thành đoạn theo liên từ ("và/với/nhưng/mà", "còn X thì"), mỗi đoạn một tín hiệu theo thứ tự ưu tiên:
     * add_excluded (không ăn/dùng/thích/cho, dị ứng, kiêng, bỏ, đừng cho/dùng) → remove_excluded (ăn/dùng… được/lại, không
     * phủ định) → remove_available (hết, thiếu, không/chưa có/còn) → add_available (có/còn/sẵn, không phủ định). Đoạn ngắn
     * không có tín hiệu kế thừa tín hiệu đoạn trước ("có cá và cà chua").
     *
     * @return list<array{words: list<string>, cue: ?string, cue_at: ?int, at: int}>
     */
    private function segments(array $w, bool $marked): array
    {
        $parts = [[]];
        foreach ($w as $i => $word) {
            $topic = $word === 'còn' && array_search('thì', array_slice($w, $i + 1, 4), true) !== false;
            $join = in_array($word, [...self::ITEM_JOIN, 'nhưng', 'mà'], true) && ! ($word === 'với' && ($w[$i - 1] ?? '') === 'ứng'); // "dị ứng với dứa"
            if (($join || $topic) && $parts[count($parts) - 1] !== []) {
                $parts[] = [];
                if (! $topic) {
                    continue;
                }
            }
            $parts[count($parts) - 1][] = $word;
        }
        $out = [];
        $prev = null;
        foreach ($parts as $part) {
            if ($part === []) {
                continue;
            }
            [$cue, $at] = $this->cue($part, $marked);
            if ($cue === null && $prev !== null && count($part) <= 4) {
                $out[] = ['words' => $part, 'cue' => $prev, 'cue_at' => null, 'at' => 0];

                continue;
            }
            $out[] = ['words' => $part, 'cue' => $cue, 'cue_at' => $at, 'at' => $at === null ? 0 : $at + 1 + ($part[$at] === 'đừng' ? 1 : 0)];
            $prev = $cue;
        }

        return $out;
    }

    /** @return array{0: ?string, 1: ?int} */
    private function cue(array $w, bool $marked): array
    {
        $negs = $this->negs($marked);
        // Câu có dấu chỉ nhận từ tín hiệu có dấu ("chua" trong "cà chua" không phải "chưa", "con" không phải "còn").
        $v = fn (array $accented, array $ascii) => $marked ? $accented : [...$accented, ...$ascii];
        $neg = fn (int $k) => in_array($w[$k - 1] ?? '', $negs, true)
            || (in_array($w[$k - 2] ?? '', $negs, true) && in_array($w[$k - 1] ?? '', ['thể', 'được', 'hề', 'dám', 'muốn', 'the', 'duoc'], true));
        $anyNeg = array_intersect($w, $negs) !== [];
        $found = [];
        foreach ($w as $k => $word) {
            if ((in_array($word, $v(['ăn', 'dùng', 'thích', 'cho'], ['an', 'dung', 'thich']), true) && $neg($k)) || in_array($word, $v(['kiêng'], ['kieng']), true)
                || ($word === 'ứng' && ($w[$k - 1] ?? '') === 'dị') || ($word === 'bỏ' && ! $neg($k) && ($w[$k - 1] ?? '') !== 'đừng' && ($w[$k + 1] ?? '') !== 'qua'
                    && array_intersect(array_slice($w, $k + 1, 5), ['vào', 'vô']) === []) // "bỏ (thêm) tỏi vào" = cho vào
                || ($word === 'đừng' && in_array($w[$k + 1] ?? '', ['cho', 'dùng'], true))) {
                $found['add_excluded'] ??= $k;
            } elseif (in_array($word, $v(['ăn', 'dùng'], ['an', 'dung']), true) && ! $anyNeg && array_intersect($w, $v(['được', 'lại'], ['duoc', 'lai'])) !== []) {
                $found['remove_excluded'] ??= $k;
            } elseif (in_array($word, $v(['hết', 'thiếu'], ['het', 'thieu']), true) || (in_array($word, $v(['có', 'còn'], ['co', 'con']), true) && $neg($k))) {
                $found['remove_available'] ??= $k;
            } elseif (in_array($word, $v(['có', 'còn', 'sẵn'], ['co', 'con', 'san']), true) && ! $anyNeg) {
                $found['add_available'] ??= $k;
            }
        }
        foreach (['add_excluded', 'remove_excluded', 'remove_available', 'add_available'] as $cue) {
            if (isset($found[$cue])) {
                return [$cue, $found[$cue]];
            }
        }

        return [null, null];
    }

    // ---------- Kiểm câu khách ----------

    // Có đoạn (trong mệnh đề không hỏi, không giả định, không nói về cửa hàng) nhắc nguyên cụm $item với đúng tín hiệu $op.
    private function stated(array $s, string $item, string $op): bool
    {
        $needle = $this->words($item);
        if (! $s['marked'] && count($needle) === 1) {
            return false; // từ đơn trong câu gõ không dấu mơ hồ (ca: cá/cà, dua: dứa/dưa/dừa)
        }
        foreach ($s['clauses'] as $c) {
            if ($c['question'] || $c['hypo'] || $c['store']) {
                continue;
            }
            foreach ($this->segments($c['words'], $s['marked']) as $seg) {
                if ($seg['cue'] === $op && $this->find($seg['words'], $needle, $s['marked']) !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    // "Dùng me thay dứa", "thay dứa bằng me nhé": cùng mệnh đề có cả hai tên và "thay/thế", không hỏi, không phủ định.
    private function substitutionStated(array $s, string $from, string $to): bool
    {
        foreach ($s['clauses'] as $c) {
            if ($c['question'] || $c['hypo'] || array_intersect($c['words'], $this->negs($s['marked'])) !== []
                || array_intersect($c['words'], ['thay', 'thế', 'the']) === []) {
                continue;
            }
            if ($this->find($c['words'], $this->words($from), $s['marked']) !== null && $this->find($c['words'], $this->words($to), $s['marked']) !== null) {
                return true;
            }
        }

        return false;
    }

    private function dietStated(array $s, string $diet): bool
    {
        return $this->dietMention($s, $diet) === 'on';
    }

    // "Không cần/không muốn ăn chay nữa", "thôi ăn chay": hủy. "Tôi không ăn chay" (không "nữa"/cần/muốn) không phải hủy.
    private function dietCancelled(array $s, string $diet): bool
    {
        return $this->dietMention($s, $diet) === 'off';
    }

    // 'on' = khách yêu cầu chế độ ăn; 'off' = khách hủy; null = không nói/phủ định không rõ/câu hỏi/giả định. Phủ định xét
    // trong 4 chữ ngay trước cụm (không chỉ chữ liền trước): "không muốn ăn chay" là phủ định.
    private function dietMention(array $s, string $diet): ?string
    {
        $result = null;
        foreach ($s['clauses'] as $c) {
            $at = $this->find($c['words'], $this->words($diet), true);
            if ($at === null || $c['question'] || $c['hypo']) {
                continue;
            }
            $before = array_slice($c['words'], max(0, $at - 4), $at - max(0, $at - 4));
            $neg = array_intersect($before, [...$this->negs($s['marked']), 'thôi', 'bỏ', 'hủy', 'khỏi', 'đừng']) !== [];
            if (! $neg) {
                $result ??= 'on';
            } elseif (in_array('nữa', array_slice($c['words'], $at), true) || array_intersect($before, ['cần', 'muốn', 'còn', 'thôi', 'bỏ', 'hủy', 'khỏi', 'phải']) !== []) {
                $result = 'off';
            }
        }

        return $result;
    }

    // Câu khách hủy chính yêu cầu ($noun: ngân sách / thời gian), trong mệnh đề không hỏi, không giả định.
    private function cancels(array $s, string $noun): bool
    {
        foreach ($s['clauses'] as $c) {
            // "không còn/không cần nhiều thời gian" là đang có giới hạn, không phải hủy.
            if (! $c['question'] && ! $c['hypo'] && preg_match('/(*UCP)\b'.self::CANCEL.$noun.'/u', $c['text'])
                && ! preg_match('/(*UCP)\b(nhiều|đủ|mấy|ít|kịp)\s+'.$noun.'/u', $c['text'])) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> số người/suất/phần khách nêu (1–50), ngoài mệnh đề giả định */
    private function servingsIn(array $s): array
    {
        $found = [];
        foreach ($s['clauses'] as $c) {
            if ($c['hypo']) {
                continue;
            }
            $w = $c['words'];
            foreach ($w as $i => $word) {
                // "một phần tư/ba tiếng" là phân số, không phải số phần ăn.
                if (in_array($w[$i + 1] ?? '', ['người', 'suất', 'phần', 'nguoi', 'suat', 'phan'], true)
                    && ! (in_array($w[$i + 1], ['phần', 'phan'], true) && in_array($w[$i + 2] ?? '', ['tư', 'ba', 'hai', 'năm', 'mười', 'trăm', 'tu'], true))) {
                    $n = ctype_digit($word) ? (int) $word : (self::NUMBERS[$word] ?? null);
                    if ($n !== null && $n >= 1 && $n <= 50) {
                        $found[] = $n;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Ngân sách tối đa khách nêu: [số tiền VND => strict]. "dưới/ít hơn/chưa tới" → strict (tổng < số); "không quá/tối đa/
     * trở xuống" hoặc chỉ nêu ngân sách → không strict (≤). "không dưới/trên/ít nhất" không phải trần → bỏ. Cần đơn vị tiền,
     * nhóm nghìn hoặc từ chỉ ngân sách trong mệnh đề.
     *
     * @return array<int, bool>
     */
    private function budgetsIn(array $s): array
    {
        $found = [];
        foreach ($s['clauses'] as $c) {
            // Không phải ngân sách hiện tại: giả định, câu hủy ngân sách, giá một sản phẩm ("cá giá 50k", không phải
            // "giá đỗ"), tiền đã tiêu ("hôm qua tốn 100k", "mất 50k").
            if ($c['hypo'] || preg_match('/(*UCP)\b'.self::CANCEL.self::BUDGET_NOUN.'/u', $c['text'])
                || preg_match('/(*UCP)\b(giá(?:\s+(?!dưới|tối|không|chưa|trong|tầm|khoảng\s+dưới|ngân|tổng)[^\s\d]\S*){0,5}\s+\d\S*|tốn|tiêu(?:\s+(?:hết|mất))?\s+\d\S*|chi tiêu|trả|đã mua|hôm qua|hôm trước|hôm kia|tuần trước|tháng trước|lần trước|bữa trước|bữa qua|(hết|mất)\s+\d\S*)\b/u', $c['text'])) {
                continue;
            }
            preg_match_all('/(?<![\p{L}\p{N}.,])(\d{1,3}(?:[.,]\d{3})+|\d+(?:[.,]\d+)?)\s*(k|nghìn|ngàn|đ|đồng|vnd|vnđ|tr|triệu|nghin|ngan|dong|trieu)?(?![\p{L}\p{N}])/u',
                $c['text'], $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($mm as $m) {
                $raw = $m[1][0];
                $unit = $m[2][0] ?? '';
                $before = substr($c['text'], 0, $m[0][1]);
                $after = ltrim(substr($c['text'], $m[0][1] + strlen($m[0][0])));
                $grouped = preg_match('/^\d{1,3}([.,]\d{3})+$/', $raw) === 1;
                $near = preg_match('/(*UCP)\b(dưới|ít hơn|nhỏ hơn|chưa tới|không tới|chưa đến|không đến|thấp hơn|không quá|tối đa|nhiều nhất|không vượt( quá)?|trở xuống|đổ lại|trong vòng|ngân sách|tầm|khoảng|tổng|tiền|budget|duoi|toi da|khong qua)\s*$/u', $before) === 1;
                $cue = $near || preg_match('/(*UCP)\b(ngân sách|tổng tiền|tiền|budget)\b/u', $c['text']) === 1;
                // Câu hỏi chỉ là ngân sách khi từ chỉ trần đứng ngay trước số ("Dưới 80k nấu được món gì?"); "Gói tỏi 15.000đ
                // có dùng được không?" là hỏi về sản phẩm.
                if (($unit === '' && ! $grouped && ! $cue) || ($c['question'] && ! $near)
                    || preg_match('/(*UCP)^(g|gr|gram|gam|kg|ml|l|lít|phút|giờ|người|suất|phần|độ|quả|trái|%)\b/u', $after)) {
                    continue;
                }
                $value = (float) str_replace(',', '.', $grouped ? str_replace([',', '.'], '', $raw) : $raw);
                $amount = (int) round(match ($unit) {
                    'k', 'nghìn', 'ngàn', 'nghin', 'ngan' => $value * 1000,
                    'tr', 'triệu', 'trieu' => $value * 1_000_000,
                    default => $value,
                });
                if ($amount < 1000 || $amount > 100_000_000) {
                    continue;
                }
                $tail = preg_match('/(*UCP)(\S+\s+){0,3}\S*$/u', $before, $t) ? $t[0] : '';
                if (preg_match('/(*UCP)\b(không dưới|ít nhất|tối thiểu|trên|hơn|từ|khong duoi)\s*$/u', $before)
                    && ! preg_match('/(*UCP)\b(ít hơn|nhỏ hơn|thấp hơn)\s*$/u', $before)) {
                    continue;
                }
                $found[$amount] = preg_match('/(*UCP)\b(không quá|tối đa|nhiều nhất|không vượt( quá)?|trở xuống|đổ lại|trong vòng|toi da|khong qua)\b/u', $tail) !== 1
                    && preg_match('/(*UCP)\b(dưới|ít hơn|nhỏ hơn|chưa tới|không tới|chưa đến|không đến|thấp hơn|duoi)\b/u', $tail) === 1;
            }
        }

        return $found;
    }

    /** @return list<int> số phút tối đa khách nêu */
    private function minutesIn(array $s): array
    {
        // Số (chữ số, chữ, "nửa", "một phần tư") + đơn vị; cần từ chỉ giới hạn/có trước ("có 15 phút") hoặc mục
        // đích nấu sau ("15 phút để nấu"). "Hôm qua nấu mất 2 tiếng" không phải giới hạn.
        $words = ['một phần tư' => 0.25, 'nửa' => 0.5, 'mười lăm' => 15] + self::NUMBERS;
        $num = '(?<![\d.,])\d{1,3}(?:[.,]\d+)?|'.implode('|', array_keys($words)); // "1,5 tiếng" = 90 phút, không phải "5 tiếng"
        $found = [];
        foreach ($s['clauses'] as $c) {
            if ($c['hypo'] || ! preg_match_all('/(*UCP)(?:\b(dưới|trong|tối đa|không quá|chưa tới|khoảng|tầm|trong vòng|có|còn|chỉ có)\s+)?\b('.$num.')\s*(phút|giờ|tiếng)(\s+rưỡi)?\b(\s+(?:để\s+|mà\s+)?(?:nấu|làm|chuẩn bị|xong))?/u', $c['text'], $mm, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($mm as $m) {
                if (($m[1] ?? '') === '' && ($m[5] ?? '') === '') {
                    continue;
                }
                $value = is_numeric($d = str_replace(',', '.', $m[2])) ? (float) $d : $words[$m[2]];
                $n = (int) round(($value + (($m[4] ?? '') !== '' ? 0.5 : 0)) * ($m[3] === 'phút' ? 1 : 60));
                if ($n >= 1 && $n <= 1000) {
                    $found[] = $n;
                }
            }
        }

        return $found;
    }

    // ---------- Món ----------

    private function dishName(string $name): ?string
    {
        $t = trim(preg_replace(['/[\p{Cc}\p{Cf}]+/u', '/\s+/u'], ['', ' '], $name) ?? '');
        $t = $this->normalize($t);

        return $t === '' || mb_strlen($t) > ConversationMemory::MAX_TEXT || ! preg_match('/\p{L}/u', $t) ? null : mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1);
    }

    // Khách viết tên món: có chữ đầu và ít nhất 2/3 số chữ của tên (bỏ "món").
    private function grounded(array $s, string $name): bool
    {
        $words = array_values(array_diff($this->words($name), ['món', 'mon']));
        if ($words === [] || ! in_array($this->fold($words[0], $s), $s['set'], true)) {
            return false;
        }
        $hits = count(array_filter($words, fn (string $w) => in_array($this->fold($w, $s), $s['set'], true)));

        return $hits >= (int) ceil(count($words) * 2 / 3);
    }

    // Câu khách nhắc món đã có: một chữ riêng của tên món (không phải chữ chung "món", "nấu"...) có trong câu.
    private function mentionsDish(array $s, ?array $dish): bool
    {
        if ($dish === null) {
            return false;
        }
        $words = array_diff($this->words($dish['name']), ['món', 'mon', 'nấu', 'làm', 'với', 'và']);

        return array_filter($words, fn (string $w) => in_array($this->fold($w, $s), $s['set'], true)) !== [];
    }

    // Món có tập chữ chứa trọn tập chữ truy vấn (hoặc ngược lại); duy nhất → key. Trùng nhiều món: ưu tiên món đang nấu.
    private function resolve(ConversationMemory $m, array $query, bool $includeRemoved): ?string
    {
        $query = array_values(array_diff(array_map(fn (string $w) => Str::lower(Str::ascii($w)), $query), ['mon']));
        if ($query === []) {
            return null;
        }
        $hits = array_values(array_filter($m->dishes, function (array $d) use ($query, $includeRemoved) {
            $dw = array_map(fn (string $w) => Str::lower(Str::ascii($w)), $this->words($d['name']));

            return ($includeRemoved || $d['status'] === 'active') && (array_diff($query, $dw) === [] || array_diff($dw, $query) === []);
        }));
        if (count($hits) > 1) {
            $hits = array_values(array_filter($hits, fn (array $d) => $d['status'] === 'active')) ?: $hits;
        }

        return count($hits) === 1 ? $hits[0]['key'] : null;
    }

    private function addCue(array $s): bool
    {
        return $this->has($s, '/(*UCP)\b(thêm|nấu thêm|làm thêm|gợi ý thêm)\b.{0,30}\bmón\b|\bmón\b.{0,30}\bnữa\b/u');
    }

    // ---------- Văn bản ----------

    private function sentence(string $content): array
    {
        $text = $this->normalize($content);
        $marked = $text !== Str::lower(Str::ascii($text));
        $clauses = [];
        $tail = $marked ? array_diff(self::QUESTION_TAIL, ['khong', 'chua']) : self::QUESTION_TAIL;
        // Dấu chấm/phẩy giữa hai chữ số ("80.000", "1,5") không tách mệnh đề.
        preg_match_all('/(?:[^,;.!?…\n]|(?<=\d)[.,](?=\d))+[,;.!?…\n]*/u', $text, $m);
        foreach ($m[0] as $seg) {
            $question = str_contains($seg, '?');
            foreach (preg_split('/(*UCP)\s+(?=(?:nhưng|mà còn|but)\s)/u', $seg) ?: [] as $part) {
                $words = $this->words($part);
                if ($words === []) {
                    continue;
                }
                $partText = trim(preg_replace('/[,;.!?…\n]+$/u', '', $part) ?? $part);
                $clauses[] = [
                    'text' => $partText,
                    'words' => $words,
                    'question' => $question || in_array(end($words), $tail, true)
                        || array_intersect($words, self::QUESTION_WORDS) !== [] || preg_match('/(*UCP)\b(bao nhiêu|được không|có không|duoc khong)\b/u', $partText) === 1,
                    'hypo' => (bool) array_filter(self::HYPOTHETICAL, fn (string $h) => preg_match('/(*UCP)\b'.preg_quote($h, '/').'\b/u', $partText) === 1),
                    'store' => (bool) array_filter(self::STORE, fn (string $h) => preg_match('/(*UCP)\b'.preg_quote($h, '/').'\b/u', $partText) === 1),
                ];
            }
        }
        $all = $this->words($text);

        return ['text' => $text, 'marked' => $marked, 'clauses' => $clauses,
            'set' => $marked ? $all : array_map(fn (string $w) => Str::lower(Str::ascii($w)), $all)];
    }

    private function negs(bool $marked): array
    {
        return $marked ? self::NEG_MARKED : self::NEG;
    }

    private function has(array $s, string $pattern): bool
    {
        return preg_match($pattern, $s['text']) === 1;
    }

    // Vị trí cụm $needle trong dãy chữ: câu có dấu → so nguyên chữ có dấu (me ≠ mè, cá ≠ cà, dứa ≠ dừa ≠ dưa); câu gõ không
    // dấu → so bản bỏ dấu (chỉ dùng cho cụm ≥ 2 chữ, xem stated()).
    private function find(array $words, array $needle, bool $marked): ?int
    {
        if ($needle === []) {
            return null;
        }
        $fold = fn (array $a) => $marked ? $a : array_map(fn (string $w) => Str::lower(Str::ascii($w)), $a);
        $hay = $fold($words);
        $n = $fold($needle);
        for ($i = 0; $i + count($n) <= count($hay); $i++) {
            if (array_slice($hay, $i, count($n)) === $n) {
                return $i;
            }
        }

        return null;
    }

    private function fold(string $word, array $s): string
    {
        return $s['marked'] ? $word : Str::lower(Str::ascii($word));
    }

    // Cùng nguyên liệu khi một cụm là phần đầu (theo chữ, giữ dấu) của cụm kia: "cá" ~ "cá basa", "cá" ≁ "cà chua".
    private function namesDish(string $item, ConversationMemory $m): bool
    {
        return in_array($this->words($item)[0] ?? '', self::DISH_HEAD, true)
            || array_filter($m->dishes, fn (array $d) => $this->sameItem($d['name'], $item) && count($this->words($item)) > 1) !== [];
    }

    private function sameItem(string $a, string $b): bool
    {
        $x = $this->words($a);
        $y = $this->words($b);
        $n = min(count($x), count($y));

        return $n > 0 && array_slice($x, 0, $n) === array_slice($y, 0, $n);
    }

    private function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', $this->lower($text), $m);

        return $m[0];
    }

    private function lower(string $text): string
    {
        return mb_strtolower(class_exists(\Normalizer::class) ? (\Normalizer::normalize($text) ?: $text) : $text);
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace(['/\p{Cf}+/u', '/[\p{Zs}\t]+/u'], ['', ' '], $this->lower($text)) ?? '');
    }

    private function int(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v;
        }
        if (is_string($v) && preg_match('/^\d{1,9}$/', $v)) {
            return (int) $v;
        }

        return is_float($v) && floor($v) === $v ? (int) $v : null;
    }
}
