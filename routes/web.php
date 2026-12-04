<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/*
 * Route bernama "login" — wajib ada karena Laravel/Sanctum mencari
 * route ini saat AuthenticationException dilempar.
 * Karena backend ini API-only, kembalikan JSON 401 bukan redirect.
 */
Route::get('/login', function () {
    return response()->json([
        'message' => 'Unauthenticated. Silakan login melalui aplikasi.',
    ], 401);
})->name('login');


/*
 * Route untuk melayani file storage secara langsung
 * (berguna di platform seperti Render/cPanel tanpa symbolic link publik)
 */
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
