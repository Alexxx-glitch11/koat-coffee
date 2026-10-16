<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\AuditLog;
use App\Models\Karyawan;
use App\Services\PinService;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class PinServiceTest extends TestCase
{
    use MembuatData;

    private PinService $pin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pin = app(PinService::class);
    }

    private function maks(): int
    {
        return (int) config('koat.pin.maks_percobaan');
    }

    private function kunciMenit(): int
    {
        return (int) config('koat.pin.kunci_menit');
    }

    private function baristaDenganPin(string $pin = '1234'): Karyawan
    {
        $barista = $this->buatKaryawan('barista');
        $this->pin->atur($barista, $pin);

        return $barista->fresh();
    }

    /**
     * Salah PIN sampai terkunci. Percobaan terakhir melempar pin_terkunci.
     */
    private function kunci(Karyawan $barista): void
    {
        for ($i = 1; $i < $this->maks(); $i++) {
            $this->assertFalse($this->pin->verifikasi($barista, '0000'));
        }

        $this->harapkanAturanBisnis(
            AturanBisnisException::PIN_TERKUNCI,
            fn () => $this->pin->verifikasi($barista, '0000')
        );
    }

    public function test_atur_menyimpan_hash_dan_mereset_penghitung(): void
    {
        $barista = $this->buatKaryawan('barista', [
            'pin_attempts' => 3,
            'pin_locked_until' => now()->addMinutes(10),
        ]);

        $this->pin->atur($barista, '482916');

        $segar = $barista->fresh();
        $this->assertNotSame('482916', $segar->pin_hash);
        $this->assertTrue(Hash::check('482916', $segar->pin_hash));
        $this->assertSame(0, $segar->pin_attempts);
        $this->assertNull($segar->pin_locked_until);
    }

    public function test_atur_menolak_format_tidak_valid(): void
    {
        $barista = $this->buatKaryawan('barista');

        foreach (['', '123', '1234567', 'abcd', '12 34', ' 1234', "1234\n", '12.4'] as $buruk) {
            $this->harapkanAturanBisnis(
                AturanBisnisException::PIN_TIDAK_VALID,
                fn () => $this->pin->atur($barista, $buruk)
            );
        }

        $this->assertNull($barista->fresh()->pin_hash);
    }

    public function test_verifikasi_pin_benar_mengembalikan_true(): void
    {
        $barista = $this->baristaDenganPin('1234');

        $this->assertTrue($this->pin->verifikasi($barista, '1234'));
        $this->assertSame(0, $barista->fresh()->pin_attempts);
    }

    public function test_pin_salah_mengembalikan_false_dan_menambah_penghitung(): void
    {
        $barista = $this->baristaDenganPin('1234');

        $this->assertFalse($this->pin->verifikasi($barista, '9999'));
        $this->assertSame(1, $barista->fresh()->pin_attempts);

        $this->assertFalse($this->pin->verifikasi($barista, '9999'));
        $this->assertSame(2, $barista->fresh()->pin_attempts);
    }

    public function test_pin_benar_mereset_penghitung_salah(): void
    {
        $barista = $this->baristaDenganPin('1234');

        $this->pin->verifikasi($barista, '9999');
        $this->pin->verifikasi($barista, '9999');
        $this->assertTrue($this->pin->verifikasi($barista, '1234'));

        $this->assertSame(0, $barista->fresh()->pin_attempts);
    }

    public function test_terkunci_pada_percobaan_terakhir_lalu_menolak_pin_benar(): void
    {
        $barista = $this->baristaDenganPin('1234');

        $this->kunci($barista);

        // PIN yang benar pun ditolak selama terkunci.
        $this->harapkanAturanBisnis(
            AturanBisnisException::PIN_TERKUNCI,
            fn () => $this->pin->verifikasi($barista, '1234')
        );

        $segar = $barista->fresh();
        $this->assertSame(0, $segar->pin_attempts);
        $this->assertTrue($segar->pin_locked_until->isFuture());
    }

    public function test_percobaan_saat_terkunci_tidak_menambah_penghitung_atau_memperpanjang_kunci(): void
    {
        $barista = $this->baristaDenganPin('1234');
        $this->kunci($barista);
        $sampai = $barista->fresh()->pin_locked_until;

        $this->travelTo(now()->addMinute());

        $this->harapkanAturanBisnis(
            AturanBisnisException::PIN_TERKUNCI,
            fn () => $this->pin->verifikasi($barista, '0000')
        );

        $segar = $barista->fresh();
        $this->assertSame(0, $segar->pin_attempts);
        $this->assertTrue($segar->pin_locked_until->equalTo($sampai));
    }

    public function test_kunci_berakhir_dan_penghitung_mulai_dari_awal(): void
    {
        $barista = $this->baristaDenganPin('1234');
        $this->kunci($barista);

        $this->travelTo(now()->addMinutes($this->kunciMenit() + 1));

        $this->assertFalse($this->pin->verifikasi($barista, '0000'));
        $this->assertSame(1, $barista->fresh()->pin_attempts);

        $this->assertTrue($this->pin->verifikasi($barista, '1234'));

        $segar = $barista->fresh();
        $this->assertSame(0, $segar->pin_attempts);
        $this->assertNull($segar->pin_locked_until);
    }

    public function test_tanpa_pin_ditolak_tanpa_mengubah_penghitung(): void
    {
        $barista = $this->buatKaryawan('barista');

        $this->harapkanAturanBisnis(
            AturanBisnisException::PIN_BELUM_DIATUR,
            fn () => $this->pin->verifikasi($barista, '1234')
        );

        $this->assertSame(0, $barista->fresh()->pin_attempts);
    }

    public function test_karyawan_nonaktif_ditolak(): void
    {
        $barista = $this->baristaDenganPin('1234');
        $barista->forceFill(['is_active' => false])->save();

        $this->harapkanAturanBisnis(
            AturanBisnisException::KARYAWAN_TIDAK_AKTIF,
            fn () => $this->pin->verifikasi($barista, '1234')
        );
    }

    public function test_audit_mencatat_kegagalan_tanpa_membocorkan_pin(): void
    {
        $admin = $this->buatKaryawan('admin');
        $barista = $this->buatKaryawan('barista');

        $this->pin->atur($barista, '735194', $admin);

        $this->assertSame(
            $admin->id,
            AuditLog::where('aksi', 'pin.atur')->firstOrFail()->karyawan_id
        );

        $this->kunci($barista->fresh());

        $this->assertSame($this->maks() - 1, AuditLog::where('aksi', 'pin.salah')->count());
        $this->assertSame(1, AuditLog::where('aksi', 'pin.terkunci')->count());

        $semua = json_encode(AuditLog::all()->toArray());
        $this->assertStringNotContainsString('735194', $semua);
        $this->assertStringNotContainsString('$2y$', $semua);
    }
}