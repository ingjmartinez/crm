<?php

namespace App\Http\Controllers\Bi;

use App\Exceptions\LotobetTokenRequiredException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bi\ConsultarControlHorarioRequest;
use App\Http\Requests\Bi\ConsultarDetalleEncargadoRequest;
use App\Http\Requests\Bi\ConsultarDiaEncargadosRequest;
use App\Http\Requests\Bi\ConsultarEncargadosRequest;
use App\Http\Requests\Bi\ConsultarVigilanciaHorarioRequest;
use App\Http\Requests\Bi\GuardarHorarioRequest;
use App\Http\Requests\Bi\GuardarMinimosEncargadosRequest;
use App\Http\Requests\Bi\IndexAgenciaTerminalRequest;
use App\Http\Requests\Bi\RecalcularVentasRequest;
use App\Jobs\PrecalcularEncargadosJob;
use App\Models\BiEncargadoConfiguracion;
use App\Models\BiEncargadoDia;
use App\Models\BiHorario;
use App\Models\BiLimiteProducto;
use App\Models\BiVentaHora;
use App\Models\BiVentaSnapshot;
use App\Models\CatalogoJuego;
use App\Models\VentaOnlinePromedioHistorico;
use App\Models\ZonaEncargado;
use App\Services\Bi\AgenciaTerminalCatalogo;
use App\Services\Bi\AlertasProductos;
use App\Services\Bi\ControlHorario;
use App\Services\Bi\DiaEnCursoEncargados;
use App\Services\Bi\IndicadoresBi;
use App\Services\Bi\PrecalculoEncargados;
use App\Services\Bi\RendimientoEncargados;
use App\Services\Bi\ResumenZonaBi;
use App\Services\Bi\ResumirPremiosDia;
use App\Services\Bi\ResumirVentasDia;
use App\Services\Bi\VentasBetPorCategoria;
use App\Services\Bi\VentasPremiosPeriodo;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

class DashboardController extends Controller
{
    public function diaEncargados(ConsultarDiaEncargadosRequest $request, DiaEnCursoEncargados $dia): JsonResponse
    {
        return response()->json($dia->consultar($request->validated()));
    }

    public function encargados(ConsultarEncargadosRequest $request, RendimientoEncargados $rendimiento, PrecalculoEncargados $precalculo): JsonResponse
    {
        $datos = $precalculo->reporte($request->validated(), $rendimiento);

        return response()->json($datos, ($datos['estado'] ?? 'listo') === 'preparando' ? 202 : 200);
    }

    public function detalleEncargado(ConsultarDetalleEncargadoRequest $request, PrecalculoEncargados $precalculo): JsonResponse
    {
        $datos = $precalculo->detalle($request->validated());

        return response()->json($datos, $datos['estado'] === 'preparando' ? 202 : 200);
    }

    public function guardarMinimosEncargados(GuardarMinimosEncargadosRequest $request): JsonResponse
    {
        BiEncargadoConfiguracion::query()->updateOrCreate(['id' => 1], [
            ...$request->validated(), 'actualizado_por' => $request->user()?->id,
        ]);

        return response()->json(['minimos' => BiEncargadoConfiguracion::minimosCompartidos(),
            'porcentajePago' => BiEncargadoConfiguracion::query()->find(1)?->porcentaje_pago,
            'distribucion' => BiEncargadoConfiguracion::distribucionCompartida(),
            'mensaje' => 'Meta guardada para todos los usuarios.']);
    }

    public function guardarHorario(GuardarHorarioRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['cedula'] = in_array($data['tipo'], ['empleado', 'empleado_terminal'], true) ? $data['cedula'] : null;
        $data['terminal'] = in_array($data['tipo'], ['terminal', 'empleado_terminal'], true)
            ? (ltrim($data['terminal'], '0') ?: '0') : null;
        $data['clave'] = $data['tipo'].':'.($data['cedula'] ?? '').':'.($data['terminal'] ?? '');
        BiHorario::query()->updateOrCreate(['clave' => $data['clave']], $data);

        return back()->with('biHorarioMensaje', 'Horario guardado.');
    }

    public function eliminarHorario(int $biHorario): RedirectResponse
    {
        BiHorario::query()->findOrFail($biHorario)->delete();

        return back()->with('biHorarioMensaje', 'Horario eliminado.');
    }

    public function controlHorario(ConsultarControlHorarioRequest $request, ControlHorario $controlHorario): JsonResponse
    {
        return response()->json($controlHorario->consultar($request->validated()));
    }

    public function vigilanciaHorario(ConsultarVigilanciaHorarioRequest $request, ControlHorario $controlHorario): JsonResponse
    {
        try {
            return response()->json($controlHorario->vigilar($request->validated()));
        } catch (LotobetTokenRequiredException $exception) {
            return response()->json(['code' => 'LOTOBET_TOKEN_REQUIRED', 'message' => $exception->getMessage()], 409);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'No se pudieron consultar las asistencias en vivo.',
            ], 422);
        }
    }

    public function index(IndexAgenciaTerminalRequest $request, AgenciaTerminalCatalogo $catalogo, VentasBetPorCategoria $ventasBet, VentasPremiosPeriodo $ventasPremios, IndicadoresBi $indicadores, AlertasProductos $alertasProductos, ResumenZonaBi $resumenZona): Response
    {
        $busqueda = trim((string) $request->validated('q', ''));
        $zona = trim((string) $request->validated('zona', ''));
        $empresa = trim((string) $request->validated('empresa', ''));
        $ruta = trim((string) $request->validated('ruta', ''));
        $rangoDisponible = $ventasBet->rangoDisponible();
        $hasta = CarbonImmutable::parse($request->validated('hasta') ?: ($rangoDisponible['hasta'] ?? null) ?: today()->toDateString());
        $desde = CarbonImmutable::parse($request->validated('desde') ?: $hasta->subDays(4)->toDateString());
        $lecturas = BiVentaHora::query()
            ->where('fecha', today()->toDateString())
            ->whereBetween('hora', [6, 22])
            ->orderBy('hora')
            ->get(['hora', 'tradicional_acumulado', 'no_tradicional_acumulado', 'externas_acumulado', 'recargas_acumulado', 'otros_acumulado', 'quiniela_loteka_acumulado', 'mega_chance_acumulado', 'capturado_en', 'terminales_evaluadas', 'terminales_con_venta', 'terminales_categoria', 'productos', 'productos_terminales']);
        $snapshot = $lecturas->isNotEmpty()
            ? BiVentaSnapshot::query()->where('fecha', today()->toDateString())->first(['hora', 'rutas', 'productos_terminales'])
            : null;
        $diaSemanaAnterior = CarbonImmutable::today()->subDays(7);
        $lecturasSemanaAnterior = BiVentaHora::query()
            ->where('fecha', $diaSemanaAnterior->toDateString())
            ->whereBetween('hora', [6, 22])
            ->orderBy('hora')
            ->get(['hora', 'tradicional_acumulado', 'no_tradicional_acumulado', 'externas_acumulado', 'recargas_acumulado', 'otros_acumulado', 'productos_terminales', 'capturado_en']);
        $datosZona = $zona !== '' || $empresa !== '' || $ruta !== '' ? $resumenZona->resumir($zona, $empresa, $ruta, $desde, $hasta, $lecturas) : null;
        $sinVentas = $catalogo->sinVentas($lecturas->last(), $zona, $empresa, $ruta, $lecturas);
        $coberturaDiaria = $sinVentas === null ? [] : [
            'terminalesEvaluadas' => count($catalogo->activas($zona, $empresa, $ruta)),
            'terminalesSinVenta' => count($sinVentas),
        ];
        if ($sinVentas !== null) {
            $coberturaDiaria['terminalesConVenta'] = $coberturaDiaria['terminalesEvaluadas'] - count($sinVentas);
        }

        return Inertia::render('Bi/Dashboard', [
            'modulo' => 'BI',
            'limitesProductosUrl' => route('bi.limites-productos.guardar'),
            'mensajeLimite' => session('biLimiteMensaje'),
            'productosDisponibles' => fn () => CatalogoJuego::query()->orderBy('descripcion')->get(['producto_id', 'descripcion']),
            'gruposDisponibles' => collect(BiLimiteProducto::GRUPOS)->map(fn (string $nombre, string $id): array => [
                'producto_id' => $id,
                'descripcion' => $nombre,
            ])->values()->all(),
            'terminalesLimites' => fn () => $catalogo->paraAlertas($zona, $empresa, $ruta),
            'alertasProductos' => fn () => $alertasProductos->resumir($lecturas->last(), $snapshot, $datosZona['terminales'] ?? null),
            'menuUrl' => route('dashboard.index'),
            'biUrl' => route('bi.index', [], false),
            'zonaEncargadosUrl' => \Illuminate\Support\Facades\Schema::hasTable('usuario_empleados') && $request->user()?->exists && $request->user()->can('zona_encargados.view')
                ? route('zona-encargados.index', [], false) : null,
            'incidenciasUrl' => \Illuminate\Support\Facades\Schema::hasTable('incidencia_terminales') && $request->user()?->can('bi.incidencias.view') ? route('bi.incidencias.index', [], false) : null,
            'incidenciasActivas' => \Illuminate\Support\Facades\Schema::hasTable('incidencia_terminales') && $request->user()?->can('bi.incidencias.view')
                ? app(\App\Services\Bi\AccesoIncidencias::class)->incidencias($request->user())->where('abierta', 1)
                    ->get(['id', 'terminal', 'estado'])->groupBy(fn ($caso): string => ltrim(trim($caso->terminal), '0') ?: '0')->toArray() : [],
            'encargadosUrl' => route('bi.encargados', [], false),
            'diaEncargadosUrl' => route('bi.encargados.dia', [], false),
            'encargadosMinimosUrl' => route('bi.encargados.minimos', [], false),
            'encargadosDetalleUrl' => route('bi.encargados.detalle', [], false),
            'encargadosDisponibles' => fn () => ZonaEncargado::query()
                ->where('puesto', 'encargado')->whereNotNull('empleado_id')
                ->orderBy('nombre')->get(['id', 'nombre', 'apellido']),
            'controlHorarioUrl' => route('bi.control-horario', [], false),
            'vigilanciaHorarioUrl' => route('bi.vigilancia-horario', [], false),
            'generarTokenLotobetUrl' => route('token.generate', [], false),
            'guardarHorarioUrl' => route('bi.horarios.guardar', [], false),
            'eliminarHorarioUrl' => route('bi.horarios.eliminar', ['biHorario' => '__ID__'], false),
            'horarios' => fn () => BiHorario::query()->orderBy('tipo')->orderBy('clave')->get(['id', 'tipo', 'cedula', 'terminal', 'entrada', 'salida']),
            'mensajeHorario' => session('biHorarioMensaje'),
            'recalcularUrl' => route('bi.recalcular'),
            'mensajeRecalculo' => session('biRecalculo'),
            'terminales' => fn () => $catalogo->paginar($busqueda, $zona, $empresa, $ruta, $snapshot),
            'horaVentasCatalogo' => $snapshot?->hora,
            'terminalesSinVentas' => fn () => $catalogo->asignacionesSinVentas($sinVentas),
            'encargadosTerminalesHoy' => fn () => $catalogo->encargadosHoy($sinVentas, $empresa, $ruta),
            'zonas' => fn () => $catalogo->zonas($empresa),
            'zonaSeleccionada' => $zona,
            'empresas' => fn () => $catalogo->empresas(),
            'empresaSeleccionada' => $empresa,
            'rutas' => fn () => $catalogo->rutas($empresa, $zona),
            'rutaSeleccionada' => $ruta,
            'busquedaTerminal' => $busqueda,
            'catalogoActualizado' => fn () => $catalogo->ultimaActualizacion(),
            'periodoVentas' => [
                'desde' => $desde->toDateString(),
                'hasta' => $hasta->toDateString(),
                'primeraFecha' => $rangoDisponible['desde'],
                'ultimaFecha' => $rangoDisponible['hasta'],
            ],
            'ventasPorCategoria' => fn () => $datosZona['ventasPorCategoria'] ?? $ventasBet->resumir($desde, $hasta),
            'ventasPremios' => fn () => $datosZona['ventasPremios'] ?? $ventasPremios->resumir($desde, $hasta),
            'indicadores' => fn () => array_replace($datosZona['indicadores'] ?? $indicadores->resumir($desde, $hasta, $lecturas->last()), $coberturaDiaria),
            'fechaLecturas' => today()->toDateString(),
            'lecturasPorHora' => $datosZona['lecturasPorHora'] ?? $lecturas->map(fn (BiVentaHora $lectura): array => [
                'hora' => $lectura->hora,
                'tradicional' => (float) $lectura->tradicional_acumulado,
                'noTradicional' => (float) $lectura->no_tradicional_acumulado,
                'total' => (float) $lectura->tradicional_acumulado
                    + (float) $lectura->no_tradicional_acumulado
                    + (float) $lectura->externas_acumulado
                    + (float) $lectura->recargas_acumulado
                    + (float) $lectura->otros_acumulado,
                'capturadoEn' => $lectura->capturado_en->toDateTimeString(),
            ])
                ->all(),
            'fechaLecturasSemanaAnterior' => $diaSemanaAnterior->toDateString(),
            'lecturasSemanaAnterior' => $datosZona !== null ? $resumenZona->filtrarLecturas($lecturasSemanaAnterior, $datosZona['terminales'])
                ->map(fn (array $hora): array => ['hora' => $hora['hora'], 'total' => $hora['total']])->all()
                : $lecturasSemanaAnterior->map(fn (BiVentaHora $lectura): array => [
                    'hora' => $lectura->hora,
                    'total' => (float) $lectura->tradicional_acumulado
                        + (float) $lectura->no_tradicional_acumulado
                        + (float) $lectura->externas_acumulado
                        + (float) $lectura->recargas_acumulado
                        + (float) $lectura->otros_acumulado,
                ])->all(),
            'rutasConMasVenta' => $datosZona['rutasConMasVenta'] ?? collect($snapshot?->rutas ?? [])->take(10)->values()->all(),
            'quinielaLotekaHoy' => $datosZona !== null ? $datosZona['quinielaLotekaHoy'] : ($lecturas->last()?->quiniela_loteka_acumulado !== null
                ? (float) $lecturas->last()->quiniela_loteka_acumulado
                : null),
            'quinielaLotekaSemanaAnterior' => fn (): ?float => $datosZona !== null ? $datosZona['quinielaLotekaSemanaAnterior'] : $this->ventaProductoSemanaAnterior('43', $diaSemanaAnterior),
            'quinielaLotekaRecordAnterior' => fn (): ?float => $datosZona !== null ? null : $this->recordProductoAnterior('43', CarbonImmutable::today()),
            'megaChanceHoy' => $datosZona !== null ? $datosZona['megaChanceHoy'] : ($lecturas->last()?->mega_chance_acumulado !== null
                ? (float) $lecturas->last()->mega_chance_acumulado
                : null),
            'megaChanceSemanaAnterior' => fn (): ?float => $datosZona !== null ? $datosZona['megaChanceSemanaAnterior'] : $this->ventaProductoSemanaAnterior('38', $diaSemanaAnterior),
            'megaChanceRecordAnterior' => fn (): ?float => $datosZona !== null ? null : $this->recordProductoAnterior('38', CarbonImmutable::today()),
            'promediosHistoricos' => fn () => $datosZona !== null ? $datosZona['promediosHistoricos'] : VentaOnlinePromedioHistorico::query()
                ->whereIn('tipo_categoria', ['tradicional', 'no_tradicional'])
                ->get(['tipo_categoria', 'monto_promedio', 'meses_incluidos'])
                ->mapWithKeys(fn (VentaOnlinePromedioHistorico $promedio): array => [
                    $promedio->tipo_categoria => [
                        'monto' => (float) $promedio->monto_promedio,
                        'meses' => $promedio->meses_incluidos,
                    ],
                ])->all(),
        ]);
    }

    public function recalcular(RecalcularVentasRequest $request, ResumirVentasDia $resumidorVentas, ResumirPremiosDia $resumidorPremios, PrecalculoEncargados $precalculo): RedirectResponse
    {
        $desde = CarbonImmutable::parse($request->validated('desde'));
        $hasta = CarbonImmutable::parse($request->validated('hasta'));
        $ultimoDiaCerrado = $hasta->min(CarbonImmutable::yesterday());
        $cantidad = 0;

        for ($dia = $desde; $dia->lessThanOrEqualTo($ultimoDiaCerrado); $dia = $dia->addDay()) {
            if ($request->validated('vista') !== 'encargados') {
                $resumidorVentas->resumir($dia);
                $resumidorPremios->resumir($dia);
            }
            $cantidad++;
        }

        if (app()->environment('local')) {
            $precalculo->generarRango($desde, $ultimoDiaCerrado, true);
        } else {
            BiEncargadoDia::query()->whereBetween('fecha', [$desde->toDateString(), $ultimoDiaCerrado->toDateString()])
                ->update(['version_horarios' => 'pendiente']);
            PrecalcularEncargadosJob::dispatch($desde->toDateString(), $ultimoDiaCerrado->toDateString(), true);
        }

        return redirect()->route('bi.index', [
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
        ])->with('biRecalculo', $request->validated('vista') === 'encargados'
            ? "Se actualizaron {$cantidad} día(s) del informe de encargados."
            : "Se recalcularon {$cantidad} día(s) desde ventas y premios.");
    }

    private function ventaProductoSemanaAnterior(string $productoId, CarbonImmutable $dia): ?float
    {
        $venta = DB::table('bi_producto_dias')
            ->where('producto_id', $productoId)
            ->where('fecha', $dia->toDateString())
            ->select(['monto', 'registros'])
            ->first();

        return (int) ($venta?->registros ?? 0) > 0 ? (float) $venta->monto : null;
    }

    private function recordProductoAnterior(string $productoId, CarbonImmutable $hoy): ?float
    {
        $record = DB::table('bi_producto_dias')
            ->where('producto_id', $productoId)
            ->where('fecha', '<', $hoy->toDateString())
            ->where('registros', '>', 0)
            ->orderByDesc('monto')
            ->value('monto');

        return $record !== null ? (float) $record : null;
    }
}
