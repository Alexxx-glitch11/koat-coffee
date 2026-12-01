<?php

namespace App\Http\Requests;

use App\Services\MenuService;
use Illuminate\Foundation\Http\FormRequest;

class SimpanMenuRequest extends FormRequest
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
            'nama' => ['required', 'string', 'max:255'],
            'kategori' => ['required', 'string', 'max:255'],
            'stasiun' => ['nullable', 'string', 'in:bar,kitchen'],
            'harga' => ['required', 'integer', 'min:1', 'max:'.MenuService::MAKS_HARGA, 'regex:/^\d+\z/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama menu wajib diisi.',
            'nama.max' => 'Nama menu maksimal 255 karakter.',
            'kategori.required' => 'Kategori menu wajib diisi.',
            'kategori.max' => 'Kategori menu maksimal 255 karakter.',
            'harga.required' => 'Harga menu wajib diisi.',
            'harga.integer' => 'Harga menu harus berupa bilangan bulat.',
            'harga.min' => 'Harga menu harus lebih besar dari 0.',
            'harga.max' => 'Harga menu melebihi batas maksimum.',
            'harga.regex' => 'Harga menu harus berupa bilangan bulat positif tanpa desimal.',
        ];
    }
}
