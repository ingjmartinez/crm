<?php

namespace App\Http\Controllers;

use App\Http\Requests\BuscarEmpleadoUsuarioRequest;
use App\Http\Requests\DesvincularUsuarioEmpleadoRequest;
use App\Http\Requests\VincularUsuarioEmpleadoRequest;
use App\Models\Empleado;
use App\Models\User;
use App\Models\UsuarioEmpleado;
use App\Models\UsuarioEmpleadoAuditoria;
use App\Services\VincularUsuarioEmpleado;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class UsuarioEmpleadoController extends Controller
{
    public function index(BuscarEmpleadoUsuarioRequest $request): Response
    {
        return Inertia::render('Usuarios/VincularEmpleado', [
            'cuentas' => User::query()->with('vinculoEmpleado.empleado:id,nombres,apellidos,companyid,empleadoid')
                ->orderBy('name')->get(['id', 'name', 'email']),
            'usuarioInicial' => $request->validated('usuario'),
            'vinculos' => UsuarioEmpleado::query()->with(['usuario:id,name,email', 'empleado:id,nombres,apellidos,companyid,empleadoid'])
                ->latest('id')->paginate(20)->withQueryString(),
            'historial' => UsuarioEmpleadoAuditoria::query()->latest('id')->limit(15)->get(),
            'buscarUrl' => route('usuarios.empleados.buscar', [], false),
            'guardarUrl' => route('usuarios.empleados.store', [], false),
            'desvincularUrl' => route('usuarios.empleados.destroy', [], false),
            'usuariosUrl' => route('usuarios.index', [], false),
            'incidenciasUrl' => route('bi.incidencias.index', [], false),
            'mensaje' => session('success'),
        ]);
    }

    public function buscar(BuscarEmpleadoUsuarioRequest $request): JsonResponse
    {
        $buscar = trim((string) $request->validated('q'));
        if (mb_strlen($buscar) < 2) {
            return response()->json(['empleados' => []]);
        }
        $digitos = preg_replace('/\\D/', '', $buscar);
        $empleados = Empleado::query()->activos()->with(['vinculoUsuario.usuario:id,name,email',
            'encargadoZona' => fn (HasOne $query) => $query->where('puesto', 'encargado')->withCount(['agencias' => fn (Builder $query) => $query->lotobet()->where('estatus', 1)])])
            ->where(function (Builder $query) use ($buscar, $digitos): void {
                $query->where('nombres', 'like', '%'.$buscar.'%')->orWhere('apellidos', 'like', '%'.$buscar.'%')
                    ->orWhere('empleadoid', 'like', '%'.$buscar.'%')->orWhere(function (Builder $query) use ($buscar): void {
                        foreach (preg_split('/\s+/', $buscar) as $parte) {
                            $query->where(fn (Builder $query) => $query->where('nombres', 'like', '%'.$parte.'%')->orWhere('apellidos', 'like', '%'.$parte.'%'));
                        }
                    });
                if ($digitos !== '') {
                    $query->orWhereRaw("REPLACE(REPLACE(REPLACE(COALESCE(cedula, ''), '-', ''), ' ', ''), '.', '') LIKE ?", ['%'.$digitos.'%']);
                }
            })->orderBy('nombres')->limit(20)->get(['id', 'companyid', 'empleadoid', 'nombres', 'apellidos', 'cedula', 'email']);
        $correos = $empleados->pluck('email')->filter()->map(fn (string $correo): string => mb_strtolower(trim($correo)))->unique();
        $cuentas = User::query()->whereIn(User::query()->getConnection()->raw('LOWER(TRIM(email))'), $correos)->get(['id', 'name', 'email'])
            ->groupBy(fn (User $cuenta): string => mb_strtolower(trim($cuenta->email)));

        return response()->json(['empleados' => $empleados->map(fn (Empleado $empleado): array => [
            'id' => $empleado->id, 'nombre' => trim($empleado->nombres.' '.$empleado->apellidos), 'cedula' => $empleado->cedula,
            'empresa' => $empleado->companyid, 'codigo' => $empleado->empleadoid,
            'encargado' => $empleado->encargadoZona ? ['id' => $empleado->encargadoZona->id, 'terminales' => $empleado->encargadoZona->agencias_count] : null,
            'cuentaActual' => $empleado->vinculoUsuario?->usuario?->only('id', 'name', 'email'),
            'sugerencias' => $cuentas->get(mb_strtolower(trim((string) $empleado->email)), collect())->values()->all(),
        ])]);
    }

    public function store(VincularUsuarioEmpleadoRequest $request, VincularUsuarioEmpleado $servicio): RedirectResponse
    {
        $datos = $request->validated();
        $servicio->vincular($request->user(), (int) $datos['user_id'], (int) $datos['empleado_id'], (bool) ($datos['habilitar_incidencias'] ?? false));

        return back()->with('success', 'Cuenta vinculada con el empleado. La contraseña y los roles se conservaron.');
    }

    public function destroy(DesvincularUsuarioEmpleadoRequest $request, VincularUsuarioEmpleado $servicio): RedirectResponse
    {
        $datos = $request->validated();
        $servicio->desvincular($request->user(), (int) $datos['user_id'], (int) $datos['empleado_id'], $datos['motivo']);

        return back()->with('success','Vinculación retirada. La cuenta y su historial se conservaron.');
    }
}
