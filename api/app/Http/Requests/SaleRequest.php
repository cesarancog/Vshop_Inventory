<?php

namespace App\Http\Requests;

use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('sales.create');
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'discount' => ['nullable', 'array'],
            'discount.type' => ['required_with:discount', Rule::in(['percent', 'amount'])],
            'discount.value' => ['required_with:discount', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'discount.reason' => ['nullable', 'string', 'max:255'],
            'payments' => ['required', 'array', 'min:1', 'max:5'],
            'payments.*.method' => ['required', Rule::in(Payment::METHODS)],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01', 'max:99999999', 'decimal:0,2'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'age_verification' => ['nullable', 'array'],
            'age_verification.date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'age_verification.id_type' => ['nullable', Rule::in(config('vshop.id_types'))],
            'age_verification.confirmed' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
