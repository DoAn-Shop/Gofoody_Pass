<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminList;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class BulkSelectionRequest extends FormRequest
{
    public function rules(): array
    {
        return $this->routeIs('admin.products.*')
            ? ['ids' => ['required', 'array', 'max:20'], 'ids.*' => ['required', 'integer', 'min:1']]
                + ($this->routeIs('admin.products.bulk-visibility') ? ['is_active' => ['required', 'in:0']] : [])
            : [
                'batches' => ['required', 'array', 'max:20', fn ($field, $value, $fail) => array_filter(array_keys((array) $value), is_string(...)) && $fail('')],
                'batches.*' => ['required', 'integer', 'min:0'],
            ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $list = $this->routeIs('admin.products.*') ? 'admin.products.index' : 'admin.batches.index';

        throw ValidationException::withMessages(['bulk' => __('api.bulk.invalid')])->redirectTo(AdminList::url($list));
    }
}
