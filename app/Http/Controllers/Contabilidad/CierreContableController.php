<?php

namespace App\Http\Controllers\Contabilidad;

use App\Http\Controllers\Controller;
use App\Http\Requests\Contabilidad\CrearCierreContableRequest;
use App\Http\Requests\Contabilidad\PublicarCierreContableRequest;
use App\Jobs\CalcularCierreContableJob;
use App\Models\CierreContable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CierreContableController extends Controller
{
    public function index(): Response
    {
        $disponible = Schema::hasTable('cierres_contables');

        return Inertia::render('Contabilidad/CierreContable', [
            'disponible' => $disponible,
            'cierres' => $disponible ? CierreContable::query()->select(['id', 'company_id', 'mes', 'revision', 'estado', 'motivo',
                'creado_por', 'publicado_por', 'confirmado_en', 'calculado_en', 'publicado_en', 'r20', 'total', 'terminales', 'movimientos', 'error'])
                ->orderByDesc('mes')->orderByDesc('revision')->paginate(15)->withQueryString()
                ->through(fn (CierreContable $cierre): array => [...$cierre->toArray(),
                    'url' => route('contabilidad.cierre-contable.show', $cierre, false)]) : null,
            'seleccionado' => null, 'detalles' => null, 'anterior' => null, 'retiradas' => [],
            'crearUrl' => route('contabilidad.cierre-contable.store', [], false),
            'indiceUrl' => route('contabilidad.cierre-contable.index', [], false),
            'contabilidadUrl' => route('contabilidad.index', [], false),
            'mesMaximo' => now()->startOfMonth()->subMonth()->format('Y-m'),
            'mensaje' => session('cierreMensaje'),
        ]);
    }

    public function show(CierreContable $cierre): Response
    {
        $cierre->load(['creador:id,name', 'publicador:id,name']);
        $respuesta = $this->index();
        $anterior = CierreContable::query()->where('company_id', $cierre->company_id)->whereDate('mes', $cierre->mes)
            ->where('revision', '<', $cierre->revision)->whereNotNull('publicado_en')->orderByDesc('revision')->first();
        $previos = $anterior?->detalles()->pluck('total', 'terminal') ?? collect();

        return $respuesta->with([
            'seleccionado' => [...$cierre->toArray(), 'publicarUrl' => route('contabilidad.cierre-contable.publicar', $cierre, false)],
            'anterior' => $anterior?->only('id', 'revision', 'total', 'terminales'),
            'retiradas' => $anterior?->detalles()->whereNotIn('terminal', $cierre->detalles()->select('terminal'))->get(['terminal', 'nombre', 'total']) ?? [],
            'detalles' => $cierre->detalles()->orderBy('terminal')->paginate(50, ['*'], 'detalle_pagina')->withQueryString()
                ->through(fn ($detalle): array => [...$detalle->toArray(),
                    'anterior' => $previos->has($detalle->terminal) ? (float) $previos->get($detalle->terminal) : null,
                    'diferencia' => $anterior ? (float) $detalle->total - (float) $previos->get($detalle->terminal, 0) : null]),
        ]);
    }

    public function store(CrearCierreContableRequest $request): RedirectResponse
    {
        abort_unless(Schema::hasTable('cierres_contables'), 503, 'Las migraciones del cierre contable están pendientes.');
        $datos = $request->validated();
        $cierre = Cache::lock('cierre:crear:'.$datos['empresa'].':'.$datos['mes'], 30)->block(5, function () use ($datos, $request): CierreContable {
            return DB::transaction(function () use ($datos, $request): CierreContable {
                $consulta = CierreContable::query()->where('company_id', $datos['empresa'])->whereDate('mes', $datos['mes'].'-01');
                if ((clone $consulta)->where('estado', 'pendiente')->exists()) {
                    throw ValidationException::withMessages(['mes' => 'Este mes ya tiene un cálculo en curso.']);
                }
                $cierre = CierreContable::query()->create(['company_id' => $datos['empresa'], 'mes' => $datos['mes'].'-01',
                    'revision' => (int) $consulta->max('revision') + 1, 'motivo' => $datos['motivo'],
                    'creado_por' => $request->user()->id, 'confirmado_en' => now(), 'estado' => 'pendiente']);
                CalcularCierreContableJob::dispatch($cierre->id)->afterCommit();

                return $cierre;
            });
        });

        return to_route('contabilidad.cierre-contable.show', $cierre)->with('cierreMensaje', 'El cálculo quedó en cola. Revise los importes antes de publicarlo en BI.');
    }

    public function publicar(PublicarCierreContableRequest $request, CierreContable $cierre): RedirectResponse
    {
        Cache::lock('cierre:publicar:'.$cierre->company_id.':'.$cierre->mes->format('Y-m'), 30)->block(5, function () use ($cierre, $request): void {
            DB::transaction(function () use ($cierre, $request): void {
                $actual = CierreContable::query()->lockForUpdate()->findOrFail($cierre->id);
                if ($actual->estado !== 'preparado' || ! $actual->detalles()->exists()) {
                    throw ValidationException::withMessages(['confirmado' => 'Solo puede publicarse un cálculo preparado con terminales.']);
                }
                if (CierreContable::query()->where('company_id', $actual->company_id)->whereDate('mes', $actual->mes)
                    ->where('revision', '>', $actual->revision)->whereNotNull('publicado_en')->exists()) {
                    throw ValidationException::withMessages(['confirmado' => 'Existe una revisión publicada más reciente de este mes.']);
                }
                $actual->update(['estado' => 'publicado', 'publicado_en' => now(), 'publicado_por' => $request->user()->id]);
            });
        });

        return back()->with('cierreMensaje', 'Cierre publicado. BI utilizará la última base aprobada disponible para las empresas consultadas.');
    }
}
