<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * Nhãn hiển thị cho enum, lấy từ lang/{locale}/enums.php
 * (vd. OrderStatus::Delivering → enums.order_status.delivering).
 */
trait HasLabel
{
    public function label(): string
    {
        return __('enums.'.Str::snake(class_basename(static::class)).'.'.$this->value);
    }
}
