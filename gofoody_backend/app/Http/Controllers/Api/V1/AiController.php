<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Ai\SendAiMessageRequest;
use App\Models\AiConversation;
use App\Services\Ai\ChatbotService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// /ai/conversations, chỉ customer. Lịch sử và câu trả lời cùng một dạng tin (ChatbotService::present).
class AiController extends Controller
{
    public function __construct(private readonly ChatbotService $chatbot) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->chatbot->conversations($request->user())->map($this->conversation(...))->all());
    }

    public function store(Request $request): JsonResponse
    {
        $conversation = $this->chatbot->startConversation($request->user());
        $created = $conversation->wasRecentlyCreated;

        return ApiResponse::success($this->conversation($conversation), $created ? __('api.ai.conversation_created') : null, $created ? 201 : 200);
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        $conversation = $this->chatbot->findConversation($request->user(), $id);

        return ApiResponse::success($this->chatbot->present($this->chatbot->messages($conversation, $request->integer('before_id') ?: null)));
    }

    public function send(SendAiMessageRequest $request, int $id): JsonResponse
    {
        // Hai lần gọi AI có thể tới 45 s, vượt max_execution_time 30 s của artisan serve. 0 = không giới hạn (CLI) thì giữ nguyên.
        if ((int) ini_get('max_execution_time') !== 0) {
            set_time_limit(60);
        }
        $conversation = $this->chatbot->findConversation($request->user(), $id);
        [$question, $answer] = $this->chatbot->present($this->chatbot->send(
            $request->user(), $conversation, $request->validated('content'), $request->validated('client_request_id'),
        ));

        return ApiResponse::success(['user_message' => $question, 'assistant_message' => $answer]);
    }

    private function conversation(AiConversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
        ];
    }
}
