<?php

namespace App\Http\Controllers;

use App\Exports\AgenciasAsignadasEncargadoExport;
use App\Exports\ZonaEncargadoExport;
use App\Http\Requests\AsignarAgenciasEncargadoRequest;
use App\Http\Requests\AsignarUsuarioEncargadoRequest;
use App\Http\Requests\IntercambiarEncargadoRequest;
use App\Http\Requests\SearchEncargadoEmpleadoRequest;
use App\Http\Requests\StoreZonaEncargadoRequest;
use App\Http\Requests\UpdateZonaEncargadoRequest;
use App\Models\Agencia;
use App\Models\Empleado;
use App\Models\User;
use App\Models\Zona;
use App\Models\ZonaEncargado;
use App\Models\ZonaEncargadoAuditoria;
use App\Services\VincularUsuarioEmpleado;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ZonaEncargadoController extends Controller
{
    private const EMPRESAS = [
        'Consorcio Joselito' => '168',
        'Negosur' => '169',
    ];

    public function index(Request $request): View
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $buscarDigits = preg_replace('/\D+/', '', $buscar);
        $buscarCedulaSinCeros = ltrim((string) $buscarDigits, '0');
        $vinculosUsuariosDisponibles = Schema::hasTable('usuario_empleados');
        $puedeVincularUsuarios = $vinculosUsuariosDisponibles && ($request->user()?->hasRole('superadmin') ?? false);
        $usuariosSistema = $puedeVincularUsuarios ? User::query()->with('vinculoEmpleado:id,user_id,empleado_id')->orderBy('name')->get(['id', 'name', 'email']) : collect();

        $relaciones = [
            'agencias:id,agencia,nombre_agencia,terminal',
            'empleado:id,empleadoid,companyid,fechasalida',
        ];
        if ($vinculosUsuariosDisponibles) {
            $relaciones[] = 'empleado.vinculoUsuario.usuario:id,name,email';
        }
        $registrosQuery = ZonaEncargado::with($relaciones)->withCount('agencias');

        $this->aplicarBusqueda($registrosQuery, $buscar, $buscarDigits, $buscarCedulaSinCeros);

        $registros = $registrosQuery
            ->orderByDesc('id')
            ->paginate(15)
            ->appends($request->query());

        $cedulasEncargados = $registros->getCollection()
            ->map(fn (ZonaEncargado $registro): string => $this->normalizarCedula($registro->cedula))
            ->filter()
            ->unique()
            ->values();

        $empleadosPorCedula = Empleado::query()
            ->whereNotNull('cedula')
            ->whereIn(
                DB::raw("REPLACE(REPLACE(REPLACE(TRIM(CAST(cedula AS CHAR)), '-', ''), ' ', ''), '.', '')"),
                $cedulasEncargados
            )
            ->get(['cedula', 'fechasalida', 'companyid'])
            ->groupBy(fn ($empleado): string => $this->normalizarCedula($empleado->cedula));

        $registros->getCollection()->each(function (ZonaEncargado $registro) use ($empleadosPorCedula): void {
            $cedula = $this->normalizarCedula($registro->cedula);
            $empleados = $empleadosPorCedula->get($cedula, collect());
            $companyIds = $empleados
                ->pluck('companyid')
                ->map(fn ($companyId): string => trim((string) $companyId))
                ->filter()
                ->unique()
                ->values();
            $companyId = $registro->empleado?->companyid
                ?? ($companyIds->count() === 1 ? $companyIds->first() : null);

            $registro->setAttribute('cedula_en_maestra', $cedula !== '' && $empleados->isNotEmpty());
            $registro->setAttribute('empresa_nombre', $this->nombreEmpresaDesdeCompanyId($companyId));
            $registro->setAttribute(
                'cedula_con_salida',
                $cedula !== '' && $empleados->contains(
                    fn ($empleado): bool => $this->tieneFechaSalida($empleado->fechasalida)
                )
            );
        });

        $agencias = Agencia::select('id', 'agencia', 'nombre_agencia')
            ->addSelect('terminal')
            ->orderBy('agencia')
            ->get();

        $bloques = ZonaEncargado::query()
            ->where('puesto', 'encargado')
            ->withCount('agencias')
            ->orderBy('id')
            ->get(['id', 'nombre', 'apellido', 'empleado_id']);

        $asignacionesAgencia = ZonaEncargado::query()
            ->with('agencias:id')
            ->get(['id', 'nombre', 'apellido'])
            ->flatMap(fn (ZonaEncargado $encargado) => $encargado->agencias->map(fn (Agencia $agencia): array => [
                'agencia_id' => $agencia->id,
                'id' => $encargado->id,
                'nombre' => trim($encargado->nombre.' '.$encargado->apellido),
            ]))
            ->groupBy('agencia_id');

        $empresas = collect(array_keys(self::EMPRESAS));
        $departamentos = $this->empleadosActivosQuery()
            ->whereIn('companyid', array_values(self::EMPRESAS))
            ->whereNotNull('depto')
            ->whereRaw("TRIM(CAST(depto AS CHAR)) <> ''")
            ->selectRaw('CAST(companyid AS CHAR) as companyid')
            ->selectRaw('TRIM(CAST(depto AS CHAR)) as departamento')
            ->distinct()
            ->orderBy('companyid')
            ->orderBy('departamento')
            ->get();

        $zonas = Zona::query()->with('encargado.agencias')->orderBy('nombre')->get();
        $encargadosZona = ZonaEncargado::query()
            ->where('puesto', 'encargado')
            ->whereNotNull('empleado_id')
            ->with('agencias:id,terminal,nombre_agencia,agencia')
            ->orderBy('nombre')->orderBy('apellido')->get();
        $zonaEdicion = $request->filled('editar_zona')
            ? Zona::query()->findOrFail($request->integer('editar_zona'))
            : null;

        return view('zona_encargado.index', compact(
            'zonas',
            'encargadosZona',
            'zonaEdicion',
            'registros',
            'agencias',
            'asignacionesAgencia',
            'buscar',
            'empresas',
            'departamentos',
            'bloques',
            'vinculosUsuariosDisponibles',
            'puedeVincularUsuarios',
            'usuariosSistema'
        ));
    }

    public function asignarUsuario(AsignarUsuarioEncargadoRequest $request, ZonaEncargado $zona_encargado, VincularUsuarioEmpleado $servicio): JsonResponse
    {
        $datos = $request->validated();
        $vinculo = $servicio->asignarEnEncargado($request->user(), $zona_encargado->id, (int) $datos['empleado_id'],
            isset($datos['user_id']) ? (int) $datos['user_id'] : null,
            isset($datos['usuario_anterior_id']) ? (int) $datos['usuario_anterior_id'] : null);

        return response()->json(['user_id' => $vinculo?->user_id, 'mensaje' => $vinculo ? 'Guardado' : 'Sin usuario vinculado']);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $buscarDigits = preg_replace('/\D+/', '', $buscar);
        $buscarCedulaSinCeros = ltrim((string) $buscarDigits, '0');
        $query = ZonaEncargado::with([
            'agencias:id,agencia,nombre_agencia,terminal',
            'empleado:id,empleadoid',
        ]);

        $this->aplicarBusqueda($query, $buscar, $buscarDigits, $buscarCedulaSinCeros);

        $encargados = $query
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get();

        return Excel::download(
            new ZonaEncargadoExport($encargados),
            'encargados_terminales_'.now()->format('Y-m-d_His').'.xlsx'
        );
    }

    public function exportarAgencias(ZonaEncargado $zona_encargado): BinaryFileResponse
    {
        $zona_encargado->load('agencias:id,agencia,nombre_agencia,terminal');

        return Excel::download(
            new AgenciasAsignadasEncargadoExport($zona_encargado),
            'agencias_bloque_'.$zona_encargado->id.'_'.now()->format('Y-m-d_His').'.xlsx'
        );
    }

    public function intercambiar(IntercambiarEncargadoRequest $request, ZonaEncargado $zona_encargado): RedirectResponse
    {
        $destinoId = (int) $request->validated('destino_id');

        if ($zona_encargado->id === $destinoId) {
            throw ValidationException::withMessages(['destino_id' => 'Seleccione otro bloque.']);
        }

        DB::transaction(function () use ($request, $zona_encargado, $destinoId): void {
            $bloques = ZonaEncargado::query()
                ->whereKey([$zona_encargado->id, $destinoId])
                ->where('puesto', 'encargado')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($bloques->count() !== 2) {
                throw ValidationException::withMessages(['destino_id' => 'Uno de los bloques ya no está disponible.']);
            }

            $origen = $bloques->get($zona_encargado->id);
            $destino = $bloques->get($destinoId);

            if ($origen->empleado_id === null) {
                throw ValidationException::withMessages(['destino_id' => 'El bloque de origen no tiene un encargado asignado.']);
            }

            $campos = ['empleado_id', 'nombre', 'apellido', 'correo', 'cedula', 'telefono'];
            $datosOrigen = $origen->only($campos);
            $datosDestino = $destino->only($campos);
            $datosOrigen['cedula'] = $origen->getRawOriginal('cedula');
            $datosDestino['cedula'] = $destino->getRawOriginal('cedula');

            $origen->update(['empleado_id' => null, 'cedula' => null]);
            $destino->update(['empleado_id' => null, 'cedula' => null]);

            $origen->update($datosDestino);
            $destino->update($datosOrigen);

            $this->registrarAuditoria($request, 'intercambiado', $origen, $destino->id);
            $this->registrarAuditoria($request, 'intercambiado', $destino, $origen->id);
        });

        return redirect()->route('zona-encargados.index')
            ->with('success', 'Encargados movidos entre bloques correctamente. Las agencias permanecen en sus bloques.');
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('zona-encargados.index');
    }

    public function empleados(SearchEncargadoEmpleadoRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $companyId = self::EMPRESAS[$validated['empresa']];
        $departamento = trim($validated['departamento']);
        $buscar = trim((string) ($validated['buscar'] ?? ''));

        $empleados = $this->empleadosActivosQuery()
            ->where('companyid', $companyId)
            ->whereRaw('TRIM(CAST(depto AS CHAR)) = ?', [$departamento])
            ->whereNotNull('cedula')
            ->whereRaw("TRIM(CAST(cedula AS CHAR)) <> ''")
            ->when($buscar !== '', function (EloquentBuilder $query) use ($buscar): void {
                $terminos = preg_split('/\s+/', $buscar, -1, PREG_SPLIT_NO_EMPTY);

                foreach ($terminos as $termino) {
                    $like = '%'.$termino.'%';
                    $query->where(function (EloquentBuilder $subQuery) use ($like): void {
                        $subQuery
                            ->where('nombres', 'like', $like)
                            ->orWhere('apellidos', 'like', $like)
                            ->orWhere('cedula', 'like', $like)
                            ->orWhere('empleadoid', 'like', $like);
                    });
                }
            })
            ->select('id', 'empleadoid', 'nombres', 'apellidos', 'cedula', 'companyid', 'email')
            ->orderBy('nombres')
            ->orderBy('apellidos')
            ->limit(30)
            ->get();

        $empleadoIds = $empleados->pluck('id')->map(fn ($id) => (int) $id);
        $cedulas = $empleados
            ->map(fn ($empleado) => preg_replace('/\D+/', '', (string) $empleado->cedula))
            ->filter();

        $encargados = ZonaEncargado::query()
            ->where(function ($query) use ($empleadoIds, $cedulas): void {
                $query->whereIn('empleado_id', $empleadoIds)
                    ->orWhereIn('cedula', $cedulas);
            })
            ->get(['id', 'empleado_id', 'cedula']);

        $encargadosPorEmpleado = $encargados
            ->whereNotNull('empleado_id')
            ->keyBy('empleado_id');
        $encargadosPorCedula = $encargados
            ->keyBy(fn (ZonaEncargado $encargado) => preg_replace('/\D+/', '', $encargado->cedula));

        $data = $empleados->map(function ($empleado) use ($encargadosPorEmpleado, $encargadosPorCedula): array {
            $cedula = preg_replace('/\D+/', '', (string) $empleado->cedula);
            $encargado = $encargadosPorEmpleado->get((int) $empleado->id)
                ?? $encargadosPorCedula->get($cedula);

            return [
                'id' => (int) $empleado->id,
                'empleadoid' => (string) $empleado->empleadoid,
                'nombre' => trim(preg_replace('/\s+/', ' ', $empleado->nombres.' '.$empleado->apellidos)),
                'cedula' => $cedula,
                'correo' => trim((string) $empleado->email),
                'empresa_nombre' => $this->nombreEmpresaDesdeCompanyId($empleado->companyid),
                'encargado' => $encargado ? ['id' => (int) $encargado->id] : null,
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    public function store(StoreZonaEncargadoRequest $request): RedirectResponse
    {
        $payload = $this->payloadDesdeEmpleado($request->validated());

        DB::transaction(function () use ($request, $payload): void {
            $registro = ZonaEncargado::create($payload);
            $this->registrarAuditoria($request, 'registrado', $registro);
        });

        return redirect()->route('zona-encargados.index')
            ->with('success', 'Registro creado correctamente.');
    }

    public function update(UpdateZonaEncargadoRequest $request, ZonaEncargado $zona_encargado): RedirectResponse
    {
        $zona_encargado->update(
            $this->payloadDesdeEmpleado($request->validated(), $zona_encargado)
        );

        return redirect()->route('zona-encargados.index')
            ->with('success', 'Registro actualizado correctamente.');
    }

    public function destroy(Request $request, ZonaEncargado $zona_encargado): RedirectResponse
    {
        DB::transaction(function () use ($request, $zona_encargado): void {
            $this->registrarAuditoria($request, 'eliminado', $zona_encargado);
            $zona_encargado->agencias()->detach();
            $zona_encargado->delete();
        });

        return redirect()->route('zona-encargados.index')
            ->with('success', 'Registro eliminado correctamente.');
    }

    public function auditoria(Request $request): View
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $accion = trim((string) $request->query('accion', ''));
        $desde = $request->date('desde');
        $hasta = $request->date('hasta');

        $auditorias = ZonaEncargadoAuditoria::query()
            ->when($buscar !== '', function (EloquentBuilder $query) use ($buscar): void {
                $termino = '%'.$buscar.'%';
                $query->where(function (EloquentBuilder $query) use ($termino): void {
                    $query->where('usuario_nombre', 'like', $termino)
                        ->orWhere('usuario_email', 'like', $termino)
                        ->orWhere('empleado_nombre', 'like', $termino)
                        ->orWhere('cedula', 'like', $termino)
                        ->orWhere('puesto', 'like', $termino);
                });
            })
            ->when(in_array($accion, ['registrado', 'eliminado', 'intercambiado'], true), fn (EloquentBuilder $query) => $query->where('accion', $accion))
            ->when($desde, fn (EloquentBuilder $query) => $query->whereDate('created_at', '>=', $desde))
            ->when($hasta, fn (EloquentBuilder $query) => $query->whereDate('created_at', '<=', $hasta))
            ->latest()
            ->paginate(50)
            ->withQueryString();

        return view('zona_encargado.auditoria', compact('auditorias', 'buscar', 'accion', 'desde', 'hasta'));
    }

    private function registrarAuditoria(Request $request, string $accion, ZonaEncargado $registro, ?int $bloqueAnteriorId = null): void
    {
        $usuario = $request->user();

        ZonaEncargadoAuditoria::create([
            'accion' => $accion,
            'usuario_id' => $usuario?->id,
            'usuario_nombre' => $usuario?->name ?? 'Sistema',
            'usuario_email' => $usuario?->email ?? 'sistema',
            'registro_id' => $registro->id,
            'empleado_nombre' => trim($registro->nombre.' '.$registro->apellido),
            'cedula' => $registro->cedula,
            'puesto' => $registro->puesto,
            'datos' => array_merge($registro->only(['id', 'empleado_id', 'nombre', 'apellido', 'correo', 'cedula', 'telefono', 'puesto']), [
                'bloque_anterior_id' => $accion === 'intercambiado' ? $bloqueAnteriorId : ($accion === 'eliminado' ? $registro->id : null),
                'bloque_nuevo_id' => $accion === 'eliminado' ? null : $registro->id,
            ]),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    public function asignarAgencias(AsignarAgenciasEncargadoRequest $request, ZonaEncargado $zona_encargado): RedirectResponse
    {
        $agenciasSeleccionadas = array_map('intval', ($request->validated('agencias') ?? []));

        return DB::transaction(function () use ($request, $zona_encargado, $agenciasSeleccionadas): RedirectResponse {
            Agencia::query()->whereKey($agenciasSeleccionadas)->orderBy('id')->lockForUpdate()->get();
            $conflictos = ZonaEncargado::query()
                ->whereKeyNot($zona_encargado->id)
                ->whereHas('agencias', fn (EloquentBuilder $query) => $query->whereIn('agencias.id', $agenciasSeleccionadas))
                ->get();

            if ($conflictos->isNotEmpty() && ! $request->boolean('confirmar_reasignacion')) {
                return redirect()->route('zona-encargados.index')
                    ->with('error', 'Algunas agencias ya est?n asignadas a otro encargado. Confirma la reasignaci?n para moverlas.');
            }

            foreach ($conflictos as $encargado) {
                $encargado->agencias()->detach($agenciasSeleccionadas);
            }

            $zona_encargado->agencias()->sync($agenciasSeleccionadas);

            return redirect()->route('zona-encargados.index')
                ->with('success', 'Agencias asignadas correctamente.');
        });
    }

    private function empleadosActivosQuery(): EloquentBuilder
    {
        return Empleado::query()
            ->where(function (EloquentBuilder $query): void {
                $query
                    ->whereNull('fechasalida')
                    ->orWhereRaw("TRIM(CAST(fechasalida AS CHAR)) = ''")
                    ->orWhereRaw("TRIM(CAST(fechasalida AS CHAR)) = '0000-00-00'");
            });
    }

    private function aplicarBusqueda(
        EloquentBuilder $query,
        string $buscar,
        string $buscarDigits,
        string $buscarCedulaSinCeros
    ): void {
        if ($buscar === '') {
            return;
        }

        $query->where(function (EloquentBuilder $query) use ($buscar, $buscarDigits, $buscarCedulaSinCeros): void {
            $query->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('apellido', 'like', "%{$buscar}%")
                ->orWhereRaw("TRIM(CONCAT(COALESCE(nombre, ''), ' ', COALESCE(apellido, ''))) LIKE ?", ["%{$buscar}%"])
                ->orWhere('correo', 'like', "%{$buscar}%")
                ->orWhere('puesto', 'like', "%{$buscar}%")
                ->orWhereHas('empleado', function (EloquentBuilder $empleadoQuery) use ($buscar): void {
                    $empleadoQuery->where('empleadoid', 'like', "%{$buscar}%");
                });

            if ($buscarDigits !== '') {
                $query->orWhereRaw('CAST(cedula AS CHAR) LIKE ?', ["%{$buscarDigits}%"]);

                if ($buscarCedulaSinCeros !== '') {
                    $query->orWhereRaw('CAST(CAST(cedula AS UNSIGNED) AS CHAR) LIKE ?', ["%{$buscarCedulaSinCeros}%"]);
                }
            }
        });
    }

    private function normalizarCedula(mixed $cedula): string
    {
        return preg_replace('/\D+/', '', (string) $cedula);
    }

    private function tieneFechaSalida(mixed $fechaSalida): bool
    {
        $fechaSalida = trim((string) $fechaSalida);

        return $fechaSalida !== '' && $fechaSalida !== '0000-00-00';
    }

    /**
     * @param  array{empresa: string, departamento: string, empleado_id: int}  $seleccion
     * @return array{empleado_id: int, nombre: string, apellido: string, correo: ?string, cedula: string, telefono: ?string, puesto: string}
     */
    private function payloadDesdeEmpleado(array $seleccion, ?ZonaEncargado $registroActual = null): array
    {
        $companyId = self::EMPRESAS[$seleccion['empresa']];
        $departamento = trim($seleccion['departamento']);
        $empleado = $this->empleadosActivosQuery()
            ->where('id', $seleccion['empleado_id'])
            ->where('companyid', $companyId)
            ->whereRaw('TRIM(CAST(depto AS CHAR)) = ?', [$departamento])
            ->first(['id', 'nombres', 'apellidos', 'cedula', 'email', 'tel1']);

        $cedula = preg_replace('/\D+/', '', (string) ($empleado->cedula ?? ''));

        if (! $empleado || strlen($cedula) !== 11) {
            throw ValidationException::withMessages([
                'empleado_id' => 'El empleado seleccionado no está activo o no tiene una cédula válida.',
            ]);
        }

        $otroEncargado = ZonaEncargado::query()
            ->where(function ($query) use ($empleado, $cedula): void {
                $query->where('empleado_id', $empleado->id)
                    ->orWhere('cedula', $cedula);
            })
            ->when($registroActual, fn ($query) => $query->whereKeyNot($registroActual->getKey()))
            ->exists();

        if ($otroEncargado) {
            throw ValidationException::withMessages([
                'empleado_id' => 'El empleado seleccionado ya pertenece a otro encargado o pool.',
            ]);
        }

        $telefono = preg_replace('/\D+/', '', (string) ($empleado->tel1 ?? ''));

        return [
            'empleado_id' => (int) $empleado->id,
            'nombre' => trim(preg_replace('/\s+/', ' ', (string) $empleado->nombres)),
            'apellido' => trim(preg_replace('/\s+/', ' ', (string) $empleado->apellidos)),
            'correo' => ($correo = trim((string) ($empleado->email ?? ''))) !== '' ? mb_substr($correo, 0, 150) : null,
            'cedula' => $cedula,
            'telefono' => $telefono !== '' ? substr($telefono, 0, 10) : null,
            'puesto' => 'encargado',
        ];
    }

    private function nombreEmpresaDesdeCompanyId(mixed $companyId): string
    {
        return match ((string) $companyId) {
            '168' => 'Grupo Joselito',
            '169' => 'Negosur',
            default => 'Sin empresa',
        };
    }
}
