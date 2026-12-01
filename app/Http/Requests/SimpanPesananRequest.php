<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Hanya bentuk input. Aturan bisnis (menu tersedia, batas jumlah, nomor meja, pesanan kosong)
 * tetap diputuskan PesananService supaya satu sumber kebenaran.
 */
class SimpanPesananRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Otorisasi peran di middleware route dan di PesananService.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array'],
            'items.*.menu_id' => ['required', 'integer'],
            // Nol berarti "tidak dipesan"; selebihnya divalidasi ulang oleh service.
            'items.*.jumlah' => ['nullable', 'integer', 'min:0'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
            'nomor_meja' => ['nullable', 'integer'],
            'nama_pembeli' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Pilih minimal satu menu.',
            'items.*.jumlah.integer' => 'Jumlah harus berupa angka bulat.',
            'items.*.jumlah.min' => 'Jumlah tidak boleh negatif.',
            'nomor_meja.integer' => 'Nomor meja harus berupa angka.',
        ];
    }
}
