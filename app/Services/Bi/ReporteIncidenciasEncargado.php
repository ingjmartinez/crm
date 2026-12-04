<?php

namespace App\Services\Bi;

use App\Models\BiEncargadoSeguimientoDia;
use App\Models\IncidenciaTerminal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class ReporteIncidenciasEncargado
{
    public function __construct(private AccesoIncidencias $acceso, private SeguimientoSemanalEncargados $seguimiento, private AperturaTerminalesEncargados $apertura) {}

    /** @return array<string, mixed> */
    public function consultar(User $usuario, int $encargadoId, CarbonImmutable $semana, string $contenido = 'completo'): array
    {
        $inicio = $semana->startOfWeek();
        $fin = $inicio->endOfWeek()->min(CarbonImmutable::now());
        $encargado = $this->acceso->encargados($usuario)->find($encargadoId);
        $historico = $usuario->can('bi.incidencias.manage') ? BiEncargadoSeguimientoDia::query()
            ->where('encargado_id', $encargadoId)->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->first(['encargado_nombre']) : null;
        abort_unless($encargado || $historico, 403);
        $nombre = $encargado ? trim($encargado->nombre.' '.$encargado->apellido) : $historico->encargado_nombre;
        $resumen = $this->seguimiento->reporte(collect([$encargadoId]), $inicio);
        $indices = BiEncargadoSeguimientoDia::query()->where('encargado_id', $encargadoId)
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->orderBy('fecha')->orderBy('hora')->get(['id', 'fecha', 'hora']);
        $ids = $indices->groupBy(fn ($fila): string => $fila->fecha->toDateString())->map(fn ($grupo): int => $grupo->last()->id);
        $capturas = BiEncargadoSeguimientoDia::query()->whereIn('id', $ids)->get()->sortBy(fn ($fila): string => $fila->fecha->toDateString())
            ->keyBy(fn ($fila): string => $fila->fecha->toDateString());
        $casos = $this->acceso->incidencias($usuario)->where('encargado_id', $encargadoId)->where('inicio_en', '<=', $fin)
            ->where(fn (Builder $query) => $query->whereNull('cerrada_en')->orWhere('cerrada_en', '>=', $inicio))
            ->with('eventos')->orderBy('inicio_en')->get();
        $agencias = [];
        $ceros = [];
        foreach ($capturas as $fecha => $captura) {
            foreach ($captura->terminales as $terminal) {
                $id = $terminal['id'];
                $agencias[$id] ??= ['terminal' => $terminal['terminal'], 'nombre' => $terminal['nombre'] ?? '', 'ventas' => 0, 'dias' => 0, 'ceros' => 0];
                $agencias[$id]['ventas'] += (float) $terminal['venta'];
                $agencias[$id]['dias']++;
                if ((float) $terminal['venta'] <= 0) {
                    $agencias[$id]['ceros']++;
                    $afectan = $casos->filter(fn ($caso): bool => (int) $caso->agencia_id === (int) $id && $caso->estado !== 'rechazada'
                        && $caso->inicio_en <= CarbonImmutable::parse($fecha)->endOfDay()->min($fin)
                        && ($caso->cerrada_en === null || $caso->cerrada_en >= CarbonImmutable::parse($fecha)));
                    $ceros[] = ['fecha' => $fecha, 'hora' => $captura->hora, ...$terminal, 'casos' => $afectan];
                }
            }
        }

        $horarios = [];
        foreach ($resumen['dias'] as $dia) {
            $fecha = CarbonImmutable::parse($dia['fecha']);
            $asignadas = $capturas->get($dia['fecha'])?->terminales;
            if ($asignadas === null && $fecha->isToday() && $encargado) {
                $asignadas = $encargado->agencias()->lotobet()->where('estatus', 1)->whereNotNull('terminal')->where('terminal', '<>', '')->get()
                    ->map(fn ($agencia): array => ['id' => $agencia->id, 'terminal' => $agencia->terminal, 'nombre' => $agencia->nombre_agencia ?: $agencia->agencia])->all();
            }
            $horarios[] = $asignadas === null ? ['fecha' => $dia['fecha'], 'sinAsignacion' => true] : $this->apertura->consultar($fecha, $asignadas);
        }
        if ($contenido !== 'completo') {
            $ceros = array_values(array_filter($ceros, fn (array $fila): bool => match ($contenido) {
                'ceros_con_incidencia' => $fila['casos']->isNotEmpty(),
                'ceros_sin_incidencia' => $fila['casos']->isEmpty(),
                default => true,
            }));
            $idsAgencias = array_column($ceros, 'id');
            $agencias = array_intersect_key($agencias, array_flip($idsAgencias));
            $idsCasos = collect($ceros)->flatMap(fn (array $fila) => $fila['casos']->pluck('id'))->unique();
            $casos = $casos->whereIn('id', $idsCasos)->values();
            $horarios = collect($horarios)->map(function (array $dia) use ($ceros): array {
                if ($dia['sinAsignacion'] ?? false) {
                    return $dia;
                }
                $ids = collect($ceros)->where('fecha', $dia['fecha'])->pluck('id');

                return $this->apertura->resumir(CarbonImmutable::parse($dia['fecha']), collect($dia['detalle'])->whereIn('id', $ids)->values()->all(), $dia['disponible']);
            })->all();
        }

        return compact('nombre', 'resumen', 'casos', 'agencias', 'ceros', 'capturas', 'inicio', 'fin', 'contenido', 'horarios') + [
            'tituloContenido' => match ($contenido) {
                'ceros' => 'Agencias con venta cero',
                'ceros_con_incidencia' => 'Agencias con venta cero e incidencia',
                'ceros_sin_incidencia' => 'Agencias con venta cero sin incidencia',
                default => 'Reporte completo',
            },
            'generado' => CarbonImmutable::now(), 'usuario' => $usuario->name,
            'ventasCapturadas' => round($capturas->sum('ventas'), 2),
            'motivos' => IncidenciaTerminal::MOTIVOS, 'estados' => IncidenciaTerminal::ESTADOS,
        ];
    }
}
