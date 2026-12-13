<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Order\CancelOrderRequest;
use App\Http\Requests\Api\V1\Order\OrderIndexRequest;
use App\Http\Requests\Api\V1\Order\PlaceOrderRequest;
use App\Http\Requests\Api\V1\Order\PreviewOrderRequest;
use App\Http\Resources\OrderDetailResource;
use App\Http\Resources\OrderListResource;
use App\Http\Resources\OrderResource;
use App\Services\Delivery\DeliveryService;
use App\Services\Order\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// /orders, chỉ customer.
class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function preview(PreviewOrderRequest $request): JsonResponse
    {
        return ApiResponse::success($this->orders->preview($request->user(), $request->validated()));
    }

    // Đơn mới 201; gửi lại cùng idempotency_key → 200 với đúng đơn cũ.
    public function store(PlaceOrderRequest $request): JsonResponse
    {
        [$order, $created] = $this->orders->place($request->user(), $request->validated());

        return ApiResponse::success(new OrderResource($order), __('api.order.placed'), $created ? 201 : 200);
    }

    // QR đơn: chỉ trả id + code để app mở chi tiết; chi tiết vẫn tự kiểm quyền lần nữa.
    public function resolveQr(Request $request, string $token): JsonResponse
    {
        $order = $this->orders->resolveQr($request->user(), $token);

        return ApiResponse::success(['id' => $order->id, 'code' => $order->code]);
    }

    // Không gửi status → mọi đơn; per_page mặc định 10, tối đa 50.
    public function index(OrderIndexRequest $request): JsonResponse
    {
        $page = $this->orders->list($request->user(), $request->validated('status'), (int) $request->validated('per_page', 10));

        return ApiResponse::paginated($page, OrderListResource::collection($page->items()));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(new OrderDetailResource($this->orders->detail($request->user(), $id)));
    }

    public function paymentStatus(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success($this->orders->paymentStatus($request->user(), $id));
    }

    public function cancel(CancelOrderRequest $request, int $id): JsonResponse
    {
        $order = $this->orders->cancel($request->user(), $id, $request->validated('reason'));

        return ApiResponse::success(new OrderDetailResource($order), __('api.order.cancelled'));
    }

    public function confirmReceived(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(new OrderDetailResource($this->orders->confirmReceived($request->user(), $id)), __('api.order.confirmed_received'));
    }

    // OTP giao hàng của chủ đơn. Mã thô chỉ trả ở hai endpoint này.
    public function deliveryOtp(Request $request, DeliveryService $delivery, int $id): JsonResponse
    {
        return ApiResponse::success($delivery->revealOtp($request->user(), $id));
    }

    public function regenerateOtp(Request $request, DeliveryService $delivery, int $id): JsonResponse
    {
        return ApiResponse::success($delivery->regenerateOtp($request->user(), $id), __('api.delivery.otp_regenerated'));
    }
}
