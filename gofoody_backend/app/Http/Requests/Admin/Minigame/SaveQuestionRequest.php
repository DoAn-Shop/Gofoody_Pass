<?php

namespace App\Http\Requests\Admin\Minigame;

use Illuminate\Foundation\Http\FormRequest;

// Câu hỏi "Thử tài đầu bếp": đúng 4 phương án khác nhau (một thông báo trùng), đáp án đúng 0..3 (thông báo không lộ chỉ số).
class SaveQuestionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $options = $this->input('options');
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'options' => is_array($options) ? array_map(fn ($o) => is_string($o) ? trim($o) : $o, array_values($options)) : $options,
        ]);
    }

    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:255'],
            'options' => ['required', 'array', 'list', 'size:4', function (string $attribute, mixed $value, \Closure $fail) {
                // Kiểm trùng ở cấp mảng để chỉ hiện một thông báo (distinct trên options.* báo lỗi cho từng ô trùng).
                if (! is_array($value)) {
                    return; // lỗi kiểu do rule array báo
                }
                $norm = array_map(fn ($o) => is_string($o) ? mb_strtolower($o) : (is_scalar($o) ? (string) $o : json_encode($o)), $value);
                $norm = array_filter($norm, fn ($o) => $o !== ''); // ô trống đã có lỗi required riêng
                if (count(array_unique($norm)) !== count($norm)) {
                    $fail('Bốn phương án phải khác nhau.');
                }
            }],
            'options.*' => ['required', 'string', 'max:100'],
            'correct_index' => ['required', 'integer', 'between:0,3'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        $pick = 'Vui lòng chọn một trong bốn đáp án.';

        return ['correct_index.required' => $pick, 'correct_index.integer' => $pick, 'correct_index.between' => $pick];
    }

    public function attributes(): array
    {
        return ['question' => 'câu hỏi', 'options' => 'phương án', 'options.*' => 'phương án', 'correct_index' => 'đáp án đúng'];
    }
}
