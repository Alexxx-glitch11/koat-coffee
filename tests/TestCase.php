<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * Pengaman: RefreshDatabase menjalankan migrate:fresh (menghapus semua tabel).
     * Hook ini berjalan SEBELUM itu dan menolak database yang bukan database uji.
     */
    protected function beforeRefreshingDatabase(): void
    {
        $nama = (string) DB::connection()->getDatabaseName();

        if (! str_ends_with($nama, '_test')) {
            throw new RuntimeException(
                "Pengaman: database uji harus berakhiran _test, tetapi terhubung ke [{$nama}]. "
                .'Uji dihentikan sebelum menyentuh data.'
            );
        }
    }
}