<?php

namespace App\Services\Bi;

use App\Models\Agencia;
use App\Models\IncidenciaTerminal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class GestionIncidencias
{
    public function __construct(private readonly AccesoIncidencias $acceso) {}

    /** @param array<string, mixed> $datos */
    public function crear(User $usuario, array $datos): IncidenciaTerminal
    {
        abort_unless($usuario->can('bi.incidencias.report'), 403);
        $datos['observacion'] = trim((string) ($datos['observacion'] ?? '')) ?: 'Incidencia reportada: '.IncidenciaTerminal::MOTIVOS[$datos['motivo']].'.';

        $rutaEvidencia = null;
        try {
            return Agencia::query()->getConnection()->transaction(function () use ($usuario, $datos, &$rutaEvidencia): IncidenciaTerminal {
                $agencia = Agencia::query()->lotobet()->where('estatus', 1)->whereNotNull('terminal')->whereRaw("TRIM(terminal) <> ''")->lockForUpdate()->findOrFail($datos['agencia_id']);
                $encargado = $this->acceso->encargados($usuario)->whereHas('agencias', fn (Builder $query) => $query->whereKey($agencia->id))->first();
                abort_unless($encargado, 403, 'La terminal no está asignada a su encargado.');
                if (IncidenciaTerminal::query()->where('agencia_id', $agencia->id)->where('motivo', $datos['motivo'])->where('abierta', 1)->exists()) {
                    throw ValidationException::withMessages(['agencia_id' => 'Esta terminal ya tiene una incidencia abierta por ese motivo.']);
                }
                $incidencia = IncidenciaTerminal::query()->create([
                    'agencia_id' => $agencia->id, 'encargado_id' => $encargado->id,
                    'terminal' => $agencia->terminal, 'agencia_nombre' => $agencia->nombre_agencia ?: ($agencia->agencia ?: $agencia->terminal),
                    'encargado_nombre' => trim($encargado->nombre.' '.$encargado->apellido), 'empresa' => $agencia->empresa, 'ruta' => $agencia->ruta,
                    'motivo' => $datos['motivo'], 'observacion' => $datos['observacion'], 'inicio_en' => $datos['inicio_en'],
                    'creado_por' => $usuario->id, 'estado' => 'reportada', 'abierta' => 1,
                ]);
                if (! empty($datos['evidencia'])) {
                    $rutaEvidencia = $datos['evidencia']->store('incidencias-terminales', 'local');
                    if (! $rutaEvidencia) {
                        throw ValidationException::withMessages(['evidencia' => 'No se pudo guardar la evidencia. Intente nuevamente.']);
                    }
                    $incidencia->update(['evidencia_path' => $rutaEvidencia]);
                }
                $this->registrar($incidencia, $usuario, null, $datos['observacion']);

                return $incidencia;
            });
        } catch (Throwable $fallo) {
            if ($rutaEvidencia) {
                Storage::disk('local')->delete($rutaEvidencia);
            }
            throw $fallo;
        }
    }

    /** @param array<string, mixed> $datos */
    public function actualizar(User $usuario, IncidenciaTerminal $incidencia, array $datos): void
    {
        IncidenciaTerminal::query()->getConnection()->transaction(function () use ($usuario, $incidencia, $datos): void {
            $incidencia = $this->acceso->incidencias($usuario)->lockForUpdate()->findOrFail($incidencia->id);
            if ($incidencia->abierta !== 1) {
                throw ValidationException::withMessages(['estado' => 'La incidencia ya está cerrada. Reporte un caso nuevo si volvió a ocurrir.']);
            }
            $estado = $datos['estado'];
            if (! $usuario->can('bi.incidencias.manage')) {
                abort_unless($usuario->can('bi.incidencias.report') && in_array($estado, ['comentario', 'solucion_reportada'], true), 403);
            }
            $anterior = $incidencia->estado;
            if ($estado !== 'comentario') {
                $incidencia->estado = $estado;
            }
            if (in_array($estado, ['resuelta', 'rechazada'], true)) {
                $incidencia->abierta = null;
                $incidencia->cerrada_en = now();
            }
            $incidencia->save();
            $this->registrar($incidencia, $usuario, $anterior, $datos['nota']);
        });
    }

    private function registrar(IncidenciaTerminal $incidencia, User $usuario, ?string $anterior, string $nota): void
    {
        $incidencia->eventos()->create(['user_id' => $usuario->id, 'usuario_nombre' => $usuario->name,
            'estado_anterior' => $anterior, 'estado' => $incidencia->estado, 'nota' => $nota, 'created_at' => now()]);
    }
}
