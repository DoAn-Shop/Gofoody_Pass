<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Firebase\FirebaseTokenService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FirebaseController extends Controller
{
    // POST /api/v1/firebase/token: khách lấy custom token đăng nhập Firestore chat.
    public function token(Request $request, FirebaseTokenService $firebase): JsonResponse
    {
        $token = $firebase->issueFor($request->user());

        // Mỗi khách đúng 1 phòng, id phòng = uid.
        return ApiResponse::success($token + ['room_id' => $token['uid']]);
    }
}
