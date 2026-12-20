<?php

namespace App\Services\Ai\Memory;

// Cửa sổ lịch sử ngắn hạn khi bật memory. Lấy từ tin MỚI NHẤT lùi dần, dừng khi chạm một trong ba trần (số tin, token
// ƯỚC LƯỢNG, byte UTF-8); bỏ tin assistant mồ côi ở đầu để cửa sổ luôn bắt đầu bằng câu hỏi (không cắt lệch cặp hỏi–đáp).
// Thứ tự giữ nguyên. Ngân sách này chỉ cho lịch sử: system prompt, state, danh sách SP tính riêng.
// Mỗi tin được ước tính bằng ceil(số ký tự / 3) + 4 token. Số thực tế phụ thuộc vào nhà cung cấp.
final class HistoryWindow
{
    public const MAX_MESSAGES = 16;

    public const MAX_TOKENS = 1500;

    public const MAX_BYTES = 16384;

    public static function estimateTokens(string $content): int
    {
        return intdiv(mb_strlen($content) + 2, 3) + 4;
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages  cũ → mới, đã lọc (tài khoản, fallback)
     * @return list<array{role: string, content: string}>
     */
    public static function fit(array $messages): array
    {
        $kept = [];
        $tokens = 0;
        $bytes = 0;
        foreach (array_reverse($messages) as $message) {
            $t = self::estimateTokens($message['content']);
            $b = strlen($message['content']);
            if (count($kept) >= self::MAX_MESSAGES || $tokens + $t > self::MAX_TOKENS || $bytes + $b > self::MAX_BYTES) {
                break;
            }
            $kept[] = $message;
            $tokens += $t;
            $bytes += $b;
        }
        $kept = array_reverse($kept);
        while ($kept !== [] && $kept[0]['role'] !== 'user') {
            array_shift($kept);
        }

        return $kept;
    }
}
