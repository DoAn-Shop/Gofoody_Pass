{{-- Ô "Trạng thái" trong lịch sử đơn và yêu cầu hỗ trợ: trạng thái mới, dòng nhỏ là trạng thái trước đó nếu có đổi. --}}
<td>
    @include('admin._status-pill', ['status' => $history->to_status])
    @if ($history->from_status && $history->from_status !== $history->to_status)<small>Trước: {{ $history->from_status->label() }}</small>@endif
</td>
