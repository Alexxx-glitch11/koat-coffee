<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SelesaiAntreanRequest extends FormRequest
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
            'karyawan_id' => ['required', 'integer'],
            'pin' => ['required', 'string', 'max:16'],
        ];
    }

    public function messages(): array
    {
        return [
            'karyawan_id.required' => 'Pilih nama barista pemilik pengerjaan terlebih dahulu.',
            'karyawan_id.integer' => 'Pilihan barista tidak valid.',
            'pin.required' => 'PIN wajib diisi.',
        ];
    }
}
