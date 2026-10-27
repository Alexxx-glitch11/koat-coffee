<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SimpanShiftRequest extends FormRequest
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
            'nama' => ['required', 'string', 'max:50'],
            'jam_mulai' => ['required', 'date_format:H:i:s'],
            'jam_selesai' => ['required', 'date_format:H:i:s'],
            'toleransi_terlambat_menit' => ['required', 'integer', 'min:0', 'max:180'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Nama shift wajib diisi.',
            'jam_mulai.required' => 'Jam mulai wajib diisi (format HH:MM:SS).',
            'jam_mulai.date_format' => 'Format jam mulai harus HH:MM:SS (contoh 08:00:00).',
            'jam_selesai.required' => 'Jam selesai wajib diisi (format HH:MM:SS).',
            'jam_selesai.date_format' => 'Format jam selesai harus HH:MM:SS (contoh 16:00:00).',
            'toleransi_terlambat_menit.required' => 'Toleransi terlambat wajib diisi.',
            'toleransi_terlambat_menit.integer' => 'Toleransi terlambat harus berupa angka bulat.',
        ];
    }
}
