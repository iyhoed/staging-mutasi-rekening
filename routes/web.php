<?php

use App\Http\Controllers\MutasiStagingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [MutasiStagingController::class, 'index'])->name('mutasi.index');
Route::post('/mutasi/upload', [MutasiStagingController::class, 'upload'])->name('mutasi.upload');
Route::patch('/mutasi/transactions/{transaction}/toggle', [MutasiStagingController::class, 'toggleInputted'])->name('mutasi.toggle');
Route::patch('/mutasi/transactions/{transaction}/contra-coa', [MutasiStagingController::class, 'updateContraCoa'])->name('mutasi.contra-coa');
Route::get('/mutasi/batches/{batch}/export', [MutasiStagingController::class, 'export'])->name('mutasi.export');
