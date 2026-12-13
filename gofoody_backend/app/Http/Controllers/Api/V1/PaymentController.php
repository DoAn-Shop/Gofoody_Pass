<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Payment\CreateVnpayPaymentRequest;
use App\Services\Payment\VnpayService;
use App\Support\ApiResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// VNPay. Chỉ IPN được đổi trạng thái đơn; return chỉ hiển thị.
class PaymentController extends Controller
{
    public function __construct(private readonly VnpayService $vnpay) {}

    public function create(CreateVnpayPaymentRequest $request): JsonResponse
    {
        return ApiResponse::success($this->vnpay->createPayment($request->user(), (int) $request->validated('order_id'), (string) $request->ip()));
    }

    // Luôn HTTP 200 + {RspCode, Message} theo chuẩn VNPay, không bọc ApiResponse.
    public function ipn(Request $request): JsonResponse
    {
        return response()->json($this->vnpay->handleIpn($this->rawQuery($request))->toResponse());
    }

    // Trình duyệt quay về sau khi trả tiền; không ghi DB (kết quả thật đến qua IPN), app poll payment-status.
    public function returnPage(Request $request): View
    {
        $params = $this->rawQuery($request);

        return view('payments.vnpay-return', [
            'valid' => $this->vnpay->verify($params),
            'success' => ($params['vnp_ResponseCode'] ?? null) === '00',
        ]);
    }

    // Đọc query thô: TrimStrings/ConvertEmptyStringsToNull sửa giá trị (cắt khoảng trắng, '' → null) làm sai chữ ký.
    private function rawQuery(Request $request): array
    {
        parse_str((string) $request->server('QUERY_STRING'), $params);

        return $params;
    }
}
