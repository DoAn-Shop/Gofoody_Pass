<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Services\Notification\NotificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Thông báo trong app của khách: chỉ dữ liệu của chính mình.
class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->notifications->listFor($request->user());
        $response = ApiResponse::paginated($page, NotificationResource::collection($page->items()));
        $payload = $response->getData(true);
        $payload['meta']['unread_count'] = $this->notifications->unreadCount($request->user());

        return $response->setData($payload);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $notification = $this->notifications->markRead($request->user(), $id);

        return ApiResponse::success(new NotificationResource($notification), meta: ['unread_count' => $this->notifications->unreadCount($request->user())]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->notifications->markAllRead($request->user());

        return ApiResponse::success(null, __('api.notifications.read_all'), meta: ['unread_count' => 0]);
    }
}
