<?php

use App\Http\Controllers\Interface\SAHIController;
use App\Http\Controllers\Interface\SAHIRxController;
use App\Http\Controllers\Interface\TeleRadiologiaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Interfaces API Routes
|--------------------------------------------------------------------------
|
| Aquí se definen todas las rutas API relacionadas con las interfaces
| externas (Tele Radiología, SAHI, etc.)
|
*/

/*
 * Recepción de lecturas TLIMAGEN → SaludTolima (HMAC, sin auth).
 * Cliente envía X-Timestamp y X-Signature (ver docs/TELERADIOLOGIA_WEBHOOK_CLIENTE.md).
 */

Route::post('/tele-radiologia-recibir-lectura', [TeleRadiologiaController::class, 'recibirLectura'])
    ->name('api.tele.radiologia.recibir.lectura')
    ->middleware('tele.hmac');

Route::middleware(['auth'])->group(function () {
    /*
     * Tele Radiologia API Endpoints
     */
    Route::post('/tele-radiologia-enviar-estudio', [TeleRadiologiaController::class, 'enviarEstudio'])
        ->name('api.tele.radiologia.enviar.estudio')
        ->middleware(['permission:tele.ragiologia.enviar|estudio.asignar']);

    Route::post('/tele-radiologia-listar-estudios', [TeleRadiologiaController::class, 'listarEstudios'])
        ->name('api.tele.radiologia.listar.estudios')
        ->middleware(['permission:tele.ragiologia.index|estudio.asignar']);

    Route::post('/tele-radiologia-enviar-orden', [TeleRadiologiaController::class, 'enviarOrdenTeleRadiologia'])
        ->name('api.tele.radiologia.enviar.orden')
        ->middleware(['permission:tele.ragiologia.enviar|estudio.asignar']);

    /*
     * Interface SAHI API Endpoints
     */
    Route::get('/interface-sahi/buscar-paciente/{numDocu}', [SAHIController::class, 'buscarPacientePorDocumento'])
        ->name('api.sahi.buscar.paciente')
        ->middleware(['permission:ecografias.index|ecografias.admision|estudio.asignar|estudio.transcribir|tele.ragiologia.enviar|gestion.pacientes.index']);

    Route::get('/interface-sahi-listar-atenciones/{numDocu}', [SAHIController::class, 'listarAtenciones'])
        ->name('api.sahi.listar.atenciones')
        ->middleware(['permission:ecografias.index|ecografias.admision|estudio.asignar|estudio.transcribir|tele.ragiologia.enviar']);

    Route::get('/interface-sahi-listar-productos-diagnosticos/{idAtencion}', [SAHIController::class, 'listarProductosDiagnosticos'])
        ->name('api.sahi.listar.productos.diagnosticos')
        ->middleware(['permission:ecografias.index|ecografias.admision|estudio.asignar|estudio.transcribir|tele.ragiologia.enviar']);

    Route::post('/interface-sahi/listar/productos/atencion', [SAHIController::class, 'listarProductosAtencion'])
        ->name('api.sahi.estudios.listar.productos.atencion')
        ->middleware(['permission:ecografias.index|ecografias.admision|estudio.asignar|estudio.transcribir|tele.ragiologia.enviar']);

    Route::post('/interface-sahi-rx/listar/productos/atencion', [SAHIRxController::class, 'listarProductosAtencion'])
        ->name('api.sahi.rx.listar.productos.atencion')
        ->middleware(['permission:estudio.asignar|gestion.pacientes.index']);

    Route::get('/interface-sahi/test-conexion', [SAHIController::class, 'verificarConexion'])
        ->name('api.sahi.test.conexion')
        ->middleware(['permission:ecografias.index|ecografias.admision|estudio.asignar|estudio.transcribir|tele.ragiologia.enviar']);
});
