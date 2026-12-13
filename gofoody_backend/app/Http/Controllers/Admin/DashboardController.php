<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Report\DashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

// Dashboard: staff thấy 4 KPI hôm nay + việc cần xử lý; biểu đồ 7 ngày, top SP, đơn theo trạng thái, lô sắp hết hạn chỉ Admin.
class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function index(Request $request): View
    {
        $isAdmin = $request->user()->can('admin');

        return view('admin.dashboard', ['isAdmin' => $isAdmin, ...$this->dashboard->summary($isAdmin)]);
    }
}
