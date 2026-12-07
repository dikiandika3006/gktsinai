<?php

use App\Http\Controllers\Api\AbsenApiController;
use App\Http\Controllers\Api\AppReleaseController;
use App\Http\Controllers\Api\JemaatApiController;
use Illuminate\Support\Facades\Route;

// ---- Aplikasi Android absensi ----
Route::post('/login', [AbsenApiController::class, 'login'])->middleware('throttle:10,1');

// Pembaruan APK (publik, dipakai menu About aplikasi)
Route::get('/app/versi', [AppReleaseController::class, 'latest'])->middleware('throttle:60,1');
Route::get('/app/unduh/{release}', [AppReleaseController::class, 'download'])->middleware('throttle:20,1')->name('app.download');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AbsenApiController::class, 'logout']);
    Route::get('/me', [AbsenApiController::class, 'me']);
    Route::post('/password', [AbsenApiController::class, 'gantiPassword'])->middleware('throttle:6,1');

    Route::post('/sesi', [AbsenApiController::class, 'openSession']);
    Route::get('/sesi/{session}/data', [AbsenApiController::class, 'data']);
    Route::get('/sesi/{session}/hadir', [AbsenApiController::class, 'present']);
    Route::post('/sesi/{session}/sync', [AbsenApiController::class, 'sync']);
    Route::post('/sesi/{session}/jumlah', [AbsenApiController::class, 'count']);
    Route::post('/sesi/{session}/tamu', [AbsenApiController::class, 'addGuest'])->middleware('throttle:60,1');
    Route::delete('/sesi/{session}/tamu/{attendance}', [AbsenApiController::class, 'removeGuest']);
    Route::get('/tamu', [AbsenApiController::class, 'searchGuests']);

    // Laporan kehadiran
    Route::get('/laporan', [JemaatApiController::class, 'laporan']);
    Route::get('/laporan/tanggal/{tanggal}', [JemaatApiController::class, 'laporanTanggal']);
    Route::get('/laporan/jemaat', [JemaatApiController::class, 'laporanJemaat']);

    // Data jemaat & KK
    Route::get('/jemaat', [JemaatApiController::class, 'members']);
    Route::get('/jemaat/keluarga', [JemaatApiController::class, 'keluarga']);
    Route::post('/jemaat', [JemaatApiController::class, 'store'])->middleware('throttle:30,1');
    Route::get('/jemaat/{member}', [JemaatApiController::class, 'member']);
    Route::put('/jemaat/{member}', [JemaatApiController::class, 'update'])->middleware('throttle:60,1');
    Route::get('/kk', [JemaatApiController::class, 'families']);
    Route::get('/perhatian', [JemaatApiController::class, 'perhatian']);
    Route::get('/ulang-tahun', [JemaatApiController::class, 'ulangTahun']);
    Route::post('/kk/{family}/kepala', [JemaatApiController::class, 'setHead']);
    Route::post('/kk/{family}/pecah', [JemaatApiController::class, 'pecah'])->middleware('throttle:30,1');
    Route::post('/kk/{family}/gabung', [JemaatApiController::class, 'gabung'])->middleware('throttle:30,1');
    Route::post('/kk/{family}/pemutakhiran', [JemaatApiController::class, 'pemutakhiran'])->middleware('throttle:30,1');
    Route::post('/jemaat/{member}/pindah-kk', [JemaatApiController::class, 'pindah'])->middleware('throttle:30,1');
});
