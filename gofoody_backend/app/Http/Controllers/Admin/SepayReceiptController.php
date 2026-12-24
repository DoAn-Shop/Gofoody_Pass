<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SepayOutcome;
use App\Enums\SepayReviewState;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResolveSepayReceiptRequest;
use App\Http\Requests\Admin\SepayReceiptIndexRequest;
use App\Services\Payment\SepayPullService;
use App\Services\Payment\SepayReconciliationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SepayReceiptController extends Controller
{
    public function __construct(private readonly SepayReconciliationService $reconciliation) {}

    public function index(SepayReceiptIndexRequest $request): View
    {
        $state = SepayReviewState::tryFrom((string) $request->validated('state'));
        $outcome = SepayOutcome::tryFrom((string) $request->validated('outcome'));
        $search = trim((string) $request->validated('q'));

        return view('admin.sepay-receipts.index', [
            'receipts' => $this->reconciliation->list($state, $outcome, $search),
            'needsReview' => $this->reconciliation->totals(SepayReviewState::NeedsReview),
            'awaitingRefund' => $this->reconciliation->totals(SepayReviewState::AwaitingRefund),
            'state' => $state,
            'outcome' => $outcome,
            'search' => $search,
            'pull' => SepayPullService::lastRun(),
        ]);
    }

    public function show(string $event): View
    {
        $receipt = $this->reconciliation->detail($event);

        return view('admin.sepay-receipts.show', [
            'receipt' => $receipt,
            'history' => $this->reconciliation->history($receipt),
            'confirmable' => $this->reconciliation->confirmablePayment($receipt, $receipt->linkedOrder) !== null,
        ]);
    }

    public function note(Request $request, string $event): RedirectResponse
    {
        $data = $request->validateWithBag('note', [
            'note' => ['required', 'string', 'max:500'],
            'order_code' => ['nullable', 'string', 'max:30'],
        ], attributes: ['note' => 'ghi chú', 'order_code' => 'mã đơn']);
        try {
            $this->reconciliation->note($event, $data['note'], $data['order_code'] ?? null, $request->user());
        } catch (ValidationException $e) {
            throw $e->errorBag('note');
        }

        return back()->with('status', __('api.sepay.noted'));
    }

    public function confirm(Request $request, string $event): RedirectResponse
    {
        $data = $request->validateWithBag('confirm', [
            'order_code' => ['required', 'string', 'max:30'],
            'note' => ['required', 'string', 'max:500'],
            'confirmed' => ['accepted'],
        ], ['confirmed.accepted' => 'Cần tick xác nhận đã đối chiếu giao dịch với đơn hàng.'], ['order_code' => 'mã đơn', 'note' => 'căn cứ xác nhận']);
        try {
            $this->reconciliation->confirm($event, $data['order_code'], $data['note'], $request->user());
        } catch (BusinessException $e) {
            // Bag 'confirm' để trang biết trả nội dung đã gõ về đúng form.
            return back()->withInput($request->except('confirmed'))->withErrors(['order' => $e->getMessage()])
                ->withErrors(['order' => $e->getMessage()], 'confirm')->with('error_code', $e->errorCode);
        }

        return back()->with('status', __('api.sepay.confirmed'));
    }

    public function resolve(ResolveSepayReceiptRequest $request, string $event): RedirectResponse
    {
        try {
            $this->reconciliation->resolve($event, $request->validated(), $request->user());
        } catch (BusinessException $e) {
            return back()->withInput($request->except('confirmed'))->withErrors(['order' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', __('api.sepay.resolved'));
    }
}
