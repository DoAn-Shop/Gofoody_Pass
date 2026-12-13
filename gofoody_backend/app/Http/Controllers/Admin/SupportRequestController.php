<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SupportRequestStatus;
use App\Enums\SupportRequestType;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmRefundRequest;
use App\Http\Requests\Admin\SupportRequestIndexRequest;
use App\Http\Requests\Admin\UpdateSupportRequestRequest;
use App\Services\Support\SupportRequestService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

// Yêu cầu hỗ trợ phía staff/admin: xem, lọc, phản hồi, chuyển trạng thái, xác nhận hoàn tiền thủ công.
class SupportRequestController extends Controller
{
    public function __construct(private readonly SupportRequestService $support) {}

    public function index(SupportRequestIndexRequest $request): View
    {
        $status = SupportRequestStatus::tryFrom((string) $request->validated('status'));
        $type = SupportRequestType::tryFrom((string) $request->validated('type'));
        $search = $request->validated('q');

        return view('admin.support-requests.index', [
            'requests' => $this->support->adminList($status, $type, $search),
            'status' => $status,
            'type' => $type,
            'search' => $search,
        ]);
    }

    public function show(int $id): View
    {
        $request = $this->support->adminDetail($id);
        $isRefund = $request->type === SupportRequestType::Refund;
        $blocksClosing = $this->support->refundBlocksClosing($request);
        $blocked = $blocksClosing ? [SupportRequestStatus::Resolved, SupportRequestStatus::Rejected]
            : ($this->support->refundBlocksResolving($request) ? [SupportRequestStatus::Resolved] : []);

        return view('admin.support-requests.show', [
            'request' => $request,
            // Khóa nút theo cùng điều kiện backend; backend vẫn kiểm lại khi gửi.
            'transitions' => array_values(array_filter($this->support->allowedTransitions($request), fn ($s) => ! in_array($s, $blocked, true))),
            'blocksClosing' => $blocksClosing,
            'blocksResolving' => ! $blocksClosing && $blocked !== [],
            'refundable' => $isRefund && $request->isActive() && $request->order ? $this->support->refundablePayments($request->order) : collect(),
        ]);
    }

    public function update(UpdateSupportRequestRequest $request, int $id): RedirectResponse
    {
        return $this->attempt(fn () => $this->support->update($id, SupportRequestStatus::tryFrom((string) $request->validated('status')), $request->validated('note'), $request->user()), __('api.support.updated'));
    }

    public function confirmRefund(ConfirmRefundRequest $request, int $id): RedirectResponse
    {
        return $this->attempt(fn () => $this->support->confirmRefund($id, (int) $request->validated('payment_id'), $request->validated(), $request->user()), __('api.support.refund_confirmed'));
    }

    public function openRefund(int $order): RedirectResponse
    {
        try {
            $request = $this->support->openForPendingRefund($order);
        } catch (BusinessException $e) {
            return $this->failed($e);
        }

        return redirect()->route('admin.support-requests.show', $request->id)->with('status', __('api.support.refund_opened', ['code' => $request->order->code]));
    }

    private function attempt(Closure $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (BusinessException $e) {
            return $this->failed($e);
        }

        return back()->with('status', $message);
    }

    private function failed(BusinessException $e): RedirectResponse
    {
        return back()->withErrors(['order' => $e->getMessage()])->with('error_code', $e->errorCode)->with('error_details', $e->errors);
    }
}
