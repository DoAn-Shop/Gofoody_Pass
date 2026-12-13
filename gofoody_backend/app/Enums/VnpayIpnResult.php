<?php

namespace App\Enums;

// Kết quả xử lý IPN trả cho VNPay. VNPay ngừng gọi lại khi nhận 00 hoặc 02.
enum VnpayIpnResult: string
{
    case Success = '00';
    case OrderNotFound = '01';
    case AlreadyConfirmed = '02';
    case InvalidAmount = '04';
    case InvalidSignature = '97';
    case UnknownError = '99';

    public function message(): string
    {
        return match ($this) {
            self::Success => 'Confirm Success',
            self::OrderNotFound => 'Order not found',
            self::AlreadyConfirmed => 'Order already confirmed',
            self::InvalidAmount => 'Invalid amount',
            self::InvalidSignature => 'Invalid signature',
            self::UnknownError => 'Unknown error',
        };
    }

    /** @return array{RspCode: string, Message: string} */
    public function toResponse(): array
    {
        return ['RspCode' => $this->value, 'Message' => $this->message()];
    }
}
