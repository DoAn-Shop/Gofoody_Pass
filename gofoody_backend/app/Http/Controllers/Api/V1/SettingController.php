<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Settings\SettingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    // GET /api/v1/settings/public – map {key: value}; ép (object) để rỗng vẫn là {} chứ không phải [].
    public function publicSettings(SettingService $settings): JsonResponse
    {
        return ApiResponse::success((object) $settings->publicSettings());
    }
}
