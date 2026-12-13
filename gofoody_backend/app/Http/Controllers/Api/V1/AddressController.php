<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Address\SaveAddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use App\Services\Address\AddressService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// /addresses, chỉ customer.
class AddressController extends Controller
{
    public function __construct(private readonly AddressService $addresses) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->addresses->list($request->user())->map(fn (Address $a) => $this->resource($a)));
    }

    public function store(SaveAddressRequest $request): JsonResponse
    {
        $address = $this->addresses->create($request->user(), $request->validated());

        return ApiResponse::success($this->resource($address), __('api.address.created'), 201);
    }

    public function update(SaveAddressRequest $request, int $id): JsonResponse
    {
        $address = $this->addresses->update($request->user(), $id, $request->validated());

        return ApiResponse::success($this->resource($address), __('api.address.updated'));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->addresses->delete($request->user(), $id);

        return ApiResponse::success(null, __('api.address.deleted'));
    }

    private function resource(Address $address): AddressResource
    {
        return new AddressResource($address, $this->addresses->quote($address));
    }
}
