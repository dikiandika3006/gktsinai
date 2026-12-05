<?php

use App\Http\Controllers\Api\AbsenApiController;
use Illuminate\Support\Facades\Route;

// ---- Aplikasi Android absensi ----
Route::post('/login', [AbsenApiController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AbsenApiController::class, 'logout']);
    Route::get('/me', [AbsenApiController::class, 'me']);

    Route::post('/sesi', [AbsenApiController::class, 'openSession']);
    Route::get('/sesi/{session}/data', [AbsenApiController::class, 'data']);
    Route::get('/sesi/{session}/hadir', [AbsenApiController::class, 'present']);
    Route::post('/sesi/{session}/sync', [AbsenApiController::class, 'sync']);
    Route::post('/sesi/{session}/jumlah', [AbsenApiController::class, 'count']);
    Route::post('/sesi/{session}/tamu', [AbsenApiController::class, 'addGuest'])->middleware('throttle:60,1');
    Route::delete('/sesi/{session}/tamu/{attendance}', [AbsenApiController::class, 'removeGuest']);
    Route::get('/tamu', [AbsenApiController::class, 'searchGuests']);
});
