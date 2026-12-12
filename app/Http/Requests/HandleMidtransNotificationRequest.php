<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HandleMidtransNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'string', 'max:50'],
            'status_code' => ['required', 'string', 'max:10'],
            'gross_amount' => ['required', 'string', 'regex:/\A\d+(?:\.\d{1,2})?\z/'],
            'signature_key' => ['required', 'string', 'size:128', 'regex:/\A[a-f0-9]{128}\z/i'],
            'transaction_status' => ['required', 'string', 'max:30'],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'payment_type' => ['nullable', 'string', 'max:50'],
            'fraud_status' => ['nullable', 'string', 'max:30'],
        ];
    }
}
