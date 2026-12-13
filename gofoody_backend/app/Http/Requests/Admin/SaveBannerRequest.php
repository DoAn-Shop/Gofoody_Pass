<?php

namespace App\Http\Requests\Admin;

use App\Services\Media\CloudinaryService;
use App\Services\Settings\HomeBannerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Thêm/sửa banner trang chủ. Đích chỉ là danh mục/sản phẩm đang bán, "đang giảm giá" hoặc không bấm:
// không nhận URL ngoài. Ảnh cùng giới hạn với ảnh sản phẩm/danh mục. version chống ghi đè khi 2 Admin cùng sửa.
class SaveBannerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['title_vi', 'title_en', 'subtitle_vi', 'subtitle_en'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field)) === '' ? null : trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        $type = $this->input('target_type');

        return [
            'version' => ['required', 'string', 'size:40'],
            'title_vi' => ['required', 'string', 'max:80'],
            'title_en' => ['nullable', 'string', 'max:80'],
            'subtitle_vi' => ['nullable', 'string', 'max:120', 'required_with:subtitle_en'],
            'subtitle_en' => ['nullable', 'string', 'max:120'],
            'target_type' => ['required', Rule::in(HomeBannerService::TARGETS)],
            'target_id' => match ($type) {
                'category' => ['required', 'integer', 'min:1', Rule::exists('categories', 'id')->whereNull('deleted_at')->where('is_active', true)],
                'product' => ['required', 'integer', 'min:1', Rule::exists('products', 'id')->whereNull('deleted_at')->where('is_active', true)],
                default => ['nullable'],
            },
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.CloudinaryService::MAX_MB * 1024],
            'remove_image' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'version.*' => 'Phiên chỉnh sửa không hợp lệ, hãy tải lại trang.',
            'subtitle_vi.required_with' => 'Có phụ đề tiếng Anh thì phải có phụ đề tiếng Việt.',
            'target_id.exists' => 'Đích không tồn tại hoặc đang ẩn/ngừng bán.',
        ];
    }

    public function attributes(): array
    {
        return [
            'title_vi' => 'tiêu đề (tiếng Việt)',
            'title_en' => 'tiêu đề (tiếng Anh)',
            'subtitle_vi' => 'phụ đề (tiếng Việt)',
            'subtitle_en' => 'phụ đề (tiếng Anh)',
            'target_type' => 'loại đích',
            'target_id' => 'đích',
            'image' => 'ảnh',
        ];
    }
}
