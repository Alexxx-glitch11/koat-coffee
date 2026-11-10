<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AturSandiKaryawanRequest extends FormRequest
{
    /**
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        'pin',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        // ASUMSI A-BARU-2: panjang kata sandi minimal 8 dan maksimal 72 karakter dari config.
        $sandiMin = max(1, (int) config('koat.karyawan.sandi_min', 8));
        $sandiMaks = max($sandiMin, (int) config('koat.karyawan.sandi_maks', 72));

        return [
            'password' => ['required', 'string', 'min:'.$sandiMin, 'max:'.$sandiMaks],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal :min karakter.',
            'password.max' => 'Kata sandi baru maksimal :max karakter.',
        ];
    }
}
