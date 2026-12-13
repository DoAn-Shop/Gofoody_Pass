<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Services\Settings\SettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

// Cài đặt cửa hàng trên web quản trị, chỉ admin (route role:admin, kể cả GET).
class SettingController extends Controller
{
    private const POLICY_KEYS = ['shipping_base_fee', 'shipping_fee_per_km', 'shipping_free_km', 'shipping_max_radius_km', 'shipping_free_threshold', 'store_hours'];

    private const RANGE_KEYS = ['store_lat', 'store_lng', 'shipping_max_radius_km'];

    public function __construct(private readonly SettingService $settings) {}

    public function edit(): View
    {
        return view('admin.settings.edit', ['values' => $this->settings->adminValues()]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        try {
            $changed = $this->settings->updateEditable($request->settings(), $request->user());
        } catch (BusinessException $e) {
            return back()->withInput()->withErrors(['settings' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        // Nhắc rà soát chính sách khi đổi phí/giờ mà chưa sửa store_policies; nhắc vùng giao khi đổi tọa độ/bán kính.
        $warnings = array_values(array_filter([
            array_intersect($changed, self::POLICY_KEYS) && ! in_array('store_policies', $changed, true) ? __('api.setting.policy_reminder') : null,
            array_intersect($changed, self::RANGE_KEYS) ? __('api.setting.range_reminder') : null,
        ]));

        return redirect()->route('admin.settings.edit')
            ->with('status', __($changed ? 'api.setting.saved' : 'api.setting.unchanged'))
            ->with('setting_warnings', $warnings);
    }
}
