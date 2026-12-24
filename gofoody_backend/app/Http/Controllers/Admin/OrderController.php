<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AllocationState;
use App\Enums\AssignmentStatus;
use App\Enums\BatchStatus;
use App\Enums\OrderStatus;
use App\Enums\SepayReviewState;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignShipperRequest;
use App\Http\Requests\Admin\OrderIndexRequest;
use App\Http\Requests\Admin\OrderTransitionRequest;
use App\Models\Setting;
use App\Services\Delivery\DeliveryService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\SepayReconciliationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly OrderStatusService $status) {}

    public function index(OrderIndexRequest $request, OrderService $orders, SepayReconciliationService $sepay): View
    {
        $status = OrderStatus::tryFrom((string) $request->validated('status'));
        $q = (string) $request->validated('q');

        return view('admin.orders.index', [
            'orders' => $orders->adminList($status, $q),
            'status' => $status,
            'q' => $q,
            'needsReview' => $sepay->totals(SepayReviewState::NeedsReview)['count'],
        ]);
    }

    // Nút lấy từ allowedTransitions(); điều kiện phân công giống DeliveryService::assign(). Backend vẫn kiểm lại khi POST.
    public function show(OrderService $orders, DeliveryService $delivery, int $order): View
    {
        $model = $orders->adminDetail($order);
        $allowed = $this->status->allowedTransitions($model);
        $canAssign = in_array($model->status, [OrderStatus::ReadyForDelivery, OrderStatus::RedeliveryRequested, OrderStatus::AssignedToShipper], true);
        $active = $model->deliveryAssignments->firstWhere('status', AssignmentStatus::Active);

        // Chỉ để hiện nhãn "Hết hạn": cùng điều kiện OrderStatusService::assertNoExpiredBatch() –
        // phân bổ reserved/sold ở lô expired hoặc exp_date <= hôm nay. Không ẩn nút Xác nhận; backend chặn BATCH_EXPIRED.
        $expiredBatchIds = $model->items->flatMap->batchAllocations
            ->filter(fn ($a) => in_array($a->state, [AllocationState::Reserved, AllocationState::Sold], true)
                && ($a->batch->status === BatchStatus::Expired || $a->batch->exp_date->lte(today())))
            ->pluck('batch_id')->unique()->values()->all();

        return view('admin.orders.show', [
            'order' => $model,
            'transitions' => array_values(array_filter($allowed, fn ($s) => $s !== OrderStatus::Cancelled)),
            'canCancel' => in_array(OrderStatus::Cancelled, $allowed, true),
            'canAssign' => $canAssign,
            'shippers' => $canAssign ? $delivery->activeShippers()->reject(fn ($s) => $s->id === $active?->shipper_id)->values() : collect(),
            'activeAssignment' => $active,
            'expiredBatchIds' => $expiredBatchIds,
        ]);
    }

    // Chỉ đọc. Tiền và sản phẩm lấy từ snapshot đã lưu trên orders/order_items, không tính lại.
    // Đọc store_* trực tiếp (không qua SettingService::values()) để thiếu key chỉ hiện "—", không 500.
    public function print(Request $request, OrderService $orders, int $order): View
    {
        return view('admin.orders.print', [
            'order' => $orders->adminDetail($order),
            'store' => Setting::whereIn('key', ['store_name', 'store_address'])->pluck('value', 'key'),
            'printedBy' => $request->user(),
            'printedAt' => now(),
        ]);
    }

    public function transition(OrderTransitionRequest $request, int $order): RedirectResponse
    {
        try {
            $updated = $this->status->transition($order, OrderStatus::from($request->validated('to')), $request->user(),
                $request->validated('note'), $request->validated('reason'));
        } catch (BusinessException $e) {
            // Web không qua ApiExceptionRenderer: đưa lỗi về trang trước, kèm code + errors (vd. danh sách lô hết hạn).
            return back()->withErrors(['order' => $e->getMessage()])->with('error_code', $e->errorCode)->with('error_details', $e->errors);
        }

        return back()->with('status', __('api.order.transitioned', ['code' => $updated->code, 'status' => $updated->status->label()]));
    }

    // Phân công lần đầu, giao lại hoặc đổi shipper.
    public function assign(AssignShipperRequest $request, DeliveryService $delivery, int $order): RedirectResponse
    {
        try {
            $updated = $delivery->assign($order, (int) $request->validated('shipper_id'), $request->user());
        } catch (BusinessException $e) {
            return back()->withErrors(['order' => $e->getMessage()])->with('error_code', $e->errorCode)->with('error_details', $e->errors);
        }

        return back()->with('status', __('api.delivery.assigned', ['code' => $updated->code]));
    }
}
