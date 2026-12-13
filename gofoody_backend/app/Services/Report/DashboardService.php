<?php

namespace App\Services\Report;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReviewReportStatus;
use App\Enums\SupportRequestStatus;
use App\Enums\SupportRequestType;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReviewReport;
use App\Models\SupportRequest;
use App\Models\User;
use App\Services\Settings\SettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

// Dashboard. Chỉ truy vấn gộp (COUNT/SUM/GROUP BY), không N+1. Ngày lấy từ PHP theo timezone app.
class DashboardService
{
    public function __construct(private readonly SettingService $settings) {}

    /** @return array<string, mixed> */
    public function summary(bool $isAdmin): array
    {
        $today = today();
        $statusCounts = Order::toBase()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $revenueByDay = $this->revenueByDay($today, 7);
        // Thiếu setting → null: thẻ báo "chưa cấu hình", trang không 500 (khác SettingService::values).
        $warningDays = $this->settings->adminValues()['expiry_warning_days'] ?? null;

        $data = [
            'revenueToday' => end($revenueByDay)['revenue'],
            'pendingConfirmation' => (int) ($statusCounts[OrderStatus::PendingConfirmation->value] ?? 0),
            'delivering' => (int) ($statusCounts[OrderStatus::Delivering->value] ?? 0),
            'deliveryFailed' => (int) ($statusCounts[OrderStatus::DeliveryFailed->value] ?? 0),
            'openSupport' => SupportRequest::where('status', SupportRequestStatus::Open)->count(),
            'warningDays' => $warningDays,
            'expiringCount' => $warningDays === null ? null : Batch::expiringSoon($warningDays)->count(),
        ];

        if ($isAdmin) {
            $data['revenueByDay'] = $revenueByDay;
            $data['revenueMax'] = max(array_column($revenueByDay, 'revenue'));
            $data['statusCounts'] = collect(OrderStatus::cases())
                ->map(fn (OrderStatus $s) => ['status' => $s, 'total' => (int) ($statusCounts[$s->value] ?? 0)])->all();
            $data['topProducts'] = $this->topProducts($today, 30);
            $data['expiringBatches'] = $warningDays === null ? collect() : Batch::expiringSoon($warningDays)
                ->with(['product' => fn ($q) => $q->withTrashed()->select('id', 'name_vi')])
                ->orderBy('exp_date')->orderBy('id')->limit(5)
                ->get(['id', 'product_id', 'batch_code', 'exp_date', 'quantity_available', 'status']);
            // Cùng điều kiện với bộ lọc trang đích (review-reports?status=pending, support-requests?type=refund&status=open).
            $data['pendingReviewReports'] = ReviewReport::where('status', ReviewReportStatus::Pending)->count();
            $data['openRefundRequests'] = SupportRequest::where('type', SupportRequestType::Refund)->where('status', SupportRequestStatus::Open)->count();
            $data += $this->last7Days(now());
        }

        return $data;
    }

    // Một mốc $now cho cả cửa sổ [now − 7 ngày, now]. Tỷ lệ theo trạng thái HIỆN TẠI của nhóm đơn tạo trong cửa sổ,
    // không phải số sự kiện hủy/giao thất bại phát sinh; payment_failed, redelivery_requested không gộp vào tử số.
    /** @return array{orders7d: int, cancelled7d: int, deliveryFailed7d: int, cancelRate7d: float, deliveryFailedRate7d: float, newCustomers7d: int} */
    private function last7Days(Carbon $now): array
    {
        $window = [$now->copy()->subDays(7), $now];
        $row = Order::toBase()->whereBetween('created_at', $window)
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(status = ?), 0) AS cancelled, COALESCE(SUM(status = ?), 0) AS failed',
                [OrderStatus::Cancelled->value, OrderStatus::DeliveryFailed->value])
            ->first();
        [$total, $cancelled, $failed] = [(int) $row->total, (int) $row->cancelled, (int) $row->failed];
        $rate = fn (int $n) => $total === 0 ? 0.0 : round($n * 100 / $total, 1);

        return [
            'orders7d' => $total,
            'cancelled7d' => $cancelled,
            'deliveryFailed7d' => $failed,
            'cancelRate7d' => $rate($cancelled),
            'deliveryFailedRate7d' => $rate($failed),
            // Gồm tài khoản đang khóa; tài khoản đã xóa mềm bị loại theo SoftDeletes.
            'newCustomers7d' => User::where('role', UserRole::Customer)->whereBetween('created_at', $window)->count(),
        ];
    }

    // Doanh thu ghi nhận: đơn completed + payment_status paid, theo ngày completed_at. Tổng orders.total (đã trừ giảm giá, gồm phí giao), không phải doanh thu thuần.
    private function recognized(): Builder
    {
        return Order::query()->where('orders.status', OrderStatus::Completed)->where('orders.payment_status', PaymentStatus::Paid);
    }

    /** @return list<array{date: Carbon, revenue: int}> đủ $days ngày, ngày không có đơn = 0, cũ → mới */
    private function revenueByDay(Carbon $today, int $days): array
    {
        $from = $today->copy()->subDays($days - 1);
        $sums = $this->recognized()->toBase()
            ->where('completed_at', '>=', $from->toDateTimeString())
            ->where('completed_at', '<', $today->copy()->addDay()->toDateTimeString())
            ->selectRaw('DATE(completed_at) AS day, SUM(total) AS revenue')
            ->groupByRaw('DATE(completed_at)')
            ->pluck('revenue', 'day');

        return collect(range(0, $days - 1))->map(function (int $i) use ($from, $sums) {
            $date = $from->copy()->addDays($i);

            return ['date' => $date, 'revenue' => (int) ($sums[$date->toDateString()] ?? 0)];
        })->all();
    }

    // Top theo số lượng bán trong $days ngày gần nhất (gồm hôm nay), cùng điều kiện doanh thu ghi nhận. Tên lấy từ ảnh chụp order_items.
    /** @return list<array{product_id: int, name: string, quantity: int, revenue: int}> */
    private function topProducts(Carbon $today, int $days): array
    {
        $orders = $this->recognized()->toBase()->select('orders.id')
            ->where('completed_at', '>=', $today->copy()->subDays($days - 1)->toDateTimeString())
            ->where('completed_at', '<', $today->copy()->addDay()->toDateTimeString());

        return OrderItem::toBase()
            ->joinSub($orders, 'o', 'o.id', '=', 'order_items.order_id')
            ->selectRaw('order_items.product_id, MAX(order_items.product_name) AS name, SUM(order_items.quantity) AS quantity, SUM(order_items.line_total) AS revenue')
            ->groupBy('order_items.product_id')
            ->orderByDesc('quantity')->orderByDesc('revenue')->orderBy('order_items.product_id')
            ->limit(5)->get()
            ->map(fn ($row) => ['product_id' => (int) $row->product_id, 'name' => $row->name, 'quantity' => (int) $row->quantity, 'revenue' => (int) $row->revenue])
            ->all();
    }
}
