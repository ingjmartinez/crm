<?php

namespace Tests\Feature;

use App\Models\Agencia;
use App\Models\BiEncargadoUsuario;
use App\Models\Empleado;
use App\Models\User;
use App\Models\UsuarioEmpleado;
use App\Models\UsuarioEmpleadoAuditoria;
use App\Models\ZonaEncargado;
use App\Services\Bi\AccesoIncidencias;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidenciasTerminalesSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UsuarioEmpleadoTest extends TestCase
{
    private User $admin;

    private User $cuenta;

    private Empleado $empleado;

    private ZonaEncargado $encargado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00'));
        config(['inertia.testing.page_paths' => [resource_path('js/v2/pages')]]);
        foreach (['0001_01_01_000000_create_users_table.php', '2026_02_23_000000_create_permission_tables.php',
            '2026_06_05_100000_add_must_change_password_to_users_table.php', '2026_10_05_172013_create_user_view_permissions_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::create('empleados', function (Blueprint $table): void {
            $table->id();
            foreach (['companyid', 'empleadoid', 'nombres', 'apellidos', 'email', 'cedula', 'fechasalida', 'depto', 'tel1'] as $campo) {
                $table->string($campo)->nullable();
            }
            $table->unique(['companyid', 'empleadoid']);
        });
        Schema::create('agencias', function (Blueprint $table): void {
            $table->id();
            foreach (['terminal', 'nombre_agencia', 'agencia', 'empresa', 'sistema', 'ruta'] as $campo) {
                $table->string($campo)->nullable();
            }
            $table->integer('estatus')->default(1);
            $table->timestamps();
        });
        foreach (['2026_11_27_121812_create_zona_encargados_tables.php', '2026_11_27_124317_create_zonas_table.php', '2026_12_02_115749_create_incidencias_terminales_tables.php',
            '2026_12_02_124555_create_usuario_empleados_tables.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('monitoreo', 'web');
        $this->seed(IncidenciasTerminalesSeeder::class);
        $this->admin = User::factory()->create(['must_change_password' => false]);
        $this->admin->assignRole('superadmin');
        $this->cuenta = User::factory()->create(['must_change_password' => false, 'email' => 'ANA@EXAMPLE.TEST']);
        $this->empleado = Empleado::factory()->create(['companyid' => '168', 'empleadoid' => '123', 'nombres' => 'Ana', 'apellidos' => 'Perez', 'email' => ' ana@example.test ', 'cedula' => '001-1234567-8']);
        $this->encargado = ZonaEncargado::factory()->create(['empleado_id' => $this->empleado->id]);
        $agencia = Agencia::query()->create(['terminal' => '12', 'empresa' => 'Grupo Joselito', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        $this->encargado->agencias()->attach($agencia);
    }

    private function datos(array $cambios = []): array
    {
        return ['user_id' => $this->cuenta->id, 'empleado_id' => $this->empleado->id, 'confirmado' => true, ...$cambios];
    }

    public function test_only_superadmin_can_search_link_or_unlink_and_confirmation_is_required(): void
    {
        $this->get(route('usuarios.empleados.index'))->assertRedirect(route('login'));
        $this->actingAs($this->cuenta)->get(route('usuarios.empleados.index'))->assertForbidden();
        $this->getJson(route('usuarios.empleados.buscar', ['q' => 'Ana']))->assertForbidden();
        $this->postJson(route('usuarios.empleados.store'), $this->datos())->assertForbidden();
        $this->deleteJson(route('usuarios.empleados.destroy'), $this->datos(['motivo' => 'Cambio de cuenta.']))->assertForbidden();
        $this->actingAs($this->admin)->postJson(route('usuarios.empleados.store'), $this->datos(['confirmado' => false]))->assertUnprocessable()->assertJsonValidationErrors('confirmado');
        $this->assertDatabaseCount('usuario_empleados', 0);
    }

    public function test_existing_account_is_linked_generally_without_changing_password_roles_or_default_permissions(): void
    {
        $this->cuenta->assignRole(Role::findOrCreate('operador', 'web'));
        $antes = $this->cuenta->getRawOriginal('password');
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos())->assertRedirect();
        $cuenta = $this->cuenta->fresh();
        $this->assertSame($antes, $cuenta->getRawOriginal('password'));
        $this->assertSame(['operador'], $cuenta->roles->pluck('name')->all());
        $this->assertFalse($cuenta->can('bi.incidencias.report'));
        $this->assertSame($this->empleado->id, $cuenta->empleado->id);
        $this->assertSame($cuenta->id, $this->empleado->vinculoUsuario->user_id);
        $this->assertSame($this->encargado->id, app(AccesoIncidencias::class)->encargadoId($cuenta));
        $this->assertDatabaseHas('usuario_empleado_auditorias', ['actor_id' => $this->admin->id, 'empleado_id' => $this->empleado->id, 'accion' => 'vincular']);
        $this->post(route('usuarios.empleados.store'), $this->datos())->assertRedirect();
        $this->assertDatabaseCount('usuario_empleados', 1);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 1);
    }

    public function test_reporting_permission_is_explicit_optional_and_cannot_grant_monitoring_or_linking(): void
    {
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos(['habilitar_incidencias' => true]))->assertRedirect();
        $cuenta = $this->cuenta->fresh();
        $this->assertTrue($cuenta->can('bi.incidencias.view'));
        $this->assertTrue($cuenta->can('bi.incidencias.report'));
        $this->assertFalse($cuenta->can('bi.incidencias.manage'));
        $this->assertFalse($cuenta->can('bi.incidencias.link'));
        $this->assertSame(1, app(AccesoIncidencias::class)->encargados($cuenta)->firstOrFail()->agencias()->count());
    }

    public function test_duplicate_accounts_or_employees_are_rejected_without_silently_replacing_a_link(): void
    {
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos())->assertRedirect();
        $otro = User::factory()->create();
        $otraPersona = Empleado::factory()->create();
        $this->postJson(route('usuarios.empleados.store'), $this->datos(['user_id' => $otro->id]))->assertUnprocessable()->assertJsonValidationErrors('empleado_id');
        $this->postJson(route('usuarios.empleados.store'), $this->datos(['empleado_id' => $otraPersona->id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertDatabaseCount('usuario_empleados', 1);
        $this->assertDatabaseHas('usuario_empleados', ['user_id' => $this->cuenta->id, 'empleado_id' => $this->empleado->id]);
    }

    public function test_departure_or_manager_position_change_revokes_terminal_scope_but_keeps_the_link_and_audit(): void
    {
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos(['habilitar_incidencias' => true]))->assertRedirect();
        $acceso = app(AccesoIncidencias::class);
        $this->empleado->update(['fechasalida' => '2026-12-01']);
        $this->assertNull($acceso->encargadoId($this->cuenta));
        $this->assertSame(0, $acceso->incidencias($this->cuenta)->count());
        $this->empleado->update(['fechasalida' => '0000-00-00']);
        $this->assertSame($this->encargado->id, $acceso->encargadoId($this->cuenta));
        $this->encargado->update(['puesto' => 'supervisor']);
        $this->assertNull($acceso->encargadoId($this->cuenta));
        $this->assertDatabaseCount('usuario_empleados', 1);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 1);
    }

    public function test_inactive_employee_cannot_be_linked_and_non_manager_can_have_a_general_link(): void
    {
        $this->empleado->update(['fechasalida' => '2026-12-01']);
        $this->actingAs($this->admin)->postJson(route('usuarios.empleados.store'), $this->datos())->assertUnprocessable()->assertJsonValidationErrors('empleado_id');
        $otro = Empleado::factory()->create();
        $this->postJson(route('usuarios.empleados.store'), $this->datos(['empleado_id' => $otro->id, 'habilitar_incidencias' => true]))->assertUnprocessable()->assertJsonValidationErrors('habilitar_incidencias');
        $this->post(route('usuarios.empleados.store'), $this->datos(['empleado_id' => $otro->id]))->assertRedirect();
        $this->assertSame($otro->id, $this->cuenta->fresh()->empleado->id);
        $this->assertNull(app(AccesoIncidencias::class)->encargadoId($this->cuenta));
    }

    public function test_search_supports_full_name_cedula_and_code_and_suggests_email_without_linking_automatically(): void
    {
        $otra = Empleado::factory()->create(['companyid' => '169', 'empleadoid' => '123', 'nombres' => 'Zoe', 'apellidos' => 'Otra']);
        Empleado::factory()->create(['nombres' => 'Ana', 'fechasalida' => '2026-12-01']);
        foreach (['Ana Perez', '00112345678', '123'] as $buscar) {
            $respuesta = $this->actingAs($this->admin)->getJson(route('usuarios.empleados.buscar', ['q' => $buscar]))->assertOk();
            $respuesta->assertJsonPath('empleados.0.id', $this->empleado->id)->assertJsonPath('empleados.0.encargado.terminales', 1)
                ->assertJsonPath('empleados.0.sugerencias.0.id', $this->cuenta->id);
        }
        $this->getJson(route('usuarios.empleados.buscar', ['q' => '123']))->assertJsonPath('empleados.1.id', $otra->id);
        $this->getJson(route('usuarios.empleados.buscar', ['q' => 'Ana']))->assertJsonCount(1, 'empleados');
        $this->assertDatabaseCount('usuario_empleados', 0);
    }

    public function test_link_uses_the_internal_employee_id_when_external_codes_are_equal_between_companies(): void
    {
        $otra = Empleado::factory()->create(['companyid' => '169', 'empleadoid' => '123']);
        $otroEncargado = ZonaEncargado::factory()->create(['empleado_id' => $otra->id]);
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos(['empleado_id' => $otra->id]))->assertRedirect();
        $this->assertSame($otroEncargado->id, app(AccesoIncidencias::class)->encargadoId($this->cuenta));
        $this->assertSame('169', $this->cuenta->fresh()->empleado->companyid);
    }

    public function test_unlink_requires_reason_and_current_employee_and_keeps_account_roles_and_audit(): void
    {
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos())->assertRedirect();
        $this->deleteJson(route('usuarios.empleados.destroy'), $this->datos())->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->deleteJson(route('usuarios.empleados.destroy'), $this->datos(['empleado_id' => 999, 'motivo' => 'Se corrigió la cuenta.']))->assertUnprocessable();
        $this->delete(route('usuarios.empleados.destroy'), $this->datos(['motivo' => 'Se corrigió la cuenta.']))->assertRedirect();
        $this->assertDatabaseCount('usuario_empleados', 0);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 2);
        $this->assertNull(app(AccesoIncidencias::class)->encargadoId($this->cuenta));
    }

    public function test_migration_preserves_valid_explicit_legacy_links_and_can_roll_back_without_deleting_accounts(): void
    {
        $migration = require database_path('migrations/2026_12_02_124555_create_usuario_empleados_tables.php');
        $migration->down();
        BiEncargadoUsuario::query()->create(['user_id' => $this->cuenta->id, 'encargado_id' => $this->encargado->id]);
        $migration->up();
        $this->assertSame($this->empleado->id, $this->cuenta->fresh()->empleado->id);
        $this->assertSame('migracion', UsuarioEmpleadoAuditoria::query()->sole()->accion);
        $migration->down();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('bi_encargado_usuarios', 1);
    }

    public function test_general_linking_screen_loads_inside_the_legacy_shell_with_existing_account_preselected(): void
    {
        $this->actingAs($this->admin)->get(route('usuarios.empleados.index', ['usuario' => $this->cuenta->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Usuarios/VincularEmpleado')->where('usuarioInicial', (string) $this->cuenta->id)->has('cuentas', 2));
    }

    public function test_migration_can_retry_after_mysql_created_the_link_table_but_failed_before_audit_creation(): void
    {
        $migration = require database_path('migrations/2026_12_02_124555_create_usuario_empleados_tables.php');
        $migration->down();
        Schema::create('usuario_empleados', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->integer('empleado_id')->unique();
            $table->timestamps();
        });
        UsuarioEmpleado::query()->create(['user_id' => $this->cuenta->id, 'empleado_id' => $this->empleado->id]);
        BiEncargadoUsuario::query()->create(['user_id' => $this->cuenta->id, 'encargado_id' => $this->encargado->id]);
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('usuario_empleados', 1);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 1);
        $this->assertSame($this->empleado->id, $this->cuenta->fresh()->empleado->id);
        $this->assertTrue(collect(Schema::getForeignKeys('usuario_empleados'))->contains(fn (array $llave): bool => $llave['columns'] === ['user_id']));
        $this->assertFalse(collect(Schema::getForeignKeys('usuario_empleados'))->contains(fn (array $llave): bool => $llave['columns'] === ['empleado_id']));
    }

    public function test_employee_master_can_be_a_read_only_view_without_a_physical_foreign_key(): void
    {
        $migration = require database_path('migrations/2026_12_02_124555_create_usuario_empleados_tables.php');
        $migration->down();
        Schema::rename('empleados', 'maestra_empleados');
        DB::statement('CREATE VIEW empleados AS SELECT * FROM maestra_empleados');
        $migration->up();
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos())->assertRedirect();
        $this->assertSame($this->empleado->id, $this->cuenta->fresh()->empleado->id);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 1);
        $this->assertFalse(collect(Schema::getForeignKeys('usuario_empleados'))->contains(fn (array $llave): bool => $llave['columns'] === ['empleado_id']));
    }

    public function test_retries_do_not_replace_a_confirmed_link_with_an_older_bi_assignment(): void
    {
        $otra = Empleado::factory()->create();
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos(['empleado_id' => $otra->id]))->assertRedirect();
        BiEncargadoUsuario::query()->create(['user_id' => $this->cuenta->id, 'encargado_id' => $this->encargado->id]);
        (require database_path('migrations/2026_12_02_124555_create_usuario_empleados_tables.php'))->up();
        $this->assertSame($otra->id, $this->cuenta->fresh()->empleado->id);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 1);
    }

    public function test_followup_migration_removes_only_the_employee_foreign_key_and_preserves_links(): void
    {
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos())->assertRedirect();
        Schema::table('usuario_empleados', function (Blueprint $table): void {
            $table->foreign('empleado_id')->references('id')->on('empleados')->cascadeOnDelete();
        });
        $migration = require database_path('migrations/2026_12_02_153900_remove_empleado_foreign_key_from_usuario_empleados_table.php');
        $migration->up();
        $migration->up();
        $llaves = collect(Schema::getForeignKeys('usuario_empleados'));
        $this->assertFalse($llaves->contains(fn (array $llave): bool => $llave['columns'] === ['empleado_id']));
        $this->assertTrue($llaves->contains(fn (array $llave): bool => $llave['columns'] === ['user_id']));
        $this->assertDatabaseCount('usuario_empleados', 1);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 1);
    }

    public function test_missing_master_employee_denies_terminal_access_and_can_be_unlinked_with_audit(): void
    {
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos())->assertRedirect();
        $this->empleado->delete();
        $this->assertNull(app(AccesoIncidencias::class)->encargadoId($this->cuenta));
        $this->delete(route('usuarios.empleados.destroy'), $this->datos(['motivo' => 'Empleado retirado de la maestra.']))->assertRedirect();
        $this->assertDatabaseCount('usuario_empleados', 0);
        $this->assertDatabaseHas('usuario_empleado_auditorias', ['accion' => 'desvincular', 'empleado_id' => $this->empleado->id]);
    }

    private function seleccionUsuario(?int $usuarioId, ?int $anteriorId = null): array
    {
        return ['user_id' => $usuarioId, 'usuario_anterior_id' => $anteriorId, 'empleado_id' => $this->empleado->id];
    }

    public function test_manager_table_shows_the_user_selector_and_saves_the_account_for_its_master_employee(): void
    {
        $this->actingAs($this->admin)->get(route('zona-encargados.index'))->assertOk()
            ->assertSee('Usuario del sistema')->assertSee('encargado-usuario-select')->assertSee($this->cuenta->email);
        $this->patchJson(route('zona-encargados.usuario', $this->encargado), $this->seleccionUsuario($this->cuenta->id))
            ->assertOk()->assertJsonPath('user_id', $this->cuenta->id)->assertJsonPath('mensaje', 'Guardado');
        $this->assertSame($this->empleado->id, $this->cuenta->fresh()->empleado->id);
        $this->assertTrue($this->cuenta->fresh()->can('bi.incidencias.report'));
        $html = $this->get(route('zona-encargados.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option\\s+value="'.$this->cuenta->id.'"[^>]*\\bselected\\b/s', $html);
        $this->patchJson(route('zona-encargados.usuario', $this->encargado), $this->seleccionUsuario($this->cuenta->id, $this->cuenta->id))->assertOk();
        $this->assertDatabaseCount('usuario_empleado_auditorias', 1);
    }

    public function test_changing_or_clearing_the_row_account_is_atomic_and_audited(): void
    {
        $otraCuenta = User::factory()->create();
        $url = route('zona-encargados.usuario', $this->encargado);
        $this->actingAs($this->admin)->patchJson($url, $this->seleccionUsuario($this->cuenta->id))->assertOk();
        $this->patchJson($url, $this->seleccionUsuario($otraCuenta->id, $this->cuenta->id))->assertOk();
        $this->assertDatabaseCount('usuario_empleados', 1);
        $this->assertNull(app(AccesoIncidencias::class)->encargadoId($this->cuenta));
        $this->assertSame($this->encargado->id, app(AccesoIncidencias::class)->encargadoId($otraCuenta));
        $this->assertDatabaseCount('usuario_empleado_auditorias', 3);
        $this->patchJson($url, $this->seleccionUsuario(null, $otraCuenta->id))->assertOk()->assertJsonPath('user_id', null);
        $this->assertDatabaseCount('usuario_empleados', 0);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 4);
    }

    public function test_an_account_used_by_another_employee_does_not_remove_the_previous_row_binding(): void
    {
        $otraCuenta = User::factory()->create();
        $otroEmpleado = Empleado::factory()->create();
        $this->actingAs($this->admin)->post(route('usuarios.empleados.store'), $this->datos(['user_id' => $otraCuenta->id, 'empleado_id' => $otroEmpleado->id]))->assertRedirect();
        $url = route('zona-encargados.usuario', $this->encargado);
        $this->patchJson($url, $this->seleccionUsuario($this->cuenta->id))->assertOk();
        $this->patchJson($url, $this->seleccionUsuario($otraCuenta->id, $this->cuenta->id))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertSame($this->empleado->id, $this->cuenta->fresh()->empleado->id);
        $this->assertSame($otroEmpleado->id, $otraCuenta->fresh()->empleado->id);
        $this->assertDatabaseCount('usuario_empleado_auditorias', 2);
    }

    public function test_row_changes_reject_stale_employee_and_account_values_and_unauthorized_users(): void
    {
        $url = route('zona-encargados.usuario', $this->encargado);
        $this->actingAs($this->cuenta)->patchJson($url, $this->seleccionUsuario($this->cuenta->id))->assertForbidden();
        $this->actingAs($this->admin)->patchJson($url, [...$this->seleccionUsuario($this->cuenta->id), 'empleado_id' => 999])->assertUnprocessable();
        $this->patchJson($url, $this->seleccionUsuario($this->cuenta->id, $this->admin->id))->assertUnprocessable();
        $this->assertDatabaseCount('usuario_empleados', 0);
        $this->empleado->update(['fechasalida' => '2026-12-01']);
        $this->patchJson($url, $this->seleccionUsuario($this->cuenta->id))->assertUnprocessable();
        $this->assertDatabaseCount('usuario_empleados', 0);
    }

    public function test_manager_table_binding_drives_bi_cards_incident_access_and_weekly_report_after_account_changes(): void
    {
        Schema::create('bi_venta_horas', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->unsignedTinyInteger('hora');
            $table->json('productos_terminales')->nullable();
            $table->dateTime('capturado_en');
        });
        $url = route('zona-encargados.usuario', $this->encargado);
        $this->actingAs($this->admin)->patchJson($url, $this->seleccionUsuario($this->cuenta->id))->assertOk();
        $this->assertSame($this->cuenta->id, app(\App\Services\Bi\AgenciaTerminalCatalogo::class)->encargadosHoy([])[0]['usuarioSistema']['id']);
        $this->actingAs($this->cuenta)->post(route('bi.incidencias.store'), ['agencia_id' => 1, 'motivo' => 'sin_internet'])->assertRedirect();
        $caso = \App\Models\IncidenciaTerminal::query()->sole();
        \App\Models\BiEncargadoSeguimientoDia::query()->create(['fecha' => '2026-12-02', 'hora' => 12,
            'encargado_id' => $this->encargado->id, 'encargado_nombre' => $this->encargado->nombre,
            'terminales' => [['id' => 1, 'terminal' => '12', 'venta' => 0]], 'ventas' => 0, 'sin_ventas' => 1, 'capturado_en' => now()]);
        $this->get(route('bi.incidencias.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('encargados.0.id', $this->encargado->id)->where('terminales.0.id', 1)
            ->where('reporte.dias.2.conIncidencia', 1)->where('reporte.nuevas', 1));
        $nuevaCuenta = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($this->admin)->patchJson($url, $this->seleccionUsuario($nuevaCuenta->id, $this->cuenta->id))->assertOk();
        $this->assertSame($nuevaCuenta->id, app(\App\Services\Bi\AgenciaTerminalCatalogo::class)->encargadosHoy([])[0]['usuarioSistema']['id']);
        $this->actingAs($this->cuenta)->get(route('bi.incidencias.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('encargados', 0)->has('terminales', 0)->has('incidencias.data', 0));
        $this->getJson(route('bi.incidencias.index', ['caso' => $caso->id]))->assertNotFound();
        $this->postJson(route('bi.incidencias.store'), ['agencia_id' => 1, 'motivo' => 'sin_energia'])->assertForbidden();
        $this->actingAs($nuevaCuenta)->get(route('bi.incidencias.index', ['caso' => $caso->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('seleccionado.id', $caso->id)->where('encargados.0.id', $this->encargado->id)->has('terminales', 1)
            ->where('reporte.dias.2.conIncidencia', 1));
        $this->actingAs($this->admin)->patchJson($url, $this->seleccionUsuario(null, $nuevaCuenta->id))->assertOk();
        $this->assertNull(app(\App\Services\Bi\AgenciaTerminalCatalogo::class)->encargadosHoy([])[0]['usuarioSistema']);
    }

    public function test_row_save_creates_its_required_reporting_permissions_when_the_seeder_has_not_run(): void
    {
        Permission::query()->whereIn('name', ['bi.incidencias.view', 'bi.incidencias.report'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->admin)->patchJson(route('zona-encargados.usuario', $this->encargado), $this->seleccionUsuario($this->cuenta->id))
            ->assertOk()->assertJsonPath('user_id', $this->cuenta->id);
        $this->assertDatabaseHas('usuario_empleados', ['user_id' => $this->cuenta->id, 'empleado_id' => $this->empleado->id]);
        $this->assertTrue($this->cuenta->fresh()->can('bi.incidencias.view'));
        $this->assertTrue($this->cuenta->fresh()->can('bi.incidencias.report'));
        $this->assertFalse($this->cuenta->fresh()->can('bi.incidencias.manage'));
    }
}
