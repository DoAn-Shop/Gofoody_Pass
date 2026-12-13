<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SupportRequestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Support\StoreSupportRequestRequest;
use App\Http\Resources\SupportRequestResource;
use App\Services\Support\SupportRequestService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Yêu cầu hỗ trợ của khách: chỉ thấy và tạo trên dữ liệu của chính mình.
class SupportRequestController extends Controller
{
    public function __construct(private readonly SupportRequestService $support) {}

    public function store(StoreSupportRequestRequest $request, int $id): JsonResponse
    {
        $created = $this->support->create($request->user(), $id, SupportRequestType::from($request->validated('type')), $request->validated('content'));

        return ApiResponse::success(new SupportRequestResource($this->support->detailForUser($request->user(), $created->id)), __('api.support.created'), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $page = $this->support->listForUser($request->user());

        return ApiResponse::paginated($page, SupportRequestResource::collection($page->items()));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(new SupportRequestResource($this->support->detailForUser($request->user(), $id)));
    }
}
