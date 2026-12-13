<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SupportChat\UploadChatImageRequest;
use App\Services\Support\ChatImageService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ChatImageController extends Controller
{
    // POST /admin/chat/images: JSON cho trang chat staff. Web không qua ApiExceptionRenderer nên tự trả envelope lỗi 503.
    public function store(UploadChatImageRequest $request, ChatImageService $images): JsonResponse
    {
        $roomId = $request->string('room_id')->toString();
        $images->assertCustomerRoom($roomId);

        try {
            $url = $images->upload($roomId, $request->file('image'));
        } catch (BusinessException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['image_url' => $url, 'room_id' => $roomId], __('api.chat.image_uploaded'));
    }
}
