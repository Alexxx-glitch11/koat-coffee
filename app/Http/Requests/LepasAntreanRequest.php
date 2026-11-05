<?php

namespace App\Http\Requests;

use App\Models\Jabatan;
use App\Models\Karyawan;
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
        $pengguna = $this->user();
        $penyeliaLogin = $pengguna instanceof Karyawan
            && $pengguna->punyaPeran(Jabatan::KODE_MANAJER, Jabatan::KODE_ADMIN);

        return [
            'alasan' => ['required', 'string', 'max:500'],
            'karyawan_id' => [$penyeliaLogin ? 'nullable' : 'required', 'integer'],
            'pin' => [$penyeliaLogin ? 'nullable' : 'required', 'string', 'max:16'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan lepas wajib diisi.',
            'alasan.max' => 'Alasan terlalu panjang (maksimal 500 karakter).',
            'karyawan_id.required' => 'Pilih nama barista pemilik pengerjaan terlebih dahulu.',
            'karyawan_id.integer' => 'Pilihan barista tidak valid.',
            'pin.required' => 'PIN wajib diisi.',
        ];
    }
}
