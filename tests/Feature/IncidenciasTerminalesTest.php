<?php

namespace Tests\Feature;

use App\Models\Agencia;
use App\Models\BiEncargadoSeguimientoDia;
use App\Models\BiVentaHora;
use App\Models\Empleado;
use App\Models\IncidenciaTerminal;
use App\Models\User;
use App\Models\UsuarioEmpleado;
use App\Models\ZonaEncargado;
use App\Services\Bi\SeguimientoSemanalEncargados;
use Carbon\CarbonImmutable;
use Database\Seeders\IncidenciasTerminalesSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class IncidenciasTerminalesTest extends TestCase
{
    private User $encargado;

    private User $monitor;

    private ZonaEncargado $zona;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['inertia.testing.page_paths' => [resource_path('js/v2/pages')]]);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00'));
        foreach (['0001_01_01_000000_create_users_table.php', '2026_02_23_000000_create_permission_tables.php',
            '2026_06_05_100000_add_must_change_password_to_users_table.php', '2026_10_05_172013_create_user_view_permissions_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::create('agencias', function (Blueprint $table): void {
            $table->id();
            foreach (['terminal', 'empresa', 'ruta', 'agencia', 'nombre_agencia', 'sistema'] as $campo) {
                $table->string($campo)->nullable();
            }
            $table->integer('estatus')->default(1);
            $table->timestamps();
        });
        (require database_path('migrations/2026_11_27_121812_create_zona_encargados_tables.php'))->up();
        (require database_path('migrations/2026_12_02_115749_create_incidencias_terminales_tables.php'))->up();
        Schema::create('empleados', function (Blueprint $table): void {
            $table->id();
            foreach (['companyid', 'empleadoid', 'nombres', 'apellidos', 'email', 'cedula', 'fechasalida'] as $campo) {
                $table->string($campo)->nullable();
            }
        });
        (require database_path('migrations/2026_12_02_124555_create_usuario_empleados_tables.php'))->up();
        Empleado::factory()->create(['id' => 1]);
        Empleado::factory()->create(['id' => 2]);
        Schema::create('bi_venta_horas', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->unsignedTinyInteger('hora');
            $table->json('productos_terminales')->nullable();
            $table->dateTime('capturado_en');
            $table->timestamps();
        });
        Schema::create('catalogo_juegos', function (Blueprint $table): void {
            $table->id();
            $table->string('producto_id');
            $table->string('tipo');
        });
        DB::table('catalogo_juegos')->insert([['producto_id' => '1', 'tipo' => 'tradicional'], ['producto_id' => '2', 'tipo' => 'no tradicional'], ['producto_id' => '3', 'tipo' => 'recargas']]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('monitoreo', 'web');
        $this->seed(IncidenciasTerminalesSeeder::class);
        $this->encargado = User::factory()->create(['must_change_password' => false]);
        $this->encargado->givePermissionTo(['bi.incidencias.view', 'bi.incidencias.report']);
        $this->monitor = User::factory()->create(['must_change_password' => false]);
        $this->monitor->assignRole('monitoreo');
        $this->zona = ZonaEncargado::factory()->create(['empleado_id' => 1]);
        $agencia = Agencia::query()->create(['terminal' => '0012', 'empresa' => 'Grupo Joselito', 'sistema' => 'LOTOBET', 'nombre_agencia' => 'Centro', 'estatus' => 1]);
        Agencia::query()->create(['terminal' => '13', 'empresa' => 'Grupo Joselito', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        $this->zona->agencias()->attach($agencia);
        UsuarioEmpleado::query()->create(['user_id' => $this->encargado->id, 'empleado_id' => $this->zona->empleado_id]);
    }

    private function datos(array $cambios = []): array
    {
        return ['agencia_id' => 1, 'motivo' => 'sin_internet', 'inicio_en' => '2026-12-02 10:00:00', 'observacion' => 'La terminal está sin conexión desde las diez.', ...$cambios];
    }

    private function crear(): IncidenciaTerminal
    {
        $this->actingAs($this->encargado)->post(route('bi.incidencias.store'), $this->datos())->assertRedirect();

        return IncidenciaTerminal::query()->latest('id')->firstOrFail();
    }

    public function test_authentication_permissions_and_explicit_assignment_are_required(): void
    {
        $this->get(route('bi.incidencias.index'))->assertRedirect(route('login'));
        $sinPermiso = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($sinPermiso)->get(route('bi.incidencias.index'))->assertForbidden();
        $this->actingAs($this->encargado)->postJson(route('bi.incidencias.store'), $this->datos(['agencia_id' => 2]))->assertForbidden();
        UsuarioEmpleado::query()->delete();
        $this->postJson(route('bi.incidencias.store'), $this->datos())->assertForbidden();
        $this->assertDatabaseCount('incidencia_terminales', 0);
    }

    public function test_reporting_deduplication_followup_and_monitor_confirmation_keep_an_audit_trail(): void
    {
        $caso = $this->crear();
        $this->assertSame($this->zona->id, $caso->encargado_id);
        $this->assertSame(1, $caso->eventos()->count());
        $this->postJson(route('bi.incidencias.store'), $this->datos())->assertUnprocessable()->assertJsonValidationErrors('agencia_id');
        $this->patchJson(route('bi.incidencias.update', $caso), ['estado' => 'resuelta', 'nota' => 'Ya se resolvió.'])->assertForbidden();
        $this->patch(route('bi.incidencias.update', $caso), ['estado' => 'solucion_reportada', 'nota' => 'Volvió la conexión.'])->assertRedirect();
        $this->assertSame(1, $caso->refresh()->abierta);
        $this->actingAs($this->monitor)->patch(route('bi.incidencias.update', $caso), ['estado' => 'en_atencion', 'nota' => 'Validando la conexión.'])->assertRedirect();
        $this->patch(route('bi.incidencias.update', $caso), ['estado' => 'resuelta', 'nota' => 'Confirmamos funcionamiento.'])->assertRedirect();
        $this->assertNull($caso->refresh()->abierta);
        $this->assertNotNull($caso->cerrada_en);
        $this->assertSame(4, $caso->eventos()->count());
        $this->patchJson(route('bi.incidencias.update', $caso), ['estado' => 'reportada', 'nota' => 'Reabrir caso.'])->assertUnprocessable();
        $this->actingAs($this->encargado)->post(route('bi.incidencias.store'), $this->datos())->assertRedirect();
        $this->assertDatabaseCount('incidencia_terminales', 2);
    }

    public function test_future_dates_invalid_motives_and_short_descriptions_are_rejected(): void
    {
        $this->actingAs($this->encargado)->postJson(route('bi.incidencias.store'), $this->datos([
            'inicio_en' => '2027-01-01 00:00:00', 'motivo' => 'inventado', 'observacion' => 'x']))->assertUnprocessable()
            ->assertJsonValidationErrors(['inicio_en', 'motivo']);
        $this->postJson(route('bi.incidencias.store'), $this->datos(['motivo' => 'otro', 'observacion' => 'x']))
            ->assertUnprocessable()->assertJsonValidationErrors('observacion');
        $this->assertDatabaseCount('incidencia_terminales', 0);
    }

    public function test_quick_report_requires_only_a_terminal_and_reason_and_uses_server_time(): void
    {
        $this->actingAs($this->encargado)->postJson(route('bi.incidencias.store'), ['agencia_id' => 1, 'motivo' => 'sin_energia'])->assertRedirect();
        $caso = IncidenciaTerminal::query()->firstOrFail();
        $this->assertSame('Incidencia reportada: Sin energía.', $caso->observacion);
        $this->assertTrue($caso->inicio_en->equalTo(CarbonImmutable::now()));
        $this->assertSame($caso->observacion, $caso->eventos()->firstOrFail()->nota);
        $this->postJson(route('bi.incidencias.store'), ['agencia_id' => 1, 'motivo' => 'otro'])->assertUnprocessable()->assertJsonValidationErrors('observacion');
        $this->get(route('bi.incidencias.index', ['terminal' => '0012', 'reportar' => 1]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('abrirReporte', true));
    }

    public function test_other_managers_cannot_read_or_update_a_case_and_assignment_changes_do_not_rewrite_history(): void
    {
        $caso = $this->crear();
        $otro = User::factory()->create(['must_change_password' => false]);
        $otro->givePermissionTo(['bi.incidencias.view', 'bi.incidencias.report']);
        $zona = ZonaEncargado::factory()->create(['empleado_id' => 2]);
        UsuarioEmpleado::query()->create(['user_id' => $otro->id, 'empleado_id' => $zona->empleado_id]);
        $this->zona->agencias()->detach();
        $zona->agencias()->attach(1);
        $this->actingAs($otro)->get(route('bi.incidencias.index', ['caso' => $caso->id]))->assertNotFound();
        $this->patchJson(route('bi.incidencias.update', $caso), ['estado' => 'solucion_reportada', 'nota' => 'Ya está resuelta.'])->assertNotFound();
        $this->actingAs($this->encargado)->get(route('bi.incidencias.index', ['caso' => $caso->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Bi/Incidencias')->where('seleccionado.encargado_id', $this->zona->id)->has('terminales', 0));
    }

    public function test_evidence_is_private_and_authorized_and_rejects_executable_uploads(): void
    {
        Storage::fake('local');
        $this->actingAs($this->encargado)->post(route('bi.incidencias.store'), $this->datos([
            'evidencia' => UploadedFile::fake()->create('evidencia.pdf', 100, 'application/pdf')]))->assertRedirect();
        $caso = IncidenciaTerminal::query()->firstOrFail();
        Storage::disk('local')->assertExists($caso->evidencia_path);
        $this->get(route('bi.incidencias.evidencia', $caso))->assertOk()->assertDownload();
        $otro = User::factory()->create(['must_change_password' => false]);
        $otro->givePermissionTo('bi.incidencias.view');
        $this->actingAs($otro)->get(route('bi.incidencias.evidencia', $caso))->assertNotFound();
        $this->actingAs($this->encargado)->postJson(route('bi.incidencias.store'), $this->datos([
            'evidencia' => UploadedFile::fake()->create('archivo.php', 1, 'application/x-php')]))->assertUnprocessable()->assertJsonValidationErrors('evidencia');
    }

    public function test_superadmin_links_from_the_manager_table_and_the_old_bi_flow_only_redirects(): void
    {
        $cuenta = User::factory()->create(['must_change_password' => false]);
        $datos = ['user_id' => $cuenta->id, 'encargado_id' => $this->zona->id, 'confirmado' => true];
        $this->actingAs($this->encargado)->postJson(route('bi.incidencias.vincular'), $datos)->assertForbidden();
        $admin = User::factory()->create(['must_change_password' => false]);
        $admin->assignRole('superadmin');
        UsuarioEmpleado::query()->delete();
        $this->actingAs($admin)->post(route('bi.incidencias.vincular'), $datos)->assertRedirect(route('zona-encargados.index'));
        $this->assertDatabaseCount('usuario_empleados', 0);
        $this->patchJson(route('zona-encargados.usuario', $this->zona), ['user_id' => $cuenta->id, 'empleado_id' => $this->zona->empleado_id, 'usuario_anterior_id' => null])->assertOk();
        $this->assertTrue($cuenta->fresh()->can('bi.incidencias.report'));
        $this->assertFalse($cuenta->fresh()->can('bi.incidencias.manage'));
        $this->assertDatabaseHas('usuario_empleados', ['user_id' => $cuenta->id, 'empleado_id' => $this->zona->empleado_id]);
        $this->actingAs($cuenta)->get(route('bi.incidencias.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('permisos.gestionar', false)->has('terminales', 1)->missing('cuentas')->missing('vinculos'));
    }

    public function test_hourly_snapshots_freeze_daily_assignments_and_do_not_double_count_accumulations(): void
    {
        $this->lectura(9, 100);
        $servicio = app(SeguimientoSemanalEncargados::class);
        $this->assertSame(1, $servicio->capturar());
        $this->zona->agencias()->detach();
        $otra = ZonaEncargado::factory()->create(['empleado_id' => 2]);
        $otra->agencias()->attach(1);
        $this->lectura(12, 250);
        $servicio->capturar();
        $servicio->capturar();
        $this->assertDatabaseCount('bi_encargado_seguimiento_dias', 2);
        $reporte = $servicio->reporte(collect([$this->zona->id]), CarbonImmutable::today());
        $this->assertNull($reporte['totalVentas']);
        $this->assertEquals(250, $reporte['dias'][2]['ventas']);
        $this->assertSame(1, $reporte['dias'][2]['terminales']);
        $this->assertSame(0, $reporte['dias'][2]['sinVentas']);
        $this->assertNull($reporte['variacionVentas']);
        $this->assertNull($reporte['dias'][0]['ventas']);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00:00'));
        $this->lectura(12, 400);
        $servicio->capturar();
        $this->assertDatabaseHas('bi_encargado_seguimiento_dias', ['fecha' => '2026-12-02', 'encargado_id' => $this->zona->id, 'ventas' => 250]);
        $this->assertDatabaseHas('bi_encargado_seguimiento_dias', ['fecha' => '2026-12-03', 'encargado_id' => $otra->id, 'ventas' => 400]);
    }

    public function test_weekly_report_compares_the_same_hour_and_counts_new_cases_once_and_affected_days_separately(): void
    {
        foreach (['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-30', '2026-12-01', '2026-12-02'] as $fecha) {
            $actual = $fecha >= '2026-11-30';
            BiEncargadoSeguimientoDia::query()->create(['fecha' => $fecha, 'hora' => $actual && $fecha !== '2026-12-02' ? 22 : 12, 'encargado_id' => $this->zona->id, 'encargado_nombre' => 'Ana',
                'terminales' => [['id' => 1, 'terminal' => '12', 'venta' => 0]], 'ventas' => $actual ? 200 : 100, 'sin_ventas' => $actual ? 0 : 1, 'capturado_en' => $fecha.' 12:00:00']);
            if (! $actual) {
                BiEncargadoSeguimientoDia::query()->create(['fecha' => $fecha, 'hora' => 22, 'encargado_id' => $this->zona->id, 'encargado_nombre' => 'Ana',
                    'terminales' => [['id' => 1, 'terminal' => '12', 'venta' => 0]], 'ventas' => 1000, 'sin_ventas' => 1, 'capturado_en' => $fecha.' 22:00:00']);
            }
        }
        IncidenciaTerminal::factory()->create(['encargado_id' => $this->zona->id, 'inicio_en' => '2026-11-30 08:00:00', 'created_at' => '2026-11-30 09:00:00',
            'estado' => 'resuelta', 'abierta' => null, 'cerrada_en' => '2026-12-02 10:00:00']);
        $reporte = app(SeguimientoSemanalEncargados::class)->reporte(collect([$this->zona->id]), CarbonImmutable::today());
        $this->assertEquals(100, $reporte['dias'][2]['ventasAnterior']);
        $this->assertEquals(600, $reporte['totalVentas']);
        $this->assertSame(1, $reporte['nuevas']);
        $this->assertSame([1, 1, 1], array_column($reporte['dias'], 'afectaron'));
        $this->assertSame([0, 0, 1], array_column($reporte['dias'], 'resueltas'));
        $this->assertSame(0, $reporte['abiertas']);
        $this->assertEquals(50, $reporte['dias'][2]['horasResolucion']);
        $this->assertEqualsWithDelta(-71.4, $reporte['variacionVentas'], 0.1);
        $this->assertSame(-1, $reporte['cambioSinVentas']);
    }

    public function test_missing_hourly_data_is_not_a_zero_sale_and_command_is_idempotent(): void
    {
        $this->artisan('bi:capturar-seguimiento-encargados')->assertSuccessful();
        $this->assertDatabaseCount('bi_encargado_seguimiento_dias', 0);
        $this->lectura(12, 0);
        $this->artisan('bi:capturar-seguimiento-encargados')->assertSuccessful();
        $this->artisan('bi:capturar-seguimiento-encargados')->assertSuccessful();
        $this->assertDatabaseCount('bi_encargado_seguimiento_dias', 1);
        $this->assertDatabaseHas('bi_encargado_seguimiento_dias', ['ventas' => 0, 'sin_ventas' => 1]);
    }

    private function lectura(int $hora, float $venta): void
    {
        BiVentaHora::query()->create(['fecha' => today()->toDateString(), 'hora' => $hora,
            'productos_terminales' => ['00012' => ['1' => $venta, '3' => 9000]], 'capturado_en' => now()]);
    }

    public function test_rejected_incidents_do_not_explain_zero_sales_and_attention_uses_daily_history(): void
    {
        $this->lectura(12, 0);
        $servicio = app(SeguimientoSemanalEncargados::class);
        $servicio->capturar();
        $caso = $this->crear();
        $this->actingAs($this->monitor)->patch(route('bi.incidencias.update', $caso), ['estado' => 'en_atencion', 'nota' => 'Revisando conexión.'])->assertRedirect();
        $dia = $servicio->reporte(collect([$this->zona->id]), CarbonImmutable::today())['dias'][2];
        $this->assertSame(1, $dia['conIncidencia']);
        $this->assertSame(1, $dia['enAtencion']);
        $this->patch(route('bi.incidencias.update', $caso), ['estado' => 'rechazada', 'nota' => 'Reporte no corresponde.'])->assertRedirect();
        $dia = $servicio->reporte(collect([$this->zona->id]), CarbonImmutable::today())['dias'][2];
        $this->assertSame(0, $dia['conIncidencia']);
        $this->assertSame(1, $dia['sinJustificar']);
        $this->assertSame(0, $dia['resueltas']);
    }

    public function test_missing_previous_matching_hour_disables_the_comparison(): void
    {
        $this->lectura(12, 100);
        $servicio = app(SeguimientoSemanalEncargados::class);
        $servicio->capturar();
        BiEncargadoSeguimientoDia::query()->create(['fecha' => '2026-11-25', 'hora' => 22, 'encargado_id' => $this->zona->id, 'encargado_nombre' => 'Ana',
            'terminales' => [], 'ventas' => 9000, 'sin_ventas' => 0, 'capturado_en' => '2026-11-25 22:00:00']);
        $reporte = $servicio->reporte(collect([$this->zona->id]), CarbonImmutable::today());
        $this->assertEquals(100, $reporte['dias'][2]['ventas']);
        $this->assertNull($reporte['dias'][2]['ventasAnterior']);
        $this->assertNull($reporte['variacionVentas']);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00:00'));
        $reporte = $servicio->reporte(collect([$this->zona->id]), CarbonImmutable::today());
        $this->assertTrue($reporte['dias'][2]['incompleta']);
        $this->assertNull($reporte['dias'][2]['ventasAnterior']);
        $this->assertNull($reporte['totalVentas']);
    }

    public function test_monitoring_can_consult_snapshots_even_after_a_manager_is_deleted(): void
    {
        $this->lectura(12, 100);
        app(SeguimientoSemanalEncargados::class)->capturar();
        $id = $this->zona->id;
        $this->zona->delete();
        $this->actingAs($this->monitor)->get(route('bi.incidencias.index', ['encargado_id' => $id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reporte.dias.2.ventas', 100)->has('terminales', 0)->where('encargados.0.id', $id));
    }

    public function test_pdf_contains_all_weekly_cases_and_only_latest_daily_sales_with_missing_days_preserved(): void
    {
        $caso = $this->crear();
        $this->lectura(10, 100);
        app(SeguimientoSemanalEncargados::class)->capturar();
        $this->lectura(12, 0);
        app(SeguimientoSemanalEncargados::class)->capturar();
        for ($i = 0; $i < 26; $i++) {
            IncidenciaTerminal::query()->create([
                ...$caso->getAttributes(), 'id' => 100 + $i, 'abierta' => null, 'estado' => 'resuelta',
                'cerrada_en' => now(), 'observacion' => 'Caso histórico '.$i,
            ]);
        }
        $datos = app(\App\Services\Bi\ReporteIncidenciasEncargado::class)->consultar($this->encargado, $this->zona->id, CarbonImmutable::today());
        $this->assertCount(27, $datos['casos']);
        $this->assertEquals(0, $datos['ventasCapturadas']);
        $this->assertSame(1, $datos['agencias'][1]['dias']);
        $this->assertCount(1, $datos['ceros']);
        $this->assertTrue($datos['ceros'][0]['casos']->contains('id', $caso->id));
        $this->assertNull($datos['resumen']['dias'][0]['ventas']);
        $this->assertTrue($datos['resumen']['dias'][2]['parcial']);
        $html = view('bi.incidencias-encargado-pdf', $datos)->render();
        $this->assertStringContainsString('Caso histórico 25', $html);
        $this->assertStringContainsString('Sin captura', $html);
        $response = $this->actingAs($this->encargado)->get(route('bi.incidencias.pdf', ['encargado_id' => $this->zona->id, 'semana' => '2026-11-30', 'estado' => 'reportada']));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
        \Illuminate\Support\Facades\File::ensureDirectoryExists(storage_path('framework/testing'));
        file_put_contents(storage_path('framework/testing/incidencias-encargado-review.pdf'), $response->getContent());
    }

    public function test_pdf_requires_an_authorized_manager_and_valid_week_and_supports_historical_managers(): void
    {
        $this->actingAs($this->encargado)->getJson(route('bi.incidencias.pdf'))->assertUnprocessable()->assertJsonValidationErrors('encargado_id');
        $this->getJson(route('bi.incidencias.pdf', ['encargado_id' => $this->zona->id, 'semana' => '2027-01-01']))->assertUnprocessable();
        $otro = ZonaEncargado::factory()->create(['empleado_id' => 2]);
        $this->get(route('bi.incidencias.pdf', ['encargado_id' => $otro->id]))->assertForbidden();
        $this->lectura(12, 100);
        app(SeguimientoSemanalEncargados::class)->capturar();
        $id = $this->zona->id;
        $this->zona->delete();
        $this->get(route('bi.incidencias.pdf', ['encargado_id' => $id]))->assertForbidden();
        $this->actingAs($this->monitor)->get(route('bi.incidencias.pdf', ['encargado_id' => $id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $sinPermiso = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($sinPermiso)->get(route('bi.incidencias.pdf', ['encargado_id' => $otro->id]))->assertForbidden();
    }

    public function test_pdf_without_snapshots_does_not_claim_that_agencies_have_zero_sales(): void
    {
        $datos = app(\App\Services\Bi\ReporteIncidenciasEncargado::class)->consultar($this->encargado, $this->zona->id, CarbonImmutable::today());
        $this->assertEmpty($datos['ceros']);
        $this->assertEmpty($datos['agencias']);
        $this->assertNull($datos['resumen']['totalVentas']);
        $this->assertStringContainsString('Sin capturas para evaluar agencias sin ventas.', view('bi.incidencias-encargado-pdf', $datos)->render());
    }

    public function test_compact_pdf_filters_zero_sales_by_incident_on_each_day_and_omits_long_sections(): void
    {
        $this->crear();
        foreach (['2026-12-01', '2026-12-02'] as $fecha) {
            BiEncargadoSeguimientoDia::query()->create(['fecha' => $fecha, 'hora' => 12, 'encargado_id' => $this->zona->id,
                'encargado_nombre' => 'Encargado', 'terminales' => [
                    ['id' => 1, 'terminal' => '0012', 'nombre' => 'Con reporte hoy', 'venta' => 0],
                    ['id' => 2, 'terminal' => '13', 'nombre' => 'Sin reporte', 'venta' => 0],
                    ['id' => 3, 'terminal' => '14', 'nombre' => 'Con ventas', 'venta' => 100],
                ], 'ventas' => 100, 'sin_ventas' => 2, 'capturado_en' => $fecha.' 12:00:00']);
        }
        $servicio = app(\App\Services\Bi\ReporteIncidenciasEncargado::class);
        $con = $servicio->consultar($this->encargado, $this->zona->id, CarbonImmutable::today(), 'ceros_con_incidencia');
        $this->assertCount(1, $con['ceros']);
        $this->assertSame('2026-12-02', $con['ceros'][0]['fecha']);
        $this->assertSame('0012', $con['ceros'][0]['terminal']);
        $sin = $servicio->consultar($this->encargado, $this->zona->id, CarbonImmutable::today(), 'ceros_sin_incidencia');
        $this->assertCount(3, $sin['ceros']);
        $this->assertTrue(collect($sin['ceros'])->every(fn ($fila): bool => $fila['casos']->isEmpty()));
        $this->assertCount(0, $sin['casos']);
        $todos = $servicio->consultar($this->encargado, $this->zona->id, CarbonImmutable::today(), 'ceros');
        $this->assertCount(4, $todos['ceros']);
        $this->assertArrayNotHasKey(3, $todos['agencias']);
        $html = view('bi.incidencias-encargado-pdf', $con)->render();
        $this->assertStringContainsString('Agencias con venta cero e incidencia', $html);
        $this->assertStringNotContainsString('Detalle y seguimiento de incidencias', $html);
        $this->assertStringNotContainsString('Ventas por agencia', $html);
        $this->assertStringNotContainsString('Con ventas', $html);
        $this->assertStringNotContainsString('Sin reporte', $html);
        $response = $this->actingAs($this->encargado)->get(route('bi.incidencias.pdf', ['encargado_id' => $this->zona->id, 'contenido' => 'ceros_con_incidencia']));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        file_put_contents(storage_path('framework/testing/incidencias-compacto-review.pdf'), $response->getContent());
        $this->getJson(route('bi.incidencias.pdf', ['encargado_id' => $this->zona->id, 'contenido' => 'invalido']))->assertUnprocessable()->assertJsonValidationErrors('contenido');
        IncidenciaTerminal::query()->update(['estado' => 'rechazada', 'cerrada_en' => now(), 'abierta' => null]);
        $rechazadas = $servicio->consultar($this->encargado, $this->zona->id, CarbonImmutable::today(), 'ceros_con_incidencia');
        $this->assertEmpty($rechazadas['ceros']);
    }

    public function test_pdf_preserves_daily_assignments_and_sums_the_latest_capture_per_day(): void
    {
        foreach ([['2026-11-30', 10, 50], ['2026-11-30', 22, 200], ['2026-12-01', 22, 300]] as [$fecha, $hora, $venta]) {
            BiEncargadoSeguimientoDia::query()->create(['fecha' => $fecha, 'hora' => $hora, 'encargado_id' => $this->zona->id,
                'encargado_nombre' => 'Encargado histórico', 'terminales' => [['id' => 1, 'terminal' => '0012', 'nombre' => 'Nombre histórico', 'venta' => $venta]],
                'ventas' => $venta, 'sin_ventas' => 0, 'capturado_en' => $fecha.' '.$hora.':00:00']);
        }
        $this->zona->agencias()->detach();
        $datos = app(\App\Services\Bi\ReporteIncidenciasEncargado::class)->consultar($this->encargado, $this->zona->id, CarbonImmutable::today());
        $this->assertEquals(500, $datos['ventasCapturadas']);
        $this->assertEquals(500, $datos['agencias'][1]['ventas']);
        $this->assertSame(2, $datos['agencias'][1]['dias']);
        $this->assertSame('Nombre histórico', $datos['agencias'][1]['nombre']);
        $this->assertEmpty($datos['ceros']);
        $this->assertFalse($datos['resumen']['dias'][0]['incompleta']);
        $this->assertNull($datos['resumen']['dias'][2]['ventas']);
    }

    public function test_pdf_includes_daily_opening_counts_and_late_and_missing_punch_details(): void
    {
        Schema::create('asistencias_bet', function (Blueprint $table): void {
            $table->id('asistencia_id');
            $table->date('fecha');
            $table->string('agencia_id');
            $table->dateTime('primer_login')->nullable();
        });
        $tercera = Agencia::query()->create(['terminal' => '14', 'empresa' => 'Grupo Joselito', 'sistema' => 'LOTOBET', 'nombre_agencia' => 'Sin ponche', 'estatus' => 1]);
        $this->zona->agencias()->attach([2, $tercera->id]);
        DB::table('asistencias_bet')->insert([
            ['fecha' => '2026-12-02', 'agencia_id' => '00012', 'primer_login' => '2026-12-02 07:15:00'],
            ['fecha' => '2026-12-02', 'agencia_id' => '13', 'primer_login' => '2026-12-02 07:15:01'],
        ]);
        $this->lectura(12, 0);
        app(SeguimientoSemanalEncargados::class)->capturar();
        $datos = app(\App\Services\Bi\ReporteIncidenciasEncargado::class)->consultar($this->encargado, $this->zona->id, CarbonImmutable::today());
        $this->assertTrue($datos['horarios'][0]['sinAsignacion']);
        $this->assertSame(3, $datos['horarios'][2]['evaluados']);
        $this->assertSame(1, $datos['horarios'][2]['cumplen']);
        $this->assertSame(1, $datos['horarios'][2]['tardanzas']);
        $this->assertSame(1, $datos['horarios'][2]['sinPonche']);
        $html = view('bi.incidencias-encargado-pdf', $datos)->render();
        $this->assertStringContainsString('Rendimiento de horarios', $html);
        $this->assertStringContainsString('07:15:01', $html);
        $this->assertStringContainsString('Sin ponche registrado', $html);
        $this->assertStringContainsString('Sin captura histórica de asignaciones', $html);
        $this->zona->agencias()->detach();
        $datos = app(\App\Services\Bi\ReporteIncidenciasEncargado::class)->consultar($this->encargado, $this->zona->id, CarbonImmutable::today(), 'ceros_sin_incidencia');
        $this->assertSame(3, $datos['horarios'][2]['evaluados']);
        $pdf = $this->actingAs($this->encargado)->get(route('bi.incidencias.pdf', ['encargado_id' => $this->zona->id, 'contenido' => 'ceros_sin_incidencia']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        file_put_contents(storage_path('framework/testing/incidencias-horarios-review.pdf'), $pdf->getContent());
    }

    public function test_new_migration_is_reversible_and_permission_seeding_is_repeatable(): void
    {
        $this->seed(IncidenciasTerminalesSeeder::class);
        $this->seed(IncidenciasTerminalesSeeder::class);
        $this->assertTrue($this->monitor->fresh()->can('bi.incidencias.manage'));
        $this->assertFalse($this->monitor->fresh()->can('bi.incidencias.link'));
        (require database_path('migrations/2026_12_02_115749_create_incidencias_terminales_tables.php'))->down();
        $this->assertFalse(Schema::hasTable('incidencia_terminales'));
        $this->assertFalse(Schema::hasTable('bi_encargado_seguimiento_dias'));
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('zona_encargado'));
    }
}
