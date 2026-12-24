@extends('admin.layout')

@section('title', 'Lô '.$batch->batch_code)

@php
    $sellable = $batch->isSellable() ? $batch->quantity_available : 0;
    $canLock = in_array($batch->status, [\App\Enums\BatchStatus::Active, \App\Enums\BatchStatus::SoldOut], true);
    $canUnlock = $batch->status === \App\Enums\BatchStatus::Locked;
    $hasActions = auth()->user()->can('admin') && $batch->status !== \App\Enums\BatchStatus::Archived; // không có cột phụ thì nội dung chính trải hết chiều ngang
@endphp

@section('content')
<div class="page">
    <div class="page-head">
        <div class="page-title">
            <p class="back">@include('admin._back', ['home' => 'admin.batches.index'])</p>
            <h1>Lô {{ $batch->batch_code }}</h1>
            <div>@include('admin.batches._status')</div>
        </div>
        <a href="{{ route('admin.stock-movements.index', ['batch_id' => $batch->id]) }}" class="btn-outline" data-testid="batch-movements-link">Xem lịch sử kho của lô</a>
    </div>

    <div class="cols">
        <div>
            <section class="card" data-testid="batch-quantities">
                <h2>Số lượng</h2>
                <dl class="stats">
                    <div><dt>Khả dụng để bán</dt><dd data-testid="qty-sellable">{{ $sellable }}</dd></div>
                    <div><dt>Còn trong kho</dt><dd data-testid="qty-available">{{ $batch->quantity_available }}</dd></div>
                    <div><dt>Đang giữ</dt><dd data-testid="qty-reserved">{{ $batch->quantity_reserved }}</dd></div>
                    <div><dt>Đã bán</dt><dd data-testid="qty-sold">{{ $batch->quantity_sold }}</dd></div>
                    <div><dt>Nhập</dt><dd>{{ $batch->quantity_imported }}</dd></div>
                    <div><dt>Điều chỉnh</dt><dd>{{ $batch->quantity_adjusted }}</dd></div>
                </dl>
            </section>

            <section class="card" data-testid="batch-info">
                <h2>Thông tin lô</h2>
                <dl class="info">
                    <div class="wide"><dt>Sản phẩm</dt><dd>{{ $batch->product->name_vi }} ({{ $batch->product->sku }}){{ $batch->product->trashed() ? ' – đã xóa' : ($batch->product->is_active ? '' : ' – đang ẩn') }}</dd></div>
                    <div><dt>Hạn sử dụng</dt><dd>{{ $batch->exp_date->format('d/m/Y') }}</dd></div>
                    @if ($batch->mfg_date)<div><dt>Ngày sản xuất</dt><dd>{{ $batch->mfg_date->format('d/m/Y') }}</dd></div>@endif
                    <div><dt>Ngày nhập</dt><dd>{{ $batch->imported_at->format('d/m/Y') }}</dd></div>
                    <div><dt>Người nhập</dt><dd>{{ $batch->importer?->name ?? '—' }}</dd></div>
                    @if ($batch->import_price !== null)<div><dt>Giá nhập</dt><dd>{{ \App\Support\Money::vnd($batch->import_price) }}</dd></div>@endif
                    @if ($batch->note)<div class="wide"><dt>Ghi chú</dt><dd>{{ $batch->note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card" data-testid="held-orders">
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
                                        <td><a href="{{ route('admin.orders.show', [$held->order_id, 'list' => \App\Support\AdminList::source('admin.batches.index')]) }}">{{ $held->code }}</a></td>
                                        <td>@include('admin._status-pill', ['status' => \App\Enums\OrderStatus::from($held->order_status)])</td>
                                        <td class="num">{{ $held->held_quantity }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        @if ($hasActions)
            <section class="card" data-testid="batch-admin-actions">
                <h2>Thao tác</h2>
                <div class="stack">
                    @if ($canLock)
                        <form method="POST" action="{{ route('admin.batches.lock', $batch->id) }}" data-testid="batch-lock-form">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="outline">Khóa lô</button>
                        </form>
                    @elseif ($canUnlock)
                        <form method="POST" action="{{ route('admin.batches.unlock', $batch->id) }}" data-testid="batch-unlock-form">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="outline">Mở khóa lô</button>
                        </form>
                    @endif

                    @if ($batch->quantity_available > 0)
                        <form method="POST" action="{{ route('admin.batches.adjust', $batch->id) }}" data-testid="batch-adjust-form" data-once>
                            @csrf
                            <div class="fields">
                                <h3>Giảm tồn (hỏng, mất)</h3>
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
                                <button type="submit">Giảm tồn</button>
                            </div>
                        </form>
                    @endif

                    @include('admin.batches._delete-controls')
                </div>
                {{-- Hộp xác nhận lưu trữ nằm ngoài form Giảm tồn vì không lồng form. --}}
                @if ($archiveBlocker === null)

                    <dialog id="batch-archive-dialog" aria-labelledby="batch-archive-title" data-testid="batch-archive-dialog">
                        <form id="batch-delete-form" method="POST" action="{{ route('admin.batches.destroy', $batch->id) }}" data-testid="batch-delete-form" data-once>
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
            </section>
        @endif
    </div>
</div>
@endsection
