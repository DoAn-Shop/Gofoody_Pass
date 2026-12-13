<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST, PUT /admin/products. SKU unique tính cả SP đã xóa mềm. Khóa unit_id khi đã có lô do AdminProductService kiểm trong khóa dòng.
class SaveProductRequest extends FormRequest
{
    private const DATETIME = 'date_format:Y-m-d\TH:i';

    public function rules(): array
    {
        $id = $this->route('product');
        // Danh mục đã xóa mềm không chọn mới được, nhưng SP đang thuộc nó vẫn sửa được các trường khác.
        $currentCategory = $id ? Product::withTrashed()->whereKey($id)->value('category_id') : null;

        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $currentCategory))],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'sku' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', Rule::unique('products', 'sku')->ignore($id)],
            'name_vi' => ['required', 'string', 'max:200'],
            'name_en' => ['nullable', 'string', 'max:200'],
            'description_vi' => ['nullable', 'string', 'max:5000'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'sale_price' => ['nullable', 'integer', 'min:1', 'lt:price'],
            'sale_start_at' => ['nullable', self::DATETIME],
            'sale_end_at' => ['nullable', self::DATETIME, 'after:sale_start_at'],
            'tags' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return [
            'unit_id' => 'đơn vị', 'sku' => 'SKU', 'name_vi' => 'tên tiếng Việt', 'name_en' => 'tên tiếng Anh',
            'description_vi' => 'mô tả tiếng Việt', 'description_en' => 'mô tả tiếng Anh', 'price' => 'giá bán',
            'sale_price' => 'giá khuyến mãi', 'sale_start_at' => 'thời điểm bắt đầu khuyến mãi', 'sale_end_at' => 'thời điểm kết thúc khuyến mãi', 'tags' => 'thẻ',
        ];
    }

    public function messages(): array
    {
        return ['sku.regex' => 'SKU chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang, gạch dưới và bắt đầu bằng chữ hoặc số.'];
    }
}
