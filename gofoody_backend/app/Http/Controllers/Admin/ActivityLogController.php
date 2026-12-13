<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ActivityLogIndexRequest;
use App\Models\AdminActivityLog;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\View\View;

// Nhật ký thao tác Admin chỉ đọc, chỉ admin (route role:admin). Không có sửa/xóa.
class ActivityLogController extends Controller
{
    public function index(ActivityLogIndexRequest $request): View
    {
        $filters = $request->validated();
        $logs = AdminActivityLog::with('actor')
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('action', $action))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();

        // Tên tài khoản/shipper và mã đơn để hiển thị; tài khoản đã xóa mềm vẫn hiện tên.
        $userIds = $logs->flatMap(fn ($log) => match ($log->subject_type) {
            'user' => [$log->subject_id],
            'order' => [$log->changes['from_shipper_id'] ?? null, $log->changes['to_shipper_id'] ?? null],
            default => [],
        })->filter()->unique();
        $orderIds = $logs->where('subject_type', 'order')->pluck('subject_id')->unique();

        return view('admin.activity-logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'userNames' => User::withTrashed()->whereIn('id', $userIds)->pluck('name', 'id'),
            'orderCodes' => Order::whereIn('id', $orderIds)->pluck('code', 'id'),
        ]);
    }
}
