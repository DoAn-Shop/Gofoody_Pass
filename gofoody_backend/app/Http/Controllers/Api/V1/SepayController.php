<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Payment\SepayService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SepayController extends Controller
{
    public function create(Request $request, SepayService $gateway): JsonResponse
    {
        $input = $request->validate(['order_id' => ['required', 'integer', 'min:1']]);

        return ApiResponse::success($gateway->createPayment($request->user(), (int) $input['order_id']));
    }

    public function webhook(Request $request, SepayService $gateway): JsonResponse
    {
        if (! SepayService::webhookReady()) {
            return response()->json(['success' => false], 503);
        }
        $raw = $request->getContent();
        if (! $request->isJson() || strlen($raw) > 16384) {
            return response()->json(['success' => false], 400);
        }
        if (! $gateway->authentic($raw, (string) $request->header('X-SePay-Timestamp'), (string) $request->header('X-SePay-Signature'))) {
            return response()->json(['success' => false], 401);
        }

        $payload = json_decode($raw, true, 32, JSON_BIGINT_AS_STRING);
        if (! is_array($payload) || ! $gateway->receive($payload)) {
            return response()->json(['success' => false], 422);
        }

        // Chỉ xác nhận đã nhận webhook sau khi transaction hoàn tất.
        return response()->json(['success' => true]);
    }
}
