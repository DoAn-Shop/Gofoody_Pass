<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CouponIndexRequest;
use App\Http\Requests\Admin\SaveCouponRequest;
use App\Http\Requests\Admin\UpdateProductVisibilityRequest;
use App\Models\Coupon;
use App\Models\Order;
use App\Services\Coupon\AdminCouponService;
use App\Support\AdminList;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class CouponController extends Controller
{
    public function __construct(private readonly AdminCouponService $coupons) {}

    public function index(CouponIndexRequest $request): View
    {
        $filters = $request->validated();

        return view('admin.coupons.index', ['coupons' => $this->coupons->paginate($filters), 'filters' => $filters]);
    }

    public function create(): View
    {
        return view('admin.coupons.create');
    }

    public function store(SaveCouponRequest $request): RedirectResponse
    {
        $coupon = $this->coupons->create($request->validated());

        return redirect()->route('admin.coupons.edit', $coupon->id)->with('status', __('api.coupon.created', ['code' => $coupon->code]));
    }

    public function edit(int $coupon): View
    {
        $model = Coupon::findOrFail($coupon);

        return view('admin.coupons.edit', [
            'coupon' => $model,
            'ordersCount' => Order::where(fn ($q) => $q->where('coupon_id', $model->id)->orWhere('shipping_coupon_id', $model->id))->count(),
        ]);
    }

    public function update(SaveCouponRequest $request, int $coupon): RedirectResponse
    {
        try {
            $updated = $this->coupons->update($coupon, $request->validated());
        } catch (BusinessException $e) {
            // Mã cá nhân Minigame chỉ được Tắt.
            return back()->withErrors(['coupon' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return redirect()->route('admin.coupons.edit', $updated->id)->with('status', __('api.coupon.updated', ['code' => $updated->code]));
    }

    public function visibility(UpdateProductVisibilityRequest $request, int $coupon): RedirectResponse
    {
        try {
            $updated = $this->coupons->setActive($coupon, $request->boolean('is_active'));
        } catch (BusinessException $e) {
            return back()->withErrors(['coupon' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', __($updated->is_active ? 'api.coupon.enabled' : 'api.coupon.disabled', ['code' => $updated->code]));
    }

    public function destroy(int $coupon): RedirectResponse
    {
        try {
            $deleted = $this->coupons->delete($coupon);
        } catch (BusinessException $e) {
            return back()->withErrors(['coupon' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return AdminList::redirect('admin.coupons.index')->with('status', __('api.coupon.deleted', ['code' => $deleted->code]));
    }
}
