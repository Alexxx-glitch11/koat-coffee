<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GantiOperatorKasirRequest extends FormRequest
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
            'pin' => ['required', 'string', 'min:4', 'max:8'],
        ];
    }

    public function messages(): array
    {
        return [
            'karyawan_id.required' => 'Pilih nama operator kasir.',
            'pin.required' => 'PIN wajib diisi.',
            'pin.min' => 'PIN minimal 4 digit.',
        ];
    }
}
