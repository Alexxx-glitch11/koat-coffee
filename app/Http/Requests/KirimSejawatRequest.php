<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi kiriman penilaian sejawat.
 *
 * Tanggal mulai dan selesai putaran TIDAK diterima dari klien (bila dikirim, diabaikan);
 * rentang tanggal putaran dihitung di server dari PeriodePenilaian dan putaran_ke (R13A-3, A-10).
 */
class KirimSejawatRequest extends FormRequest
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
            'periode_penilaian_id' => ['required', 'integer'],
            'putaran_ke' => ['required', 'integer'],
            'penilai_id' => ['required', 'integer'],
            'dinilai_id' => ['required', 'integer'],
            'skor' => ['required', 'array'],
            'pin' => ['required', 'string', 'max:16'],
        ];
    }

    public function messages(): array
    {
        return [
            'periode_penilaian_id.required' => 'Pilih periode penilaian.',
            'putaran_ke.required' => 'Pilih nomor putaran.',
            'penilai_id.required' => 'Pilih nama penilai.',
            'dinilai_id.required' => 'Pilih rekan yang dinilai.',
            'skor.required' => 'Seluruh butir pertanyaan wajib diisi.',
            // F-30: PIN penilai selalu wajib, termasuk saat pengguna sedang login.
            'pin.required' => 'PIN wajib diisi.',
        ];
    }
}
