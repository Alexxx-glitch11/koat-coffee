<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IzinPulangAwal extends Model
{
    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_DISETUJUI = 'disetujui';
    public const STATUS_DITOLAK = 'ditolak';

    public const ALASAN_SAKIT = 'sakit';
    public const ALASAN_KELUARGA = 'keluarga';
    public const ALASAN_LAINNYA = 'lainnya';

    protected $table = 'izin_pulang_awal';

    // status, disetujui_oleh, waktu_disetujui, retroaktif: hanya lewat metode persetujuan (forceFill).
    protected $fillable = ['karyawan_id', 'jadwal_kerja_id', 'kategori_alasan', 'keterangan'];

    protected function casts(): array
    {
        return [
            'waktu_disetujui' => 'datetime',
            'retroaktif' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id')->withTrashed();
    }

    public function jadwalKerja(): BelongsTo
    {
        return $this->belongsTo(JadwalKerja::class, 'jadwal_kerja_id');
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'disetujui_oleh')->withTrashed();
    }
}