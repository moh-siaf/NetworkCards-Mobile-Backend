<?php

namespace App\Http\Requests\Wallet;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWithdrawalRequest extends FormRequest
{
    public function authorize(): bool { return $this->user() !== null; }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:' . config('wallet.minimum_withdrawal'), 'max:1000000000000'],
            'provider' => ['required', 'string', 'max:40', Rule::in(config('wallet.withdrawal_providers', []))],
            'destination' => ['required', 'string', 'min:4', 'max:500'],
        ];
    }
}
