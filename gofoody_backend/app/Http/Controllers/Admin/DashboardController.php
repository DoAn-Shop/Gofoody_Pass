<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Report\DashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function index(Request $request): View
    {
        $isAdmin = $request->user()->can('admin');

        return view('admin.dashboard', ['isAdmin' => $isAdmin, ...$this->dashboard->summary($isAdmin)]);
    }
}
