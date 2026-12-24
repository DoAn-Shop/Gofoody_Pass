@push('head')
<style>
.order-tabs { display: flex; flex-wrap: wrap; gap: 0 4px; border-bottom: 1px solid var(--border); }
.order-tabs a { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 8px 12px; border-bottom: 3px solid transparent; color: var(--text); font-weight: 600; text-decoration: none; }
.order-tabs a:hover { background: var(--surface-hover); }
.order-tabs a[aria-current] { color: var(--text-strong); border-bottom-color: var(--accent); }
</style>
@endpush
<nav class="order-tabs" aria-label="Quản lý đơn hàng" data-testid="order-tabs">
    <a href="{{ route('admin.orders.index') }}"@if (request()->routeIs('admin.orders.index')) aria-current="page"@endif>Danh sách đơn</a>
    <a href="{{ route('admin.sepay-receipts.index') }}"@if (request()->routeIs('admin.sepay-receipts.index')) aria-current="page"@endif>Đối soát thanh toán
        @if ($needsReview > 0)<span class="pill pill-warn" data-testid="tab-needs-review">{{ $needsReview }}<span class="sr-only"> giao dịch cần xử lý</span></span>@endif</a>
</nav>
