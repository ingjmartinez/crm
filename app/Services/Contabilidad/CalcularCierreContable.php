<?php

namespace App\Services\Contabilidad;

use App\Models\Agencia;
use App\Models\CentroDeCosto;
use App\Models\CierreContable;
use App\Models\ClasificacionCuenta;
use App\Models\EntradaDiario;
use App\Services\Bi\BasesGastosCierre;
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
            $activas = Agencia::query()->where('estatus', 1)->whereNotNull('terminal')->whereRaw("TRIM(terminal) <> ''")
                ->orderBy('id')->get(['id', 'terminal', 'empresa', 'nombre_agencia', 'agencia'])
                ->filter(fn (Agencia $agencia): bool => BasesGastosCierre::empresa($agencia->empresa) === $cierre->company_id)
                ->unique(fn (Agencia $agencia): string => $this->terminal($agencia->terminal))
                ->keyBy(fn (Agencia $agencia): string => $this->terminal($agencia->terminal));
            if ($activas->isEmpty()) {
                $this->fallar('No hay terminales activas registradas para esta empresa.');
            }
            $centros = CentroDeCosto::query()->where(fn ($query) => $query->where('company_id', $cierre->company_id)
                ->orWhere('company_id', 'like', $cierre->company_id.'-%'))
                ->whereNotNull('id_viejo')->whereRaw("TRIM(id_viejo) <> ''")->get()->groupBy('id_centro_costo');
            $porTerminal = $activas->map(fn (Agencia $agencia, string|int $terminal): array => [
                'terminal' => (string) $terminal, 'nombre' => (string) ($agencia->nombre_agencia ?: $agencia->agencia ?: $agencia->terminal),
                'centros' => [], 'gasto_fijo' => 0.0,
            ])->all();
            $porCentro = [];
            $ambiguas = [];
            foreach ($centros as $codigo => $grupo) {
                $terminales = $grupo->map(fn (CentroDeCosto $centro): string => trim((string) $centro->id_viejo) === ''
                    ? '' : $this->terminal($centro->id_viejo))->unique();
                if ($terminales->count() !== 1 || $terminales->first() === '') {
                    foreach ($terminales as $terminal) {
                        if ($activas->has($terminal)) {
                            $ambiguas[] = $terminal.' (centro '.$codigo.')';
                        }
                    }

                    continue;
                }
                $terminal = $terminales->first();
                if (! $activas->has($terminal)) {
                    continue;
                }
                $porCentro[(string) $codigo] = $terminal;
                $porTerminal[$terminal]['centros'][] = (string) $codigo;
            }
            $sinCruce = collect($porTerminal)->filter(fn (array $fila): bool => $fila['centros'] === []);
            if ($sinCruce->isNotEmpty() || $ambiguas !== []) {
                $avisos = [];
                if ($sinCruce->isNotEmpty()) {
                    $lista = $sinCruce->take(30)->map(fn (array $fila): string => $fila['terminal'].' · '.$fila['nombre'])->implode(', ');
                    $avisos[] = $sinCruce->count().' terminales activas sin cruce con id_viejo de un centro de costo de esta empresa: '.$lista.'.';
                }
                if ($ambiguas !== []) {
                    $avisos[] = 'Terminales activas con centros de costo ambiguos: '.implode(', ', array_slice($ambiguas, 0, 30)).'.';
                }
                $this->fallar(implode(' ', $avisos).' Revise estas asignaciones antes de preparar el cierre.');
            }
            $filas = (clone $consulta)->whereIn('cuenta', $cuentas)
                ->whereIn('cuenta', fn ($query) => $query->select('cuenta')->from('cuentas_contables')->whereRaw('LOWER(TRIM(tipo)) = ?', ['gasto']))
                ->select('id_centro_costo')->selectRaw('SUM(COALESCE(debito, 0) - COALESCE(credito, 0)) AS importe')
                ->groupBy('id_centro_costo')->get();
            foreach ($filas as $fila) {
                $codigo = trim((string) $fila->id_centro_costo);
                if (preg_match('/^[0-9]+$/D', $codigo)) {
                    $codigo = ltrim($codigo, '0') ?: '0';
                }
                if (! isset($porCentro[$codigo])) {
                    continue;
                }
                $porTerminal[$porCentro[$codigo]]['gasto_fijo'] += (float) $fila->importe;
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

    private function terminal(int|string $valor): string
    {
        return ltrim(trim((string) $valor), '0') ?: '0';
    }
}
