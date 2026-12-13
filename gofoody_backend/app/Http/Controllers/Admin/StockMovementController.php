<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StockMovementIndexRequest;
use App\Services\Inventory\InventoryService;
use Illuminate\Contracts\View\View;

// Lịch sử kho chỉ đọc.
class StockMovementController extends Controller
{
    public function index(StockMovementIndexRequest $request, InventoryService $inventory): View
    {
        $filters = $request->validated();

        return view('admin.stock-movements.index', ['movements' => $inventory->adminMovements($filters), 'filters' => $filters]);
    }
}
