<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Coupon\CouponIndexRequest;
use App\Http\Requests\Api\V1\Coupon\ValidateCouponRequest;
use App\Http\Resources\PublicCouponResource;
use App\Services\Coupon\CouponService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

// POST /coupons/validate: chỉ để tham khảo; subtotal do client gửi nên KHÔNG dùng khi đặt đơn
// (POST /orders tính lại từ giỏ và kiểm lại mã trong transaction). Mã không hợp lệ vẫn 200, valid=false.
class CouponController extends Controller
{
    public function __construct(private readonly CouponService $coupons) {}

    public function check(ValidateCouponRequest $request): JsonResponse
    {
        $r = $this->coupons->evaluate((string) $request->input('code'), $request->user(), $request->integer('subtotal'));
        $type = $r['coupon']?->is_active ? $r['coupon']->type : null;

        return ApiResponse::success([
            'valid' => $r['valid'],
            // Mã ship hợp lệ chưa biết phí giao (không có địa chỉ) → null; preview mới tính mức giảm.
            'discount_amount' => $r['valid'] && $type?->isShipping() ? null : $r['discount'],
            'message' => $r['message'],
            'reason' => $r['reason'],
            'applies_to' => $type?->appliesTo(),
        ]);
    }

    // GET /coupons: kho mã công khai còn dùng được, 20 mã/trang; chỉ đọc, không tính rate-limit kiểm mã.
    public function index(CouponIndexRequest $request): JsonResponse
    {
        $page = $this->coupons->listPublic($request->user(), max(1, $request->integer('page', 1)));

        return ApiResponse::paginated($page, PublicCouponResource::collection($page->items()));
    }
}
