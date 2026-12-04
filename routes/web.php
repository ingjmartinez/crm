<?php

use App\Http\Controllers\AgenciaController;
use App\Http\Controllers\Api;
use App\Http\Controllers\AsistenciaComparativaController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutoProcesoConfigController;
use App\Http\Controllers\BancoOperacionController;
use App\Http\Controllers\Bi\DashboardController as BiDashboardController;
use App\Http\Controllers\CatalogoJuegoController;
use App\Http\Controllers\CentroCostoCuentaController;
use App\Http\Controllers\ComercialController;
use App\Http\Controllers\ContabilidadClasificacionCuentaController;
use App\Http\Controllers\ContabilidadComisionController;
use App\Http\Controllers\ContabilidadDistribucionGastoRutaController;
use App\Http\Controllers\ContabilidadElectricidadController;
use App\Http\Controllers\ContabilidadEstadoResultadoController;
use App\Http\Controllers\ContabilidadFlujoRutaController;
use App\Http\Controllers\ContabilidadGastoAgenciaController;
use App\Http\Controllers\ContabilidadGastoIncentivoAgenciaController;
use App\Http\Controllers\ContabilidadIngresoLotekaController;
use App\Http\Controllers\ContabilidadMaestraAgenciaController;
use App\Http\Controllers\ContabilidadValidadorAgenciaController;
use App\Http\Controllers\ContabilidadVolantePagoSocioController;
use App\Http\Controllers\CoordinadorOperadorController;
use App\Http\Controllers\CruceUsuarioSeguimientoController;
use App\Http\Controllers\DesglosePagoCedulaController;
use App\Http\Controllers\EmpleadoController;
use App\Http\Controllers\EntrevistaOnlineController;
use App\Http\Controllers\FaltantesController;
use App\Http\Controllers\FinanceDashboardController;
use App\Http\Controllers\Gerencia\BeneficioBrutoController;
use App\Http\Controllers\Gerencia\GraficoRentabilidadController;
use App\Http\Controllers\Gerencia\PromedioHistoricoVentasOnlineController;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaController;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV10Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV11Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV2Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV3Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV4Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV5Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV6Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV7Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV8Controller;
use App\Http\Controllers\Gerencia\RentabilidadAgenciaV9Controller;
use App\Http\Controllers\Gerencia\SeguimientoAgenciaController;
use App\Http\Controllers\Gerencia\VentasEnVivoController;
use App\Http\Controllers\GestionAgenciasReporteController;
use App\Http\Controllers\IncentivoConfiguracionController;
use App\Http\Controllers\IncentivosController;
use App\Http\Controllers\IncentivoV6Controller;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\InicioV2Controller;
use App\Http\Controllers\KpiLotobetController;
use App\Http\Controllers\LegalBitacoraAgenciaController;
use App\Http\Controllers\MantenimientoTipoPagoController;
use App\Http\Controllers\MarController;
use App\Http\Controllers\MetaIncentivoController;
use App\Http\Controllers\ModuleHubController;
use App\Http\Controllers\MovimientoTerminalReporteController;
use App\Http\Controllers\NovedadHorarioController;
use App\Http\Controllers\OperacionDepositoRutaController;
use App\Http\Controllers\OperacionesAgenciasSinCuadrarController;
use App\Http\Controllers\OperacionesMovimientosRutasController;
use App\Http\Controllers\OperacionesMovimientosRutasV2Controller;
use App\Http\Controllers\OperacionesReporteDiarioController;
use App\Http\Controllers\OperacionesRutasConsolidadasController;
use App\Http\Controllers\OperadorRutaController;
use App\Http\Controllers\PagoAOtraEmpresaController;
use App\Http\Controllers\PagoMismaEmpresaController;
use App\Http\Controllers\PagoPorOtraEmpresaController;
use App\Http\Controllers\PaqueticoController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PremioController;
use App\Http\Controllers\ProcesoController;
use App\Http\Controllers\RecargasController;
use App\Http\Controllers\RecursosHumanos\AgenciasCerradasDomingosController;
use App\Http\Controllers\RecursosHumanos\NominaDomingoController;
use App\Http\Controllers\RecursosHumanos\NovedadesFeriadosController;
use App\Http\Controllers\RecursosHumanos\PonchePorCedulaController;
use App\Http\Controllers\RecursosHumanosController;
use App\Http\Controllers\RegistroEmpleadoController;
use App\Http\Controllers\RendimientoCoordinadorController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RutaController;
use App\Http\Controllers\SelectorAgenciaController;
use App\Http\Controllers\ServicioGeneralMantenimientoEquipoController;
use App\Http\Controllers\ServicioGeneralRequerimientoController;
use App\Http\Controllers\SolicitudTerminalController;
use App\Http\Controllers\SuperAdminSesionController;
use App\Http\Controllers\TareaController;
use App\Http\Controllers\Tecnologia\MonitoreoAgenciaPlazaController;
use App\Http\Controllers\Tecnologia\MonitoreoAgenteVentaController;
use App\Http\Controllers\Tecnologia\MonitoreoTerminalController;
use App\Http\Controllers\TecnologiaSolicitudController;
use App\Http\Controllers\TokenController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserFavoritoController;
use App\Http\Controllers\ValidadorIncentivoController;
use App\Http\Controllers\VentaFlashController;
use App\Http\Controllers\VentasController;
use App\Http\Controllers\VentasProductosController;
use App\Http\Controllers\ZonaController;
use App\Http\Controllers\ZonaEncargadoController;
use App\Http\Controllers\ZonaGeograficaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Autenticación
|--------------------------------------------------------------------------
*/

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/login/reset-password', [AuthController::class, 'resetPassword'])->name('login.reset-password');
Route::get('/login/reset-password/form', [AuthController::class, 'showResetPasswordForm'])->name('login.reset-password.form');
Route::post('/login/reset-password/confirm', [AuthController::class, 'confirmResetPassword'])->name('login.reset-password.confirm');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

/*
|--------------------------------------------------------------------------
| Rutas Protegidas
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('/password/cambiar-obligatorio', [AuthController::class, 'showForcePasswordChangeForm'])->name('password.force.form');
    Route::post('/password/cambiar-obligatorio', [AuthController::class, 'forcePasswordChange'])->name('password.force.update');
});

Route::middleware([
    'auth',
    'force.password.change',
    'role:superadmin',
    \App\Http\Middleware\HandleV2InertiaRequests::class,
])->prefix('v2')->name('v2.')->group(base_path('routes/v2.php'));

Route::middleware(['auth', 'force.password.change', 'role:superadmin', \App\Http\Middleware\HandleV2InertiaRequests::class])
    ->prefix('contabilidad/cierre-contable')->name('contabilidad.cierre-contable.')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Contabilidad\CierreContableController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Contabilidad\CierreContableController::class, 'store'])->name('store');
        Route::get('/{cierre}', [\App\Http\Controllers\Contabilidad\CierreContableController::class, 'show'])->name('show');
        Route::post('/{cierre}/publicar', [\App\Http\Controllers\Contabilidad\CierreContableController::class, 'publicar'])->name('publicar');
    });

Route::middleware(['auth', 'force.password.change', 'role:superadmin', \App\Http\Middleware\HandleV2InertiaRequests::class])
    ->prefix('usuarios/vincular-empleado')->name('usuarios.empleados.')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\UsuarioEmpleadoController::class, 'index'])->name('index');
        Route::get('/buscar', [\App\Http\Controllers\UsuarioEmpleadoController::class, 'buscar'])->name('buscar');
        Route::post('/', [\App\Http\Controllers\UsuarioEmpleadoController::class, 'store'])->name('store');
        Route::delete('/', [\App\Http\Controllers\UsuarioEmpleadoController::class, 'destroy'])->name('destroy');
    });

Route::middleware(['auth', 'force.password.change', 'can:bi.incidencias.view', \App\Http\Middleware\HandleV2InertiaRequests::class])
    ->prefix('bi/incidencias')->name('bi.incidencias.')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Bi\IncidenciaTerminalController::class, 'index'])->name('index');
        Route::get('/reporte-pdf', [\App\Http\Controllers\Bi\IncidenciaTerminalController::class, 'pdf'])->name('pdf');
        Route::post('/', [\App\Http\Controllers\Bi\IncidenciaTerminalController::class, 'store'])->name('store');
        Route::post('/vincular', [\App\Http\Controllers\Bi\IncidenciaTerminalController::class, 'vincular'])->name('vincular');
        Route::patch('/{incidencia}', [\App\Http\Controllers\Bi\IncidenciaTerminalController::class, 'update'])->name('update');
        Route::get('/{incidencia}/evidencia', [\App\Http\Controllers\Bi\IncidenciaTerminalController::class, 'evidencia'])->name('evidencia');
    });

Route::middleware(['auth', 'force.password.change', \App\Http\Middleware\EnsureViewPermission::class])->group(function () {
    Route::get('/bi', [BiDashboardController::class, 'index'])
        ->middleware(\App\Http\Middleware\HandleBiInertiaRequests::class)
        ->name('bi.index');
    Route::get('/bi/encargados', [BiDashboardController::class, 'encargados'])->name('bi.encargados');
    Route::get('/bi/encargados/dia-en-curso', [BiDashboardController::class, 'diaEncargados'])->name('bi.encargados.dia');
    Route::post('/bi/encargados/minimos', [BiDashboardController::class, 'guardarMinimosEncargados'])->name('bi.encargados.minimos');
    Route::get('/bi/encargados/detalle', [BiDashboardController::class, 'detalleEncargado'])->name('bi.encargados.detalle');
    Route::get('/bi/control-horario', [BiDashboardController::class, 'controlHorario'])
        ->name('bi.control-horario');
    Route::get('/bi/vigilancia-horario', [BiDashboardController::class, 'vigilanciaHorario'])
        ->name('bi.vigilancia-horario');
    Route::post('/bi/horarios', [BiDashboardController::class, 'guardarHorario'])
        ->middleware(\App\Http\Middleware\HandleBiInertiaRequests::class)
        ->name('bi.horarios.guardar');
    Route::delete('/bi/horarios/{biHorario}', [BiDashboardController::class, 'eliminarHorario'])
        ->middleware(\App\Http\Middleware\HandleBiInertiaRequests::class)
        ->name('bi.horarios.eliminar');
    Route::get('/bi-tv', [\App\Http\Controllers\Bi\TvDashboardController::class, 'index'])->name('bi.tv');
    Route::post('/bi/recalcular', [BiDashboardController::class, 'recalcular'])
        ->middleware([\App\Http\Middleware\HandleBiInertiaRequests::class, 'throttle:2,1'])
        ->name('bi.recalcular');
    Route::post('/bi/limites-productos', [\App\Http\Controllers\Bi\LimiteProductoController::class, 'guardar'])
        ->middleware(\App\Http\Middleware\HandleBiInertiaRequests::class)
        ->name('bi.limites-productos.guardar');
    Route::delete('/bi/limites-productos/{limiteProducto}', [\App\Http\Controllers\Bi\LimiteProductoController::class, 'eliminar'])
        ->middleware(\App\Http\Middleware\HandleBiInertiaRequests::class)
        ->name('bi.limites-productos.eliminar');
    Route::post('/favoritos/toggle', [UserFavoritoController::class, 'toggle'])->name('favoritos.toggle');
    Route::get('/gerencia', [ModuleHubController::class, 'gerencia'])->name('gerencia.index');
    Route::get('/gerencia/beneficio-bruto', [BeneficioBrutoController::class, 'index'])
        ->name('gerencia.beneficio-bruto');
    Route::post('/gerencia/beneficio-bruto', [BeneficioBrutoController::class, 'procesar'])
        ->name('gerencia.beneficio-bruto.procesar');
    Route::post('/gerencia/beneficio-bruto/enviar-telegram', [BeneficioBrutoController::class, 'enviarTelegram'])
        ->name('gerencia.beneficio-bruto.enviar-telegram');
    Route::get('/gerencia/rentabilidad-agencia', [RentabilidadAgenciaController::class, 'index'])
        ->name('gerencia.rentabilidad-agencia');
    Route::get('/gerencia/rentabilidad-agencia-v2', [RentabilidadAgenciaV2Controller::class, 'index'])
        ->name('gerencia.rentabilidad-agencia-v2');
    Route::get('/gerencia/rentabilidad-agencia-v2/informe-ejecutivo', [RentabilidadAgenciaV2Controller::class, 'informeEjecutivo'])
        ->name('gerencia.rentabilidad-agencia-v2.informe-ejecutivo');
    Route::get('/gerencia/rentabilidad-agencia-v2/cuentas', [RentabilidadAgenciaV2Controller::class, 'cuentas'])
        ->name('gerencia.rentabilidad-agencia-v2.cuentas');
    Route::get('/gerencia/rentabilidad-agencia-v3', [RentabilidadAgenciaV3Controller::class, 'index'])
        ->name('gerencia.rentabilidad-agencia-v3');
    Route::get('/gerencia/rentabilidad-agencia-v4', [RentabilidadAgenciaV4Controller::class, 'index'])
        ->name('gerencia.rentabilidad-agencia-v4');
    Route::get('/gerencia/rentabilidad-agencia-v4/informe-ejecutivo', [RentabilidadAgenciaV4Controller::class, 'informeEjecutivo'])
        ->name('gerencia.rentabilidad-agencia-v4.informe-ejecutivo');
    Route::get('/gerencia/rentabilidad-agencia-v4/cuentas', [RentabilidadAgenciaV4Controller::class, 'cuentas'])
        ->name('gerencia.rentabilidad-agencia-v4.cuentas');
    Route::get('/gerencia/rentabilidad-agencia-v5', [RentabilidadAgenciaV5Controller::class, 'index'])
        ->name('gerencia.rentabilidad-agencia-v5');
    Route::get('/gerencia/rentabilidad-agencia-v5/informe-ejecutivo', [RentabilidadAgenciaV5Controller::class, 'informeEjecutivo'])
        ->name('gerencia.rentabilidad-agencia-v5.informe-ejecutivo');
    Route::get('/gerencia/rentabilidad-agencia-v5/cuentas', [RentabilidadAgenciaV5Controller::class, 'cuentas'])
        ->name('gerencia.rentabilidad-agencia-v5.cuentas');
    Route::get('/gerencia/rentabilidad-agencia-v6', [RentabilidadAgenciaV6Controller::class, 'index'])->name('gerencia.rentabilidad-agencia-v6');
    Route::get('/gerencia/rentabilidad-agencia-v6/resumen', [RentabilidadAgenciaV6Controller::class, 'resumen'])->name('gerencia.rentabilidad-agencia-v6.resumen');
    Route::get('/gerencia/rentabilidad-agencia-v6/detalle', [RentabilidadAgenciaV6Controller::class, 'detalle'])->name('gerencia.rentabilidad-agencia-v6.detalle');
    Route::get('/gerencia/rentabilidad-agencia-v6/cuentas', [RentabilidadAgenciaV6Controller::class, 'cuentas'])->name('gerencia.rentabilidad-agencia-v6.cuentas');
    Route::get('/gerencia/rentabilidad-agencia-v6/informe-ejecutivo', [RentabilidadAgenciaV6Controller::class, 'informeEjecutivo'])->name('gerencia.rentabilidad-agencia-v6.informe-ejecutivo');
    Route::get('/gerencia/rentabilidad-agencia-v7', [RentabilidadAgenciaV7Controller::class, 'index'])->name('gerencia.rentabilidad-agencia-v7');
    Route::get('/gerencia/rentabilidad-agencia-v8', [RentabilidadAgenciaV8Controller::class, 'index'])->name('gerencia.rentabilidad-agencia-v8');
    Route::get('/gerencia/rentabilidad-agencia-v8/impresion', [RentabilidadAgenciaV8Controller::class, 'imprimir'])->name('gerencia.rentabilidad-agencia-v8.impresion');
    Route::get('/gerencia/rentabilidad-agencia-v9', [RentabilidadAgenciaV9Controller::class, 'index'])->name('gerencia.rentabilidad-agencia-v9');
    Route::get('/gerencia/rentabilidad-agencia-v9/impresion', [RentabilidadAgenciaV9Controller::class, 'imprimir'])->name('gerencia.rentabilidad-agencia-v9.impresion');
    Route::get('/gerencia/rentabilidad-agencia-v10', [RentabilidadAgenciaV10Controller::class, 'index'])->name('gerencia.rentabilidad-agencia-v10');
    Route::get('/gerencia/rentabilidad-agencia-v10/impresion', [RentabilidadAgenciaV10Controller::class, 'imprimir'])->name('gerencia.rentabilidad-agencia-v10.impresion');
    Route::get('/gerencia/rentabilidad-agencia-v11', [RentabilidadAgenciaV11Controller::class, 'index'])->name('gerencia.rentabilidad-agencia-v11');
    Route::get('/gerencia/rentabilidad-agencia-v11/impresion', [RentabilidadAgenciaV11Controller::class, 'imprimir'])->name('gerencia.rentabilidad-agencia-v11.impresion');
    Route::get('/gerencia/rentabilidad-agencia-v7/resumen', [RentabilidadAgenciaV7Controller::class, 'resumen'])->name('gerencia.rentabilidad-agencia-v7.resumen');
    Route::get('/gerencia/rentabilidad-agencia-v7/detalle', [RentabilidadAgenciaV7Controller::class, 'detalle'])->name('gerencia.rentabilidad-agencia-v7.detalle');
    Route::get('/gerencia/rentabilidad-agencia-v7/cuentas', [RentabilidadAgenciaV7Controller::class, 'cuentas'])->name('gerencia.rentabilidad-agencia-v7.cuentas');
    Route::get('/gerencia/rentabilidad-agencia-v7/informe-ejecutivo', [RentabilidadAgenciaV7Controller::class, 'informeEjecutivo'])->name('gerencia.rentabilidad-agencia-v7.informe-ejecutivo');
    Route::get('/gerencia/grafico-rentabilidad', [GraficoRentabilidadController::class, 'index'])
        ->name('gerencia.grafico-rentabilidad');
    Route::get('/gerencia/grafico-rentabilidad/datos', [GraficoRentabilidadController::class, 'datos'])
        ->name('gerencia.grafico-rentabilidad.datos');
    Route::get('/gerencia/rentabilidad-agencia/buscar', [RentabilidadAgenciaController::class, 'buscar'])
        ->name('gerencia.rentabilidad-agencia.buscar');
    Route::get('/gerencia/rentabilidad-agencia/meta-diaria', [RentabilidadAgenciaController::class, 'metaDiaria'])
        ->name('gerencia.rentabilidad-agencia.meta-diaria');
    Route::post('/gerencia/rentabilidad-agencia/r20', [RentabilidadAgenciaController::class, 'guardarR20'])
        ->name('gerencia.rentabilidad-agencia.r20.guardar');
    Route::get('/gerencia/seguimiento-agencia', [SeguimientoAgenciaController::class, 'index'])
        ->name('gerencia.seguimiento-agencia');
    Route::get('/gerencia/seguimiento-agencia/detalle', [SeguimientoAgenciaController::class, 'detalle'])
        ->name('gerencia.seguimiento-agencia.detalle');
    Route::get('/gerencia/seguimiento-agencia/export/excel', [SeguimientoAgenciaController::class, 'exportExcel'])
        ->name('gerencia.seguimiento-agencia.export.excel');
    Route::get('/gerencia/seguimiento-agencia/export/pdf', [SeguimientoAgenciaController::class, 'exportPdf'])
        ->name('gerencia.seguimiento-agencia.export.pdf');
    Route::get('/gerencia/gerencial', [\App\Http\Controllers\Gerencia\GerencialController::class, 'index'])->name('gerencia.gerencial');
    Route::get('/gerencia/gerencial/data', [\App\Http\Controllers\Gerencia\GerencialController::class, 'data'])->name('gerencia.gerencial.data');
    Route::get('/gerencia/evaluacion-agencia', [\App\Http\Controllers\Gerencia\EvaluacionAgenciaController::class, 'index'])->name('gerencia.evaluacion-agencia');
    Route::get('/gerencia/evaluacion-agencia/export/excel', [\App\Http\Controllers\Gerencia\EvaluacionAgenciaController::class, 'exportExcel'])->name('gerencia.evaluacion-agencia.export.excel');
    Route::get('/gerencia/venta-gerencial', [\App\Http\Controllers\Gerencia\VentaGerencialController::class, 'index'])->name('gerencia.venta-gerencial');
    Route::get('/gerencia/venta-gerencial/export/excel', [\App\Http\Controllers\Gerencia\VentaGerencialController::class, 'exportExcel'])->name('gerencia.venta-gerencial.export.excel');
    Route::get('/gerencia/venta-comparativa', [\App\Http\Controllers\Gerencia\VentaGerencialController::class, 'comparativa'])->name('gerencia.venta-comparativa');
    Route::get('/gerencia/venta-comparativa/export/excel', [\App\Http\Controllers\Gerencia\VentaGerencialController::class, 'exportExcelComparativa'])->name('gerencia.venta-comparativa.export.excel');
    Route::get('/gerencia/ventas-en-vivo', [VentasEnVivoController::class, 'index'])->name('gerencia.ventas-en-vivo');
    Route::get('/gerencia/ventas-online', fn () => view('gerencia.ventas-online'))->name('gerencia.ventas-online');
    Route::get('/gerencia/ventas-online/promedio-historico', [PromedioHistoricoVentasOnlineController::class, 'show'])->name('gerencia.ventas-online.promedio-historico.show');
    Route::post('/gerencia/ventas-online/promedio-historico', [PromedioHistoricoVentasOnlineController::class, 'calcular'])->name('gerencia.ventas-online.promedio-historico.calcular');

    Route::get('/', [InicioController::class, 'index'])->name('inicio.index');
    Route::get('/inicio/ventas-data', [InicioController::class, 'ventasData'])->name('inicio.ventas-data');
    Route::get('/inicio-v2', [InicioV2Controller::class, 'index'])->name('inicio-v2.index');
    Route::get('/inicio-v2/ventas-en-vivo', [InicioV2Controller::class, 'ventasEnVivo'])->name('inicio-v2.ventas-en-vivo');
    Route::get('/dashboard', [ModuleHubController::class, 'dashboard'])->name('dashboard.index');

    Route::get('/procesos', [ModuleHubController::class, 'procesos'])->name('procesos.index');
    Route::get('/procesos/{departamento}', [ProcesoController::class, 'departamento'])->name('procesos.departamento');
    Route::post('/procesos/protocolo', [ProcesoController::class, 'guardarProtocolo'])->name('procesos.guardarProtocolo');
    Route::post('/procesos/base/actualizar', [ProcesoController::class, 'actualizarProcesoBase'])->name('procesos.actualizarProcesoBase');
    Route::post('/procesos/crear', [ProcesoController::class, 'crearProceso'])->name('procesos.crearProceso');
    Route::put('/procesos/{id}', [ProcesoController::class, 'actualizarProceso'])->name('procesos.actualizarProceso');
    Route::delete('/procesos/{id}', [ProcesoController::class, 'eliminarProceso'])->name('procesos.eliminarProceso');

    Route::prefix('contabilidad')->name('contabilidad.')->group(function () {
        Route::get('/', [ModuleHubController::class, 'contabilidad'])->name('index');
        Route::view('/inicio', 'contabilidad.index')->name('inicio');
        Route::get('/maestra-agencia', [ContabilidadMaestraAgenciaController::class, 'index'])->name('maestra-agencia');
        Route::get('/gasto-agencia', [ContabilidadGastoAgenciaController::class, 'index'])->name('gasto-agencia');
        Route::get('/clasificacion-cuentas', [ContabilidadClasificacionCuentaController::class, 'index'])->name('clasificacion-cuentas');
        Route::post('/clasificacion-cuentas', [ContabilidadClasificacionCuentaController::class, 'store'])->name('clasificacion-cuentas.store');
        Route::delete('/clasificacion-cuentas/{cuenta}', [ContabilidadClasificacionCuentaController::class, 'destroy'])->name('clasificacion-cuentas.destroy');
        Route::patch('/clasificacion-cuentas/{cuenta}/habilitar', [ContabilidadClasificacionCuentaController::class, 'habilitar'])->name('clasificacion-cuentas.habilitar');
        Route::get('/electricidad', [ContabilidadElectricidadController::class, 'index'])->name('electricidad');
        Route::get('/electricidad/data', [ContabilidadElectricidadController::class, 'data'])->name('electricidad.data');
        Route::post('/electricidad', [ContabilidadElectricidadController::class, 'store'])->name('electricidad.store');
        Route::put('/electricidad/{electricidad}', [ContabilidadElectricidadController::class, 'update'])->name('electricidad.update');
        Route::delete('/electricidad/{electricidad}', [ContabilidadElectricidadController::class, 'destroy'])->name('electricidad.destroy');
        Route::get('/electricidad/seguimiento-dia/data', [ContabilidadElectricidadController::class, 'seguimientoDiaData'])->name('electricidad.seguimiento-dia.data');
        Route::post('/electricidad/seguimiento-dia', [ContabilidadElectricidadController::class, 'storeSeguimientoDia'])->name('electricidad.seguimiento-dia.store');
        Route::put('/electricidad/seguimiento-dia/{id}/estatus', [ContabilidadElectricidadController::class, 'updateSeguimientoDiaStatus'])->name('electricidad.seguimiento-dia.update-status');
        Route::put('/electricidad/seguimiento-dia/{id}/medidor', [ContabilidadElectricidadController::class, 'updateSeguimientoDiaMedidor'])->name('electricidad.seguimiento-dia.update-medidor');
        Route::put('/electricidad/seguimiento-dia/{id}/observaciones', [ContabilidadElectricidadController::class, 'updateSeguimientoDiaObservaciones'])->name('electricidad.seguimiento-dia.update-observaciones');
        Route::delete('/electricidad/seguimiento-dia/{id}', [ContabilidadElectricidadController::class, 'destroySeguimientoDia'])->name('electricidad.seguimiento-dia.destroy');
        Route::get('/electricidad/averias-dia/data', [ContabilidadElectricidadController::class, 'averiasDiaData'])->name('electricidad.averias-dia.data');
        Route::post('/electricidad/averias-dia', [ContabilidadElectricidadController::class, 'storeAveriasDia'])->name('electricidad.averias-dia.store');
        Route::put('/electricidad/averias-dia/{id}/estatus', [ContabilidadElectricidadController::class, 'updateAveriasDiaStatus'])->name('electricidad.averias-dia.update-status');
        Route::put('/electricidad/averias-dia/{id}/medidor', [ContabilidadElectricidadController::class, 'updateAveriasDiaMedidor'])->name('electricidad.averias-dia.update-medidor');
        Route::put('/electricidad/averias-dia/{id}/observaciones', [ContabilidadElectricidadController::class, 'updateAveriasDiaObservaciones'])->name('electricidad.averias-dia.update-observaciones');
        Route::delete('/electricidad/averias-dia/{id}', [ContabilidadElectricidadController::class, 'destroyAveriasDia'])->name('electricidad.averias-dia.destroy');
        Route::view('/centro-costo', 'contabilidad.centro-costo')->name('centro-costo');
        Route::get('/validador-agencia', [ContabilidadValidadorAgenciaController::class, 'index'])
            ->name('validador-agencia');
        Route::post('/validador-agencia/procesar', [ContabilidadValidadorAgenciaController::class, 'procesar'])
            ->name('validador-agencia.procesar');
        Route::post('/validador-agencia/detalles/{validadorAgenciaDetalle}/aplicar', [ContabilidadValidadorAgenciaController::class, 'aplicar'])
            ->name('validador-agencia.aplicar');
        Route::get('/validador-agencia/{companyId}/{terminal}/historial', [ContabilidadValidadorAgenciaController::class, 'historial'])
            ->name('validador-agencia.historial');
        Route::get('/volantes-pago-socios', [ContabilidadVolantePagoSocioController::class, 'index'])
            ->name('volantes-pago-socios');
        Route::post('/volantes-pago-socios/procesar', [ContabilidadVolantePagoSocioController::class, 'procesar'])
            ->name('volantes-pago-socios.procesar');
        Route::get('/volantes-pago-socios/{detalle}/vista-previa', [ContabilidadVolantePagoSocioController::class, 'vistaPrevia'])
            ->name('volantes-pago-socios.vista-previa');
        Route::get('/volantes-pago-socios/{detalle}/pdf', [ContabilidadVolantePagoSocioController::class, 'descargar'])
            ->name('volantes-pago-socios.pdf');
        Route::post('/volantes-pago-socios/{detalle}/correo', [ContabilidadVolantePagoSocioController::class, 'enviar'])
            ->name('volantes-pago-socios.correo');
        Route::view('/movimiento-mayor', 'contabilidad.movimiento-mayor')->name('movimiento-mayor');
        Route::get('/reportes/comisiones', [ContabilidadComisionController::class, 'index'])->name('reportes.comisiones');
        Route::post('/reportes/comisiones/calcular-todas', [ContabilidadComisionController::class, 'calcularTodas'])->name('reportes.comisiones.calcular-todas');
        Route::get('/reportes/comisiones-por-grupo', [ContabilidadComisionController::class, 'gruposIndex'])->name('reportes.comisiones-por-grupo');
        Route::post('/reportes/comisiones-por-grupo/{subgrupo}/calcular', [ContabilidadComisionController::class, 'calcularGrupo'])->name('reportes.comisiones-por-grupo.calcular');
        Route::get('/reportes/comisiones/acuerdos/create', [ContabilidadComisionController::class, 'create'])->name('reportes.comisiones.acuerdos.create');
        Route::post('/reportes/comisiones/acuerdos', [ContabilidadComisionController::class, 'store'])->name('reportes.comisiones.acuerdos.store');
        Route::get('/reportes/comisiones/acuerdos/{acuerdo}/edit', [ContabilidadComisionController::class, 'edit'])->name('reportes.comisiones.acuerdos.edit');
        Route::post('/reportes/comisiones/acuerdos/{acuerdo}/clonar', [ContabilidadComisionController::class, 'clone'])->name('reportes.comisiones.acuerdos.clone');
        Route::post('/reportes/comisiones/acuerdos/{acuerdo}/calcular', [ContabilidadComisionController::class, 'calcular'])->name('reportes.comisiones.acuerdos.calcular');
        Route::put('/reportes/comisiones/acuerdos/{acuerdo}', [ContabilidadComisionController::class, 'update'])->name('reportes.comisiones.acuerdos.update');
        Route::delete('/reportes/comisiones/acuerdos/{acuerdo}', [ContabilidadComisionController::class, 'destroy'])->name('reportes.comisiones.acuerdos.destroy');
        Route::post('/reportes/comisiones/acuerdos/{acuerdo}/asignar-agencias', [ContabilidadComisionController::class, 'asignarAgencias'])->name('reportes.comisiones.acuerdos.asignar-agencias');
        Route::get('/reportes/estado-resultado', [ContabilidadEstadoResultadoController::class, 'index'])->name('reportes.estado-resultado');
        Route::get('/reportes/estado-resultado/meta', [ContabilidadEstadoResultadoController::class, 'meta'])->name('reportes.estado-resultado.meta');
        Route::get('/reportes/estado-resultado/data', [ContabilidadEstadoResultadoController::class, 'data'])->name('reportes.estado-resultado.data');
        Route::get('/reportes/flujo-ruta', [ContabilidadFlujoRutaController::class, 'index'])->name('reportes.flujo-ruta');
        Route::get('/reportes/flujo-ruta/meta', [ContabilidadFlujoRutaController::class, 'meta'])->name('reportes.flujo-ruta.meta');
        Route::get('/reportes/flujo-ruta/data', [ContabilidadFlujoRutaController::class, 'data'])->name('reportes.flujo-ruta.data');
        Route::get('/reportes/gastos-por-agencia-incentivo', [ContabilidadGastoIncentivoAgenciaController::class, 'index'])
            ->name('reportes.gastos-incentivo-agencia');
        Route::get('/reportes/gastos-por-agencia-incentivo/data', [ContabilidadGastoIncentivoAgenciaController::class, 'data'])
            ->name('reportes.gastos-incentivo-agencia.data');
        Route::get('/reportes/ingresos-loteka', [ContabilidadIngresoLotekaController::class, 'index'])
            ->name('reportes.ingresos-loteka');
    });

    Route::get('/api-cuentas', [Api::class, 'getCuentas']);
    Route::post('/api-cuentas', [Api::class, 'storeCuenta']);
    Route::post('/api-cuentas/sync', [Api::class, 'syncCuentas']);
    Route::put('/api-cuentas/{id}', [Api::class, 'updateCuenta']);
    Route::delete('/api-cuentas/{id}', [Api::class, 'destroyCuenta']);
    Route::get('/api-entradas', [Api::class, 'getEntradas']);
    Route::get('/api-entradas-diario', [Api::class, 'getEntradasDiario']);
    Route::get('/api-entradas-diario/exportar-csv', [Api::class, 'exportEntradasDiarioCsv'])
        ->name('contabilidad.movimiento-mayor.exportar-csv');
    Route::post('/api-entradas-diario/sync', [Api::class, 'syncEntradasDiario']);
    Route::delete('/api-entradas-diario', [Api::class, 'deleteEntradasDiario']);
    Route::get('/api-centros-costo/{centro}/cuentas', [CentroCostoCuentaController::class, 'index'])->name('contabilidad.centros-costo.cuentas');
    Route::put('/api-centros-costo/{centro}/cuenta', [CentroCostoCuentaController::class, 'update'])->name('contabilidad.centros-costo.cuenta');
    Route::get('/api-centros-costo', [Api::class, 'getCentrosCosto']);
    Route::post('/api-centros-costo/visibilidad', [Api::class, 'updateCentrosCostoVisibilidad']);
    Route::post('/api-centros-costo/sync', [Api::class, 'syncCentrosCosto']);
    Route::delete('/api-centros-costo/empresa', [Api::class, 'deleteCentrosCostoByEmpresa']);

    Route::get('/generar-token', [TokenController::class, 'generateToken'])->name('token.generate');
    Route::get('/iniciar-session', [TokenController::class, 'iniciarSession']);
    Route::get('/login-flash', [TokenController::class, 'loginFlash']);
    Route::get('/auto-proceso/{sistema}/config', [AutoProcesoConfigController::class, 'show']);
    Route::post('/auto-proceso/{sistema}/config', [AutoProcesoConfigController::class, 'update']);

    Route::get('/ventas-por-usuario-lotobet', fn () => view('lotobet.ventas-usuario'));
    Route::get('/faltantes-lotobet', fn () => view('lotobet.faltantes'));
    Route::get('/faltantes-lotonet', fn () => view('lotonet.faltantes'));
    Route::get('/ventas-por-producto-lotobet', fn () => view('lotobet.ventas-productos'));
    Route::get('/recargas-lotobet', fn () => view('lotobet.recargas'));
    Route::get('/premios-lotobet', fn () => view('lotobet.premios'));
    Route::get('/pagos-misma-empresa-lotobet', fn () => view('lotobet.pagos-misma-empresa'));
    Route::get('/pagos-aotra-empresa-lotobet', fn () => view('lotobet.pagos-aotra-empresa'));
    Route::get('/pagos-porotra-empresa-lotobet', fn () => view('lotobet.pagos-porotra-empresa'));
    Route::get('/asistencias-lotobet', fn () => view('lotobet.asistencias'));

    Route::get('/ventas-usuarios-lotobet', [VentasController::class, 'getVentasUsuariosLotobet']);
    Route::get('/save-ventas-usuarios-lotobet', [VentasController::class, 'saveVentasUsuariosLotobet']);
    Route::get('/delete-ventas-usuarios-lotobet', [VentasController::class, 'deleteVentasUsuariosLotobet']);

    Route::get('/get-faltantes-lotobet', [FaltantesController::class, 'getFaltantesLotobet']);
    Route::get('/save-faltantes-lotobet', [FaltantesController::class, 'saveFaltantesLotobet']);
    Route::get('/delete-faltantes-lotobet', [FaltantesController::class, 'deleteFaltantesLotobet']);

    Route::get('/ventas-producto-lotobet', [VentasProductosController::class, 'getVentasProductosLotobet']);
    Route::get('/save-ventas-producto-lotobet', [VentasProductosController::class, 'saveVentasProductosLotobet']);
    Route::get('/delete-ventas-producto-lotobet', [VentasProductosController::class, 'deleteVentasProductosLotobet']);

    Route::get('/get-recargas-lotobet', [RecargasController::class, 'getRecargasLotobet']);
    Route::get('/save-recargas-lotobet', [RecargasController::class, 'saveRecargasLotobet']);
    Route::get('/delete-recargas-lotobet', [RecargasController::class, 'deleteRecargasLotobet']);

    Route::get('/get-premios-lotobet', [PremioController::class, 'getPremiosLotobet']);
    Route::get('/save-premios-lotobet', [PremioController::class, 'savePremiosLotobet']);
    Route::get('/delete-premios-lotobet', [PremioController::class, 'deletePremiosLotobet']);

    Route::get('/get-pagos-misma-empresa-lotobet', [PagoMismaEmpresaController::class, 'getPagosMismaEmpresaLotobet']);
    Route::get('/save-pagos-misma-empresa-lotobet', [PagoMismaEmpresaController::class, 'savePagosMismaEmpresaLotobet']);
    Route::get('/delete-pagos-misma-empresa-lotobet', [PagoMismaEmpresaController::class, 'deletePagosMismaEmpresaLotobet']);

    Route::get('/get-pagos-aotra-empresa-lotobet', [PagoAOtraEmpresaController::class, 'getPagosLotobet']);
    Route::get('/save-pagos-aotra-empresa-lotobet', [PagoAOtraEmpresaController::class, 'savePagosLotobet']);
    Route::get('/delete-pagos-aotra-empresa-lotobet', [PagoAOtraEmpresaController::class, 'deletePagosLotobet']);

    Route::get('/get-pagos-porotra-empresa-lotobet', [PagoPorOtraEmpresaController::class, 'getPagosLotobet']);
    Route::get('/save-pagos-porotra-empresa-lotobet', [PagoPorOtraEmpresaController::class, 'savePagosLotobet']);
    Route::get('/delete-pagos-porotra-empresa-lotobet', [PagoPorOtraEmpresaController::class, 'deletePagosLotobet']);

    Route::get('/get-asistencias-lotobet', [AsistenciaController::class, 'getAsistenciasLotobet']);
    Route::get('/save-asistencias-lotobet', [AsistenciaController::class, 'saveAsistenciasLotobet']);
    Route::get('/delete-asistencias-lotobet', [AsistenciaController::class, 'deleteAsistenciasLotobet']);

    // Nueva vista para comparar asistencias (lotonet vs lotobet)
    Route::get('/agencias/asistencia-comparativa', [AsistenciaComparativaController::class, 'index'])->name('agencias.asistencia-comparativa');
    Route::get('/agencias/asistencia-comparativa/list', [AsistenciaComparativaController::class, 'list'])->name('agencias.asistencia-comparativa.list');
    Route::post('/agencias/asistencia-comparativa/send-mail', [AsistenciaComparativaController::class, 'enviarPorCoordinador'])->name('agencias.asistencia-comparativa.send-mail');

    Route::get('/ventas-por-usuario-lotonet', fn () => view('lotonet.ventas-usuario'));
    Route::get('/faltantes-lotonet', fn () => view('lotonet.faltantes'));
    Route::get('/paquetico-lotonet', fn () => view('lotonet.paquetico'));
    Route::get('/recargas-lotonet', fn () => view('lotonet.recargas'));
    Route::get('/ventas-por-producto-lotonet', fn () => view('lotonet.ventas-productos'));
    Route::get('/premios-lotonet', fn () => view('lotonet.premios'));
    Route::get('/pagos-misma-empresa-lotonet', fn () => view('lotonet.pagos-misma-empresa'));
    Route::get('/pagos-aotra-empresa-lotonet', fn () => view('lotonet.pagos-aotra-empresa'));
    Route::get('/pagos-porotra-empresa-lotonet', fn () => view('lotonet.pagos-porotra-empresa'));
    Route::get('/asistencias-lotonet', fn () => view('lotonet.asistencias'));

    Route::get('/ventas-usuarios-lotonet', [VentasController::class, 'getVentasUsuariosLotonet']);
    Route::get('/save-ventas-usuarios-lotonet', [VentasController::class, 'saveVentasUsuariosLotonet']);
    Route::get('/delete-ventas-usuarios-lotonet', [VentasController::class, 'deleteVentasUsuariosLotonet']);

    Route::get('/get-faltantes-lotonet', [FaltantesController::class, 'getFaltantesLotonet']);
    Route::get('/save-faltantes-lotonet', [FaltantesController::class, 'saveFaltantesLotonet']);
    Route::get('/delete-faltantes-lotonet', [FaltantesController::class, 'deleteFaltantesLotonet']);

    Route::get('/get-paquetico-lotonet', [PaqueticoController::class, 'get']);
    Route::get('/save-paquetico-lotonet', [PaqueticoController::class, 'save']);
    Route::get('/delete-paquetico-lotonet', [PaqueticoController::class, 'delete']);

    Route::get('/get-recargas-lotonet', [RecargasController::class, 'getRecargasLotonet']);
    Route::get('/save-recargas-lotonet', [RecargasController::class, 'saveRecargasLotonet']);
    Route::get('/delete-recargas-lotonet', [RecargasController::class, 'deleteRecargasLotonet']);

    Route::get('/ventas-producto-lotonet', [VentasProductosController::class, 'getVentasProductosLotonet']);
    Route::get('/save-ventas-producto-lotonet', [VentasProductosController::class, 'saveVentasProductosLotonet']);
    Route::get('/delete-ventas-producto-lotonet', [VentasProductosController::class, 'deleteVentasProductosLotonet']);

    Route::get('/get-premios-lotonet', [PremioController::class, 'getPremiosLotonet']);
    Route::get('/save-premios-lotonet', [PremioController::class, 'savePremiosLotonet']);
    Route::get('/delete-premios-lotonet', [PremioController::class, 'deletePremiosLotonet']);

    Route::get('/get-pagos-misma-empresa-lotonet', [PagoMismaEmpresaController::class, 'getPagosLotonet']);
    Route::get('/save-pagos-misma-empresa-lotonet', [PagoMismaEmpresaController::class, 'savePagosLotonet']);
    Route::get('/delete-pagos-misma-empresa-lotonet', [PagoMismaEmpresaController::class, 'deletePagosLotonet']);

    Route::get('/get-pagos-aotra-empresa-lotonet', [PagoAOtraEmpresaController::class, 'getPagosLotonet']);
    Route::get('/save-pagos-aotra-empresa-lotonet', [PagoAOtraEmpresaController::class, 'savePagosLotonet']);
    Route::get('/delete-pagos-aotra-empresa-lotonet', [PagoAOtraEmpresaController::class, 'deletePagosLotonet']);

    Route::get('/get-pagos-porotra-empresa-lotonet', [PagoPorOtraEmpresaController::class, 'getPagosLotonet']);
    Route::get('/save-pagos-porotra-empresa-lotonet', [PagoPorOtraEmpresaController::class, 'savePagosLotonet']);
    Route::get('/delete-pagos-porotra-empresa-lotonet', [PagoPorOtraEmpresaController::class, 'deletePagosLotonet']);

    Route::get('/get-asistencias-lotonet', [AsistenciaController::class, 'getAsistenciasLotonet']);
    Route::get('/save-asistencias-lotonet', [AsistenciaController::class, 'saveAsistenciasLotonet']);
    Route::get('/delete-asistencias-lotonet', [AsistenciaController::class, 'deleteAsistenciasLotonet']);

    Route::get('/mar-ventas', fn () => view('mar.ventas'));

    Route::get('/get-mar-ventas', [MarController::class, 'getVentas']);
    Route::get('/save-mar-ventas', [MarController::class, 'saveVentas']);
    Route::get('/delete-mar-ventas', [MarController::class, 'deleteVentas']);
    Route::get('/ventas-mar-dashboard', [MarController::class, 'dashboardVentasMar']);
    Route::get('/ventas-mar-dashboard/data', [MarController::class, 'dashboardVentasMarData']);

    Route::middleware('role_or_permission:superadmin|admin|rh|recursos_humanos.view')->group(function () {
        Route::get('/recursos-humanos', [RecursosHumanosController::class, 'index'])->name('recursos-humanos.index');
        Route::get('/recursos-humanos/ponche-por-cedula', [PonchePorCedulaController::class, 'index'])
            ->middleware('permission:recursos_humanos.ponche_por_cedula.view')
            ->name('recursos-humanos.ponche-por-cedula.index');
        Route::get('/recursos-humanos/ponche-por-cedula/list', [PonchePorCedulaController::class, 'list'])
            ->middleware('permission:recursos_humanos.ponche_por_cedula.view')
            ->name('recursos-humanos.ponche-por-cedula.list');
        Route::get('/recursos-humanos/novedades-feriados', [NovedadesFeriadosController::class, 'index'])
            ->middleware('permission:recursos_humanos.ponche_por_cedula.view')
            ->name('recursos-humanos.novedades-feriados.index');
        Route::get('/recursos-humanos/novedades-feriados/list', [NovedadesFeriadosController::class, 'list'])
            ->middleware('permission:recursos_humanos.ponche_por_cedula.view')
            ->name('recursos-humanos.novedades-feriados.list');
        Route::get('/recursos-humanos/validador-incentivos', [ValidadorIncentivoController::class, 'index'])
            ->name('recursos-humanos.validador-incentivos.index');
        Route::get('/recursos-humanos/validador-incentivos/exportar', [ValidadorIncentivoController::class, 'export'])
            ->name('recursos-humanos.validador-incentivos.export');
        Route::get('/recursos-humanos/agencias-cerradas-domingos', [AgenciasCerradasDomingosController::class, 'index'])
            ->name('recursos-humanos.agencias-cerradas-domingos.index');
        Route::get('/recursos-humanos/agencias-cerradas-domingos/exportar', [AgenciasCerradasDomingosController::class, 'exportar'])
            ->name('recursos-humanos.agencias-cerradas-domingos.exportar');
        Route::get('/recursos-humanos/nomina-domingo', [NominaDomingoController::class, 'index'])
            ->name('recursos-humanos.nomina-domingo.index');
        Route::get('/recursos-humanos/nomina-domingo/auditoria', [NominaDomingoController::class, 'auditoria'])
            ->middleware('role:superadmin|admin2')
            ->name('recursos-humanos.nomina-domingo.auditoria');
        Route::get('/recursos-humanos/nomina-domingo/consultar-cedula', [NominaDomingoController::class, 'consultarCedula'])
            ->name('recursos-humanos.nomina-domingo.consultar-cedula');
        Route::get('/recursos-humanos/nomina-domingo/informe-ejecutivo', [NominaDomingoController::class, 'informeEjecutivo'])
            ->name('recursos-humanos.nomina-domingo.informe-ejecutivo');
        Route::get('/recursos-humanos/nomina-domingo/pago-txt', [NominaDomingoController::class, 'pagoTxt'])
            ->name('recursos-humanos.nomina-domingo.pago-txt');
        Route::post('/recursos-humanos/nomina-domingo/cargar-ventas', [NominaDomingoController::class, 'cargarVentas'])
            ->name('recursos-humanos.nomina-domingo.cargar-ventas');
        Route::post('/recursos-humanos/nomina-domingo/recargas-pendientes/resolver', [NominaDomingoController::class, 'resolverRecargaPendiente'])
            ->name('recursos-humanos.nomina-domingo.recargas-pendientes.resolver');
        Route::post('/recursos-humanos/nomina-domingo/configuracion', [NominaDomingoController::class, 'actualizarConfiguracion'])
            ->name('recursos-humanos.nomina-domingo.configuracion');
        Route::post('/recursos-humanos/nomina-domingo/enviar-telegram', [NominaDomingoController::class, 'enviarTelegram'])
            ->name('recursos-humanos.nomina-domingo.enviar-telegram');
        Route::post('/recursos-humanos/nomina-domingo/terminales-excluidas/reconocer', [NominaDomingoController::class, 'reconocerTerminalesExcluidas'])
            ->name('recursos-humanos.nomina-domingo.terminales-excluidas.reconocer');
        Route::get('/recursos-humanos/nomina-domingo/terminales-excluidas', [NominaDomingoController::class, 'listarTerminalesExcluidas'])
            ->name('recursos-humanos.nomina-domingo.terminales-excluidas.index');
        Route::post('/recursos-humanos/nomina-domingo/terminales-excluidas', [NominaDomingoController::class, 'guardarTerminalesExcluidas'])
            ->name('recursos-humanos.nomina-domingo.terminales-excluidas.store');
        Route::get('/recursos-humanos/nomina-domingo/terminales-excluidas/plantilla', [NominaDomingoController::class, 'plantillaTerminalesExcluidas'])
            ->name('recursos-humanos.nomina-domingo.terminales-excluidas.plantilla');
        Route::post('/recursos-humanos/nomina-domingo/terminales-doble-turno/reconocer', [NominaDomingoController::class, 'reconocerTerminalesDobleTurno'])
            ->name('recursos-humanos.nomina-domingo.terminales-doble-turno.reconocer');
        Route::get('/recursos-humanos/nomina-domingo/terminales-doble-turno', [NominaDomingoController::class, 'listarTerminalesDobleTurno'])
            ->name('recursos-humanos.nomina-domingo.terminales-doble-turno.index');
        Route::post('/recursos-humanos/nomina-domingo/terminales-doble-turno', [NominaDomingoController::class, 'guardarTerminalesDobleTurno'])
            ->name('recursos-humanos.nomina-domingo.terminales-doble-turno.store');
        Route::get('/empleados', [EmpleadoController::class, 'index']);
        Route::get('/empleados/list', [EmpleadoController::class, 'list']);
        Route::get('/empleados/exportar', [EmpleadoController::class, 'export'])->name('empleados.export');
        Route::get('/empleados/dashboard', [EmpleadoController::class, 'dashboard']);
        Route::get('/empleados/ventas-bet-sin-maestra', [EmpleadoController::class, 'ventasBetSinMaestra'])
            ->name('empleados.ventas-bet-sin-maestra');
        Route::get('/empleados/ventas-bet-sin-maestra/list', [EmpleadoController::class, 'listVentasBetSinMaestra'])
            ->name('empleados.ventas-bet-sin-maestra.list');
        Route::get('/empleados/show/{id}', [EmpleadoController::class, 'show']);
        Route::post('/empleados/store', [EmpleadoController::class, 'store']);
        Route::get('/empleados/destroy/{id}', [EmpleadoController::class, 'destroy']);
        Route::get('/empleados/sincronizar', [EmpleadoController::class, 'sincronizar']);
        Route::post('/empleados/sincronizar-lote', [EmpleadoController::class, 'sincronizarLote'])
            ->name('empleados.sincronizar-lote');
        Route::get('/recursos-humanos/novedades-horario', [NovedadHorarioController::class, 'index'])
            ->name('recursos-humanos.novedades-horario.index');
        Route::get('/recursos-humanos/novedades-horario/list', [NovedadHorarioController::class, 'list'])
            ->name('recursos-humanos.novedades-horario.list');
        Route::get('/recursos-humanos/novedades-horario/export', [NovedadHorarioController::class, 'export'])
            ->name('recursos-humanos.novedades-horario.export');
        Route::get('/recursos-humanos/novedades-horario/export-pago', [NovedadHorarioController::class, 'exportPago'])
            ->name('recursos-humanos.novedades-horario.export-pago');
        Route::get('/recursos-humanos/novedades-horario/detalle', [NovedadHorarioController::class, 'detalle'])
            ->name('recursos-humanos.novedades-horario.detalle');
        Route::prefix('recursos-humanos/seguimiento-cruce-usuarios')->name('recursos-humanos.cruce-usuarios.')->group(function () {
            Route::get('/', [CruceUsuarioSeguimientoController::class, 'index'])->name('index');
            Route::get('/list', [CruceUsuarioSeguimientoController::class, 'list'])->name('list');
            Route::post('/iniciar-masivo', [CruceUsuarioSeguimientoController::class, 'iniciarMasivo'])->name('iniciar-masivo');
            Route::post('/{seguimiento}/iniciar', [CruceUsuarioSeguimientoController::class, 'iniciar'])->name('iniciar');
            Route::post('/{seguimiento}/finalizar', [CruceUsuarioSeguimientoController::class, 'finalizar'])->name('finalizar');
        });

        Route::prefix('entrevistas-online')->name('entrevistas-online.')->group(function () {
            Route::get('/', [EntrevistaOnlineController::class, 'index'])->name('index');
            Route::get('/list', [EntrevistaOnlineController::class, 'list'])->name('list');
            Route::get('/{id}', [EntrevistaOnlineController::class, 'show'])->name('show')->whereNumber('id');
            Route::post('/', [EntrevistaOnlineController::class, 'store'])->name('store');
            Route::put('/{id}', [EntrevistaOnlineController::class, 'update'])->name('update')->whereNumber('id');
            Route::delete('/{id}', [EntrevistaOnlineController::class, 'destroy'])->name('destroy')->whereNumber('id');
        });

        Route::get('/empleados-no-regularizados', [EmpleadoController::class, 'noRegularizados']);
        Route::get('/empleados-no-regularizados/list', [EmpleadoController::class, 'listNoRegularizados']);
        Route::get('/ventas-sin-empleado', [EmpleadoController::class, 'ventasSinEmpleado']);
        Route::get('/ventas-sin-empleado/list', [EmpleadoController::class, 'listVentasSinEmpleado']);

        Route::resource('registro-empleados', RegistroEmpleadoController::class);
    });

    Route::middleware('role_or_permission:superadmin|admin|rh|reportes.view')->group(function () {
        Route::get('/reportes', [ReporteController::class, 'indexReportes'])->name('reportes.index');

        Route::get('/reportes-ventas-usuario-bet', [ReporteController::class, 'ventasUsuarioBet']);
        Route::get('/reportes-ventas-usuario-bet/list', [ReporteController::class, 'listVentasUsuarioBet']);
        Route::get('/reportes-ventas-usuario-bet/excel', [ReporteController::class, 'excelVentasUsuarioBet']);
        Route::get('/reportes-ventas-usuario-bet/pdf', [ReporteController::class, 'pdfVentasUsuarioBet']);

        Route::get('/reportes-faltantes-bet', [ReporteController::class, 'faltantesBet']);
        Route::get('/reportes-faltantes-bet/list', [ReporteController::class, 'listFaltantesBet']);
        Route::get('/reportes-faltantes-bet/excel', [ReporteController::class, 'excelFaltantesBet']);
        Route::get('/reportes-faltantes-bet/pdf', [ReporteController::class, 'pdfFaltantesBet']);

        Route::get('/reportes-cuadre-ventas', [ReporteController::class, 'cuadreVentas']);
        Route::get('/reportes-cuadre-ventas/list', [ReporteController::class, 'listCuadreVentas']);
        Route::get('/reportes-cuadre-premios', [ReporteController::class, 'cuadrePremios'])->name('reportes.cuadre-premios');
        Route::get('/reportes-cuadre-premios/list', [ReporteController::class, 'listCuadrePremios'])->name('reportes.cuadre-premios.list');
        Route::get('/reportes-ventas-por-ruta', [ReporteController::class, 'ventasPorRuta']);
        Route::get('/reportes-ventas-por-ruta/list', [ReporteController::class, 'listVentasPorRuta']);

        Route::get('/reportes-ventas-agencia-periodo', [ReporteController::class, 'ventasAgenciaPeriodo']);
        Route::get('/reportes-ventas-agencia-periodo/list', [ReporteController::class, 'listVentasAgenciaPeriodo']);

        Route::get('/reportes-ventas-por-agencia', [ReporteController::class, 'ventasPorAgencia']);
        Route::get('/reportes-ventas-por-agencia/list', [ReporteController::class, 'listVentasPorAgencia']);
        Route::get('/reportes-ventas-por-agencia/agencia', [ReporteController::class, 'buscarAgencia']);

        Route::get('/reportes-movimiento-terminal', [MovimientoTerminalReporteController::class, 'index'])->name('reportes.movimiento-terminal');
        Route::get('/reportes-movimiento-terminal/list', [MovimientoTerminalReporteController::class, 'data'])->name('reportes.movimiento-terminal.list');
        Route::get('/reportes-movimiento-terminal/agencia', [MovimientoTerminalReporteController::class, 'agencia'])->name('reportes.movimiento-terminal.agencia');

        Route::get('/reportes-ventas-por-cedula', [ReporteController::class, 'ventasPorCedula']);
        Route::get('/reportes-ventas-por-cedula/list', [ReporteController::class, 'listVentasPorCedula']);

        Route::get('/reportes-cruce-usuarios', [ReporteController::class, 'cruceUsuarios']);
        Route::get('/reportes-cruce-usuarios/list', [ReporteController::class, 'listCruceUsuarios']);
        Route::get('/reportes-cruce-usuarios/sin-cedula-fechas', [ReporteController::class, 'listCruceUsuariosSinCedulaFechas']);
        Route::post('/reportes-cruce-usuarios/seguimiento', [CruceUsuarioSeguimientoController::class, 'storeFromReporte'])
            ->name('reportes.cruce-usuarios.seguimiento.store');
        Route::get('/reportes-diferencias-incentivos-cruce', [ReporteController::class, 'diferenciasIncentivosCruceUsuarios']);
        Route::get('/reportes-diferencias-incentivos-cruce/list', [ReporteController::class, 'listDiferenciasIncentivosCruceUsuarios']);

        Route::get('/reportes-compensacion', [ReporteController::class, 'compensacion']);
        Route::get('/reportes-compensacion/list', [ReporteController::class, 'listCompensacion']);
        Route::get('/reportes-compensacion/pdf-grupo-joselito', [ReporteController::class, 'pdfCompensacionGrupoJoselito']);

        Route::get('/reportes-verificador-usuarios', [ReporteController::class, 'verificadorUsuarios']);
        Route::get('/reportes-verificador-usuarios/list', [ReporteController::class, 'listVerificadorUsuarios']);
        Route::get('/reportes-verificador-usuarios/excel', [ReporteController::class, 'excelVerificadorUsuarios']);

        Route::get('/reportes-gestion-agencias', [GestionAgenciasReporteController::class, 'index'])->name('reportes.gestion-agencias');
        Route::post('/reportes-gestion-agencias/procesar', [GestionAgenciasReporteController::class, 'procesar'])->name('reportes.gestion-agencias.procesar');
        Route::get('/reportes-gestion-agencias/data', [GestionAgenciasReporteController::class, 'data'])->name('reportes.gestion-agencias.data');
        Route::get('/reportes-gestion-agencias/pdf', [GestionAgenciasReporteController::class, 'pdf'])->name('reportes.gestion-agencias.pdf');
    });

    Route::resource('agencias', AgenciaController::class);
    Route::get('agencias-list', [AgenciaController::class, 'list'])->name('agencias.list');
    Route::get('agencias-export', [AgenciaController::class, 'export'])->name('agencias.export');
    Route::post('agencias-import', [AgenciaController::class, 'import'])->name('agencias.import');
    Route::post('agencias-mass-update', [AgenciaController::class, 'massUpdate'])->name('agencias.mass-update');
    Route::post('agencias-actualizar-horario', [AgenciaController::class, 'actualizarHorarioMasivo'])->name('agencias.actualizar-horario');
    Route::post('agencias-mass-update-preview', [AgenciaController::class, 'massUpdatePreview'])->name('agencias.mass-update-preview');
    Route::post('agencias-actualizar-desde-cc', [AgenciaController::class, 'actualizarDesdeCentroCosto'])->name('agencias.actualizar-desde-cc');
    Route::get('agencias-no-registradas-venta-fija-semana', [AgenciaController::class, 'noRegistradasVentaFijaSemana'])->name('agencias.no-registradas-venta-fija-semana');
    Route::post('agencias-no-registradas-registrar', [AgenciaController::class, 'registrarNoRegistradasVentaFija'])->name('agencias.no-registradas.registrar');
    Route::post('agencias-no-registradas-registrar-terminal', [AgenciaController::class, 'registrarTerminalNoRegistrada'])->name('agencias.no-registradas.registrar-terminal');
    Route::get('agencias-inactivas', [AgenciaController::class, 'agenciasInactivas'])->name('agencias.inactivas');
    Route::get('agencias-sin-venta-30-dias', [AgenciaController::class, 'agenciasSinVentaTreintaDias'])->name('agencias.sin-venta-30-dias');
    Route::get('agencias-inactivas-con-venta-30-dias', [AgenciaController::class, 'agenciasInactivasConVentaTreintaDias'])->name('agencias.inactivas-con-venta-30-dias');
    Route::get('agencias-no-registradas-con-venta-30-dias', [AgenciaController::class, 'agenciasNoRegistradasConVentaTreintaDias'])->name('agencias.no-registradas-con-venta-30-dias');
    Route::get('agencias-evidencia-pdf', [AgenciaController::class, 'evidenciaPdf'])->name('agencias.evidencia-pdf');
    Route::get('agencias-boletines', [AgenciaController::class, 'boletines'])->name('agencias.boletines.index');
    Route::get('agencias-boletines/{archivo}', [AgenciaController::class, 'verBoletin'])
        ->where('archivo', '[A-Za-z0-9_.-]+')
        ->name('agencias.boletines.ver');
    Route::post('agencias-sin-venta-30-dias-desactivar', [AgenciaController::class, 'desactivarAgenciasSinVentaTreintaDias'])->name('agencias.sin-venta-30-dias.desactivar');
    Route::post('agencias-actualizar-estatus', [AgenciaController::class, 'actualizarEstatusAgencia'])->name('agencias.actualizar-estatus');
    Route::get('agencias-para-actualizar', [AgenciaController::class, 'agenciasParaActualizar'])->name('agencias.para-actualizar');
    Route::get('agencias-template', [AgenciaController::class, 'template'])->name('agencias.template');
    Route::get('agencias-mass-update-template', [AgenciaController::class, 'massUpdateTemplate'])->name('agencias.mass-update-template');
    Route::get('agencias-incumplimientos-horario', [AgenciaController::class, 'incumplimientosHorario'])->name('agencias.incumplimientos');
    Route::get('agencias-incumplimientos-horario/list', [AgenciaController::class, 'listIncumplimientosHorario'])->name('agencias.incumplimientos.list');
    Route::post('agencias-incumplimientos-horario/send-mail', [AgenciaController::class, 'enviarMiniReporteIncumplimiento'])->name('agencias.incumplimientos.send-mail');

    Route::resource('usuarios', UserController::class)->except(['show']);
    Route::post('usuarios/{usuario}/reset-password', [UserController::class, 'resetPassword'])->name('usuarios.reset-password');
    Route::get('usuarios-list', [UserController::class, 'list'])->name('usuarios.list');
    Route::get('/superadmin/sesiones', [SuperAdminSesionController::class, 'index'])
        ->middleware('role:superadmin|admin2')
        ->name('superadmin.sesiones.index');
    Route::get('coordinador-operador/empleados', [CoordinadorOperadorController::class, 'empleados'])
        ->name('coordinador-operador.empleados');
    Route::get('coordinador-operador/exportar/excel', [CoordinadorOperadorController::class, 'export'])
        ->name('coordinador-operador.export');
    Route::get('coordinador-operador/{coordinador_operador}/agencias/excel', [CoordinadorOperadorController::class, 'exportarAgencias'])
        ->name('coordinador-operador.agencias.export');
    Route::post('coordinador-operador/{coordinador_operador}/intercambiar', [CoordinadorOperadorController::class, 'intercambiar'])
        ->name('coordinador-operador.intercambiar');
    Route::get('coordinador-operador/auditoria', [CoordinadorOperadorController::class, 'auditoria'])
        ->middleware('role:superadmin|admin2')
        ->name('coordinador-operador.auditoria');
    Route::resource('coordinador-operador', CoordinadorOperadorController::class)->except(['show', 'edit']);
    Route::post('coordinador-operador/{coordinador_operador}/asignar-agencias', [CoordinadorOperadorController::class, 'asignarAgencias'])
        ->name('coordinador-operador.asignar-agencias');

    Route::post('zona-encargados/zonas', [ZonaController::class, 'store'])->name('zona-encargados.zonas.store');
    Route::put('zona-encargados/zonas/{zona}', [ZonaController::class, 'update'])->name('zona-encargados.zonas.update');
    Route::delete('zona-encargados/zonas/{zona}', [ZonaController::class, 'destroy'])->name('zona-encargados.zonas.destroy');
    Route::get('zona-encargados/empleados', [ZonaEncargadoController::class, 'empleados'])
        ->name('zona-encargados.empleados');
    Route::get('zona-encargados/exportar/excel', [ZonaEncargadoController::class, 'export'])
        ->name('zona-encargados.export');
    Route::get('zona-encargados/{zona_encargado}/agencias/excel', [ZonaEncargadoController::class, 'exportarAgencias'])
        ->name('zona-encargados.agencias.export');
    Route::post('zona-encargados/{zona_encargado}/intercambiar', [ZonaEncargadoController::class, 'intercambiar'])
        ->name('zona-encargados.intercambiar');
    Route::get('zona-encargados/auditoria', [ZonaEncargadoController::class, 'auditoria'])
        ->middleware('role:superadmin|admin2')
        ->name('zona-encargados.auditoria');
    Route::resource('zona-encargados', ZonaEncargadoController::class)->except(['show', 'edit']);
    Route::patch('zona-encargados/{zona_encargado}/usuario', [ZonaEncargadoController::class, 'asignarUsuario'])
        ->name('zona-encargados.usuario');
    Route::post('zona-encargados/{zona_encargado}/asignar-agencias', [ZonaEncargadoController::class, 'asignarAgencias'])
        ->name('zona-encargados.asignar-agencias');

    Route::resource('roles', RoleController::class)->except(['show']);
    Route::resource('permissions', PermissionController::class)->except(['show']);

    Route::prefix('mantenimiento')->name('mantenimiento.')->group(function () {
        Route::get('/', [ModuleHubController::class, 'mantenimiento'])->name('index');
        Route::get('/selector-agencia', [SelectorAgenciaController::class, 'index'])->name('selector-agencia');
        Route::post('/selector-agencia/seleccion', [SelectorAgenciaController::class, 'guardarSeleccion'])->name('selector-agencia.seleccion');
        Route::get('/ponche-por-cedula-ventas', [PonchePorCedulaController::class, 'cargarVentasIndex'])
            ->middleware('permission:mantenimiento.view')->name('ponche-por-cedula-ventas.index');
        Route::post('/ponche-por-cedula-ventas', [PonchePorCedulaController::class, 'cargarVentas'])
            ->middleware('permission:mantenimiento.view')->name('ponche-por-cedula-ventas.store');
        Route::post('/ponche-por-cedula-ventas/lote', [PonchePorCedulaController::class, 'cargarVentasLote'])
            ->middleware('permission:mantenimiento.view')->name('ponche-por-cedula-ventas.lote');
        Route::post('/ponche-por-cedula-ventas/pool', [PonchePorCedulaController::class, 'cargarVentasPool'])
            ->middleware('permission:mantenimiento.view')->name('ponche-por-cedula-ventas.pool');
        Route::post('/ponche-por-cedula-ventas/fragmento', [PonchePorCedulaController::class, 'subirFragmento'])
            ->middleware('permission:mantenimiento.view')->name('ponche-por-cedula-ventas.fragmento');
        Route::post('/ponche-por-cedula-ventas/finalizar', [PonchePorCedulaController::class, 'finalizarLote'])
            ->middleware('permission:mantenimiento.view')->name('ponche-por-cedula-ventas.finalizar');
        Route::get('/ponche-por-cedula-ventas/progreso/{token}', [PonchePorCedulaController::class, 'progresoCargaVentas'])
            ->middleware('permission:mantenimiento.view')->name('ponche-por-cedula-ventas.progreso');
        Route::get('/tipo-pago', [MantenimientoTipoPagoController::class, 'index'])->name('tipo-pago.index');
        Route::get('/tipo-pago/data', [MantenimientoTipoPagoController::class, 'data'])->name('tipo-pago.data');
        Route::post('/tipo-pago', [MantenimientoTipoPagoController::class, 'store'])->name('tipo-pago.store');
        Route::get('/solicitudes-terminales', [SolicitudTerminalController::class, 'index'])->name('solicitudes-terminales.index');
        Route::post('/solicitudes-terminales/sugerir', [SolicitudTerminalController::class, 'preview'])->name('solicitudes-terminales.preview');
        Route::post('/solicitudes-terminales', [SolicitudTerminalController::class, 'store'])->name('solicitudes-terminales.store');
        Route::put('/solicitudes-terminales/{solicitudTerminal}/aprobaciones', [SolicitudTerminalController::class, 'updateAprobaciones'])->name('solicitudes-terminales.aprobaciones');
        Route::get('/solicitudes-terminales/{solicitudTerminal}/datos', [SolicitudTerminalController::class, 'datos'])->name('solicitudes-terminales.datos');
        Route::put('/solicitudes-terminales/{solicitudTerminal}/datos', [SolicitudTerminalController::class, 'updateDatos'])->name('solicitudes-terminales.datos.update');
        Route::get('/solicitudes-terminales/{solicitudTerminal}/excel', [SolicitudTerminalController::class, 'excel'])->name('solicitudes-terminales.excel');
        Route::get('/solicitudes-terminales/{solicitudTerminal}/pdf', [SolicitudTerminalController::class, 'pdf'])->name('solicitudes-terminales.pdf');
        Route::post('/solicitudes-terminales/{solicitudTerminal}/correo', [SolicitudTerminalController::class, 'enviarCorreo'])->name('solicitudes-terminales.correo');
        Route::get('/catalogo-juegos', [CatalogoJuegoController::class, 'index'])->name('catalogo-juegos.index');
        Route::get('/catalogo-juegos/detectar-nuevos', [CatalogoJuegoController::class, 'detectarNuevos'])->name('catalogo-juegos.detectar-nuevos');
        Route::get('/catalogo-juegos/comparativo-sql', [CatalogoJuegoController::class, 'comparativoSql'])->name('catalogo-juegos.comparativo-sql');
        Route::post('/catalogo-juegos/insertar-detectados', [CatalogoJuegoController::class, 'insertarDetectados'])->name('catalogo-juegos.insertar-detectados');
        Route::post('/catalogo-juegos', [CatalogoJuegoController::class, 'store'])->name('catalogo-juegos.store');
        Route::put('/catalogo-juegos/{catalogoJuego}', [CatalogoJuegoController::class, 'update'])->name('catalogo-juegos.update');
        Route::delete('/catalogo-juegos/{catalogoJuego}', [CatalogoJuegoController::class, 'destroy'])->name('catalogo-juegos.destroy');
        Route::get('/zonas-geograficas/opciones', [ZonaGeograficaController::class, 'opciones'])->name('zonas-geograficas.opciones');
        Route::resource('/zonas-geograficas', ZonaGeograficaController::class)
            ->parameters(['zonas-geograficas' => 'zonaGeografica'])
            ->except(['create', 'show', 'edit']);
    });

    Route::get('/reportes-bi/resumen-ventas', fn () => view('reportes-bi.resumen-ventas'));
    Route::get('/reportes-bi/ventas-usuarios', fn () => view('reportes-bi.ventas-usuarios'));
    Route::get('/reportes-bi/faltantes', fn () => view('reportes-bi.faltantes'));

    Route::get('/comercial', [ModuleHubController::class, 'comercial'])->name('comercial.index');
    Route::get('/comercial/resumen', [ComercialController::class, 'index'])->name('comercial.resumen');
    Route::get('/comercial/kpi-ventas', [ComercialController::class, 'kpiVentas'])->name('comercial.kpi-ventas');
    Route::get('/comercial/kpi-ventas-v', [ComercialController::class, 'kpiVentasV'])->name('comercial.kpi-ventas-v');
    Route::get('/comercial/agencia-plan', [ComercialController::class, 'agenciaPlan'])->name('comercial.agencia-plan');
    Route::get('/comercial/agencia-plan/export', [ComercialController::class, 'agenciaPlanExport'])->name('comercial.agencia-plan.export');
    Route::get('/comercial/gestion-usuarios', [ComercialController::class, 'gestionUsuarios'])->name('comercial.gestion-usuarios');
    Route::post('/comercial/gestion-usuarios/analizar', [ComercialController::class, 'analizarGestionUsuarios'])->name('comercial.gestion-usuarios.analizar');
    Route::get('/comercial/meta-incentivo', [MetaIncentivoController::class, 'index'])->name('comercial.meta-incentivo');
    Route::get('/comercial/meta-incentivo/export', [MetaIncentivoController::class, 'export'])->name('comercial.meta-incentivo.export');
    Route::post('/comercial/meta-incentivo/send-mail', [MetaIncentivoController::class, 'enviarMiniReporte'])->name('comercial.meta-incentivo.send-mail');
    Route::get('/comercial/ventas-producto', fn () => view('comercial.ventas-producto'))->name('comercial.ventas-producto');

    // Modulo Operaciones
    Route::get('/operaciones', [ModuleHubController::class, 'operaciones'])->name('operaciones.index');
    Route::get('/operaciones/bancos', [BancoOperacionController::class, 'index'])->name('operaciones.bancos.index');
    Route::get('/operaciones/bancos/cuentas/{empresaId}', [BancoOperacionController::class, 'cuentas'])->name('operaciones.bancos.cuentas');
    Route::post('/operaciones/bancos', [BancoOperacionController::class, 'store'])->name('operaciones.bancos.store');
    Route::put('/operaciones/bancos/{banco}', [BancoOperacionController::class, 'update'])->name('operaciones.bancos.update');
    Route::delete('/operaciones/bancos/{banco}', [BancoOperacionController::class, 'destroy'])->name('operaciones.bancos.destroy');
    Route::get('/operaciones/deposito-ruta', [OperacionDepositoRutaController::class, 'index'])->name('operaciones.deposito-ruta');
    Route::get('/operaciones/deposito-ruta/data', [OperacionDepositoRutaController::class, 'data'])->name('operaciones.deposito-ruta.data');
    Route::post('/operaciones/deposito-ruta/{deposito}/estado', [OperacionDepositoRutaController::class, 'updateEstado'])->name('operaciones.deposito-ruta.estado');
    Route::get('/operaciones/panel', fn () => view('operaciones.panel'))->name('operaciones.panel');
    Route::get('/operaciones/gestion', fn () => view('operaciones.gestion'))->name('operaciones.gestion');
    Route::get('/operaciones/rutas-consolidadas', [OperacionesRutasConsolidadasController::class, 'index'])->name('operaciones.rutas-consolidadas');
    Route::post('/operaciones/rutas-consolidadas/procesar', [OperacionesRutasConsolidadasController::class, 'procesar'])->name('operaciones.rutas-consolidadas.procesar');
    Route::get('/operaciones/agencias-sin-cuadrar', [OperacionesAgenciasSinCuadrarController::class, 'index'])->name('operaciones.agencias-sin-cuadrar');
    Route::post('/operaciones/agencias-sin-cuadrar/procesar', [OperacionesAgenciasSinCuadrarController::class, 'procesar'])->name('operaciones.agencias-sin-cuadrar.procesar');
    Route::get('/operaciones/agencias-sin-cuadrar/pdf', [OperacionesAgenciasSinCuadrarController::class, 'pdf'])->name('operaciones.agencias-sin-cuadrar.pdf');
    Route::get('/operaciones/movimientos-rutas', [OperacionesMovimientosRutasController::class, 'index'])->name('operaciones.movimientos-rutas');
    Route::post('/operaciones/movimientos-rutas/procesar', [OperacionesMovimientosRutasController::class, 'procesar'])->name('operaciones.movimientos-rutas.procesar');
    Route::get('/operaciones/movimientos-rutas-v2', [OperacionesMovimientosRutasV2Controller::class, 'index'])->name('operaciones.movimientos-rutas-v2');
    Route::post('/operaciones/movimientos-rutas-v2/procesar', [OperacionesMovimientosRutasV2Controller::class, 'procesar'])->name('operaciones.movimientos-rutas-v2.procesar');
    Route::delete('/operaciones/movimientos-rutas-v2/importaciones/{importacion}', [OperacionesMovimientosRutasV2Controller::class, 'eliminarImportacion'])->name('operaciones.movimientos-rutas-v2.importaciones.eliminar');
    Route::post('/operaciones/movimientos-rutas-v2/depositos', [OperacionesMovimientosRutasV2Controller::class, 'guardarDeposito'])->name('operaciones.movimientos-rutas-v2.depositos.guardar');
    Route::post('/operaciones/movimientos-rutas-v2/transferencias', [OperacionesMovimientosRutasV2Controller::class, 'guardarTransferencia'])->name('operaciones.movimientos-rutas-v2.transferencias.guardar');
    Route::post('/operaciones/movimientos-rutas-v2/depositos-central', [OperacionesMovimientosRutasV2Controller::class, 'guardarDepositoCentral'])->name('operaciones.movimientos-rutas-v2.depositos-central.guardar');
    Route::get('/operaciones/movimientos-rutas-v2/depositos-central/{deposito_central}/recibo', [OperacionesMovimientosRutasV2Controller::class, 'reciboDepositoCentral'])->name('operaciones.movimientos-rutas-v2.depositos-central.recibo');
    Route::delete('/operaciones/movimientos-rutas-v2/depositos-central/{deposito_central}', [OperacionesMovimientosRutasV2Controller::class, 'eliminarDepositoCentral'])->name('operaciones.movimientos-rutas-v2.depositos-central.eliminar');
    Route::get('/operaciones/movimientos-rutas-v2/transferencias/{transferencia}/recibo', [OperacionesMovimientosRutasV2Controller::class, 'reciboTransferencia'])->name('operaciones.movimientos-rutas-v2.transferencias.recibo');
    Route::delete('/operaciones/movimientos-rutas-v2/depositos/{deposito}', [OperacionesMovimientosRutasV2Controller::class, 'eliminarDeposito'])->name('operaciones.movimientos-rutas-v2.depositos.eliminar');
    Route::post('/operaciones/movimientos-rutas-v2/gastos', [OperacionesMovimientosRutasV2Controller::class, 'guardarGasto'])->name('operaciones.movimientos-rutas-v2.gastos.guardar');
    Route::get('/operaciones/movimientos-rutas-v2/token', [OperacionesMovimientosRutasV2Controller::class, 'tokenCsrf'])->name('operaciones.movimientos-rutas-v2.token');
    Route::get('/operaciones/movimientos-rutas-v2/gastos/opciones', [OperacionesMovimientosRutasV2Controller::class, 'opcionesGasto'])->name('operaciones.movimientos-rutas-v2.gastos.opciones');
    Route::put('/operaciones/movimientos-rutas-v2/gastos/{gasto}/clasificar', [OperacionesMovimientosRutasV2Controller::class, 'clasificarGasto'])->name('operaciones.movimientos-rutas-v2.gastos.clasificar');
    Route::delete('/operaciones/movimientos-rutas-v2/gastos/{gasto}', [OperacionesMovimientosRutasV2Controller::class, 'eliminarGasto'])->name('operaciones.movimientos-rutas-v2.gastos.eliminar');
    Route::get('/operaciones/movimientos-rutas-v2/detalle', [OperacionesMovimientosRutasV2Controller::class, 'detalle'])->name('operaciones.movimientos-rutas-v2.detalle');
    Route::get('/operaciones/movimientos-rutas-v2/pdf', [OperacionesMovimientosRutasV2Controller::class, 'pdf'])->name('operaciones.movimientos-rutas-v2.pdf');
    Route::get('/operaciones/movimientos-rutas-v2/depositos/{deposito}/comprobante', [OperacionesMovimientosRutasV2Controller::class, 'comprobante'])->name('operaciones.movimientos-rutas-v2.depositos.comprobante');
    Route::get('/operaciones/movimientos-rutas-v2/gastos/{gasto}/comprobante', [OperacionesMovimientosRutasV2Controller::class, 'comprobanteGasto'])->name('operaciones.movimientos-rutas-v2.gastos.comprobante');
    Route::get('/operaciones/distribucion-gastos-ruta', [ContabilidadDistribucionGastoRutaController::class, 'index'])
        ->name('operaciones.distribucion-gastos-ruta');
    Route::get('/operaciones/distribucion-gastos-ruta/data', [ContabilidadDistribucionGastoRutaController::class, 'data'])
        ->name('operaciones.distribucion-gastos-ruta.data');
    Route::get('/operaciones/distribucion-gastos-ruta/pdf', [ContabilidadDistribucionGastoRutaController::class, 'pdf'])
        ->name('operaciones.distribucion-gastos-ruta.pdf');
    Route::post('/operaciones/distribucion-gastos-ruta/mapeos', [ContabilidadDistribucionGastoRutaController::class, 'storeMapeo'])
        ->name('operaciones.distribucion-gastos-ruta.mapeos.store');
    Route::get('/operaciones/distribucion-gastos-ruta/subgrupos', [ContabilidadDistribucionGastoRutaController::class, 'subgrupos'])
        ->name('operaciones.distribucion-gastos-ruta.subgrupos');
    Route::delete('/operaciones/distribucion-gastos-ruta/mapeos/{mapeo}', [ContabilidadDistribucionGastoRutaController::class, 'destroyMapeo'])
        ->name('operaciones.distribucion-gastos-ruta.mapeos.destroy');
    Route::delete('/operaciones/distribucion-gastos-ruta/rutas', [ContabilidadDistribucionGastoRutaController::class, 'destroyRuta'])
        ->name('operaciones.distribucion-gastos-ruta.rutas.destroy');
    Route::get('/operaciones/reportes/diario', [OperacionesReporteDiarioController::class, 'index'])->name('operaciones.reporte.diario');
    Route::get('/operaciones/reportes/diario/exportar/excel', [OperacionesReporteDiarioController::class, 'exportExcel'])->name('operaciones.reporte.diario.export.excel');
    Route::get('/operaciones/reportes/diario/exportar/pdf', [OperacionesReporteDiarioController::class, 'exportPdf'])->name('operaciones.reporte.diario.export.pdf');
    Route::post('/operaciones/reportes/diario/guardar', [OperacionesReporteDiarioController::class, 'guardar'])->name('operaciones.reporte.diario.guardar');
    Route::post('/operaciones/reportes/diario/bancos/guardar', [OperacionesReporteDiarioController::class, 'guardarBanco'])->name('operaciones.reporte.diario.bancos.guardar');
    Route::post('/operaciones/reportes/diario/{reporte_diario_ruta}/enviar', [OperacionesReporteDiarioController::class, 'enviarInformePorCorreo'])->name('operaciones.reporte.diario.enviar');
    Route::post('/operaciones/reportes/diario/enviar-todo', [OperacionesReporteDiarioController::class, 'enviarTodoPorCorreo'])->name('operaciones.reporte.diario.enviar-todo');
    Route::post('/operaciones/reportes/diario/{reporte_diario_ruta}/actualizar-gasto', [OperacionesReporteDiarioController::class, 'actualizarGasto'])->name('operaciones.reporte.diario.actualizar-gasto');
    Route::post('/operaciones/reportes/diario/{reporte_diario_ruta}/actualizar-banco', [OperacionesReporteDiarioController::class, 'actualizarBanco'])->name('operaciones.reporte.diario.actualizar-banco');
    Route::get('/operaciones/reportes/diario/{reporte_diario_ruta}/comprobantes', [OperacionesReporteDiarioController::class, 'obtenerComprobantes'])->name('operaciones.reporte.diario.comprobantes');
    Route::get('/operaciones/reportes/diario/{reporte_diario_ruta}/comprobante/{tipo}', [OperacionesReporteDiarioController::class, 'verComprobante'])->name('operaciones.reporte.diario.comprobante');
    Route::post('/operaciones/reportes/diario/{reporte_diario_ruta}/comprobante/upload', [OperacionesReporteDiarioController::class, 'uploadComprobanteEnReporte'])->name('operaciones.reporte.diario.comprobante.upload');
    Route::post('/operaciones/reportes/diario/upload-comprobante', [OperacionesReporteDiarioController::class, 'uploadComprobante'])->name('operaciones.reporte.diario.upload-comprobante');
    Route::get('/operaciones/reportes/mensual', fn () => view('operaciones.reportes.mensual'))->name('operaciones.reporte.mensual');

    // Modulo Legal
    Route::get('/legal', [ModuleHubController::class, 'legal'])->name('legal.index');
    Route::get('/legal/bitacora-agencias', [LegalBitacoraAgenciaController::class, 'index'])->name('legal.bitacora-agencias.index');
    Route::get('/legal/bitacora-agencias/{agencia}', [LegalBitacoraAgenciaController::class, 'show'])->name('legal.bitacora-agencias.show');
    Route::post('/legal/bitacora-agencias/{agencia}/contratos', [LegalBitacoraAgenciaController::class, 'storeContrato'])->name('legal.contratos.store');
    Route::get('/legal/contratos/{contrato}/documento', [LegalBitacoraAgenciaController::class, 'documento'])->name('legal.contratos.documento');
    Route::post('/legal/contratos/{contrato}/obligaciones', [LegalBitacoraAgenciaController::class, 'storeObligacion'])->name('legal.obligaciones.store');
    Route::resource('operaciones/operador-ruta', OperadorRutaController::class)
        ->except(['show'])
        ->parameters(['operador-ruta' => 'operador_ruta'])
        ->names('operador-ruta');
    Route::post('operaciones/operador-ruta/{operador_ruta}/asignar-agencias', [OperadorRutaController::class, 'asignarAgencias'])
        ->name('operador-ruta.asignar-agencias');
    Route::resource('operaciones/ruta', RutaController::class)
        ->except(['show'])
        ->parameters(['ruta' => 'ruta'])
        ->names('ruta');
    Route::get('operaciones/ruta/{ruta}/detalle', [RutaController::class, 'detalle'])
        ->name('ruta.detalle');
    Route::post('operaciones/ruta/{ruta}/asignar-agencias', [RutaController::class, 'asignarAgencias'])
        ->name('ruta.asignar-agencias');

    Route::get('/incentivos', [ModuleHubController::class, 'incentivos'])->name('incentivos.index');
    Route::get('/incentivos/gestion', [IncentivosController::class, 'index'])->name('incentivos.gestion');
    Route::get('/incentivos/procesar', [IncentivosController::class, 'procesar']);
    Route::get('/incentivos/list', [IncentivosController::class, 'list']);
    Route::post('/incentivos/save', [IncentivosController::class, 'save']);
    Route::get('/incentivos/list/plan-agencia', [IncentivosController::class, 'listPlanAgencia']);
    Route::post('/incentivos/save/plan-agencia', [IncentivosController::class, 'savePlanAgencia']);
    Route::get('/incentivos/list/efectividad-usuario', [IncentivosController::class, 'listEfectividad']);
    Route::post('/incentivos/save/efectividad', [IncentivosController::class, 'saveEfectividad']);
    Route::get('/incentivos/list/pago-incentivos-agente', [IncentivosController::class, 'listPagoAgente']);
    Route::post('/incentivos/save/pago-incentivos-agente', [IncentivosController::class, 'savePagoAgente']);
    Route::get('/incentivos/list/pago-incentivos-coordinador', [IncentivosController::class, 'listPagoCoordinador']);
    Route::post('/incentivos/save/pago-incentivos-coordinador', [IncentivosController::class, 'savePagoCoordinador']);
    Route::get('/incentivos/list/pago-incentivos-coordinador-detalle', [IncentivosController::class, 'listPagoCoordinadorDetalle']);
    Route::get('/incentivos/list/pago-incentivos-admin', [IncentivosController::class, 'listPagoAdmin']);
    Route::get('/incentivos/list/pago-incentivos-admin-detalle', [IncentivosController::class, 'listPagoAdminDetalle']);
    Route::post('/incentivos/save/pago-incentivos-admin', [IncentivosController::class, 'savePagoAdmin']);

    Route::get('/incentivos/reporte-pagos', [IncentivosController::class, 'reportePagos']);
    Route::get('/incentivos/rendimiento-coordinador', [RendimientoCoordinadorController::class, 'index'])
        ->name('incentivos.rendimiento-coordinador.index');
    Route::get('/incentivos/rendimiento-coordinador/{coordinador}/detalle', [RendimientoCoordinadorController::class, 'detalle'])
        ->whereNumber('coordinador')
        ->name('incentivos.rendimiento-coordinador.detalle');
    Route::get('/incentivos/rendimiento-coordinador/{coordinador}/pdf', [RendimientoCoordinadorController::class, 'pdf'])
        ->whereNumber('coordinador')
        ->name('incentivos.rendimiento-coordinador.pdf');
    Route::get('/incentivos/rendimiento-coordinador/{coordinador}/excel', [RendimientoCoordinadorController::class, 'excel'])
        ->whereNumber('coordinador')
        ->name('incentivos.rendimiento-coordinador.excel');
    Route::match(['get', 'post'], '/incentivos/desglose-pago-cedula', [DesglosePagoCedulaController::class, 'index'])
        ->name('incentivos.desglose-pago-cedula.index');
    Route::get('/incentivos/desglose-pago-cedula/{detalle}/pdf', [DesglosePagoCedulaController::class, 'pdf'])
        ->whereNumber('detalle')
        ->name('incentivos.desglose-pago-cedula.pdf');
    Route::post('/incentivos/desglose-pago-cedula/pdf-listado', [DesglosePagoCedulaController::class, 'pdfListado'])
        ->name('incentivos.desglose-pago-cedula.pdf-listado');
    Route::get('/incentivos/reporte-nuevo-incentivo-view', [IncentivosController::class, 'reporteNuevoIncentivoView']);
    Route::get('/incentivos/reporte-nuevo-incentivo', [IncentivosController::class, 'reporteNuevoIncentivo']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v2-view', [IncentivosController::class, 'reporteNuevoIncentivoV2View']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v2', [IncentivosController::class, 'reporteNuevoIncentivoV2']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v3-view', [IncentivosController::class, 'reporteNuevoIncentivoV3View']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v3', [IncentivosController::class, 'reporteNuevoIncentivoV3']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v4-view', [IncentivosController::class, 'reporteNuevoIncentivoV4View']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v4', [IncentivosController::class, 'reporteNuevoIncentivoV4']);
    Route::post('/incentivos/reporte-nuevo-incentivo-v4/faltantes', [IncentivosController::class, 'faltantesReporteNuevoIncentivoV4']);
    Route::post('/incentivos/reporte-nuevo-incentivo-v4/recargas-paqueticos', [IncentivosController::class, 'recargasPaqueticosReporteNuevoIncentivoV4']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v5-view', [IncentivosController::class, 'reporteNuevoIncentivoV5View']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v5', [IncentivosController::class, 'reporteNuevoIncentivoV5']);
    Route::post('/incentivos/reporte-nuevo-incentivo-v5/faltantes', [IncentivosController::class, 'faltantesReporteNuevoIncentivoV5']);
    Route::post('/incentivos/reporte-nuevo-incentivo-v5/desvinculados', [IncentivosController::class, 'desvinculadosReporteNuevoIncentivoV5']);
    Route::post('/incentivos/reporte-nuevo-incentivo-v5/administrativos/sincronizar', [IncentivosController::class, 'sincronizarAdministrativosReporteNuevoIncentivoV5']);
    Route::post('/incentivos/reporte-nuevo-incentivo-v5/terminales-excluidas/reconocer', [IncentivosController::class, 'reconocerTerminalesExcluidasReporteNuevoIncentivoV5']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v5/terminales-excluidas', [IncentivosController::class, 'listarTerminalesExcluidasIncentivoReporteNuevoIncentivoV5']);
    Route::post('/incentivos/reporte-nuevo-incentivo-v5/terminales-excluidas', [IncentivosController::class, 'guardarTerminalesExcluidasIncentivoReporteNuevoIncentivoV5']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v5/terminales-excluidas/plantilla', [IncentivosController::class, 'plantillaTerminalesExcluidasReporteNuevoIncentivoV5']);
    Route::get('/incentivos/reporte-nuevo-incentivo-v6-view', [IncentivoV6Controller::class, 'index'])
        ->name('incentivos.reporte-nuevo-incentivo-v6.index');
    Route::get('/incentivos/reporte-nuevo-incentivo-v6', [IncentivoV6Controller::class, 'reporte'])
        ->name('incentivos.reporte-nuevo-incentivo-v6.reporte');
    Route::post('/incentivos/reporte-nuevo-incentivo-v6/periodo', [IncentivoV6Controller::class, 'guardarPeriodo'])
        ->name('incentivos.reporte-nuevo-incentivo-v6.periodo.guardar');
    Route::get('/incentivos/reporte-nuevo-incentivo-v6/calendario', [IncentivoV6Controller::class, 'calendario'])
        ->name('incentivos.reporte-nuevo-incentivo-v6.calendario');
    Route::get('/incentivos/reporte-nuevo-incentivo-v6/calendario/exportar', [IncentivoV6Controller::class, 'exportarCalendario'])
        ->name('incentivos.reporte-nuevo-incentivo-v6.calendario.exportar');
    Route::post('/incentivos/reporte-nuevo-incentivo-v6/calendario/terminales/reconocer', [IncentivoV6Controller::class, 'reconocerTerminalesCalendario'])
        ->name('incentivos.reporte-nuevo-incentivo-v6.calendario.terminales.reconocer');
    Route::put('/incentivos/reporte-nuevo-incentivo-v6/calendario', [IncentivoV6Controller::class, 'guardarCalendario'])
        ->name('incentivos.reporte-nuevo-incentivo-v6.calendario.guardar');
    Route::get('/incentivos/reporte-pago-incentivos', [IncentivosController::class, 'reportePagoIncentivos']);
    Route::get('/incentivos/incentivo-administrativo', [IncentivoConfiguracionController::class, 'incentivoAdministrativoIndex'])->name('incentivos.incentivo-administrativo.index');
    Route::get('/incentivos/incentivo-administrativo/empleados', [IncentivoConfiguracionController::class, 'incentivoAdministrativoEmpleados'])->name('incentivos.incentivo-administrativo.empleados');
    Route::get('/incentivos/incentivo-administrativo/export', [IncentivoConfiguracionController::class, 'incentivoAdministrativoExport'])->name('incentivos.incentivo-administrativo.export');
    Route::get('/incentivos/incentivo-administrativo/auditoria', [IncentivoConfiguracionController::class, 'incentivoAdministrativoAuditoria'])
        ->middleware('role:superadmin|admin2')
        ->name('incentivos.incentivo-administrativo.auditoria');
    Route::post('/incentivos/incentivo-administrativo', [IncentivoConfiguracionController::class, 'incentivoAdministrativoStore'])->name('incentivos.incentivo-administrativo.store');
    Route::put('/incentivos/incentivo-administrativo/{incentivoAdministrativo}', [IncentivoConfiguracionController::class, 'incentivoAdministrativoUpdate'])->name('incentivos.incentivo-administrativo.update');
    Route::delete('/incentivos/incentivo-administrativo/{incentivoAdministrativo}', [IncentivoConfiguracionController::class, 'incentivoAdministrativoDestroy'])->name('incentivos.incentivo-administrativo.destroy');
    Route::get('/incentivos/porcentaje-incentivo', [IncentivoConfiguracionController::class, 'porcentajeIncentivoIndex'])->name('incentivos.porcentaje-incentivo.index');
    Route::post('/incentivos/porcentaje-incentivo', [IncentivoConfiguracionController::class, 'porcentajeIncentivoStore'])->name('incentivos.porcentaje-incentivo.store');
    Route::put('/incentivos/porcentaje-incentivo/{porcentajeIncentivo}', [IncentivoConfiguracionController::class, 'porcentajeIncentivoUpdate'])->name('incentivos.porcentaje-incentivo.update');
    Route::delete('/incentivos/porcentaje-incentivo/{porcentajeIncentivo}', [IncentivoConfiguracionController::class, 'porcentajeIncentivoDestroy'])->name('incentivos.porcentaje-incentivo.destroy');

    Route::get('/incentivos/empleados', [EmpleadoController::class, 'incentivos']);
    Route::get('/incentivos/empleados/list', [EmpleadoController::class, 'listEmpleados']);
    Route::post('/incentivos/empleados/update', [EmpleadoController::class, 'updateEmpleadoIncentivo']);

    Route::prefix('tecnologia')->name('tecnologia.')->group(function () {
        Route::get('/', [ModuleHubController::class, 'tecnologia'])->name('index');
        Route::get('/monitoreo-terminales', [MonitoreoTerminalController::class, 'index'])->name('monitoreo-terminales.index');
        Route::get('/monitoreo-terminales/generar', [MonitoreoTerminalController::class, 'generar'])
            ->name('monitoreo-terminales.generar');
        Route::post('/monitoreo-terminales/comentario', [MonitoreoTerminalController::class, 'guardarComentario'])
            ->name('monitoreo-terminales.comentario');
        Route::post('/monitoreo-terminales/horarios', [MonitoreoTerminalController::class, 'guardarHorario'])
            ->name('monitoreo-terminales.horarios.store');
        Route::delete('/monitoreo-terminales/horarios', [MonitoreoTerminalController::class, 'eliminarHorario'])
            ->name('monitoreo-terminales.horarios.destroy');
        Route::get('/monitoreo-terminales/agencias-plaza', [MonitoreoTerminalController::class, 'listarAgenciasPlaza'])
            ->name('monitoreo-terminales.agencias-plaza.index');
        Route::put('/monitoreo-terminales/agencias-plaza', [MonitoreoTerminalController::class, 'guardarAgenciasPlaza'])
            ->name('monitoreo-terminales.agencias-plaza.update');
        Route::post('/monitoreo-terminales/agencias-plaza/reconocer', [MonitoreoTerminalController::class, 'reconocerAgenciasPlaza'])
            ->name('monitoreo-terminales.agencias-plaza.reconocer');
        Route::get('/monitoreo-terminales/agencias-plaza/plantilla', [MonitoreoTerminalController::class, 'plantillaAgenciasPlaza'])
            ->name('monitoreo-terminales.agencias-plaza.plantilla');
        Route::post('/monitoreo-terminales/exportar', [MonitoreoTerminalController::class, 'exportar'])
            ->name('monitoreo-terminales.exportar');
        Route::get('/monitoreo-agencias-plaza', MonitoreoAgenciaPlazaController::class)->name('monitoreo-agencias-plaza.index');
        Route::get('/monitoreo-agentes-ventas', [MonitoreoAgenteVentaController::class, 'index'])
            ->name('monitoreo-agentes-ventas.index');
        Route::get('/monitoreo-agentes-ventas/generar', [MonitoreoAgenteVentaController::class, 'generar'])
            ->name('monitoreo-agentes-ventas.generar');
        Route::post('/monitoreo-agentes-ventas/exportar', [MonitoreoAgenteVentaController::class, 'exportar'])
            ->name('monitoreo-agentes-ventas.exportar');
        Route::get('/solicitudes', [TecnologiaSolicitudController::class, 'index'])->name('solicitudes.index');
        Route::get('/solicitudes/list', [TecnologiaSolicitudController::class, 'list'])->name('solicitudes.list');
        Route::post('/solicitudes', [TecnologiaSolicitudController::class, 'store'])->name('solicitudes.store');
        Route::get('/solicitudes/{solicitud}', [TecnologiaSolicitudController::class, 'show'])->name('solicitudes.show');
        Route::put('/solicitudes/{solicitud}', [TecnologiaSolicitudController::class, 'update'])->name('solicitudes.update');
        Route::post('/solicitudes/{solicitud}/solicitar-cierre', [TecnologiaSolicitudController::class, 'solicitarCierre'])->name('solicitudes.solicitar-cierre');
        Route::post('/solicitudes/{solicitud}/finalizar', [TecnologiaSolicitudController::class, 'finalizar'])->name('solicitudes.finalizar');
    });

    Route::prefix('servicios-generales')->name('servicios-generales.')
        ->middleware('role_or_permission:servicios_generales|servicios_generales.view')
        ->group(function () {
            Route::get('/', [ModuleHubController::class, 'serviciosGenerales'])->name('index');
            Route::get('/requerimientos', [ServicioGeneralRequerimientoController::class, 'index'])->name('requerimientos.index');
            Route::get('/requerimientos/list', [ServicioGeneralRequerimientoController::class, 'list'])->name('requerimientos.list');
            Route::post('/requerimientos', [ServicioGeneralRequerimientoController::class, 'store'])
                ->middleware('role_or_permission:servicios_generales|servicios_generales.create')
                ->name('requerimientos.store');
            Route::get('/requerimientos/{requerimiento}', [ServicioGeneralRequerimientoController::class, 'show'])->name('requerimientos.show');
            Route::put('/requerimientos/{requerimiento}', [ServicioGeneralRequerimientoController::class, 'update'])
                ->middleware('role_or_permission:servicios_generales|servicios_generales.manage')
                ->name('requerimientos.update');
            Route::post('/requerimientos/{requerimiento}/solicitar-cierre', [ServicioGeneralRequerimientoController::class, 'solicitarCierre'])
                ->middleware('role_or_permission:servicios_generales|servicios_generales.manage')
                ->name('requerimientos.solicitar-cierre');
            Route::post('/requerimientos/{requerimiento}/finalizar', [ServicioGeneralRequerimientoController::class, 'finalizar'])
                ->middleware('role_or_permission:servicios_generales|servicios_generales.close')
                ->name('requerimientos.finalizar');
            Route::get('/mantenimiento-equipos', [ServicioGeneralMantenimientoEquipoController::class, 'index'])->name('mantenimiento-equipos.index');
            Route::get('/mantenimiento-equipos/list', [ServicioGeneralMantenimientoEquipoController::class, 'list'])->name('mantenimiento-equipos.list');
            Route::post('/mantenimiento-equipos', [ServicioGeneralMantenimientoEquipoController::class, 'store'])
                ->middleware('role_or_permission:servicios_generales|servicios_generales.create')
                ->name('mantenimiento-equipos.store');
            Route::put('/mantenimiento-equipos/{mantenimiento}', [ServicioGeneralMantenimientoEquipoController::class, 'update'])
                ->middleware('role_or_permission:servicios_generales|servicios_generales.manage')
                ->name('mantenimiento-equipos.update');
            Route::post('/mantenimiento-equipos/{mantenimiento}/realizar', [ServicioGeneralMantenimientoEquipoController::class, 'realizar'])
                ->middleware('role_or_permission:servicios_generales|servicios_generales.manage')
                ->name('mantenimiento-equipos.realizar');
            Route::delete('/mantenimiento-equipos/{mantenimiento}', [ServicioGeneralMantenimientoEquipoController::class, 'destroy'])
                ->middleware('role_or_permission:servicios_generales|servicios_generales.manage')
                ->name('mantenimiento-equipos.destroy');
        });

    Route::get('/generar-lotobet', fn () => view('lotobet.index'));
    Route::get('/generar-lotonet', fn () => view('lotonet.index'));

    Route::get('/ventas-flash-lotobet', [VentaFlashController::class, 'ventasFlashLotobet']);
    Route::get('/get-ventas-flash-lotobet', [VentaFlashController::class, 'getVentasLotobet']);
    Route::post('/save-ventas-flash-lotobet', [VentaFlashController::class, 'saveVentasLotobet']);
    Route::get('/delete-ventas-flash-lotobet', [VentaFlashController::class, 'deleteVentasLotobet']);
    Route::get('/ventas-lotobet-flash-dashboard', [VentaFlashController::class, 'dashboardFlashLotobet']);
    Route::get('/ventas-lotobet-flash-dashboard/data', [VentaFlashController::class, 'dashboardFlashLotobetData']);

    Route::get('/ventas-flash-lotonet', [VentaFlashController::class, 'ventasFlashLotonet']);
    Route::get('/get-ventas-flash-lotonet', [VentaFlashController::class, 'getVentasFlashLotonet']);
    Route::post('/save-ventas-flash-lotonet', [VentaFlashController::class, 'saveVentasFlashLotonet']);
    Route::get('/delete-ventas-flash-lotonet', [VentaFlashController::class, 'deleteVentasFlashLotonet']);

    // dashboard finanzas lotobet
    Route::get('/ventas-lotobet-dashboard', [FinanceDashboardController::class, 'indexLotobet']);
    Route::get('/ventas-lotobet-dashboard/data', [FinanceDashboardController::class, 'data']);
    Route::get('/ventas-lotobet-dashboard/export-agencias-cero-por-dia', [FinanceDashboardController::class, 'exportAgenciasCeroPorDia']);

    // dashboard finanzas lotonet
    Route::get('/ventas-lotonet-dashboard', [FinanceDashboardController::class, 'indexLotonet']);
    Route::get('/ventas-lotonet-dashboard/data', [FinanceDashboardController::class, 'data']);
    Route::get('/ventas-lotonet-dashboard/export-agencias-cero-por-dia', [FinanceDashboardController::class, 'exportAgenciasCeroPorDia']);

    // KPI Lotobet
    Route::get('/kpi-lotobet', [KpiLotobetController::class, 'index']);
    Route::get('/kpi-lotobet/data', [KpiLotobetController::class, 'getData']);
    Route::get('/kpi-lotobet/productos-agencia', [KpiLotobetController::class, 'getProductosAgencia']);

    // ═══ Módulo de Tareas ═══
    Route::get('/tareas', [TareaController::class, 'index'])->name('tareas.index');
    Route::view('/tareas/proyecto', 'tareas.proyecto')->name('tareas.proyecto');
    Route::get('/tareas/gantt-data', [TareaController::class, 'ganttData'])->name('tareas.gantt');
    Route::get('/tareas/stats', [TareaController::class, 'stats'])->name('tareas.stats');
    Route::get('/tareas-list', [TareaController::class, 'list'])->name('tareas.list');

    // Departamentos CRM (antes de las rutas con parámetros)
    Route::get('/tareas/departamentos', [TareaController::class, 'departamentos'])->name('tareas.departamentos');
    Route::get('/tareas/usuarios', [TareaController::class, 'usuarios'])->name('tareas.usuarios');
    Route::post('/tareas/departamentos', [TareaController::class, 'storeDepartamento'])->name('tareas.departamentos.store');
    Route::put('/tareas/departamentos/{departamento}', [TareaController::class, 'updateDepartamento'])->name('tareas.departamentos.update');
    Route::delete('/tareas/departamentos/{departamento}', [TareaController::class, 'destroyDepartamento'])->name('tareas.departamentos.destroy');
    Route::get('/tareas/notificaciones', [TareaController::class, 'listNotificaciones'])->name('tareas.notificaciones');
    Route::post('/tareas/notificaciones/{notificationId}/leer', [TareaController::class, 'marcarNotificacionLeida'])->name('tareas.notificaciones.leer');
    Route::post('/tareas/notificaciones/leer-todas', [TareaController::class, 'marcarTodasLeidas'])->name('tareas.notificaciones.leer-todas');

    // CRUD Tareas (rutas con parámetro al final)
    Route::post('/tareas', [TareaController::class, 'store'])->middleware('permission:tareas.assign')->name('tareas.store');
    Route::post('/tareas/{tarea}/solicitar-cierre', [TareaController::class, 'solicitarCierre'])->name('tareas.solicitar-cierre');
    Route::post('/tareas/{tarea}/finalizar-admin', [TareaController::class, 'finalizarPorAdmin'])->name('tareas.finalizar-admin');
    Route::get('/tareas/{tarea}', [TareaController::class, 'show'])->name('tareas.show');
    Route::put('/tareas/{tarea}', [TareaController::class, 'update'])->name('tareas.update');
    Route::delete('/tareas/{tarea}', [TareaController::class, 'destroy'])->name('tareas.destroy');
    Route::post('/tareas/{tarea}/comentario', [TareaController::class, 'addComentario'])->name('tareas.comentario');
}); // Fin middleware auth
