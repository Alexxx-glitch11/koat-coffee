<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Karyawan;
use App\Services\AuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class AuditServiceTest extends TestCase
{
    use MembuatData;

    public function test_mencatat_pelaku_model_dan_data(): void
    {
        $admin = $this->buatKaryawan('admin');
        $target = $this->buatKaryawan('barista');

        $this->actingAs($admin);
        $log = AuditService::catat('karyawan.ubah_jabatan', $target, ['jabatan_id' => 1], ['jabatan_id' => 2]);

        $baris = AuditLog::findOrFail($log->id);

        $this->assertSame($admin->id, $baris->karyawan_id);
        $this->assertSame('karyawan.ubah_jabatan', $baris->aksi);
        $this->assertSame(Karyawan::class, $baris->model_type);
        $this->assertSame($target->id, $baris->model_id);
        $this->assertEquals(['jabatan_id' => 1], $baris->data_sebelum);
        $this->assertEquals(['jabatan_id' => 2], $baris->data_sesudah);
    }

    public function test_menyamarkan_kolom_sensitif_termasuk_bersarang(): void
    {
        AuditService::catat(
            'uji.sensor',
            null,
            ['password' => 'rahasia', 'nama' => 'A'],
            ['pin_hash' => 'x', 'bersarang' => ['remember_token' => 'y', 'aman' => 1]]
        );

        $baris = AuditLog::latest('id')->firstOrFail();

        // assertEquals: MySQL mengurutkan ulang kunci JSON, jadi urutan kunci tidak boleh dibandingkan.
        $this->assertEquals(['password' => '[DISAMARKAN]', 'nama' => 'A'], $baris->data_sebelum);
        $this->assertEquals(
            ['pin_hash' => '[DISAMARKAN]', 'bersarang' => ['remember_token' => '[DISAMARKAN]', 'aman' => 1]],
            $baris->data_sesudah
        );
    }

    public function test_aksi_sistem_tanpa_pelaku(): void
    {
        $log = AuditService::catat('sistem.uji');

        $this->assertNull($log->karyawan_id);
        $this->assertNull(AuditLog::findOrFail($log->id)->karyawan_id);
    }

    public function test_created_at_disimpan_dalam_waktu_asia_jakarta(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        $log = AuditService::catat('uji.waktu');
        $mentah = DB::table('audit_log')->where('id', $log->id)->value('created_at');

        $selisih = abs(Carbon::parse($mentah, 'Asia/Jakarta')->diffInSeconds(now(), false));

        // Jika tersimpan sebagai UTC, selisihnya sekitar 25200 detik (7 jam).
        $this->assertLessThan(60, $selisih);
    }

    public function test_tidak_punya_kolom_updated_at(): void
    {
        $log = AuditService::catat('uji.kolom');

        $this->assertArrayNotHasKey('updated_at', AuditLog::findOrFail($log->id)->getAttributes());
    }
}