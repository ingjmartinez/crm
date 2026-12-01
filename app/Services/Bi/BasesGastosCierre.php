<?php

namespace App\Services\Bi;

use App\Models\CierreContable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class BasesGastosCierre
{
    public static function empresa(?string $nombre): ?string
    {
        $nombre = mb_strtolower(trim((string) $nombre));
        if ($nombre === '168' || str_contains($nombre, 'joselito')) {
            return '168';
        }
        if ($nombre === '169' || str_contains($nombre, 'negosur')) {
            return '169';
        }

        return null;
    }

    /** @return array{bases: array, referencia: array|null} */
    public function consultar(Collection $agencias, CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $vacio = ['bases' => [], 'referencia' => null];
        if ($agencias->isEmpty() || ! Schema::hasTable('cierres_contables')) {
            return $vacio;
        }
        $empresas = $agencias->map(fn (array $agencia): ?string => self::empresa($agencia['empresa'] ?? null))->unique();
        if ($empresas->contains(null)) {
            return $vacio;
        }
        $cierres = CierreContable::query()->where('estado', 'publicado')->whereNotNull('publicado_en')
            ->where('mes', '<', CarbonImmutable::today()->startOfMonth()->toDateString())
            ->whereIn('company_id', $empresas)->orderByDesc('mes')->orderByDesc('revision')
            ->get(['id', 'company_id', 'mes', 'revision', 'publicado_en']);
        $elegidos = $cierres->groupBy(fn (CierreContable $cierre): string => $cierre->mes->format('Y-m'))
            ->first(fn (Collection $grupo): bool => $grupo->pluck('company_id')->unique()->count() === $empresas->count());
        if ($elegidos === null) {
            return $vacio;
        }
        $elegidos = $elegidos->unique('company_id')->values();
        $elegidos->load('detalles');
        $porEmpresa = $elegidos->keyBy('company_id');
        $detalles = $elegidos->mapWithKeys(fn (CierreContable $cierre): array => [
            $cierre->company_id => $cierre->detalles->keyBy('terminal'),
        ]);
        $bases = [];
        foreach ($agencias as $agencia) {
            $empresa = self::empresa($agencia['empresa'] ?? null);
            $terminal = ltrim(trim((string) $agencia['terminal']), '0') ?: '0';
            $detalle = $detalles->get($empresa)?->get($terminal);
            if ($detalle === null) {
                continue;
            }
            for ($mes = $desde->startOfMonth(); $mes->lessThanOrEqualTo($hasta); $mes = $mes->addMonth()) {
                $bases[$agencia['id']][$mes->format('Y-m')] = (float) $detalle->total;
            }
        }

        return ['bases' => $bases, 'referencia' => ['mes' => $elegidos->first()->mes->format('Y-m'),
            'cierres' => $porEmpresa->map(fn (CierreContable $cierre): array => [
                'id' => $cierre->id, 'empresa' => $cierre->company_id, 'revision' => $cierre->revision,
                'publicadoEn' => $cierre->publicado_en->toDateTimeString(),
            ])->values()->all()]];
    }
}
