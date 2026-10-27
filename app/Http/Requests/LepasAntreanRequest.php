<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LepasAntreanRequest extends FormRequest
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
            'alasan' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan lepas wajib diisi.',
            'alasan.max' => 'Alasan terlalu panjang (maksimal 500 karakter).',
        ];
    }
}
