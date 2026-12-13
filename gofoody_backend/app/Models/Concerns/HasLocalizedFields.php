<?php

namespace App\Models\Concerns;

// Trả bản _en khi locale là en và có dữ liệu, ngược lại bản _vi.
trait HasLocalizedFields
{
    public function localized(string $field): ?string
    {
        $en = app()->getLocale() === 'en' ? $this->{$field.'_en'} : null;

        return $en ?: $this->{$field.'_vi'};
    }
}
