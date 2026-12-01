<?php

namespace App\Services\Contabilidad;

use App\Models\CentroDeCosto;
use App\Models\CierreContable;
use App\Models\ClasificacionCuenta;
use App\Models\EntradaDiario;
use App\Services\GastosRentabilidadAgencia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CalcularCierreContable
{
    public function __construct(private readonly GastosRentabilidadAgencia $gastos) {}

    public function calcular(CierreContable $cierre): void
    {
        DB::transaction(function () use ($cierre): void {
            $cierre = CierreContable::query()->lockForUpdate()->findOrFail($cierre->id);
            if ($cierre->estado !== 'pendiente') {
                return;
            }
            $mes = CarbonImmutable::parse($cierre->mes)->startOfMonth();
            if ($mes->greaterThanOrEqualTo(CarbonImmutable::today()->startOfMonth())) {
                $this->fallar('El mes todavía no ha terminado.');
            }
            $clasificaciones = ClasificacionCuenta::clasificacionesActivas();
            $cuentas = $clasificaciones->filter(fn (string $tipo): bool => mb_strtoupper(trim($tipo)) === 'FIJO')->keys();
            if ($cuentas->isEmpty()) {
                $this->fallar('No hay cuentas activas clasificadas como gasto fijo.');
            }
            $consulta = EntradaDiario::query()->where('company_id', $cierre->company_id)
                ->where('fecha', '>=', $mes->toDateString())->where('fecha', '<', $mes->addMonth()->toDateString());
            $movimientos = (clone $consulta)->count();
            if ($movimientos === 0) {
                $this->fallar('No hay movimientos locales de esta empresa en el mes seleccionado. Sincronice el mes antes de cerrarlo.');
            }
            $centros = CentroDeCosto::query()->where(fn ($query) => $query->where('company_id', $cierre->company_id)
                ->orWhere('company_id', 'like', $cierre->company_id.'-%'))->get()->groupBy('id_centro_costo');
            $porTerminal = [];
            $porCentro = [];
            foreach ($centros as $codigo => $grupo) {
                $terminales = $grupo->map(function (CentroDeCosto $centro): string {
                    $valor = trim((string) $centro->id_viejo);

                    return preg_match('/^[0-9]+$/D', $valor) ? (ltrim($valor, '0') ?: '0') : '';
                })->unique();
                if ($terminales->count() !== 1 || $terminales->first() === '') {
                    continue;
                }
                $terminal = $terminales->first();
                $porCentro[(string) $codigo] = $terminal;
                $porTerminal[$terminal] ??= ['terminal' => $terminal, 'nombre' => (string) $grupo->first()->descripcion,
                    'centros' => [], 'gasto_fijo' => 0.0];
                $porTerminal[$terminal]['centros'][] = (string) $codigo;
            }
            if ($porTerminal === []) {
                $this->fallar('No hay centros de costo con terminal numérica asignada para esta empresa.');
            }
            $filas = (clone $consulta)->whereIn('cuenta', $cuentas)
                ->whereIn('cuenta', fn ($query) => $query->select('cuenta')->from('cuentas_contables')->whereRaw('LOWER(TRIM(tipo)) = ?', ['gasto']))
                ->select('id_centro_costo')->selectRaw('SUM(COALESCE(debito, 0) - COALESCE(credito, 0)) AS importe')
                ->groupBy('id_centro_costo')->get();
            $sinTerminal = [];
            foreach ($filas as $fila) {
                $codigo = trim((string) $fila->id_centro_costo);
                if (preg_match('/^[0-9]+$/D', $codigo)) {
                    $codigo = ltrim($codigo, '0') ?: '0';
                }
                if (! isset($porCentro[$codigo])) {
                    $sinTerminal[] = $codigo ?: '(sin centro)';

                    continue;
                }
                $porTerminal[$porCentro[$codigo]]['gasto_fijo'] += (float) $fila->importe;
            }
            if ($sinTerminal !== []) {
                $this->fallar('Hay gastos fijos sin terminal o con asignación ambigua en los centros: '.implode(', ', array_slice($sinTerminal, 0, 15)).'. Corrija los centros antes de preparar el cierre.');
            }
            $r20 = $this->gastos->r20Global();
            $total = 0.0;
            foreach ($porTerminal as $fila) {
                $importe = round($fila['gasto_fijo'], 2);
                $base = round($importe + $r20, 2);
                $cierre->detalles()->create([...$fila, 'gasto_fijo' => $importe, 'r20' => $r20, 'total' => $base]);
                $total += $base;
            }
            $cierre->update(['estado' => 'preparado', 'calculado_en' => now(), 'r20' => $r20,
                'total' => round($total, 2), 'terminales' => count($porTerminal),
                'movimientos' => $movimientos, 'clasificaciones' => $clasificaciones->all(), 'error' => null]);
        });
    }

    private function fallar(string $mensaje): never
    {
        throw ValidationException::withMessages(['cierre' => $mensaje]);
    }
}
