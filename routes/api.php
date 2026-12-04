<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BeritaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DonasiController;
use App\Http\Controllers\JurnalController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\MustahikController;
use App\Http\Controllers\MuzakkiAccountController;
use App\Http\Controllers\MuzakkiController;
use App\Http\Controllers\MuzakkiExportController;
use App\Http\Controllers\PegawaiController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PengurusController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\TagihanController;
use App\Http\Controllers\TransaksiController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ZakatAgreementController;
use Illuminate\Support\Facades\Route;

// ——————————————————————————————————
// Public: Halaman Utama & Layanan Publik (tanpa auth)
// ——————————————————————————————————
Route::get('/public/pengaturan', [PengaturanController::class, 'publicAll']);
Route::get('/public/pengaturan/{key}', [PengaturanController::class, 'publicShow']);
Route::get('/public/pengurus', [PengurusController::class, 'publicList']);
Route::get('/public/program', [ProgramController::class, 'publicList']);
Route::get('/public/program/{idOrSlug}', [ProgramController::class, 'publicDetail']);
Route::get('/public/laporan', [LaporanController::class, 'publicReport']);
Route::get('/public/berita', [BeritaController::class, 'publicList']);
Route::get('/public/berita/{idOrSlug}', [BeritaController::class, 'publicDetail']);
Route::get('/public/muzakki', [MuzakkiController::class, 'publicList']);

Route::middleware('throttle:20,1')->group(function () {
    Route::post('/public/pegawai/lookup', [PegawaiController::class, 'publicLookup']);
    Route::post('/public/muzakki/lookup', [MuzakkiController::class, 'publicLookup']);
    Route::post('/public/muzakki/register', [MuzakkiController::class, 'publicRegister']);
    Route::post('/public/zakat-request', [ZakatAgreementController::class, 'publicStore']);
    Route::post('/donasi', [DonasiController::class, 'store']);
    Route::post('/muzakki/login', [MuzakkiAccountController::class, 'login']);
    Route::post('/auth/login', [AuthController::class, 'login']);
});

// ——————————————————————————————————
// Protected Routes (Sanctum)
// ——————————————————————————————————
Route::middleware('auth:sanctum')->group(function () {
    // Auth common (Admin / Operator / Muzakki)
    Route::prefix('auth')->group(function () {
        Route::post('/logout',  [AuthController::class, 'logout']);
        Route::get('/me',       [AuthController::class, 'me']);
        Route::put('/profile',  [AuthController::class, 'updateProfile']);
        Route::put('/password', [AuthController::class, 'updatePassword']);
    });

    // ——————————————————————————————
    // Portal Muzakki (khusus role: muzakki)
    // ——————————————————————————————
    Route::middleware('role:muzakki')->prefix('muzakki')->group(function () {
        Route::post('/set-password', [MuzakkiAccountController::class, 'setPassword']);
        Route::get('/dashboard',     [MuzakkiAccountController::class, 'dashboard']);
        Route::get('/profile',       [MuzakkiAccountController::class, 'profile']);
        Route::put('/profile',       [MuzakkiAccountController::class, 'updateProfile']);
        Route::put('/password',      [MuzakkiAccountController::class, 'updatePassword']);
        Route::get('/transaksi',     [MuzakkiAccountController::class, 'transaksiList']);
        Route::post('/bayar',        [MuzakkiAccountController::class, 'bayarZakat']);
    });

    // ——————————————————————————————
    // Dashboard & Manajemen (khusus administrator & operator)
    // ——————————————————————————————
    Route::middleware('role:administrator,operator')->group(function () {
        Route::post('/muzakki/create-account', [MuzakkiAccountController::class, 'createAccount']);

        // Dashboard Routes
        Route::prefix('dashboard')->group(function () {
            Route::get('/all',            [DashboardController::class, 'all']);
            Route::get('/stats',          [DashboardController::class, 'stats']);
            Route::get('/ringkasan-dana', [DashboardController::class, 'ringkasanDana']);
            Route::get('/grafik',         [DashboardController::class, 'grafik']);
            Route::get('/program-aktif',  [DashboardController::class, 'programAktif']);
        });

        // Transaksi terbaru (summary widget)
        Route::get('/transaksi', [DashboardController::class, 'transaksiTerbaru']);

        // Muzakki Routes
        Route::get('/muzakki/export',       [MuzakkiExportController::class, 'export']);
        Route::get('/muzakki/options',      [MuzakkiController::class, 'options']);
        Route::get('/muzakki',              [MuzakkiController::class, 'index']);
        Route::post('/muzakki',             [MuzakkiController::class, 'store']);
        Route::put('/muzakki/{muzakki}',    [MuzakkiController::class, 'update']);
        Route::delete('/muzakki/{muzakki}', [MuzakkiController::class, 'destroy']);

        // Mustahik Routes
        Route::get('/mustahik',               [MustahikController::class, 'index']);
        Route::post('/mustahik',              [MustahikController::class, 'store']);
        Route::put('/mustahik/{mustahik}',    [MustahikController::class, 'update']);
        Route::delete('/mustahik/{mustahik}', [MustahikController::class, 'destroy']);

        // Program Routes
        Route::get('/program/options',      [ProgramController::class, 'options']);
        Route::get('/program',              [ProgramController::class, 'index']);
        Route::post('/program',             [ProgramController::class, 'store']);
        Route::put('/program/{program}',    [ProgramController::class, 'update']);
        Route::delete('/program/{program}', [ProgramController::class, 'destroy']);

        // Transaksi Routes
        Route::get('/transaksi/pengumpulan',  [TransaksiController::class, 'indexPengumpulan']);
        Route::post('/transaksi/pengumpulan', [TransaksiController::class, 'storePengumpulan']);
        Route::get('/transaksi/penyaluran',   [TransaksiController::class, 'indexPenyaluran']);
        Route::post('/transaksi/penyaluran',  [TransaksiController::class, 'storePenyaluran']);

        // Donasi Online (verifikasi admin/operator)
        Route::get('/donasi',              [DonasiController::class, 'index']);
        Route::patch('/donasi/{id}/verify',[DonasiController::class, 'verify']);
        Route::patch('/donasi/{id}/reject',[DonasiController::class, 'reject']);

        // Berita Routes (Admin/Operator)
        Route::post('/berita/upload-image', [BeritaController::class, 'uploadImage']);
        Route::get('/berita',               [BeritaController::class, 'index']);
        Route::post('/berita',              [BeritaController::class, 'store']);
        Route::get('/berita/{berita}',      [BeritaController::class, 'show']);
        Route::put('/berita/{berita}',      [BeritaController::class, 'update']);
        Route::delete('/berita/{berita}',   [BeritaController::class, 'destroy']);

        // Manajemen Permintaan Perubahan Kesepakatan Zakat
        Route::get('/zakat-requests',                 [ZakatAgreementController::class, 'index']);
        Route::get('/zakat-requests/pending-count',   [ZakatAgreementController::class, 'pendingCount']);
        Route::patch('/zakat-requests/{id}/approve',  [ZakatAgreementController::class, 'approve']);
        Route::patch('/zakat-requests/{id}/reject',   [ZakatAgreementController::class, 'reject']);

        // Manajemen Tagihan & Kepatuhan Zakat
        Route::get('/tagihan',              [TagihanController::class, 'index']);
        Route::post('/tagihan/catat-bayar', [TagihanController::class, 'catatBayar']);

        // Pengaturan CMS & Sistem
        Route::get('/pengaturan/{key}',  [PengaturanController::class, 'show']);
        Route::post('/pengaturan/{key}', [PengaturanController::class, 'update']);
        Route::put('/pengaturan/{key}',  [PengaturanController::class, 'update']);

        // Manajemen Kepengurusan UPZ
        Route::get('/pengurus',               [PengurusController::class, 'index']);
        Route::post('/pengurus',              [PengurusController::class, 'store']);
        Route::post('/pengurus/reset-default',[PengurusController::class, 'resetDefault']);
        Route::post('/pengurus/{id}',         [PengurusController::class, 'update']);
        Route::put('/pengurus/{id}',          [PengurusController::class, 'update']);
        Route::delete('/pengurus/{id}',       [PengurusController::class, 'destroy']);
    });

    // ——————————————————————————————
    // Khusus Administrator
    // ——————————————————————————————
    Route::middleware('role:administrator')->group(function () {
        Route::delete('/transaksi/{id}', [TransaksiController::class, 'destroy']);

        // Laporan Keuangan
        Route::get('/laporan/ringkasan', [LaporanController::class, 'ringkasan']);

        // Jurnal Akuntansi
        Route::get('/jurnal',             [JurnalController::class, 'index']);
        Route::post('/jurnal',            [JurnalController::class, 'store']);
        Route::put('/jurnal/{jurnal}',    [JurnalController::class, 'update']);
        Route::delete('/jurnal/{jurnal}', [JurnalController::class, 'destroy']);

        // Manajemen Pengguna
        Route::get('/users',           [UserController::class, 'index']);
        Route::post('/users',          [UserController::class, 'store']);
        Route::put('/users/{user}',    [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });
});

// Route publik untuk serve file storage via /api/storage/ (terlindungi dari path traversal)
Route::get('/storage/{folder}/{file}', function (string $folder, string $file) {
    $baseDir = realpath(storage_path('app/public'));
    if ($baseDir === false) {
        abort(404);
    }

    $realPath = realpath($baseDir . DIRECTORY_SEPARATOR . $folder . DIRECTORY_SEPARATOR . $file);
    if ($realPath === false || !str_starts_with($realPath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($realPath)) {
        abort(404);
    }

    return response()->file($realPath);
})->where('folder', '[A-Za-z0-9_-]+')->where('file', '.*');
