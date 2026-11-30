<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('products.manage');
    }

    public function rules(): array
    {
        $product = $this->route('product');

        $rules = [
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('products')->ignore($product)],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products')->ignore($product)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'selling_price' => ['required', 'numeric', 'min:0.01', 'max:9999999', 'decimal:0,2'],
            'min_stock_level' => ['required', 'integer', 'min:0', 'max:1000000'],
            'status' => ['required', Rule::in(Product::STATUSES)],
            'tracks_expiry' => ['required', 'boolean'],
            'age_restricted' => ['required', 'boolean'],
        ];

        // Opening stock is only accepted when the product is created. Later
        // changes go through stock movements so that history stays complete.
        if (! $product) {
            $rules['initial_quantity'] = ['nullable', 'integer', 'min:0', 'max:1000000'];
            $rules['batch_code'] = ['nullable', 'string', 'max:60'];
            $rules['expiry_date'] = [
                Rule::requiredIf(fn () => $this->boolean('tracks_expiry') && $this->integer('initial_quantity') > 0),
                'nullable', 'date',
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['sku.regex' => 'The SKU may contain letters, numbers, dots, dashes and underscores only.'];
    }
}
