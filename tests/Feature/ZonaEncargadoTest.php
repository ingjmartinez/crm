<?php

namespace Tests\Feature;

use App\Exports\AgenciasAsignadasEncargadoExport;
use App\Exports\ZonaEncargadoExport;
use App\Http\Middleware\EnsureViewPermission;
use App\Http\Middleware\ExpireInactiveSession;
use App\Http\Middleware\ForcePasswordChange;
use App\Models\User;
use App\Models\Zona;
use App\Models\ZonaEncargado;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class ZonaEncargadoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Authenticate::class,
            ForcePasswordChange::class,
            ExpireInactiveSession::class,
            EnsureViewPermission::class,
        ]);

        $user = \Mockery::mock(User::class)->makePartial();
        $user->name = 'Usuario de prueba';
        $user->email = 'prueba@example.com';
        $user->id = 1;
        $user->setRelation('roles', collect());
        $user->setRelation('viewPermissions', collect());
        $user->shouldReceive('can', 'hasRole', 'hasAnyRole', 'checkPermissionTo')->andReturn(false);
        $this->actingAs($user);

        Schema::dropIfExists('zona_encargado_agencia');
        Schema::dropIfExists('zonas');
        Schema::dropIfExists('zona_encargado_auditorias');
        Schema::dropIfExists('zona_encargado');
        Schema::dropIfExists('empleados');
        Schema::dropIfExists('agencias');

        Schema::create('empleados', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('companyid');
            $table->unsignedInteger('empleadoid');
            $table->string('nombres');
            $table->string('apellidos');
            $table->string('depto');
            $table->string('cedula')->nullable();
            $table->string('email')->nullable();
            $table->string('tel1')->nullable();
            $table->date('fechasalida')->nullable();
        });

        Schema::create('zona_encargado', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empleado_id')->nullable()->unique();
            $table->string('nombre', 100);
            $table->string('apellido', 100);
            $table->string('correo', 150)->nullable();
            $table->string('cedula', 11)->nullable()->unique();
            $table->string('telefono', 10)->nullable();
            $table->string('puesto');
            $table->timestamps();
        });

        Schema::create('zona_encargado_auditorias', function (Blueprint $table): void {
            $table->id();
            $table->string('accion');
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('usuario_nombre');
            $table->string('usuario_email');
            $table->unsignedBigInteger('registro_id')->nullable();
            $table->string('empleado_nombre');
            $table->string('cedula')->nullable();
            $table->string('puesto');
            $table->json('datos');
            $table->string('ip')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('zona_encargado_agencia', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('zona_encargado_id');
            $table->unsignedBigInteger('agencia_id');
            $table->timestamps();
        });

        Schema::create('agencias', function (Blueprint $table): void {
            $table->id();
            $table->string('agencia')->nullable();
            $table->string('nombre_agencia')->nullable();
            $table->string('terminal')->nullable();
        });

        (require database_path('migrations/2026_11_27_124317_create_zonas_table.php'))->up();
    }

    public function test_employee_search_only_returns_active_employees_from_selected_company_and_department(): void
    {
        $activeEmployeeId = $this->insertEmployee();
        $this->insertEmployee([
            'empleadoid' => 1002,
            'cedula' => '00111111112',
            'fechasalida' => '2026-07-01',
        ]);
        $this->insertEmployee([
            'empleadoid' => 1003,
            'cedula' => '00111111113',
            'depto' => 'Finanzas',
        ]);
        $this->insertEmployee([
            'companyid' => 169,
            'empleadoid' => 1004,
            'cedula' => '00111111114',
        ]);

        DB::table('zona_encargado')->insert([
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'cedula' => '00111111111',
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson(route('zona-encargados.empleados', [
            'empresa' => 'Consorcio Joselito',
            'departamento' => 'Operaciones',
            'buscar' => 'Ana Pérez',
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeEmployeeId)
            ->assertJsonPath('data.0.nombre', 'Ana Pérez')
            ->assertJsonPath('data.0.cedula', '00111111111')
            ->assertJsonPath('data.0.correo', 'ana@example.com')
            ->assertJsonPath('data.0.encargado.id', 1);
    }

    public function test_encargado_is_created_from_the_selected_employee_data(): void
    {
        $employeeId = $this->insertEmployee();

        $response = $this->post(route('zona-encargados.store'), [
            'empresa' => 'Consorcio Joselito',
            'departamento' => 'Operaciones',
            'empleado_id' => $employeeId,
            'nombre' => 'Nombre manipulado',
            'cedula' => '99999999999',
        ]);

        $response
            ->assertRedirect(route('zona-encargados.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('zona_encargado', [
            'empleado_id' => $employeeId,
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'correo' => 'ana@example.com',
            'cedula' => '00111111111',
            'telefono' => '8095551212',
            'puesto' => 'encargado',
        ]);
    }

    public function test_registration_and_deletion_are_audited_with_the_responsible_user(): void
    {
        $employeeId = $this->insertEmployee();
        $user = new User([
            'name' => 'Usuario Auditor',
            'email' => 'auditor@example.com',
        ]);
        $user->id = 77;
        $user->setRelation('roles', collect());
        $this->actingAs($user);

        $this->post(route('zona-encargados.store'), [
            'empresa' => 'Consorcio Joselito',
            'departamento' => 'Operaciones',
            'empleado_id' => $employeeId,
        ])->assertRedirect(route('zona-encargados.index'));

        $registro = ZonaEncargado::query()->firstOrFail();

        $this->delete(route('zona-encargados.destroy', $registro))
            ->assertRedirect(route('zona-encargados.index'));

        $this->assertDatabaseHas('zona_encargado_auditorias', [
            'accion' => 'registrado',
            'usuario_id' => 77,
            'usuario_nombre' => 'Usuario Auditor',
            'empleado_nombre' => 'Ana Pérez',
        ]);
        $this->assertDatabaseHas('zona_encargado_auditorias', [
            'accion' => 'eliminado',
            'usuario_email' => 'auditor@example.com',
            'cedula' => '00111111111',
        ]);
    }

    public function test_inactive_employee_cannot_be_registered_as_encargado(): void
    {
        $employeeId = $this->insertEmployee(['fechasalida' => '2026-07-01']);

        $response = $this->from(route('zona-encargados.index'))
            ->post(route('zona-encargados.store'), [
                'empresa' => 'Consorcio Joselito',
                'departamento' => 'Operaciones',
                'empleado_id' => $employeeId,
            ]);

        $response
            ->assertRedirect(route('zona-encargados.index'))
            ->assertSessionHasErrors('empleado_id');

        $this->assertDatabaseCount('zona_encargado', 0);
    }

    public function test_existing_encargado_can_be_updated_from_employee_selection(): void
    {
        $employeeId = $this->insertEmployee([
            'nombres' => 'Ana María',
            'email' => 'nuevo@example.com',
        ]);

        $encargadoId = DB::table('zona_encargado')->insertGetId([
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'correo' => 'anterior@example.com',
            'cedula' => '00111111111',
            'telefono' => '8090000000',
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->put(route('zona-encargados.update', $encargadoId), [
            'empresa' => 'Consorcio Joselito',
            'departamento' => 'Operaciones',
            'empleado_id' => $employeeId,
        ]);

        $response
            ->assertRedirect(route('zona-encargados.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('zona_encargado', [
            'id' => $encargadoId,
            'empleado_id' => $employeeId,
            'nombre' => 'Ana María',
            'correo' => 'nuevo@example.com',
            'cedula' => '00111111111',
        ]);
        $this->assertDatabaseCount('zona_encargado', 1);
    }

    public function test_manual_encargado_editing_is_not_available(): void
    {
        $encargadoId = DB::table('zona_encargado')->insertGetId([
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'correo' => 'ana@example.com',
            'cedula' => '00111111111',
            'telefono' => '8095551212',
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get("/zona-encargados/{$encargadoId}/edit")
            ->assertNotFound();

        $response = $this->from(route('zona-encargados.index'))
            ->put(route('zona-encargados.update', $encargadoId), [
                'nombre' => 'Nombre manual',
                'apellido' => 'Manipulado',
                'cedula' => '00111111111',
            ]);

        $response
            ->assertRedirect(route('zona-encargados.index'))
            ->assertSessionHasErrors(['empresa', 'departamento', 'empleado_id']);

        $this->assertDatabaseHas('zona_encargado', [
            'id' => $encargadoId,
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
        ]);
    }

    public function test_employee_can_be_assigned_to_an_unassigned_pool_without_losing_agencies(): void
    {
        $employeeId = $this->insertEmployee();
        $poolId = DB::table('zona_encargado')->insertGetId([
            'empleado_id' => null,
            'nombre' => 'Pool Este',
            'apellido' => 'Sin encargado',
            'cedula' => null,
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('zona_encargado_agencia')->insert([
            [
                'zona_encargado_id' => $poolId,
                'agencia_id' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'zona_encargado_id' => $poolId,
                'agencia_id' => 11,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->put(route('zona-encargados.update', $poolId), [
            'empresa' => 'Consorcio Joselito',
            'departamento' => 'Operaciones',
            'empleado_id' => $employeeId,
        ]);

        $response
            ->assertRedirect(route('zona-encargados.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('zona_encargado', [
            'id' => $poolId,
            'empleado_id' => $employeeId,
            'nombre' => 'Ana',
            'cedula' => '00111111111',
        ]);
        $this->assertDatabaseCount('zona_encargado', 1);
        $this->assertDatabaseCount('zona_encargado_agencia', 2);
        $this->assertDatabaseHas('zona_encargado_agencia', [
            'zona_encargado_id' => $poolId,
            'agencia_id' => 10,
        ]);
        $this->assertDatabaseHas('zona_encargado_agencia', [
            'zona_encargado_id' => $poolId,
            'agencia_id' => 11,
        ]);
    }

    public function test_employee_assigned_to_another_pool_cannot_be_reassigned_implicitly(): void
    {
        $employeeId = $this->insertEmployee();
        DB::table('zona_encargado')->insert([
            'empleado_id' => $employeeId,
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'cedula' => '00111111111',
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $unassignedPoolId = DB::table('zona_encargado')->insertGetId([
            'empleado_id' => null,
            'nombre' => 'Pool Norte',
            'apellido' => 'Sin encargado',
            'cedula' => null,
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->from(route('zona-encargados.index'))
            ->put(route('zona-encargados.update', $unassignedPoolId), [
                'empresa' => 'Consorcio Joselito',
                'departamento' => 'Operaciones',
                'empleado_id' => $employeeId,
            ]);

        $response
            ->assertRedirect(route('zona-encargados.index'))
            ->assertSessionHasErrors('empleado_id');

        $this->assertDatabaseHas('zona_encargado', [
            'id' => $unassignedPoolId,
            'empleado_id' => null,
            'nombre' => 'Pool Norte',
            'cedula' => null,
        ]);
        $this->assertDatabaseCount('zona_encargado', 2);
    }

    public function test_unassigned_pool_shows_the_assign_employee_action(): void
    {
        DB::table('zona_encargado')->insert([
            'empleado_id' => null,
            'nombre' => 'Pool Este',
            'apellido' => 'Sin encargado',
            'cedula' => null,
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('zona-encargados.index'))
            ->assertOk()
            ->assertSee('ID empleado')
            ->assertSee('Sin asignar')
            ->assertSee('Asignar empleado');
    }

    public function test_list_starts_with_company_column_and_hides_email_column(): void
    {
        $employeeId = $this->insertEmployee();

        DB::table('zona_encargado')->insert([
            'empleado_id' => $employeeId,
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'correo' => 'ana@example.com',
            'cedula' => '00111111111',
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get(route('zona-encargados.index'));

        $response
            ->assertOk()
            ->assertSeeInOrder(['<th>Empresa</th>', '<th class="text-center" style="width:80px;">ID</th>'], false)
            ->assertSee('<td>Grupo Joselito</td>', false)
            ->assertDontSee('<th>Correo</th>', false)
            ->assertDontSee('<td>ana@example.com</td>', false);
    }

    public function test_employee_picker_uses_resilient_selection_and_visible_confirmation(): void
    {
        $response = $this->get(route('zona-encargados.index'));

        $response
            ->assertOk()
            ->assertSee('id="empleado_selected_feedback"', false)
            ->assertSee("employeeResults.addEventListener('pointerdown'", false)
            ->assertSee('employeeSelectionHandledByPointer', false)
            ->assertSee('employeeRequestController.abort()', false)
            ->assertSee('Ya asignado a otro pool');
    }

    public function test_encargado_row_is_highlighted_only_when_its_cedula_is_not_in_employee_master(): void
    {
        $employeeId = $this->insertEmployee();

        DB::table('zona_encargado')->insert([
            [
                'empleado_id' => null,
                'nombre' => 'Cedula',
                'apellido' => 'Coincidente',
                'cedula' => '001-1111111-1',
                'puesto' => 'encargado',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'empleado_id' => $employeeId,
                'nombre' => 'Cedula',
                'apellido' => 'Sin Coincidencia',
                'cedula' => '00222222222',
                'puesto' => 'encargado',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->get(route('zona-encargados.index'));

        $response
            ->assertOk()
            ->assertSee('data-cedula-en-maestra="1"', false)
            ->assertSee('data-cedula-en-maestra="0"', false)
            ->assertSee('No está en maestra');

        $this->assertSame(1, substr_count($response->getContent(), 'class="encargado-sin-maestra"'));
    }

    public function test_encargado_row_is_highlighted_in_light_blue_when_cedula_has_an_exit_date(): void
    {
        $exitedEmployeeId = $this->insertEmployee([
            'fechasalida' => '2026-07-01',
        ]);
        $activeEmployeeId = $this->insertEmployee([
            'empleadoid' => 1002,
            'cedula' => '00111111112',
        ]);

        DB::table('zona_encargado')->insert([
            [
                'empleado_id' => $exitedEmployeeId,
                'nombre' => 'Empleado',
                'apellido' => 'Con salida',
                'cedula' => '00111111111',
                'puesto' => 'encargado',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'empleado_id' => $activeEmployeeId,
                'nombre' => 'Empleado',
                'apellido' => 'Activo',
                'cedula' => '00111111112',
                'puesto' => 'encargado',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->get(route('zona-encargados.index'));

        $response
            ->assertOk()
            ->assertSee('data-cedula-con-salida="1"', false)
            ->assertSee('data-cedula-con-salida="0"', false)
            ->assertSee('Salida en maestra · actualizar');

        $this->assertSame(1, substr_count($response->getContent(), 'class="encargado-con-salida"'));
    }

    public function test_excel_export_repeats_encargado_data_for_each_terminal(): void
    {
        $employeeId = $this->insertEmployee();
        $encargadoId = DB::table('zona_encargado')->insertGetId([
            'empleado_id' => $employeeId,
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'correo' => 'ana@example.com',
            'cedula' => '00111111111',
            'telefono' => '8095551212',
            'puesto' => 'encargado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $agenciaIds = collect([
            ['agencia' => 'A-1', 'nombre_agencia' => 'Agencia Uno', 'terminal' => 'T-001'],
            ['agencia' => 'A-2', 'nombre_agencia' => 'Agencia Dos', 'terminal' => 'T-002'],
        ])->map(fn (array $agencia): int => DB::table('agencias')->insertGetId($agencia));

        foreach ($agenciaIds as $agenciaId) {
            DB::table('zona_encargado_agencia')->insert([
                'zona_encargado_id' => $encargadoId,
                'agencia_id' => $agenciaId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $encargados = ZonaEncargado::with(['agencias', 'empleado'])->get();
        $rows = (new ZonaEncargadoExport($encargados))->collection();

        $this->assertCount(2, $rows);
        $this->assertSame('Ana', $rows[0][2]);
        $this->assertSame('Ana', $rows[1][2]);
        $this->assertSame(
            ['T-001', 'T-002'],
            $rows->map(fn (array $row): string => $row[8])->sort()->values()->all()
        );
        $this->assertSame('@', (new ZonaEncargadoExport($encargados))->columnFormats()['I']);

        Excel::fake();
        Carbon::setTestNow('2026-07-30 12:34:56');

        $this->get(route('zona-encargados.export'))
            ->assertOk();

        Excel::assertDownloaded(
            'encargados_terminales_2026-07-30_123456.xlsx',
            fn (ZonaEncargadoExport $export): bool => $export->collection()->count() === 2
        );
        Carbon::setTestNow();

        $this->get(route('zona-encargados.index'))
            ->assertOk()
            ->assertSee('Descargar Excel');
    }

    public function test_encargados_exchange_blocks_without_moving_agencies(): void
    {
        $firstEmployee = $this->insertEmployee();
        $secondEmployee = $this->insertEmployee([
            'empleadoid' => 1002,
            'nombres' => 'Luis',
            'apellidos' => 'Gómez',
            'cedula' => '00111111112',
        ]);
        $firstBlock = ZonaEncargado::query()->create([
            'empleado_id' => $firstEmployee, 'nombre' => 'Ana', 'apellido' => 'Pérez',
            'cedula' => '00111111111', 'puesto' => 'encargado',
        ]);
        $secondBlock = ZonaEncargado::query()->create([
            'empleado_id' => $secondEmployee, 'nombre' => 'Luis', 'apellido' => 'Gómez',
            'cedula' => '00111111112', 'puesto' => 'encargado',
        ]);
        DB::table('zona_encargado_agencia')->insert([
            ['zona_encargado_id' => $firstBlock->id, 'agencia_id' => 10],
            ['zona_encargado_id' => $secondBlock->id, 'agencia_id' => 20],
        ]);

        $this->get(route('zona-encargados.index'))
            ->assertOk()
            ->assertSee('btn-intercambiar-encargado')
            ->assertSee(route('zona-encargados.intercambiar', $firstBlock));

        $this->post(route('zona-encargados.intercambiar', $firstBlock), ['destino_id' => $secondBlock->id])
            ->assertRedirect(route('zona-encargados.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('zona_encargado', ['id' => $firstBlock->id, 'empleado_id' => $secondEmployee, 'nombre' => 'Luis', 'cedula' => '00111111112']);
        $this->assertDatabaseHas('zona_encargado', ['id' => $secondBlock->id, 'empleado_id' => $firstEmployee, 'nombre' => 'Ana', 'cedula' => '00111111111']);
        $this->assertDatabaseHas('zona_encargado_agencia', ['zona_encargado_id' => $firstBlock->id, 'agencia_id' => 10]);
        $this->assertDatabaseHas('zona_encargado_agencia', ['zona_encargado_id' => $secondBlock->id, 'agencia_id' => 20]);
        $this->assertDatabaseCount('zona_encargado_auditorias', 2);
    }

    public function test_exchange_audit_records_previous_and_new_block_for_each_encargado(): void
    {
        $firstEmployee = $this->insertEmployee();
        $secondEmployee = $this->insertEmployee(['empleadoid' => 1002, 'nombres' => 'Luis', 'cedula' => '00111111112']);
        $firstBlock = ZonaEncargado::query()->create([
            'empleado_id' => $firstEmployee, 'nombre' => 'Ana', 'apellido' => 'Pérez',
            'cedula' => '00111111111', 'puesto' => 'encargado',
        ]);
        $secondBlock = ZonaEncargado::query()->create([
            'empleado_id' => $secondEmployee, 'nombre' => 'Luis', 'apellido' => 'Gómez',
            'cedula' => '00111111112', 'puesto' => 'encargado',
        ]);

        $this->post(route('zona-encargados.intercambiar', $firstBlock), ['destino_id' => $secondBlock->id])
            ->assertSessionHas('success');

        $movimientoOrigen = DB::table('zona_encargado_auditorias')->where('registro_id', $firstBlock->id)->first();
        $movimientoDestino = DB::table('zona_encargado_auditorias')->where('registro_id', $secondBlock->id)->first();
        $this->assertSame($secondBlock->id, json_decode($movimientoOrigen->datos, true)['bloque_anterior_id']);
        $this->assertSame($firstBlock->id, json_decode($movimientoOrigen->datos, true)['bloque_nuevo_id']);
        $this->assertSame($firstBlock->id, json_decode($movimientoDestino->datos, true)['bloque_anterior_id']);
        $this->assertSame($secondBlock->id, json_decode($movimientoDestino->datos, true)['bloque_nuevo_id']);
    }

    public function test_encargado_can_move_to_empty_block_and_cannot_select_same_block(): void
    {
        $employeeId = $this->insertEmployee();
        $source = ZonaEncargado::query()->create([
            'empleado_id' => $employeeId, 'nombre' => 'Ana', 'apellido' => 'Pérez',
            'cedula' => '00111111111', 'puesto' => 'encargado',
        ]);
        $destination = ZonaEncargado::query()->create([
            'nombre' => 'Pool Norte', 'apellido' => 'Sin encargado', 'puesto' => 'encargado',
        ]);

        $this->from(route('zona-encargados.index'))
            ->post(route('zona-encargados.intercambiar', $source), ['destino_id' => $source->id])
            ->assertSessionHasErrors('destino_id');

        $this->post(route('zona-encargados.intercambiar', $source), ['destino_id' => $destination->id])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('zona_encargado', ['id' => $source->id, 'empleado_id' => null, 'nombre' => 'Pool Norte', 'cedula' => null]);
        $this->assertDatabaseHas('zona_encargado', ['id' => $destination->id, 'empleado_id' => $employeeId, 'nombre' => 'Ana']);

        $this->from(route('zona-encargados.index'))
            ->post(route('zona-encargados.intercambiar', $source), ['destino_id' => $destination->id])
            ->assertSessionHasErrors('destino_id');
    }

    public function test_assigned_agencies_modal_has_excel_download_for_that_block(): void
    {
        $block = ZonaEncargado::query()->create([
            'nombre' => 'Ana', 'apellido' => 'Pérez', 'puesto' => 'encargado',
        ]);
        $agencyId = DB::table('agencias')->insertGetId([
            'agencia' => 'A-1', 'nombre_agencia' => 'Agencia Uno', 'terminal' => '00123',
        ]);
        DB::table('zona_encargado_agencia')->insert([
            'zona_encargado_id' => $block->id, 'agencia_id' => $agencyId,
        ]);

        $this->get(route('zona-encargados.index'))
            ->assertOk()
            ->assertSee(route('zona-encargados.agencias.export', $block))
            ->assertSee('descargarAgenciasExcel');

        Excel::fake();
        Carbon::setTestNow('2026-10-07 08:00:00');
        $this->get(route('zona-encargados.agencias.export', $block))->assertOk();
        Excel::assertDownloaded('agencias_bloque_'.$block->id.'_2026-10-07_080000.xlsx', fn (AgenciasAsignadasEncargadoExport $export): bool => $export->headings() === ['Terminal', 'Agencia']
            && $export->collection()->all() === [['00123', 'Agencia Uno']]
        );
        Carbon::setTestNow();
    }

    public function test_zones_can_use_the_same_employee_and_agency_as_coordinators_independently(): void
    {
        Schema::create('coordinador_operador', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('empleado_id');
            $table->string('cedula');
        });
        Schema::create('coordinador_operador_agencia', function (Blueprint $table): void {
            $table->unsignedBigInteger('coordinador_operador_id');
            $table->unsignedBigInteger('agencia_id');
        });
        $employeeId = $this->insertEmployee();
        DB::table('coordinador_operador')->insert(['id' => 1, 'empleado_id' => $employeeId, 'cedula' => '00111111111']);
        DB::table('agencias')->insert(['id' => 10, 'terminal' => '0010']);
        DB::table('coordinador_operador_agencia')->insert(['coordinador_operador_id' => 1, 'agencia_id' => 10]);

        $this->post(route('zona-encargados.store'), [
            'empresa' => 'Consorcio Joselito', 'departamento' => 'Operaciones', 'empleado_id' => $employeeId,
        ])->assertSessionHasNoErrors();
        $zone = ZonaEncargado::query()->firstOrFail();
        $this->post(route('zona-encargados.asignar-agencias', $zone), ['agencias' => [10]])->assertSessionHas('success');
        $this->assertDatabaseHas('zona_encargado_agencia', ['zona_encargado_id' => $zone->id, 'agencia_id' => 10]);
        $this->delete(route('zona-encargados.destroy', $zone))->assertSessionHas('success');
        $this->assertDatabaseCount('zona_encargado_agencia', 0);
        $this->assertDatabaseHas('coordinador_operador', ['id' => 1, 'empleado_id' => $employeeId]);
        $this->assertDatabaseHas('coordinador_operador_agencia', ['coordinador_operador_id' => 1, 'agencia_id' => 10]);
    }

    public function test_agency_reassignment_requires_confirmation_and_can_be_cleared(): void
    {
        $source = ZonaEncargado::factory()->create();
        $destination = ZonaEncargado::factory()->create();
        DB::table('agencias')->insert(['id' => 10, 'terminal' => '0010']);
        $source->agencias()->attach(10);

        $this->post(route('zona-encargados.asignar-agencias', $destination), ['agencias' => [10]])->assertSessionHas('error');
        $this->assertSame([10], $source->agencias()->pluck('agencias.id')->all());
        $this->post(route('zona-encargados.asignar-agencias', $destination), [
            'agencias' => [10], 'confirmar_reasignacion' => true,
        ])->assertSessionHas('success');
        $this->assertSame(0, $source->agencias()->count());
        $this->assertSame([10], $destination->agencias()->pluck('agencias.id')->all());
        $this->post(route('zona-encargados.asignar-agencias', $destination))->assertSessionHas('success');
        $this->assertDatabaseCount('zona_encargado_agencia', 0);
    }

    public function test_invalid_agency_is_rejected_without_changing_assignments(): void
    {
        $zone = ZonaEncargado::factory()->create();
        $this->postJson(route('zona-encargados.asignar-agencias', $zone), ['agencias' => [999]])
            ->assertUnprocessable()->assertJsonValidationErrors('agencias.0');
        $this->assertDatabaseCount('zona_encargado_agencia', 0);
    }

    public function test_zone_migration_creates_and_removes_its_own_tables(): void
    {
        $migration = require database_path('migrations/2026_11_27_121812_create_zona_encargados_tables.php');
        $migration->down();
        $migration->up();
        $this->assertTrue(Schema::hasTable('zona_encargado'));
        $this->assertTrue(Schema::hasTable('zona_encargado_agencia'));
        $this->assertTrue(Schema::hasTable('zona_encargado_auditorias'));
        $migration->down();
        $this->assertFalse(Schema::hasTable('zona_encargado'));
        $this->assertTrue(Schema::hasTable('empleados'));
        $this->assertTrue(Schema::hasTable('agencias'));
    }

    public function test_zone_crud_loads_all_terminals_from_the_selected_manager(): void
    {
        $encargado = ZonaEncargado::factory()->create(['empleado_id' => $this->insertEmployee()]);
        DB::table('agencias')->insert([
            ['id' => 10, 'terminal' => '00010', 'nombre_agencia' => 'Agencia Norte'],
            ['id' => 20, 'terminal' => '00020', 'nombre_agencia' => 'Agencia Sur'],
        ]);
        $encargado->agencias()->sync([10, 20]);

        $this->post(route('zona-encargados.zonas.store'), [
            'zona_nombre' => '  Zona Norte  ', 'zona_encargado_id' => $encargado->id,
        ])->assertRedirect(route('zona-encargados.index'))->assertSessionHasNoErrors();
        $zona = Zona::query()->firstOrFail();
        $this->assertSame('ZONA NORTE', $zona->nombre);
        $this->assertEqualsCanonicalizing([10, 20], $zona->agencias()->pluck('agencias.id')->all());

        $this->get(route('zona-encargados.index'))->assertOk()
            ->assertSeeInOrder(['Crear encargado', 'Crear zona', 'tablaZonas', 'Listado'])
            ->assertSee('ZONA NORTE')->assertSee('00010')->assertSee('00020');
        $this->get(route('zona-encargados.index', ['editar_zona' => $zona->id]))
            ->assertOk()->assertSee('Editar zona')->assertSee(route('zona-encargados.zonas.update', $zona));

        $this->put(route('zona-encargados.zonas.update', $zona), [
            'zona_nombre' => 'Zona Norte', 'zona_encargado_id' => $encargado->id,
        ])->assertSessionHasNoErrors();
        $this->delete(route('zona-encargados.zonas.destroy', $zona))->assertSessionHas('success');
        $this->assertDatabaseCount('zonas', 0);
        $this->assertDatabaseCount('zona_encargado_agencia', 2);
        $this->assertModelExists($encargado);
    }

    public function test_zone_terminals_follow_assignments_and_a_change_of_manager(): void
    {
        $primero = ZonaEncargado::factory()->create(['empleado_id' => 1]);
        $segundo = ZonaEncargado::factory()->create(['empleado_id' => 2]);
        DB::table('agencias')->insert([['id' => 10], ['id' => 20], ['id' => 30]]);
        $primero->agencias()->sync([10]);
        $segundo->agencias()->sync([30]);
        $zona = Zona::factory()->create(['zona_encargado_id' => $primero->id]);

        $this->post(route('zona-encargados.asignar-agencias', $primero), ['agencias' => [10, 20]])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([10, 20], $zona->agencias()->pluck('agencias.id')->all());
        $this->put(route('zona-encargados.zonas.update', $zona), [
            'zona_nombre' => 'Zona actualizada', 'zona_encargado_id' => $segundo->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame([30], $zona->fresh()->agencias()->pluck('agencias.id')->all());
        $this->assertSame(2, $primero->agencias()->count());
        $this->put(route('zona-encargados.zonas.update', $zona), ['zona_nombre' => 'Sin asignación'])->assertSessionHasNoErrors();
        $this->assertSame(0, $zona->fresh()->agencias()->count());
    }

    public function test_zones_validate_names_and_only_accept_registered_managers(): void
    {
        Zona::factory()->create(['nombre' => 'ZONA NORTE']);
        foreach (['', '   ', str_repeat('a', 101), 'Zona Norte'] as $nombre) {
            $this->postJson(route('zona-encargados.zonas.store'), ['zona_nombre' => $nombre])
                ->assertUnprocessable()->assertJsonValidationErrors('zona_nombre');
        }
        $pool = ZonaEncargado::factory()->create();
        foreach ([999, $pool->id] as $encargadoId) {
            $this->postJson(route('zona-encargados.zonas.store'), ['zona_nombre' => 'Otra zona', 'zona_encargado_id' => $encargadoId])
                ->assertUnprocessable()->assertJsonValidationErrors('zona_encargado_id');
        }
        $this->post(route('zona-encargados.zonas.store'), ['zona_nombre' => 'Zona sin encargado'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('zonas', ['nombre' => 'ZONA SIN ENCARGADO', 'zona_encargado_id' => null]);
    }

    public function test_zone_names_are_saved_in_uppercase_on_creation_and_update(): void
    {
        $this->post(route('zona-encargados.zonas.store'), ['zona_nombre' => '  zona peña  '])->assertSessionHasNoErrors();
        $zona = Zona::query()->firstOrFail();
        $this->assertSame('ZONA PEÑA', $zona->nombre);

        $this->put(route('zona-encargados.zonas.update', $zona), ['zona_nombre' => 'zona del río'])->assertSessionHasNoErrors();
        $this->assertSame('ZONA DEL RÍO', $zona->fresh()->nombre);
        $this->get(route('zona-encargados.index'))->assertOk()
            ->assertSee('form-control text-uppercase', false)->assertSee('EJ.: ZONA NORTE');
    }

    public function test_deleting_a_manager_keeps_the_zone_without_an_assignment(): void
    {
        $encargado = ZonaEncargado::factory()->create();
        $zona = Zona::factory()->create(['zona_encargado_id' => $encargado->id]);
        $this->delete(route('zona-encargados.destroy', $encargado))->assertSessionHas('success');
        $this->assertNull($zona->fresh()->zona_encargado_id);
    }

    /** @param array<string, mixed> $overrides */
    private function insertEmployee(array $overrides = []): int
    {
        return DB::table('empleados')->insertGetId(array_merge([
            'companyid' => 168,
            'empleadoid' => 1001,
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'depto' => 'Operaciones',
            'cedula' => '00111111111',
            'email' => 'ana@example.com',
            'tel1' => '809-555-1212',
            'fechasalida' => null,
        ], $overrides));
    }
}
