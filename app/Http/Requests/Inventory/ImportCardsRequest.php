<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class ImportCardsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'package_id' => ['required', 'integer', 'exists:packages,id'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:' . (int) config('cards.max_import_kilobytes', 10240)],
        ];
    }
}
