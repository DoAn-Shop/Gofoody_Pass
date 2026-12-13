<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DeliveryFailureReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Shipper\FailDeliveryRequest;
use App\Http\Requests\Api\V1\Shipper\ShipperOrderIndexRequest;
use App\Http\Requests\Api\V1\Shipper\VerifyOtpRequest;
use App\Http\Resources\ShipperOrderDetailResource;
use App\Http\Resources\ShipperOrderListResource;
use App\Services\Delivery\DeliveryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// /shipper/orders, chỉ shipper. Đơn không thuộc shipper → 404.
class ShipperOrderController extends Controller
{
    public function __construct(private readonly DeliveryService $delivery) {}

    public function index(ShipperOrderIndexRequest $request): JsonResponse
    {
        $page = $this->delivery->listForShipper($request->user(), $request->validated('tab', 'active'), (int) $request->validated('per_page', 10));

        return ApiResponse::paginated($page, ShipperOrderListResource::collection($page->items()));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(new ShipperOrderDetailResource($this->delivery->findForShipper($request->user(), $id)));
    }

    // QR đơn: chỉ trả id + code; không đổi trạng thái, không thay OTP.
    public function resolveQr(Request $request, string $token): JsonResponse
    {
        $order = $this->delivery->resolveQr($request->user(), $token);

        return ApiResponse::success(['id' => $order->id, 'code' => $order->code]);
    }

    public function pickUp(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(new ShipperOrderDetailResource($this->delivery->pickUp($request->user(), $id)), __('api.delivery.picked_up'));
    }

    public function startDelivery(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(new ShipperOrderDetailResource($this->delivery->startDelivery($request->user(), $id)), __('api.delivery.started'));
    }

    public function verifyOtp(VerifyOtpRequest $request, int $id): JsonResponse
    {
        return ApiResponse::success(new ShipperOrderDetailResource($this->delivery->verifyOtp($request->user(), $id, $request->validated('otp'))), __('api.delivery.delivered'));
    }

    public function fail(FailDeliveryRequest $request, int $id): JsonResponse
    {
        $order = $this->delivery->fail($request->user(), $id, DeliveryFailureReason::from($request->validated('reason')), $request->validated('note'));

        return ApiResponse::success(new ShipperOrderDetailResource($order), __('api.delivery.failed'));
    }
}
