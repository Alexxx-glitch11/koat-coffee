<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VoidPesananRequest extends FormRequest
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
        // Panjang minimum diputuskan PesananService; di sini hanya memastikan ada teks.
        return [
            'alasan' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan void wajib diisi.',
            'alasan.max' => 'Alasan terlalu panjang (maksimal 500 karakter).',
        ];
    }
}
