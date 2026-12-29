<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMinStockAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'min_stock_alert' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return [
            'min_stock_alert.required' => 'Batas minimum stok wajib diisi.',
            'min_stock_alert.integer' => 'Batas minimum stok harus berupa bilangan bulat.',
            'min_stock_alert.min' => 'Batas minimum stok minimal 0.',
            'min_stock_alert.max' => 'Batas minimum stok maksimal 100.000.',
        ];
    }
}
