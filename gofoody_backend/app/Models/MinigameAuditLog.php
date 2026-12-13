<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nhật ký riêng của Minigame, tách khỏi admin_activity_logs.
#[Fillable(['actor_id', 'action', 'subject_type', 'subject_id', 'changes'])]
class MinigameAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(User $actor, string $action, string $subjectType, ?int $subjectId, ?array $changes = null): self
    {
        return self::create(['actor_id' => $actor->id, 'action' => $action, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'changes' => $changes]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    // ---- Hiển thị: chỉ đọc, không đổi dữ liệu audit. Blade vẫn escape bằng {{ }}. ----

    private const ACTIONS = [
        'center.toggled' => 'Bật/tắt Trung tâm Minigame',
        'game.toggled' => 'Bật/tắt trò chơi',
        'game.threshold' => 'Đổi ngưỡng thắng quiz',
        'game.auto_disabled' => 'Hệ thống tự tắt trò (cấu hình lỗi)',
        'budget.saved' => 'Lưu ngân sách thưởng',
        'prize.created' => 'Thêm phần thưởng',
        'prize.updated' => 'Sửa phần thưởng',
        'prize.deleted' => 'Xóa phần thưởng',
        'question.created' => 'Thêm câu hỏi',
        'question.updated' => 'Sửa câu hỏi',
        'question.deleted' => 'Xóa câu hỏi',
    ];

    private const SUBJECTS = ['center' => 'Trung tâm', 'game' => 'Trò', 'budget' => 'Ngân sách', 'prize' => 'Phần thưởng', 'question' => 'Câu hỏi'];

    private const FIELDS = [
        'is_enabled' => 'Bật', 'is_active' => 'Đang dùng', 'win_threshold' => 'Ngưỡng thắng', 'scope' => 'Phạm vi', 'period' => 'Kỳ',
        'from' => 'Trước', 'to' => 'Sau', 'name' => 'Tên', 'coupon_type' => 'Loại voucher', 'value' => 'Giá trị',
        'max_discount_amount' => 'Giảm tối đa', 'min_order_amount' => 'Đơn tối thiểu', 'valid_days' => 'Số ngày hiệu lực',
        'weight' => 'Trọng số', 'stock' => 'Số lượng', 'sort_order' => 'Thứ tự', 'question' => 'Câu hỏi',
        'options' => 'Phương án', 'correct_index' => 'Đáp án đúng', 'reason' => 'Lý do',
    ];

    // Giá trị mã (enum, kỳ, tiền) → chữ dễ đọc. Map cục bộ để presenter không cần boot Laravel (unit test thuần).
    private const SCOPES = ['global' => 'Toàn hệ thống', 'lucky_spin' => 'Vòng quay may mắn', 'ingredient_quiz' => 'Thử tài đầu bếp'];

    private const COUPON_TYPES = ['percent' => 'Giảm theo %', 'fixed' => 'Giảm số tiền cố định', 'ship_pct' => 'Giảm phí giao theo %', 'ship_fixed' => 'Giảm tiền phí giao'];

    private const REASONS = ['invalid_config' => 'Cấu hình lỗi'];

    private const MONEY_FIELDS = ['max_discount_amount', 'min_order_amount'];

    // Phòng thủ: nếu sau này có ai ghi nhầm khóa bí mật vào changes thì không hiển thị giá trị.
    // So theo TỪNG PHẦN của tên trường (tách _, -, camelCase), không so chuỗi con: "slot_key" vẫn hiện; "api_key", "apiKey", "password_hash" bị ẩn.
    private const SECRET_WORDS = ['password', 'passwd', 'pwd', 'pass', 'passphrase', 'secret', 'token', 'credential', 'credentials',
        'otp', 'hash', 'signature', 'salt', 'cookie', 'authorization', 'apikey', 'pin'];

    private const SECRET_KEY_PREFIXES = ['api', 'private', 'access', 'secret', 'client', 'encryption', 'signing', 'app'];

    public const HIDDEN_VALUE = '(đã ẩn)';

    public static function isSensitiveKey(string $key): bool
    {
        $parts = preg_split('/[^a-z0-9]+/', strtolower(preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $key)), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($parts as $i => $part) {
            if (in_array($part, self::SECRET_WORDS, true)) {
                return true;
            }
            // "key" đứng một mình hoặc đi sau api/private/access/... là khóa bí mật; "slot_key", "sort_key" thì không.
            if ($part === 'key' && (count($parts) === 1 || in_array($parts[$i - 1] ?? '', self::SECRET_KEY_PREFIXES, true))) {
                return true;
            }
        }

        return false;
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }

    public function subjectLabel(): string
    {
        $type = self::SUBJECTS[$this->subject_type] ?? $this->subject_type;

        return $this->subject_id ? "{$type} #{$this->subject_id}" : $type;
    }

    /** @return array<string, string> nhãn trường → giá trị dạng chữ ĐẦY ĐỦ (không cắt; khóa bí mật chỉ còn "(đã ẩn)"). */
    public function detailRows(): array
    {
        $rows = [];
        // getAttribute: trong class, $this->changes là thuộc tính protected của Eloquent (wasChanged), không phải cột.
        $changes = (array) $this->getAttribute('changes');
        foreach ($changes as $key => $value) {
            $key = (string) $key;
            $rows[self::FIELDS[$key] ?? $key] = self::isSensitiveKey($key) ? self::HIDDEN_VALUE : self::fieldText($key, $value, $changes);
        }

        return $rows;
    }

    /** Tóm tắt một dòng trong bảng: tối đa 2 trường đầu, mỗi giá trị cắt 40 ký tự. */
    public function summary(?int $limit = 40): string
    {
        return collect($this->detailRows())->take(2)
            ->map(fn ($v, $k) => "{$k}: ".($limit === null ? $v : \Illuminate\Support\Str::limit($v, $limit)))->implode(' · ');
    }

    /** Tóm tắt không chứa hết nội dung (nhiều hơn 2 trường hoặc có giá trị bị cắt) → cần "Xem chi tiết". */
    public function hasMoreDetail(): bool
    {
        return count($this->detailRows()) > 2 || $this->summary() !== $this->summary(null);
    }

    private static function money(mixed $v): string
    {
        return is_numeric($v) ? \App\Support\Money::vnd($v) : self::text($v);
    }

    /** Giá trị một trường theo ngữ cảnh của cả bản ghi (vd. "value" là % hay tiền tùy coupon_type). */
    private static function fieldText(string $key, mixed $v, array $all): string
    {
        $percent = in_array($all['coupon_type'] ?? null, ['percent', 'ship_pct'], true);

        return match (true) {
            $key === 'scope' && is_string($v) => self::SCOPES[$v] ?? $v,
            $key === 'coupon_type' && is_string($v) => self::COUPON_TYPES[$v] ?? $v,
            $key === 'reason' && is_string($v) => self::REASONS[$v] ?? $v,
            $key === 'period' && is_string($v) && preg_match('/^(\d{4})-(\d{2})$/', $v, $m) === 1 => "{$m[2]}/{$m[1]}",
            $key === 'correct_index' && is_int($v) => 'Phương án '.($v + 1),
            $key === 'stock' && $v === null => 'Không giới hạn',
            $key === 'valid_days' && is_numeric($v) => $v.' ngày',
            $key === 'value' && is_numeric($v) && isset($all['coupon_type']) => $percent ? $v.'%' : self::money($v),
            in_array($key, self::MONEY_FIELDS, true) && $v !== null => self::money($v),
            // budget.saved: from/to là trần ngân sách (tiền); null = chưa đặt trần.
            in_array($key, ['from', 'to'], true) && isset($all['scope']) => $v === null ? 'Chưa đặt' : self::money($v),
            default => self::text($v),
        };
    }

    private static function text(mixed $v): string
    {
        return match (true) {
            is_bool($v) => $v ? 'Có' : 'Không',
            $v === null => '—',
            is_array($v) => array_is_list($v)
                ? implode(' | ', array_map(self::text(...), $v))
                : collect($v)->map(fn ($x, $k) => (self::FIELDS[$k] ?? $k).' '.(self::isSensitiveKey((string) $k) ? self::HIDDEN_VALUE : self::text($x)))->implode(', '),
            default => (string) $v,
        };
    }
}
