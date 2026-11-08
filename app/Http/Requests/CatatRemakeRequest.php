<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CatatRemakeRequest extends FormRequest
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
        // Disalin apa adanya dari LepasAntreanRequest; panjang minimum diputuskan di RemakeService::catat.
        return [
            'alasan' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan remake wajib diisi.',
            'alasan.max' => 'Alasan terlalu panjang (maksimal 500 karakter).',
        ];
    }
}
