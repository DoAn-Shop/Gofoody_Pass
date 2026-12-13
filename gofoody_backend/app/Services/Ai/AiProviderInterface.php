<?php

namespace App\Services\Ai;

// Nhà cung cấp AI. Đổi DeepSeek/OpenAI bằng AI_PROVIDER, ChatbotService không biết provider cụ thể.
interface AiProviderInterface
{
    public function name(): string;

    public function model(): string;

    // Gửi messages [{role, content}], nhận object JSON đã parse + usage.
    // Trả ['data' => array, 'prompt_tokens' => ?int, 'completion_tokens' => ?int].
    // Ném AiProviderException khi chưa cấu hình, lỗi mạng/timeout, HTTP lỗi, nội dung rỗng, bị cắt hoặc không phải JSON.
    public function chatJson(array $messages, int $timeoutSeconds): array;
}
