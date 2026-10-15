<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    // Tabel audit_log hanya punya created_at (append-only). Tanpa baris ini, insert gagal
    // karena Eloquent mencoba mengisi kolom updated_at yang tidak ada.
    public const UPDATED_AT = null;

    protected $table = 'audit_log';

    protected $fillable = [
        'karyawan_id',
        'aksi',
        'model_type',
        'model_id',
        'data_sebelum',
        'data_sesudah',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'data_sebelum' => 'array',
            'data_sesudah' => 'array',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id')->withTrashed();
    }
}