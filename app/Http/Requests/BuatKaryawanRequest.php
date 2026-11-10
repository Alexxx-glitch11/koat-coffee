<?php

namespace App\Http\Requests;

use App\Models\Jabatan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BuatKaryawanRequest extends FormRequest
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
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // ASUMSI A-BARU-2: panjang kata sandi minimal 8 dan maksimal 72 karakter dari config.
        $sandiMin = max(1, (int) config('koat.karyawan.sandi_min', 8));
        $sandiMaks = max($sandiMin, (int) config('koat.karyawan.sandi_maks', 72));

        return [
            'nama' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'jabatan_kode' => [
                'required',
                'string',
                Rule::in([
                    Jabatan::KODE_ADMIN,
                    Jabatan::KODE_MANAJER,
                    Jabatan::KODE_BARISTA,
                    Jabatan::KODE_KASIR,
                ]),
            ],
            'password' => ['required', 'string', 'min:'.$sandiMin, 'max:'.$sandiMaks],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama karyawan wajib diisi.',
            'nama.max' => 'Nama karyawan maksimal 255 karakter.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.max' => 'Alamat email maksimal 255 karakter.',
            'jabatan_kode.required' => 'Pilih jabatan karyawan.',
            'jabatan_kode.in' => 'Jabatan karyawan tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal :min karakter.',
            'password.max' => 'Kata sandi maksimal :max karakter.',
        ];
    }
}
