<?php

namespace App\Services\Bi;

use App\Models\Agencia;
use App\Models\BiVentaHora;
use App\Models\BiVentaSnapshot;
use App\Models\ZonaEncargado;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class AgenciaTerminalCatalogo
{
    public function __construct(private readonly ClasificarVentaBi $clasificador) {}

    /** @return array<int, string> */
    public function zonas(?string $empresa = null): array
    {
        return Agencia::query()->when($empresa, fn (Builder $query): Builder => $query->where('empresa', $empresa))
            ->whereNotNull('zona')->where('zona', '<>', '')
            ->distinct()->orderBy('zona')->pluck('zona')->all();
    }

    /** @return array<int, string> */
    public function rutas(?string $empresa = null, ?string $zona = null): array
    {
        return Agencia::query()->when($empresa, fn (Builder $query): Builder => $query->where('empresa', $empresa))
            ->when($zona, fn (Builder $query): Builder => $query->where('zona', $zona))
            ->whereNotNull('ruta')->where('ruta', '<>', '')
            ->distinct()->orderBy('ruta')->pluck('ruta')->all();
    }

    /** @return array<int, string> */
    public function empresas(): array
    {
        return Agencia::query()->whereNotNull('empresa')->where('empresa', '<>', '')
            ->distinct()->orderBy('empresa')->pluck('empresa')->all();
    }

    /** @return array<int, array{terminal: string, nombre: string}> */
    public function paraAlertas(?string $zona = null, ?string $empresa = null, ?string $ruta = null): array
    {
        return Agencia::lotobet()->when($zona, fn (Builder $query): Builder => $query->where('zona', $zona))
            ->when($empresa, fn (Builder $query): Builder => $query->where('empresa', $empresa))
            ->when($ruta, fn (Builder $query): Builder => $query->where('ruta', $ruta))
            ->whereNotNull('terminal')->where('terminal', '<>', '')
            ->orderBy('id')->get(['terminal', 'nombre_agencia', 'agencia'])
            ->map(fn (Agencia $agencia): array => [
                'terminal' => ltrim(trim((string) $agencia->terminal), '0') ?: '0',
                'nombre' => (string) ($agencia->nombre_agencia ?: $agencia->agencia ?: $agencia->terminal),
            ])->unique('terminal')->sortBy('terminal', SORT_NATURAL)->values()->all();
    }

    /** @return array<int, array{terminal: string, nombre: string}>|null */
    public function sinVentas(?BiVentaHora $lectura, ?string $zona = null, ?string $empresa = null, ?string $ruta = null, ?Collection $lecturas = null): ?array
    {
        $conVenta = $this->conVentas($lecturas ?? collect($lectura === null ? [] : [$lectura]));
        if ($conVenta === null) {
            return null;
        }

        return array_values(array_filter($this->activas($zona, $empresa, $ruta),
            fn (array $agencia): bool => ! isset($conVenta[$agencia['terminal']])));
    }

    /** @return array<int, array{terminal: string, nombre: string}> */
    public function activas(?string $zona = null, ?string $empresa = null, ?string $ruta = null): array
    {
        return Agencia::lotobet()->where('estatus', 1)
            ->when($zona, fn (Builder $query): Builder => $query->where('zona', $zona))
            ->when($empresa, fn (Builder $query): Builder => $query->where('empresa', $empresa))
            ->when($ruta, fn (Builder $query): Builder => $query->where('ruta', $ruta))
            ->whereNotNull('terminal')->whereRaw("TRIM(terminal) <> ''")
            ->orderBy('id')->get(['terminal', 'nombre_agencia', 'agencia'])
            ->map(fn (Agencia $agencia): array => [
                'terminal' => ltrim(trim((string) $agencia->terminal), '0') ?: '0',
                'nombre' => (string) ($agencia->nombre_agencia ?: $agencia->agencia ?: $agencia->terminal),
            ])->unique('terminal')->sortBy('terminal', SORT_NATURAL)->values()->all();
    }

    /**
     * @param  array<int, array{terminal: string, nombre: string}>|null  $sinVentas
     * @return array<int, array{terminal: string, nombre: string, encargados: array<int, string>}>|null
     */
    public function asignacionesSinVentas(?array $sinVentas): ?array
    {
        if ($sinVentas === null || $sinVentas === []) {
            return $sinVentas;
        }

        $asignaciones = [];
        $terminales = array_fill_keys(array_column($sinVentas, 'terminal'), true);
        $agencias = Agencia::lotobet()->where('estatus', 1)
            ->whereHas('encargadosZona', fn (Builder $query) => $query->where('puesto', 'encargado')->whereNotNull('empleado_id'))
            ->with(['encargadosZona' => fn (BelongsToMany $relacion) => $relacion->where('puesto', 'encargado')->whereNotNull('empleado_id')])
            ->get(['agencias.id', 'terminal']);
        foreach ($agencias as $agencia) {
            $terminal = ltrim(trim((string) $agencia->terminal), '0') ?: '0';
            if (! isset($terminales[$terminal])) {
                continue;
            }
            foreach ($agencia->encargadosZona as $encargado) {
                $asignaciones[$terminal][$encargado->id] = trim($encargado->nombre.' '.$encargado->apellido);
            }
        }

        return array_map(fn (array $agencia): array => [
            ...$agencia, 'encargados' => array_values($asignaciones[$agencia['terminal']] ?? []),
        ], $sinVentas);
    }

    /**
     * @param  array<int, array{terminal: string, nombre: string}>|null  $sinVentas
     * @return array<int, array{id: int, nombre: string, cantidadTerminales: int, terminalesSinVentas: array|null, vinculacionDisponible: bool, usuarioSistema: array{id: int, nombre: string}|null}>
     */
    public function encargadosHoy(?array $sinVentas, ?string $empresa = null, ?string $ruta = null): array
    {
        $sinVentaPorTerminal = $sinVentas === null ? null : array_column($sinVentas, null, 'terminal');
        $vinculacionDisponible = Schema::hasTable('usuario_empleados');

        $consulta = ZonaEncargado::query()->where('puesto', 'encargado')->whereNotNull('empleado_id')
            ->with(['agencias' => fn (BelongsToMany $relacion) => $relacion->lotobet()->where('estatus', 1)
                ->whereNotNull('terminal')->whereRaw("TRIM(terminal) <> ''")
                ->when($empresa, fn (Builder $query): Builder => $query->where('empresa', $empresa))
                ->when($ruta, fn (Builder $query): Builder => $query->where('ruta', $ruta))]);
        if ($vinculacionDisponible) {
            $consulta->with(['empleado:id', 'empleado.vinculoUsuario.usuario:id,name']);
        }

        return $consulta->orderBy('nombre')->get()->map(function (ZonaEncargado $encargado) use ($sinVentaPorTerminal, $vinculacionDisponible): array {
            $terminales = $encargado->agencias->map(fn (Agencia $agencia): string => ltrim(trim((string) $agencia->terminal), '0') ?: '0')
                ->unique()->sort(SORT_NATURAL)->values();
            $usuario = $vinculacionDisponible ? $encargado->empleado?->vinculoUsuario?->usuario : null;

            return [
                'id' => $encargado->id,
                'nombre' => trim($encargado->nombre.' '.$encargado->apellido),
                'vinculacionDisponible' => $vinculacionDisponible,
                'usuarioSistema' => $usuario ? ['id' => $usuario->id, 'nombre' => $usuario->name] : null,
                'cantidadTerminales' => $terminales->count(),
                'terminalesSinVentas' => $sinVentaPorTerminal === null ? null : $terminales
                    ->filter(fn (string $terminal): bool => isset($sinVentaPorTerminal[$terminal]))
                    ->map(fn (string $terminal): array => $sinVentaPorTerminal[$terminal])->values()->all(),
            ];
        })->all();
    }

    /**
     * @param  Collection<int, BiVentaHora>  $lecturas
     * @return array<string|int, true>|null
     */
    public function conVentas(Collection $lecturas): ?array
    {
        $conVenta = null;
        foreach ($lecturas as $lectura) {
            if ($lectura->productos_terminales === null) {
                continue;
            }
            $conVenta ??= [];
            foreach ($lectura->productos_terminales as $terminal => $productos) {
                $ventaLoterias = 0.0;
                foreach ($productos as $producto => $monto) {
                    $categoria = $this->clasificador->categoria(['producto_id' => (string) $producto]);
                    if (in_array($categoria, ['tradicional', 'no_tradicional', 'externas'], true)) {
                        $ventaLoterias += (float) $monto;
                    }
                }

                if ($ventaLoterias > 0) {
                    $conVenta[ltrim(trim((string) $terminal), '0') ?: '0'] = true;
                }
            }
        }

        return $conVenta;
    }

    public function ultimaActualizacion(): ?string
    {
        $fecha = Agencia::query()->max('updated_at');

        return $fecha ? substr((string) $fecha, 0, 10) : null;
    }

    public function paginar(?string $busqueda, ?string $zona = null, ?string $empresa = null, ?string $ruta = null, ?BiVentaSnapshot $snapshot = null): LengthAwarePaginator
    {
        $query = Agencia::query()
            ->select(['id', 'terminal', 'agencia', 'nombre_agencia', 'empresa', 'ciudad', 'zona', 'estatus'])
            ->whereNotNull('terminal')
            ->where('terminal', '<>', '');

        if ($zona !== null && $zona !== '') {
            $query->where('zona', $zona);
        }

        if ($empresa !== null && $empresa !== '') {
            $query->where('empresa', $empresa);
        }

        if ($ruta !== null && $ruta !== '') {
            $query->where('ruta', $ruta);
        }

        if ($busqueda !== null && $busqueda !== '') {
            $query->where(function (Builder $agencias) use ($busqueda): void {
                $agencias->where('terminal', 'like', "%{$busqueda}%")
                    ->orWhere('agencia', 'like', "%{$busqueda}%")
                    ->orWhere('nombre_agencia', 'like', "%{$busqueda}%");
            });
        }

        $ventasPorTerminal = $snapshot?->productos_terminales;

        return $query->orderBy('terminal')->orderBy('id')->paginate(25)->withQueryString()
            ->through(function (Agencia $agencia) use ($ventasPorTerminal): array {
                $ventas = null;
                if ($ventasPorTerminal !== null) {
                    $terminal = ltrim(trim((string) $agencia->terminal), '0') ?: '0';
                    $ventas = ['tradicional' => 0.0, 'no_tradicional' => 0.0, 'total' => 0.0];
                    foreach ($ventasPorTerminal[$terminal] ?? [] as $producto => $monto) {
                        $monto = (float) $monto;
                        $categoria = $this->clasificador->categoria(['producto_id' => (string) $producto]);
                        if (isset($ventas[$categoria])) {
                            $ventas[$categoria] += $monto;
                        }
                        $ventas['total'] += $monto;
                    }
                }

                return [
                    ...$agencia->toArray(),
                    'venta_tradicional_hoy' => $ventas['tradicional'] ?? null,
                    'venta_no_tradicional_hoy' => $ventas['no_tradicional'] ?? null,
                    'venta_total_hoy' => $ventas['total'] ?? null,
                ];
            });
    }
}
