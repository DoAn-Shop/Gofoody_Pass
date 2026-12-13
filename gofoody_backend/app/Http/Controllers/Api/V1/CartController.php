<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Cart\AddCartItemRequest;
use App\Http\Requests\Api\V1\Cart\BulkAddCartItemsRequest;
use App\Http\Requests\Api\V1\Cart\UpdateCartItemRequest;
use App\Http\Resources\CartResource;
use App\Services\Cart\CartService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// /cart, chỉ customer. Mọi thao tác trả lại cả giỏ để app vẽ lại bằng một request.
class CartController extends Controller
{
    public function __construct(private readonly CartService $cart) {}

    public function show(Request $request): JsonResponse
    {
        return $this->cartResponse($request);
    }

    public function store(AddCartItemRequest $request): JsonResponse
    {
        $this->cart->add($request->user(), $request->integer('product_id'), $request->integer('quantity'));

        return $this->cartResponse($request, __('api.cart.added'));
    }

    public function storeMany(BulkAddCartItemsRequest $request): JsonResponse
    {
        $result = $this->cart->addMany($request->user(), $request->validated('items'));

        return ApiResponse::success($result + ['cart' => new CartResource($this->cart->items($request->user()))], __('api.cart.bulk_added'));
    }

    public function update(UpdateCartItemRequest $request, int $id): JsonResponse
    {
        $this->cart->update($request->user(), $id, $request->integer('quantity'));

        return $this->cartResponse($request, __('api.cart.updated'));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->cart->remove($request->user(), $id);

        return $this->cartResponse($request, __('api.cart.removed'));
    }

    private function cartResponse(Request $request, ?string $message = null): JsonResponse
    {
        return ApiResponse::success(new CartResource($this->cart->items($request->user())), $message);
    }
}
