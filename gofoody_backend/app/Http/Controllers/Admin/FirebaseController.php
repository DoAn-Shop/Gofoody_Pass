<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Services\Firebase\FirebaseTokenService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FirebaseController extends Controller
{
    // GET /admin/firebase-token: JSON cho trang chat staff. Web không qua ApiExceptionRenderer nên tự trả envelope lỗi.
    public function token(Request $request, FirebaseTokenService $firebase): JsonResponse
    {
        try {
            return ApiResponse::success($firebase->issueFor($request->user()) + ['role' => $request->user()->role->value]);
        } catch (BusinessException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }
}
