<?php

use App\Http\Controllers\MutasiStagingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [MutasiStagingController::class, 'index'])->name('mutasi.index');
Route::post('/mutasi/upload', [MutasiStagingController::class, 'upload'])->name('mutasi.upload');
Route::patch('/mutasi/transactions/{transaction}/toggle', [MutasiStagingController::class, 'toggleInputted'])->name('mutasi.toggle');