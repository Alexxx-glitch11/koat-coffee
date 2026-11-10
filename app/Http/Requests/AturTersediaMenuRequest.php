<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AturTersediaMenuRequest extends FormRequest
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
            'tersedia' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tersedia.required' => 'Status ketersediaan menu wajib dipilih.',
            'tersedia.boolean' => 'Status ketersediaan menu tidak valid.',
        ];
    }
}
