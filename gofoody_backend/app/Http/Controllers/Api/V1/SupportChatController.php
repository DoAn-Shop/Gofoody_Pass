<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SupportChat\UploadChatImageRequest;
use App\Services\Support\ChatImageService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class SupportChatController extends Controller
{
    // POST /api/v1/support-chat/images: ảnh chỉ vào phòng của chính khách.
    public function uploadImage(UploadChatImageRequest $request, ChatImageService $images): JsonResponse
    {
        $user = $request->user();
        $url = $images->upload($images->roomOf($user), $request->file('image'));

        return ApiResponse::success(['image_url' => $url], __('api.chat.image_uploaded'));
    }
}
