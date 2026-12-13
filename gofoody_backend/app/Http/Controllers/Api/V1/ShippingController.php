<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Shipping\ShippingQuoteRequest;
use App\Services\Shipping\ShippingFeeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

// POST /shipping/quote. Ngoài vùng vẫn 200: in_range=false, shipping_fee=null.
class ShippingController extends Controller
{
    public function __construct(private readonly ShippingFeeService $shipping) {}

    public function quote(ShippingQuoteRequest $request): JsonResponse
    {
        $subtotal = $request->filled('subtotal') ? $request->integer('subtotal') : null;

        return ApiResponse::success($this->shipping->quote($request->float('lat'), $request->float('lng'), $subtotal));
    }
}
