<?php

namespace App\Http\Requests\Api\V1\Ai;

use Illuminate\Foundation\Http\FormRequest;

// POST /ai/conversations/{id}/messages. client_request_id: app gửi lại đúng UUID khi retry để không xử lý/tính lượt hai lần.
class SendAiMessageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:500'],
            'client_request_id' => ['nullable', 'uuid'],
        ];
    }
}
