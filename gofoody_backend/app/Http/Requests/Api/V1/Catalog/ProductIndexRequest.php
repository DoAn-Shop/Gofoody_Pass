<?php

namespace App\Http\Requests\Api\V1\Catalog;

use Illuminate\Foundation\Http\FormRequest;

// GET /products. Query string nên boolean đến dạng chuỗi "true"/"false"/"1"/"0".
class ProductIndexRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['on_sale', 'in_stock'] as $key) {
            if ($this->has($key)) {
                $bool = filter_var($this->input($key), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                // Không hiểu được thì giữ nguyên để rule boolean báo 422
                $this->merge([$key => $bool ?? $this->input($key)]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'min_price' => ['nullable', 'integer', 'min:0'],
            // gte chỉ khi có min_price: gte so với trường rỗng sẽ báo lỗi sai
            'max_price' => ['nullable', 'integer', 'min:0', ...($this->filled('min_price') ? ['gte:min_price'] : [])],
            'on_sale' => ['nullable', 'boolean'],
            'in_stock' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:relevance,newest,price_asc,price_desc,best_selling,rating'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
