# Daftar file yang BOLEH disentuh per tugas. Dibaca oleh scripts/dev/periksa-lingkup.ps1.
# Dokumen ini TERKUNCI: agen tidak boleh mengubahnya. Pola memakai -like (tanda * cocok dengan apa saja, termasuk /).
# File - semua file yang boleh dibuat atau diubah.
# TesLamaBolehDiadaptasi - tes LAMA yang boleh disesuaikan (misalnya tanda tangan fungsi berubah). Tidak satu pun
# assertion boleh dihapus atau dilemahkan; skrip akan mencetak baris assertion yang dihapus untuk ditinjau manusia.
@{
    Tugas = @{
        'T13A' = @{
            File = @(
                'app/Http/Controllers/AntreanController.php',
                'app/Http/Requests/LepasAntreanRequest.php',
                'app/Http/Requests/SelesaiAntreanRequest.php',
                'app/Http/Requests/KlaimAntreanRequest.php',
                'resources/views/antrean/*',
                'resources/views/components/kiosk-pin.blade.php',
                'app/Http/Controllers/IzinPulangAwalController.php',
                'resources/views/izin/*',
                'app/Http/Controllers/SejawatKioskController.php',
                'app/Http/Requests/KirimSejawatRequest.php',
                'resources/views/sejawat/*',
                'app/Services/PenilaianSejawatService.php',
                'app/Services/KriteriaManualService.php',
                'app/Http/Controllers/DashboardKinerjaController.php',
                'app/Http/Controllers/PenilaianController.php',
                'resources/views/kinerja/*',
                'resources/views/penilaian/*',
                'app/Exceptions/AturanBisnisException.php',
                'config/koat.php',
                'tests/Feature/*',
                'tests/Konkurensi/jalankan.php',
                'tests/Konkurensi/pekerja.php'
            )
            TesLamaBolehDiadaptasi = @(
                'tests/Feature/AntreanUiTest.php',
                'tests/Feature/IzinDanKategoriUiTest.php',
                'tests/Feature/PenilaianSejawatDanManualTest.php',
                'tests/Feature/PenilaianDssUiTest.php',
                'tests/Konkurensi/jalankan.php',
                'tests/Konkurensi/pekerja.php'
            )
        }
        'T13B' = @{
            File = @(
                'routes/console.php',
                'app/Console/Commands/*',
                'scripts/deploy/*',
                'docs/RUNBOOK_PC_KASIR.md',
                '.env.production.example',
                'app/Services/SawService.php',
                'app/Exceptions/AturanBisnisException.php',
                'resources/views/auth/login.blade.php',
                'config/koat.php',
                'tests/Feature/*'
            )
            TesLamaBolehDiadaptasi = @(
                'tests/Feature/SawServiceTest.php',
                'tests/Feature/PenilaianDssUiTest.php',
                'tests/Feature/DeploymentCommandTest.php'
            )
        }
        'T15' = @{
            File = @(
                'app/Http/Controllers/IzinPulangAwalController.php',
                'app/Http/Controllers/AbsensiKioskController.php',
                'app/Http/Controllers/SejawatKioskController.php',
                'tests/Feature/*'
            )
            TesLamaBolehDiadaptasi = @()
        }
        'T14' = @{
            File = @(
                'app/Console/Commands/*',
                'app/Services/PemasanganService.php',
                'app/Exceptions/AturanBisnisException.php',
                'docs/RUNBOOK_PC_KASIR.md',
                'tests/Feature/*'
            )
            TesLamaBolehDiadaptasi = @()
        }
        'T13C' = @{
            File = @(
                'scripts/deploy/*',
                'docs/RUNBOOK_PC_KASIR.md',
                '.env.production.example',
                'routes/console.php',
                'config/koat.php',
                'app/Console/Commands/*',
                'app/Services/SawService.php',
                'app/Exceptions/AturanBisnisException.php',
                'tests/Feature/*'
            )
            TesLamaBolehDiadaptasi = @(
                'tests/Feature/SawServiceTest.php',
                'tests/Feature/PenilaianDssUiTest.php',
                'tests/Feature/DeploymentCommandTest.php'
            )
        }
        'T10' = @{
            File = @(
                'app/Http/Controllers/RemakeController.php',
                'app/Http/Controllers/AntreanController.php',
                'app/Http/Requests/CatatRemakeRequest.php',
                'resources/views/remake/*',
                'resources/views/antrean/index.blade.php',
                'resources/views/layouts/app.blade.php',
                'routes/web.php',
                'tests/Feature/*'
            )
            TesLamaBolehDiadaptasi = @(
                'tests/Feature/AntreanUiTest.php',
                'tests/Feature/UiFondasiTest.php'
            )
        }
        'T11' = @{
            File = @(
                'app/Services/KaryawanService.php',
                'app/Services/MenuService.php',
                'app/Http/Controllers/AdminKaryawanController.php',
                'app/Http/Controllers/AdminMenuController.php',
                'app/Http/Requests/*Karyawan*',
                'app/Http/Requests/*Menu*',
                'resources/views/admin/karyawan/*',
                'resources/views/admin/menu/*',
                'resources/views/layouts/app.blade.php',
                'routes/web.php',
                'app/Exceptions/AturanBisnisException.php',
                'config/koat.php',
                'database/migrations/*',
                'tests/Feature/*'
            )
            TesLamaBolehDiadaptasi = @(
                'tests/Feature/UiFondasiTest.php'
            )
        }
        'T12' = @{
            File = @(
                'database/seeders/SimulasiSeeder.php',
                'resources/views/layouts/app.blade.php',
                'docs/SIMULASI.md',
                'tests/Feature/*'
            )
            TesLamaBolehDiadaptasi = @()
        }
    }
}
