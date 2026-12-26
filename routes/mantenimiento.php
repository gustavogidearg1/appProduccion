<?php

use App\Http\Controllers\MantenimientoController as M;
use App\Http\Controllers\MantenimientoConfigController as MC;
use App\Http\Controllers\MantenimientoControlController as CC;
use App\Http\Controllers\MantenimientoOperadorController as OC;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('mantenimiento')->name('mantenimiento.')->group(function () {
    Route::get('/', [M::class,'index'])->name('index');
    Route::get('/calendario', [M::class,'calendario'])->name('calendario');
    Route::get('/exportar', [M::class,'exportar'])->name('exportar');
    Route::get('/maquinas/nueva', [M::class,'maquinaForm'])->name('maquinas.nueva');
    Route::post('/maquinas', [M::class,'maquinaGuardar'])->name('maquinas.crear');
    Route::get('/maquinas/{id}', [M::class,'maquina'])->whereNumber('id')->name('maquinas.ver');
    Route::post('/maquinas/{id}', [M::class,'maquinaGuardar'])->whereNumber('id')->name('maquinas.guardar');
    Route::post('/maquinas/{id}/tareas', [M::class,'tareaGuardar'])->whereNumber('id')->name('tareas.crear');
    Route::post('/maquinas/{id}/tareas/{tarea}', [M::class,'tareaGuardar'])->whereNumber(['id','tarea'])->name('tareas.guardar');
    Route::post('/maquinas/{id}/tareas/{tarea}/registros', [M::class,'registrar'])->whereNumber(['id','tarea'])->name('registros.crear');
    Route::post('/maquinas/{id}/registros/{registro}/anular', [M::class,'anularRegistro'])->whereNumber(['id','registro'])->name('registros.anular');
    Route::get('/ordenes', [M::class,'ordenes'])->name('ordenes');
    Route::get('/ordenes/nueva', [M::class,'ordenForm'])->name('ordenes.nueva');
    Route::post('/ordenes', [M::class,'ordenCrear'])->name('ordenes.crear');
    Route::get('/ordenes/{id}/fotos/{foto}', [M::class,'foto'])->whereNumber(['id','foto'])->name('ordenes.foto');
    Route::get('/ordenes/{id}', [M::class,'orden'])->whereNumber('id')->name('ordenes.ver');
    Route::post('/ordenes/{id}', [M::class,'ordenActualizar'])->whereNumber('id')->name('ordenes.actualizar');
    // Fase 1: configuración, controles con checklist, operadores y documentos.
    Route::get('/configuracion', [MC::class,'index'])->name('config');
    Route::post('/configuracion/tipos-maquina/{id?}', [MC::class,'tipoMaquinaGuardar'])->whereNumber('id')->name('config.tipos-maquina');
    Route::post('/configuracion/tipos-registro/{id?}', [MC::class,'tipoRegistroGuardar'])->whereNumber('id')->name('config.tipos-registro');
    Route::post('/configuracion/checklists', [MC::class,'checklistCrear'])->name('config.checklists.crear');
    Route::get('/configuracion/checklists/{id}', [MC::class,'checklist'])->whereNumber('id')->name('config.checklist');
    Route::post('/configuracion/checklists/{id}', [MC::class,'checklistGuardar'])->whereNumber('id')->name('config.checklists.guardar');
    Route::post('/configuracion/checklists/{id}/revisiones', [MC::class,'revisionNueva'])->whereNumber('id')->name('config.revisiones.nueva');
    Route::post('/configuracion/revisiones/{revision}', [MC::class,'revisionGuardar'])->whereNumber('revision')->name('config.revisiones.guardar');
    Route::post('/configuracion/revisiones/{revision}/publicar', [MC::class,'revisionPublicar'])->whereNumber('revision')->name('config.revisiones.publicar');
    Route::get('/controles', [CC::class,'index'])->name('controles');
    Route::get('/maquinas/{maquina}/controles/{checklist}/nuevo', [CC::class,'nuevo'])->whereNumber(['maquina','checklist'])->name('controles.nuevo');
    Route::post('/maquinas/{maquina}/controles/{checklist}', [CC::class,'crear'])->whereNumber(['maquina','checklist'])->name('controles.crear');
    Route::get('/controles/{id}', [CC::class,'ver'])->whereNumber('id')->name('controles.ver');
    Route::post('/controles/{id}', [CC::class,'actualizar'])->whereNumber('id')->name('controles.actualizar');
    Route::post('/controles/{id}/anular', [CC::class,'anular'])->whereNumber('id')->name('controles.anular');
    Route::get('/controles/{id}/fotos/{respuesta}', [CC::class,'foto'])->whereNumber(['id','respuesta'])->name('controles.foto');
    Route::get('/controles/{id}/adjunto', [CC::class,'adjunto'])->whereNumber('id')->name('controles.adjunto');
    Route::post('/maquinas/{maquina}/frenar', [CC::class,'frenar'])->whereNumber('maquina')->name('maquinas.frenar');
    Route::post('/maquinas/{maquina}/decision', [CC::class,'decidir'])->whereNumber('maquina')->name('maquinas.decision');
    Route::get('/operadores', [OC::class,'index'])->name('operadores');
    Route::post('/operadores/{usuario}', [OC::class,'guardar'])->whereNumber('usuario')->name('operadores.guardar');
    Route::post('/maquinas/{maquina}/documentos', [OC::class,'documentoCrear'])->whereNumber('maquina')->name('documentos.crear');
    Route::get('/maquinas/{maquina}/documentos/{documento}', [OC::class,'documento'])->whereNumber(['maquina','documento'])->name('documentos.ver');
    Route::post('/maquinas/{maquina}/documentos/{documento}/anular', [OC::class,'documentoAnular'])->whereNumber(['maquina','documento'])->name('documentos.anular');
});
