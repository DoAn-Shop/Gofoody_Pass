<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// DeepSeek và OpenAI cùng chuẩn /chat/completions, chỉ khác base_url, key, model và tham số extra.
// Log kênh integrations chỉ ghi provider, model, status, latency, token, loại lỗi, finish_reason (whitelist, lạ → other)
// và content_shape khi empty (missing/null/blank; DeepSeek thêm blank_kind + cờ boolean); không ghi key, header, nội dung.
// Lỗi mang usage của lời gọi qua AiProviderException.
class OpenAiCompatibleProvider implements AiProviderInterface
{
    private const FINISH_REASONS = ['stop', 'length', 'content_filter', 'insufficient_system_resource', 'tool_calls'];

    private readonly string $provider;

    private readonly array $config;

    public function __construct()
    {
        $this->provider = (string) config('gofoody.ai.provider');
        $this->config = config("gofoody.ai.providers.{$this->provider}") ?? [];
    }

    public function name(): string
    {
        return $this->provider;
    }

    public function model(): string
    {
        return (string) ($this->config['model'] ?? '');
    }

    public function chatJson(array $messages, int $timeoutSeconds): array
    {
        if (! $this->configured()) {
            $this->log('error', 'not_configured');
            throw new AiProviderException('not_configured');
        }

        $started = hrtime(true);
        try {
            $response = Http::baseUrl(rtrim($this->config['base_url'], '/'))
                ->withToken($this->config['api_key'])
                ->acceptJson()
                ->timeout(max(1, $timeoutSeconds))
                ->post('/chat/completions', [
                    'model' => $this->model(),
                    'messages' => $messages,
                    'response_format' => ['type' => 'json_object'],
                    'max_tokens' => config('gofoody.ai.max_tokens'),
                    'temperature' => 0.3,
                ] + ($this->config['extra'] ?? []));
        } catch (ConnectionException) {
            $this->log('warning', 'connection', latencyMs: $this->elapsedMs($started));
            throw new AiProviderException('connection');
        }

        $latency = $this->elapsedMs($started);
        $usage = [
            'prompt_tokens' => $this->tokens($response->json('usage.prompt_tokens')),
            'completion_tokens' => $this->tokens($response->json('usage.completion_tokens')),
        ];
        $finish = $response->json('choices.0.finish_reason');
        $content = $response->json('choices.0.message.content');

        $error = match (true) {
            $response->failed() => 'http_error',
            $finish === 'length' => 'truncated',
            $content === null || (is_string($content) && trim($content) === '') => 'empty',
            ! is_string($content) => 'invalid_json',
            default => null,
        };
        $data = $error ? null : json_decode($content, true);
        if (! $error && ! is_array($data)) {
            $error = 'invalid_json';
        }

        // Chẩn đoán chỉ dùng tập giá trị cố định, không ghi chuỗi tự do của provider.
        $diagnostics = ['finish_reason' => $finish === null ? null : (in_array($finish, self::FINISH_REASONS, true) ? $finish : 'other')];
        if ($error === 'empty') {
            $diagnostics['content_shape'] = match (true) {
                ! is_array($response->json('choices.0.message')) => 'missing',
                $content === null => 'null',
                default => 'blank',
            };
            // Riêng DeepSeek: blank tách chuỗi rỗng/chỉ khoảng trắng; cờ = trường có dữ liệu khác rỗng
            // (không null, không chuỗi chỉ khoảng trắng, không mảng rỗng). Chỉ ghi boolean, không đọc giá trị vào câu trả lời.
            if ($this->provider === 'deepseek') {
                if ($diagnostics['content_shape'] === 'blank') {
                    $diagnostics['blank_kind'] = $content === '' ? 'empty_string' : 'whitespace';
                }
                foreach (['reasoning_content' => 'has_reasoning_content', 'tool_calls' => 'has_tool_calls', 'refusal' => 'has_refusal'] as $field => $flag) {
                    $value = $response->json("choices.0.message.$field");
                    $diagnostics[$flag] = is_string($value) ? trim($value) !== '' : ($value !== null && $value !== []);
                }
            }
        }

        $this->log($error ? 'warning' : 'info', $error, $response->status(), $latency, $usage + $diagnostics);
        if ($error) {
            throw new AiProviderException($error, $usage);
        }

        return ['data' => $data] + $usage;
    }

    // Key/model trống hoặc còn placeholder {{...}} của .env.example coi như chưa cấu hình.
    private function configured(): bool
    {
        foreach (['api_key', 'base_url', 'model'] as $key) {
            $value = trim((string) ($this->config[$key] ?? ''));
            if ($value === '' || preg_match('/^\{\{.*\}\}$/', $value)) {
                return false;
            }
        }

        return true;
    }

    // Token không phải số nguyên không âm thì ghi null, không suy đoán.
    private function tokens(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : null;
    }

    private function elapsedMs(int $started): int
    {
        return intdiv(hrtime(true) - $started, 1_000_000);
    }

    private function log(string $level, ?string $error, ?int $status = null, ?int $latencyMs = null, array $usage = []): void
    {
        Log::channel('integrations')->log($level, 'ai chat '.($error ?? 'ok'), [
            'provider' => $this->provider,
            'model' => $this->model(),
            'status' => $status,
            'latency_ms' => $latencyMs,
        ] + $usage);
    }
}
