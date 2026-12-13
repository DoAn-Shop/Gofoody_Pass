<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustBatchRequest;
use App\Http\Requests\Admin\ArchiveBatchRequest;
use App\Http\Requests\Admin\BatchIndexRequest;
use App\Http\Requests\Admin\StoreBatchRequest;
use App\Models\Batch;
use App\Models\Product;
use App\Services\Inventory\InventoryService;
use App\Services\Settings\SettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

// Lô hàng (nhập, điều chỉnh, khóa) trên web quản trị. Mọi thay đổi tồn đi qua InventoryService; route khóa/mở khóa/điều chỉnh gắn role:admin.
class BatchController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly SettingService $settings) {}

    public function index(BatchIndexRequest $request): View
    {
        $filters = $request->validated();
        $warningDays = $this->warningDays();

        return view('admin.batches.index', [
            'batches' => $this->inventory->adminBatches($filters, $warningDays),
            'filters' => $filters,
            'warningDays' => $warningDays,
            // Kèm SP đã xóa mềm: lô cũ của chúng vẫn cần tra cứu được.
            'products' => Product::withTrashed()->orderBy('name_vi')->get(['id', 'name_vi', 'sku', 'is_active', 'deleted_at']),
        ]);
    }

    public function create(): View
    {
        return view('admin.batches.create', ['products' => Product::orderBy('name_vi')->get(['id', 'name_vi', 'sku', 'is_active'])]);
    }

    public function store(StoreBatchRequest $request): RedirectResponse
    {
        $batch = $this->inventory->importBatch($request->validated(), $request->user());

        return redirect()->route('admin.batches.show', $batch->id)->with('status', __('api.batch.imported', ['code' => $batch->batch_code]));
    }

    public function show(int $batch): View
    {
        $model = $this->inventory->adminBatchDetail($batch);

        return view('admin.batches.show', [
            'batch' => $model,
            'heldOrders' => $this->inventory->heldOrders($model),
            'archiveBlocker' => $this->inventory->archiveBlocker($model),
            'warningDays' => $this->warningDays(),
        ]);
    }

    public function lock(int $batch): RedirectResponse
    {
        return $this->setLocked($batch, true, 'api.batch.locked');
    }

    public function unlock(int $batch): RedirectResponse
    {
        return $this->setLocked($batch, false, 'api.batch.unlocked');
    }

    public function adjust(AdjustBatchRequest $request, int $batch): RedirectResponse
    {
        $updated = $this->inventory->adjust(Batch::findOrFail($batch), (int) $request->validated('quantity'), $request->validated('reason'), $request->user());

        return back()->with('status', __('api.batch.adjusted', ['code' => $updated->batch_code, 'available' => $updated->quantity_available]));
    }

    // Lưu trữ lô (status archived), giữ nguyên dòng lô và lịch sử kho; không có xóa vật lý.
    public function destroy(ArchiveBatchRequest $request, int $batch): RedirectResponse
    {
        try {
            $archived = $this->inventory->archive(Batch::findOrFail($batch), $request->user(), $request->integer('expected_disposal'));
        } catch (BusinessException $e) {
            return back()->withErrors(['batch' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return redirect()->route('admin.batches.index')->with('status', __('api.batch.archived', ['code' => $archived->batch_code]));
    }

    private function setLocked(int $batch, bool $locked, string $message): RedirectResponse
    {
        try {
            $updated = $this->inventory->setLocked(Batch::findOrFail($batch), $locked);
        } catch (BusinessException $e) {
            return back()->withErrors(['batch' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', __($message, ['code' => $updated->batch_code]));
    }

    private function warningDays(): int
    {
        return $this->settings->values(['expiry_warning_days'])['expiry_warning_days'];
    }
}
