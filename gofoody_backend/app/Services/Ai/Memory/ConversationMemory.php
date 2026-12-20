<?php

namespace App\Services\Ai\Memory;

// Trạng thái hội thoại Bếp AI, lưu dạng snapshot có phiên bản trong ai_messages.payload.memory của tin assistant.
// Chỉ dữ kiện nấu ăn đã được MemoryUpdater kiểm: tên món/nguyên liệu, số người, ngân sách VND (số nguyên), số phút. Không
// lưu giá, tồn kho, nội dung chat thô, id SP hay dữ liệu tài khoản. Bất biến: with() trả bản mới.
// fromPayload() không ném lỗi: thiếu, sai version, sai kiểu, vượt giới hạn → null (nơi gọi dùng state rỗng, không đoán).
final class ConversationMemory
{
    public const VERSION = 1;

    public const MAX_DISHES = 12; // gồm cả món đã bỏ (để quay lại món cũ)

    public const MAX_ACTIVE = 6;

    public const MAX_ITEMS = 20; // mỗi danh sách available/excluded/diet/substitutions

    public const MAX_TERMS = 12; // từ khóa nguyên liệu đã tra của một món

    public const MAX_TEXT = 60;

    // Trần cứng khi đọc. Giới hạn số mục ở trên giữ state thường dưới ~2 KB; hết chỗ thì MemoryUpdater từ chối thao tác
    // thêm (không âm thầm bỏ ràng buộc cũ để lấy chỗ).
    public const MAX_BYTES = 12288;

    // recipe_ref = 0 khi lưu: công thức nằm ở chính tin chứa snapshot (id tin chỉ có sau khi lưu); đọc lại thì thay bằng id đó.
    public const THIS_MESSAGE = 0;

    /**
     * @param  list<array{key: string, name: string, status: string, source: string, servings: ?int, budget: ?array{amount: int, strict: bool}, terms: list<string>, recipe_ref: ?int}>  $dishes
     * @param  ?array{amount: int, strict: bool}  $budget
     * @param  list<string>  $available
     * @param  list<string>  $excluded
     * @param  list<string>  $diet
     * @param  list<array{from: string, to: string}>  $substitutions
     */
    public function __construct(
        public readonly array $dishes = [],
        public readonly ?string $focus = null,
        public readonly ?int $servings = null,
        public readonly ?array $budget = null,
        public readonly array $available = [],
        public readonly array $excluded = [],
        public readonly array $diet = [],
        public readonly ?int $cookMinutes = null,
        public readonly array $substitutions = [],
        public readonly int $seq = 0,
    ) {}

    public static function empty(): self
    {
        return new self;
    }

    // $messageId: id tin assistant chứa snapshot (thay cho THIS_MESSAGE).
    public static function fromPayload(mixed $raw, ?int $messageId = null): ?self
    {
        if (! is_array($raw) || ($raw['v'] ?? null) !== self::VERSION) {
            return null;
        }
        $json = json_encode($raw, JSON_UNESCAPED_UNICODE); // cùng cách đo với MemoryUpdater::fits()
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return null;
        }
        $text = fn ($v) => is_string($v) && ($t = trim($v)) !== '' && mb_strlen($t) <= self::MAX_TEXT && ! preg_match('/[\p{Cc}\p{Cf}]/u', $t);
        $count = fn ($v) => is_int($v) && $v >= 1 && $v <= 1000;
        $budget = fn ($v) => $v === null || (is_array($v) && array_keys($v) === ['amount', 'strict'] && is_int($v['amount'])
            && $v['amount'] >= 1000 && $v['amount'] <= 100_000_000 && is_bool($v['strict']));
        $list = fn ($v, int $max) => is_array($v) && array_is_list($v) && count($v) <= $max && array_filter($v, fn ($s) => ! $text($s)) === [];

        $dishes = $raw['dishes'] ?? null;
        if (! is_array($dishes) || ! array_is_list($dishes) || count($dishes) > self::MAX_DISHES) {
            return null;
        }
        $keys = [];
        $active = 0;
        foreach ($dishes as $i => $d) {
            if (! is_array($d) || ! preg_match('/^d[1-9]\d{0,3}$/', is_string($d['key'] ?? null) ? $d['key'] : '') || ! $text($d['name'] ?? null)
                || ! in_array($d['status'] ?? null, ['active', 'removed'], true) || ! in_array($d['source'] ?? null, ['user', 'ai_on_request'], true)
                || ! (($d['servings'] ?? null) === null || $count($d['servings'])) || ! $budget($d['budget'] ?? null)
                || ! $list($d['terms'] ?? null, self::MAX_TERMS)
                || ! (($d['recipe_ref'] ?? null) === null || (is_int($d['recipe_ref']) && $d['recipe_ref'] >= 0))
                || in_array($d['key'], $keys, true)) {
                return null;
            }
            $keys[] = $d['key'];
            $active += $d['status'] === 'active' ? 1 : 0;
            $ref = $d['recipe_ref'] ?? null;
            $dishes[$i] = [
                'key' => $d['key'], 'name' => trim($d['name']), 'status' => $d['status'], 'source' => $d['source'],
                'servings' => $d['servings'] ?? null, 'budget' => $d['budget'] ?? null, 'terms' => $d['terms'],
                'recipe_ref' => $ref === self::THIS_MESSAGE ? $messageId : $ref,
            ];
        }
        $subs = $raw['substitutions'] ?? null;
        $validSubs = is_array($subs) && array_is_list($subs) && count($subs) <= self::MAX_ITEMS
            && array_filter($subs, fn ($s) => ! (is_array($s) && array_keys($s) === ['from', 'to'] && $text($s['from']) && $text($s['to']))) === [];
        $focus = $raw['focus'] ?? null;
        if ($active > self::MAX_ACTIVE || ! $validSubs
            || ! ($focus === null || in_array($focus, $keys, true))
            || ! (($raw['servings'] ?? null) === null || $count($raw['servings'])) || ! $budget($raw['budget'] ?? null)
            || ! $list($raw['available'] ?? null, self::MAX_ITEMS) || ! $list($raw['excluded'] ?? null, self::MAX_ITEMS)
            || ! $list($raw['diet'] ?? null, self::MAX_ITEMS)
            || ! (($raw['cook_minutes'] ?? null) === null || $count($raw['cook_minutes']))
            || ! (is_int($raw['seq'] ?? null) && $raw['seq'] >= 0 && $raw['seq'] <= 9999)) {
            return null;
        }

        return new self($dishes, $focus, $raw['servings'] ?? null, $raw['budget'] ?? null, $raw['available'], $raw['excluded'],
            $raw['diet'], $raw['cook_minutes'] ?? null, $subs, $raw['seq']);
    }

    public function toArray(): array
    {
        return [
            'v' => self::VERSION,
            'dishes' => $this->dishes,
            'focus' => $this->focus,
            'servings' => $this->servings,
            'budget' => $this->budget,
            'available' => $this->available,
            'excluded' => $this->excluded,
            'diet' => $this->diet,
            'cook_minutes' => $this->cookMinutes,
            'substitutions' => $this->substitutions,
            'seq' => $this->seq,
        ];
    }

    public function with(array $changes): self
    {
        $a = ['dishes' => $this->dishes, 'focus' => $this->focus, 'servings' => $this->servings, 'budget' => $this->budget,
            'available' => $this->available, 'excluded' => $this->excluded, 'diet' => $this->diet, 'cookMinutes' => $this->cookMinutes,
            'substitutions' => $this->substitutions, 'seq' => $this->seq];

        return new self(...array_replace($a, array_intersect_key($changes, $a)));
    }

    public function isEmpty(): bool
    {
        return $this->dishes === [] && $this->servings === null && $this->budget === null && $this->available === []
            && $this->excluded === [] && $this->diet === [] && $this->cookMinutes === null && $this->substitutions === [];
    }

    /** @return list<array> */
    public function activeDishes(): array
    {
        return array_values(array_filter($this->dishes, fn (array $d) => $d['status'] === 'active'));
    }

    public function dish(?string $key): ?array
    {
        foreach ($this->dishes as $d) {
            if ($d['key'] === $key) {
                return $d;
            }
        }

        return null;
    }

    public function focusDish(): ?array
    {
        $d = $this->dish($this->focus);

        return $d !== null && $d['status'] === 'active' ? $d : null;
    }

    // Phần gửi provider: chỉ tên và con số đã xác nhận; không key, recipe_ref, terms (nội bộ). Bỏ trường rỗng.
    public function promptView(): array
    {
        $dishes = array_map(fn (array $d) => array_filter([
            'name' => $d['name'],
            'status' => $d['status'] === 'active' ? 'đang nấu' : 'đã bỏ',
            'chosen_by' => $d['source'] === 'user' ? 'khách' : 'Bếp AI chọn theo yêu cầu của khách',
            'servings' => $d['servings'],
            'budget' => $d['budget'] === null ? null : self::budgetView($d['budget']),
            'focus' => $d['key'] === $this->focus && $d['status'] === 'active' ? true : null,
        ], fn ($v) => $v !== null), $this->dishes);

        return array_filter([
            'dishes' => $dishes,
            'servings' => $this->servings,
            'budget' => $this->budget === null ? null : self::budgetView($this->budget),
            'available_at_home' => $this->available,
            'cannot_use' => $this->excluded,
            'diet' => $this->diet,
            'max_cook_minutes' => $this->cookMinutes,
            'confirmed_substitutions' => $this->substitutions,
        ], fn ($v) => $v !== null && $v !== []);
    }

    private static function budgetView(array $b): array
    {
        return ['total_vnd' => $b['amount'], 'rule' => $b['strict'] ? 'tổng < '.$b['amount'] : 'tổng ≤ '.$b['amount']];
    }
}
