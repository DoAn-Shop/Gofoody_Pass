{{-- Chi tiết lô. "Khả dụng để bán" = phần app được giữ mới; khóa/hết hạn về 0 nhưng số lượng thực tế không đổi.
     Form khóa/mở khóa/điều chỉnh chỉ hiện với admin; route gắn role:admin, service kiểm lại. --}}
@extends('admin.layout')

@section('title', 'Lô '.$batch->batch_code)

@php
    $sellable = $batch->isSellable() ? $batch->quantity_available : 0;
    $canLock = in_array($batch->status, [\App\Enums\BatchStatus::Active, \App\Enums\BatchStatus::SoldOut], true);
    $canUnlock = $batch->status === \App\Enums\BatchStatus::Locked;
@endphp

@section('content')
<p class="back"><a href="{{ route('admin.batches.index') }}">Quay lại danh sách lô hàng</a></p>

<section class="card" style="margin-bottom: 20px;" data-testid="batch-info">
    <h1>Lô {{ $batch->batch_code }}</h1>
    <p><strong>Sản phẩm:</strong> {{ $batch->product->name_vi }} ({{ $batch->product->sku }}){{ $batch->product->trashed() ? ' – đã xóa' : ($batch->product->is_active ? '' : ' – đang ẩn') }}</p>
    <p><strong>Trạng thái:</strong> @include('admin.batches._status')</p>
    <p><strong>HSD:</strong> {{ $batch->exp_date->format('d/m/Y') }}@if ($batch->mfg_date) · <strong>NSX:</strong> {{ $batch->mfg_date->format('d/m/Y') }}@endif · <strong>Ngày nhập:</strong> {{ $batch->imported_at->format('d/m/Y') }}</p>
    <p><strong>Người nhập:</strong> {{ $batch->importer?->name ?? '—' }}@if ($batch->import_price !== null) · <strong>Giá nhập:</strong> {{ \App\Support\Money::vnd($batch->import_price) }}@endif</p>
    @if ($batch->note)<p><strong>Ghi chú:</strong> {{ $batch->note }}</p>@endif
    <p><a href="{{ route('admin.stock-movements.index', ['batch_id' => $batch->id]) }}" class="link" data-testid="batch-movements-link">Xem lịch sử kho của lô</a></p>
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="batch-quantities">
    <h2>Số lượng</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col" class="num">Nhập</th>
                    <th scope="col" class="num">Điều chỉnh</th>
                    <th scope="col" class="num">Còn trong kho</th>
                    <th scope="col" class="num">Đang giữ</th>
                    <th scope="col" class="num">Đã bán</th>
                    <th scope="col" class="num">Khả dụng để bán</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{{ $batch->quantity_imported }}</td>
                    <td class="num">{{ $batch->quantity_adjusted }}</td>
                    <td class="num" data-testid="qty-available">{{ $batch->quantity_available }}</td>
                    <td class="num" data-testid="qty-reserved">{{ $batch->quantity_reserved }}</td>
                    <td class="num" data-testid="qty-sold">{{ $batch->quantity_sold }}</td>
                    <td class="num" data-testid="qty-sellable">{{ $sellable }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<section class="card" style="margin-bottom: 20px;" data-testid="held-orders">
    <h2>Đơn đang giữ hàng</h2>
    @if ($heldOrders->isEmpty())
        <p class="empty" data-testid="held-orders-empty">Không có đơn nào đang giữ hàng ở lô này.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Mã đơn</th>
                        <th scope="col">Trạng thái đơn</th>
                        <th scope="col" class="num">SL đang giữ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($heldOrders as $held)
                        <tr>
                            <td><a href="{{ route('admin.orders.show', $held->order_id) }}">{{ $held->code }}</a></td>
                            <td>@include('admin._status-pill', ['status' => \App\Enums\OrderStatus::from($held->order_status)])</td>
                            <td class="num">{{ $held->held_quantity }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

@can('admin')
    @if ($batch->status !== \App\Enums\BatchStatus::Archived)
    <section class="card" data-testid="batch-admin-actions">
        <h2>Thao tác quản trị</h2>
        {{-- Khóa/Mở khóa ở hàng trên (trái); Lưu trữ lô canh phải trên hàng nút Giảm tồn. Hộp xác nhận lưu trữ nằm ngoài form Giảm tồn vì không lồng form. --}}
        @if ($canLock || $canUnlock)
            <div class="actions" style="margin: 0;">
                @if ($canLock)
                    <form method="POST" action="{{ route('admin.batches.lock', $batch->id) }}" data-testid="batch-lock-form">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="outline">Khóa lô</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.batches.unlock', $batch->id) }}" data-testid="batch-unlock-form">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="outline">Mở khóa lô</button>
                    </form>
                @endif
            </div>
        @endif
        @if ($archiveBlocker === null)
            {{-- "Lưu trữ lô" = chuyển status archived, không xóa dòng. expected_disposal = số lượng Admin thấy lúc mở trang; backend so lại dưới khóa dòng, lệch → BATCH_STATE_CHANGED. --}}
            <dialog id="batch-archive-dialog" aria-labelledby="batch-archive-title" data-testid="batch-archive-dialog">
                <form id="batch-delete-form" method="POST" action="{{ route('admin.batches.destroy', $batch->id) }}" data-testid="batch-delete-form"
                    data-once>
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="expected_disposal" value="{{ $batch->quantity_available }}">
                    <h3 id="batch-archive-title">Bạn có chắc muốn lưu trữ lô {{ $batch->batch_code }}?</h3>
                    @if ($batch->quantity_available > 0)
                        <p data-testid="batch-archive-disposal">Lô này đã hết hạn và còn <strong>{{ $batch->quantity_available }}</strong> đơn vị hàng khả dụng.
                            Nếu tiếp tục, hệ thống sẽ tự động ghi Giảm tồn <strong>{{ $batch->quantity_available }}</strong> đơn vị và chuyển lô sang trạng thái Đã lưu trữ.</p>
                    @else
                        <p data-testid="batch-archive-no-disposal">Lô sẽ được chuyển sang trạng thái Đã lưu trữ. Lô không còn hàng khả dụng nên không có hàng tồn cần giảm tự động.</p>
                    @endif
                    <p>Lịch sử nhập/xuất kho và giao dịch vẫn được giữ lại.</p>
                    <p><strong>Lô đã lưu trữ không thể khôi phục qua giao diện quản trị.</strong></p>
                    <div class="actions">
                        <button type="button" class="outline" onclick="this.closest('dialog').close()">Hủy</button>
                        <button type="submit" class="outline danger">Xác nhận lưu trữ</button>
                    </div>
                </form>
            </dialog>
        @endif

        @if ($batch->quantity_available > 0)
            <form method="POST" action="{{ route('admin.batches.adjust', $batch->id) }}" data-testid="batch-adjust-form" data-once style="margin-top: 20px;">
                @csrf
                <h3 style="margin: 0;">Giảm tồn (hỏng, mất)</h3>
                <div class="form-grid">
                    <div>
                        <label for="quantity">Số lượng giảm (tối đa {{ $batch->quantity_available }}) *</label>
                        <input type="number" id="quantity" name="quantity" value="{{ old('quantity') }}" min="1" max="{{ $batch->quantity_available }}" required @error('quantity') aria-invalid="true" aria-describedby="quantity-error" @enderror>
                        @error('quantity')<p class="error" id="quantity-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="reason">Lý do *</label>
                        <input type="text" id="reason" name="reason" value="{{ old('reason') }}" maxlength="255" required @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>
                        @error('reason')<p class="error" id="reason-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="actions" style="justify-content: space-between; align-items: center;">
                    <button type="submit">Giảm tồn</button>
                    @include('admin.batches._delete-controls')
                </div>
            </form>
        @else
            <div class="actions" style="justify-content: flex-end; align-items: center;">
                @include('admin.batches._delete-controls')
            </div>
        @endif
    </section>
    @endif
@endcan
@endsection
