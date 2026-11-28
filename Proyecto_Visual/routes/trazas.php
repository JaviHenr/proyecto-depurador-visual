<?php

use App\Http\Controllers\Aula\TrazaArchivoController;
use App\Http\Controllers\Aula\ValidacionSemanticaController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->name('depurador.json.')->group(function () {
    Route::get('/depurador/trazas/archivos', [TrazaArchivoController::class, 'index'])->name('archivos');
    Route::get('/depurador/trazas/archivo', [TrazaArchivoController::class, 'show'])->name('archivo');
});

Route::post('/depurador/validar', [ValidacionSemanticaController::class, 'store'])
    ->middleware(['auth', 'throttle:120,1'])->name('depurador.validar');

Route::post('/depurador/{codigo}/evaluacion', [ValidacionSemanticaController::class, 'finalizar'])
    ->middleware(['auth', 'throttle:30,1,evaluacion-codigo'])->whereNumber('codigo')->name('depurador.evaluacion.finalizar');
