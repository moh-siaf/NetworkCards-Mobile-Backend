<?php

namespace App\Http\Requests\Network;

use Illuminate\Foundation\Http\FormRequest;

class StoreNetworkRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
