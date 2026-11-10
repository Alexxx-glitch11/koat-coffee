<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AturPinKaryawanRequest extends FormRequest
{
    /**
     * Jangan pernah menyimpan kembali PIN atau kata sandi ke sesi flash input lama.
     *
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
     * Format 4 sampai 6 digit angka ditegakkan oleh PinService::atur().
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'pin' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin.required' => 'PIN wajib diisi.',
            'pin.string' => 'PIN harus berupa teks angka.',
        ];
    }
}
