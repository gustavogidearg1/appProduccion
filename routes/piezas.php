<?php

use App\Http\Controllers\PiezaIdentificacionController as P;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('piezas')->name('piezas.')->group(function () {
    Route::get('/identificar', [P::class, 'index'])->name('identificar');
    Route::get('/referencia/{cod}', [P::class, 'referencia'])->where('cod', '[0-9]{1,30}')->name('referencia');
});
