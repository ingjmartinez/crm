<?php

namespace App\Services;

use App\Models\ClasificacionCuenta;
use App\Models\EntradaDiario;
use App\Models\RentabilidadAgenciaR20;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Fuente compartida de la columna gastos_fijos de Rentabilidad de Agencia V2. */
class GastosRentabilidadAgencia
{
    public function r20Global(): float
    {
        return (float) RentabilidadAgenciaR20::query()->where('terminal', '*')
            ->orderByRaw('CASE WHEN mes = ? THEN 0 ELSE 1 END', ['GLOBAL'])
            ->orderByDesc('updated_at')->value('monto');
    }

    /** @param Collection<int, string> $terminales */
    public function consultar(Collection $terminales, CarbonInterface $inicio, CarbonInterface $fin, bool $soloFijos = false): Collection
    {
        $clasificaciones = ClasificacionCuenta::clasificacionesActivas();
        if ($soloFijos) {
            $clasificaciones = $clasificaciones->filter(fn (string $clasificacion): bool => mb_strtoupper(trim($clasificacion)) === 'FIJO');
        }
        if ($clasificaciones->isEmpty() || $terminales->isEmpty()) {
            return collect();
        }

        $movimientos = EntradaDiario::query()
            ->from('entradas_diario as movimientos')
            ->join('cuentas_contables as cuentas', 'cuentas.cuenta', '=', 'movimientos.cuenta')
            ->whereIn('movimientos.id_viejo', $terminales->all())
            ->whereBetween('movimientos.fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->whereIn('movimientos.cuenta', $clasificaciones->keys()->all())
            ->whereIn(DB::raw('LOWER(TRIM(cuentas.tipo))'), ['costo', 'gasto'])
            ->when($soloFijos, fn ($query) => $query->whereRaw('LOWER(TRIM(cuentas.tipo)) = ?', ['gasto']))
            ->selectRaw('movimientos.id_viejo AS terminal')
            ->selectRaw('movimientos.cuenta AS cuenta')
            ->selectRaw('LOWER(TRIM(cuentas.tipo)) AS tipo')
            ->selectRaw('SUM(COALESCE(movimientos.debito, 0) - COALESCE(movimientos.credito, 0)) AS importe')
            ->groupByRaw('movimientos.id_viejo, movimientos.cuenta, LOWER(TRIM(cuentas.tipo))');
        if (DB::connection()->getDriverName() === 'mysql') {
            $movimientos->forceIndex($terminales->count() === 1 ? 'entradas_diario_id_viejo_index' : 'entradas_diario_cuenta_index');
        }

        return $movimientos
            ->get()
            ->groupBy('terminal')
            ->map(fn (Collection $filas): array => [
                'costos' => (float) $filas->where('tipo', 'costo')->sum('importe'),
                'gastos' => (float) $filas->where('tipo', 'gasto')->sum('importe'),
                'gastos_fijos' => (float) $filas->filter(fn (EntradaDiario $fila): bool => $fila->tipo === 'gasto' && mb_strtoupper(trim((string) $clasificaciones->get((string) $fila->cuenta))) === 'FIJO')->sum('importe'),
            ]);
    }
}
