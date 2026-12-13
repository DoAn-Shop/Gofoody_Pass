<?php

namespace App\Http\Resources;

use App\Models\SupportRequestHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Yêu cầu hỗ trợ phía khách. Cần nạp order; chi tiết nạp thêm histories. Không lộ tên nhân viên và mã đối chiếu nội bộ.
class SupportRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'order_code' => $this->order?->code,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'content' => $this->content,
            'status' => $this->status->value,
            'status_label' => $this->statusLabel(),
            'resolution_note' => $this->resolution_note,
            // Chỉ có khi nhân viên đã xác nhận đã chuyển tiền thủ công, không phải VNPay tự hoàn.
            'refund' => $this->refund_amount === null ? null : [
                'amount' => $this->refund_amount,
                'method' => $this->refund_method?->value,
                'method_label' => $this->refund_method?->label(),
                'manual' => true,
            ],
            'history' => $this->whenLoaded('histories', fn () => $this->histories->map(fn (SupportRequestHistory $h) => [
                'status' => $h->to_status->value,
                'label' => $h->to_status->label(),
                'at' => $h->created_at->toIso8601String(),
                'note' => $h->note,
                'refund_amount' => $h->refund_amount,
            ])->all()),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
