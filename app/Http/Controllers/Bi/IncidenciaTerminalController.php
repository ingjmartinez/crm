<?php

namespace App\Http\Controllers\Bi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bi\ActualizarIncidenciaTerminalRequest;
use App\Http\Requests\Bi\ConsultarIncidenciasTerminalRequest;
use App\Http\Requests\Bi\ExportarIncidenciasEncargadoRequest;
use App\Http\Requests\Bi\GuardarIncidenciaTerminalRequest;
use App\Models\BiEncargadoSeguimientoDia;
use App\Models\IncidenciaTerminal;
use App\Models\ZonaEncargado;
use App\Services\Bi\AccesoIncidencias;
use App\Services\Bi\GestionIncidencias;
use App\Services\Bi\LecturaEncargadosHoy;
use App\Services\Bi\ReporteIncidenciasEncargado;
use App\Services\Bi\SeguimientoSemanalEncargados;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncidenciaTerminalController extends Controller
{
    public function index(ConsultarIncidenciasTerminalRequest $request, AccesoIncidencias $acceso, SeguimientoSemanalEncargados $seguimiento, LecturaEncargadosHoy $hoy): Response
    {
        $usuario = $request->user();
        $filtros = $request->validated();
        $semana = CarbonImmutable::parse($filtros['semana'] ?? today()->toDateString())->startOfWeek();
        $encargados = $acceso->encargados($usuario)->orderBy('nombre')->get(['id', 'nombre', 'apellido']);
        if ($usuario->can('bi.incidencias.manage')) {
            $historicos = BiEncargadoSeguimientoDia::query()->whereBetween('fecha', [$semana->toDateString(), $semana->endOfWeek()->toDateString()])
                ->get(['encargado_id', 'encargado_nombre'])->unique('encargado_id')
                ->reject(fn ($fila): bool => $encargados->contains('id', $fila->encargado_id))
                ->map(fn ($fila): ZonaEncargado => (new ZonaEncargado(['nombre' => $fila->encargado_nombre.' (histórico)', 'apellido' => '']))->setAttribute('id', $fila->encargado_id));
            $encargados = $encargados->concat($historicos)->values();
        }
        $seleccion = isset($filtros['encargado_id']) ? $encargados->where('id', $filtros['encargado_id']) : $encargados;
        abort_if(isset($filtros['encargado_id']) && $seleccion->isEmpty(), 403);
        $casos = $acceso->incidencias($usuario)->whereIn('encargado_id', $seleccion->pluck('id'));
        $estado = $filtros['estado'] ?? 'abiertas';
        if ($estado === 'abiertas') {
            $casos->where('abierta', 1);
        } else {
            $casos->when($estado !== 'todas', fn (Builder $query) => $query->where('estado', $estado))
                ->where('inicio_en', '<=', $semana->endOfWeek())
                ->where(fn (Builder $query) => $query->whereNull('cerrada_en')->orWhere('cerrada_en', '>=', $semana));
        }
        $terminal = trim($filtros['terminal'] ?? '');
        if ($terminal !== '') {
            $casos->where('terminal', 'like', '%'.$terminal.'%');
        }
        $lectura = $hoy->consultar();
        $agencias = $acceso->encargados($usuario)->whereIn('id', $seleccion->pluck('id'))
            ->with(['agencias' => fn (BelongsToMany $query) => $query->lotobet()->where('estatus', 1)->whereNotNull('terminal')->whereRaw("TRIM(terminal) <> ''")->orderBy('terminal')])->get()
            ->flatMap(fn ($encargado) => $encargado->agencias->map(function ($agencia) use ($encargado, $lectura): array {
                $ventas = $lectura->ventas[ltrim(trim($agencia->terminal), '0') ?: '0'] ?? [];

                return ['id' => $agencia->id, 'terminal' => $agencia->terminal, 'nombre' => $agencia->nombre_agencia ?: $agencia->agencia,
                    'encargado' => trim($encargado->nombre.' '.$encargado->apellido),
                    'venta' => $lectura->con_ventas ? (float) ($ventas['tradicional'] ?? 0) + (float) ($ventas['no_tradicional'] ?? 0) : null];
            }))->values();
        $seleccionado = isset($filtros['caso']) ? $acceso->incidencias($usuario)->with('eventos')->findOrFail($filtros['caso']) : null;
        $puedeVincular = $usuario->hasRole('superadmin') && $usuario->can('bi.incidencias.link');

        return Inertia::render('Bi/Incidencias', [
            'incidencias' => $casos->orderBy('inicio_en')->paginate(25)->withQueryString()->through(fn (IncidenciaTerminal $caso): array => $this->presentar($caso)),
            'seleccionado' => $seleccionado ? [...$this->presentar($seleccionado), 'eventos' => $seleccionado->eventos] : null,
            'encargados' => $encargados->map(fn ($encargado): array => ['id' => $encargado->id, 'nombre' => trim($encargado->nombre.' '.$encargado->apellido)])->values(),
            'terminales' => $agencias, 'reporte' => $seguimiento->reporte($seleccion->pluck('id'), $semana),
            'abrirReporte' => (bool) ($filtros['reportar'] ?? false),
            'filtros' => ['semana' => $semana->toDateString(), 'encargado_id' => $filtros['encargado_id'] ?? '', 'estado' => $estado, 'terminal' => $terminal],
            'motivos' => IncidenciaTerminal::MOTIVOS, 'estados' => IncidenciaTerminal::ESTADOS,
            'permisos' => ['reportar' => $usuario->can('bi.incidencias.report'), 'gestionar' => $usuario->can('bi.incidencias.manage'), 'vincular' => $puedeVincular],
            'indiceUrl' => route('bi.incidencias.index', [], false), 'crearUrl' => route('bi.incidencias.store', [], false),
            'pdfUrl' => route('bi.incidencias.pdf', [], false),
            'vincularUrl' => route('zona-encargados.index', [], false), 'biUrl' => app(\App\ViewPermissionCatalog::class)->allowsPath($usuario, '/bi') ? route('bi.index', [], false) : null,
        ]);
    }

    public function pdf(ExportarIncidenciasEncargadoRequest $request, ReporteIncidenciasEncargado $reporte): \Illuminate\Http\Response
    {
        $filtros = $request->validated();
        $semana = CarbonImmutable::parse($filtros['semana'] ?? today()->toDateString())->startOfWeek();
        $datos = $reporte->consultar($request->user(), (int) $filtros['encargado_id'], $semana, $filtros['contenido'] ?? 'completo');

        return Pdf::loadView('bi.incidencias-encargado-pdf', $datos)->setPaper('a4', 'landscape')
            ->download('incidencias-encargado-'.$filtros['encargado_id'].'-'.$semana->toDateString().'.pdf');
    }

    public function store(GuardarIncidenciaTerminalRequest $request, GestionIncidencias $gestion): RedirectResponse
    {
        $caso = $gestion->crear($request->user(), $request->validated());

        return to_route('bi.incidencias.index', ['caso' => $caso->id]);
    }

    public function update(ActualizarIncidenciaTerminalRequest $request, IncidenciaTerminal $incidencia, GestionIncidencias $gestion): RedirectResponse
    {
        $gestion->actualizar($request->user(), $incidencia, $request->validated());

        return back();
    }

    public function evidencia(Request $request, IncidenciaTerminal $incidencia, AccesoIncidencias $acceso): StreamedResponse
    {
        $caso = $acceso->incidencias($request->user())->findOrFail($incidencia->id);
        abort_unless($caso->evidencia_path && Storage::disk('local')->exists($caso->evidencia_path), 404);

        return Storage::disk('local')->download($caso->evidencia_path, 'evidencia-'.$caso->id.'.'.pathinfo($caso->evidencia_path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function vincular(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('superadmin'), 403);

        return to_route('zona-encargados.index');
    }

    /** @return array<string, mixed> */
    private function presentar(IncidenciaTerminal $caso): array
    {
        return [...$caso->toArray(), 'actualizarUrl' => route('bi.incidencias.update', $caso, false),
            'evidenciaUrl' => $caso->evidencia_path ? route('bi.incidencias.evidencia', $caso, false) : null,
            'detalleUrl' => route('bi.incidencias.index', ['caso' => $caso->id], false),
            'horasAbierta' => round($caso->inicio_en->diffInHours($caso->cerrada_en ?? now()), 1)];
    }
}
