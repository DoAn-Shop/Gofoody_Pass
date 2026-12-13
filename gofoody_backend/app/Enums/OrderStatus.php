<?php

namespace App\Enums;

enum OrderStatus: string
{
    use HasLabel;

    case PendingPayment = 'pending_payment';
    case PendingConfirmation = 'pending_confirmation';
    case PaymentFailed = 'payment_failed';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case ReadyForDelivery = 'ready_for_delivery';
    case AssignedToShipper = 'assigned_to_shipper';
    case ShipperReceived = 'shipper_received';
    case Delivering = 'delivering';
    case Delivered = 'delivered';
    case DeliveryFailed = 'delivery_failed';
    case RedeliveryRequested = 'redelivery_requested';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    // Nhóm lọc GET /orders: delivered còn chờ khách xác nhận nên thuộc active; payment_failed coi như đã hủy.
    // 5 tab app pending_payment/processing/shipping/completed/cancelled phủ đủ 14 case, không giao nhau.
    public static function group(string $group): array
    {
        return match ($group) {
            'pending_payment' => [self::PendingPayment],
            'processing' => [self::PendingConfirmation, self::Confirmed, self::Preparing, self::ReadyForDelivery, self::AssignedToShipper],
            'shipping' => [self::ShipperReceived, self::Delivering, self::Delivered, self::DeliveryFailed, self::RedeliveryRequested],
            'completed' => [self::Completed],
            'cancelled' => [self::Cancelled, self::PaymentFailed],
            'active' => array_values(array_filter(self::cases(), fn (self $s) => ! in_array($s, [self::Completed, self::Cancelled, self::PaymentFailed], true))),
            default => throw new \InvalidArgumentException("Nhóm trạng thái không hợp lệ: {$group}"),
        };
    }
}
