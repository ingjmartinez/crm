<?php

namespace Tests\Feature;

use App\Jobs\CalcularCierreContableJob;
use App\Models\CierreContable;
use App\Models\CierreContableDetalle;
use App\Models\User;
use App\Services\Bi\BasesGastosCierre;
use App\Services\Bi\MetasRentabilidadEncargados;
use App\Services\Contabilidad\CalcularCierreContable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CierreContableTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['inertia.testing.page_paths' => [resource_path('js/v2/pages')]]);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 13:00:00'));
        foreach (['0001_01_01_000000_create_users_table.php',
            '2026_02_23_000000_create_permission_tables.php',
            '2026_06_05_100000_add_must_change_password_to_users_table.php',
            '2026_10_05_172013_create_user_view_permissions_table.php',
            '2026_12_01_154614_create_cierres_contables_tables.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Queue::fake();
        Schema::create('agencias', function (Blueprint $table): void {
            $table->id();
            foreach (['terminal', 'empresa', 'ruta', 'agencia', 'nombre_agencia', 'sistema'] as $campo) {
                $table->string($campo)->nullable();
            }
            $table->integer('estatus')->default(1);
            $table->timestamps();
        });
        DB::table('agencias')->insert([
            ['terminal' => '0012', 'empresa' => 'Grupo Joselito', 'nombre_agencia' => 'Agencia activa Doce', 'estatus' => 1],
            ['terminal' => '0012', 'empresa' => 'Negosur', 'nombre_agencia' => 'Agencia Negosur Doce', 'estatus' => 1],
        ]);
        Schema::create('centros_de_costo', function (Blueprint $table): void {
            $table->id();
            $table->string('company_id');
            $table->integer('id_centro_costo');
            $table->string('descripcion');
            $table->string('id_viejo')->nullable();
        });
        Schema::create('entradas_diario', function (Blueprint $table): void {
            $table->id();
            $table->string('company_id');
            $table->date('fecha');
            $table->string('id_centro_costo')->nullable();
            $table->string('id_viejo')->nullable();
            $table->string('cuenta');
            $table->decimal('debito', 18, 2);
            $table->decimal('credito', 18, 2);
        });
        Schema::create('cuentas_contables', function (Blueprint $table): void {
            $table->id();
            $table->string('cuenta');
            $table->string('tipo');
        });
        Schema::create('clasificacion_cuentas', function (Blueprint $table): void {
            $table->id();
            $table->string('cuenta');
            $table->string('clasificacion');
            $table->boolean('activo');
        });
        Schema::create('rentabilidad_agencia_r20', function (Blueprint $table): void {
            $table->id();
            $table->string('terminal');
            $table->string('mes');
            $table->decimal('monto', 18, 2);
            $table->timestamps();
        });
        config(['clasificacion_cuentas.cuentas' => ['7001' => 'FIJO', '7002' => 'VARIABLE', '7003' => 'FIJO']]);
        DB::table('cuentas_contables')->insert([['cuenta' => '7001', 'tipo' => 'Gasto'], ['cuenta' => '7002', 'tipo' => 'Gasto'], ['cuenta' => '7003', 'tipo' => 'Costo']]);
        DB::table('centros_de_costo')->insert([
            ['company_id' => '168', 'id_centro_costo' => 100, 'descripcion' => 'Agencia Doce', 'id_viejo' => '00012'],
            ['company_id' => '168', 'id_centro_costo' => 101, 'descripcion' => 'Anexo Doce', 'id_viejo' => '12'],
            ['company_id' => '169', 'id_centro_costo' => 100, 'descripcion' => 'Negosur Doce', 'id_viejo' => '12'],
        ]);
        foreach ([['168', '7001', 100, 1200, 200], ['168', '7001', 101, 400, 0],
            ['168', '7002', 100, 9000, 0], ['168', '7003', 100, 5000, 0], ['169', '7001', 100, 200, 0]] as [$empresa, $cuenta, $centro, $debito, $credito]) {
            DB::table('entradas_diario')->insert(['company_id' => $empresa, 'fecha' => '2026-11-15',
                'id_centro_costo' => $centro, 'id_viejo' => '999', 'cuenta' => $cuenta, 'debito' => $debito, 'credito' => $credito]);
        }
        DB::table('rentabilidad_agencia_r20')->insert(['terminal' => '*', 'mes' => 'GLOBAL', 'monto' => 100]);
    }

    private function actor(string $rol = 'superadmin'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($rol, 'web'));

        return $user;
    }

    private function preparar(string $empresa = '168', int $revision = 1): CierreContable
    {
        $cierre = CierreContable::factory()->create(['company_id' => $empresa, 'revision' => $revision]);
        app(CalcularCierreContable::class)->calcular($cierre);

        return $cierre->refresh();
    }

    private function publicar(CierreContable $cierre): void
    {
        $this->post(route('contabilidad.cierre-contable.publicar', $cierre), ['confirmado' => true])->assertRedirect();
    }

    public function test_routes_and_card_are_restricted_to_superadmin_even_for_admin2(): void
    {
        $this->get(route('contabilidad.cierre-contable.index'))->assertRedirect(route('login'));
        $cierre = CierreContable::factory()->create();
        foreach (['admin', 'admin2'] as $rol) {
            $this->actingAs($this->actor($rol))->get(route('contabilidad.cierre-contable.index'))->assertForbidden();
            $this->post(route('contabilidad.cierre-contable.store'), [])->assertForbidden();
            $this->get(route('contabilidad.cierre-contable.show', $cierre))->assertForbidden();
            $this->post(route('contabilidad.cierre-contable.publicar', $cierre), [])->assertForbidden();
        }
        $this->actingAs($this->actor())->get(route('contabilidad.cierre-contable.index'))
            ->assertOk()->assertViewIs('v2')
            ->assertSee('id="page-topbar"', false)->assertSee('id="navbar-nav"', false)
            ->assertSee('class="crm-vue-content"', false)->assertDontSee('id="v2-sidebar"', false)
            ->assertInertia(fn (Assert $page) => $page->component('Contabilidad/CierreContable')->where('disponible', true));
        $card = collect(config('module_hubs.contabilidad.items'))->firstWhere('nombre', 'Cierre contable');
        $this->assertSame('superadmin', $card['role']);
        $this->assertSame('/contabilidad/cierre-contable', $card['url']);
    }

    public function test_confirmation_queues_one_revision_and_rejects_current_month_and_duplicates(): void
    {
        $this->actingAs($this->actor());
        $datos = ['empresa' => '168', 'mes' => '2026-11', 'confirmado' => true, 'motivo' => 'Mes completo confirmado'];
        $this->post(route('contabilidad.cierre-contable.store'), [...$datos, 'mes' => '2026-12'])->assertSessionHasErrors('mes');
        $this->post(route('contabilidad.cierre-contable.store'), [...$datos, 'confirmado' => false])->assertSessionHasErrors('confirmado');
        $this->post(route('contabilidad.cierre-contable.store'), $datos)->assertRedirect();
        $this->assertDatabaseCount('cierres_contables', 1);
        Queue::assertPushed(CalcularCierreContableJob::class, 1);
        $this->post(route('contabilidad.cierre-contable.store'), $datos)->assertSessionHasErrors('mes');
        $this->assertDatabaseCount('cierres_contables', 1);
        Queue::assertPushed(CalcularCierreContableJob::class, 1);
    }

    public function test_calculation_uses_cost_center_terminal_company_fixed_accounts_and_net_expenses(): void
    {
        DB::table('entradas_diario')->where('company_id', '168')->where('id_centro_costo', '100')->update(['id_centro_costo' => '00100']);
        $cierre = $this->preparar();
        $this->assertSame('preparado', $cierre->estado);
        $this->assertSame(1, $cierre->terminales);
        $detalle = $cierre->detalles()->sole();
        $this->assertSame('12', $detalle->terminal);
        $this->assertSame(['100', '101'], $detalle->centros);
        $this->assertEquals(1400, $detalle->gasto_fijo);
        $this->assertEquals(100, $detalle->r20);
        $this->assertEquals(1500, $detalle->total);
        $this->assertEquals(300, $this->preparar('169')->detalles()->sole()->total);
        app(CalcularCierreContable::class)->calcular($cierre);
        $this->assertSame(1, $cierre->detalles()->count());
    }

    public function test_expenses_outside_active_terminals_are_ignored_but_unmatched_active_terminals_need_attention(): void
    {
        DB::table('entradas_diario')->where('company_id', '168')->where('id_centro_costo', 101)->update(['id_centro_costo' => 999]);
        DB::table('centros_de_costo')->insert(['company_id' => '168', 'id_centro_costo' => 999, 'descripcion' => 'Administración', 'id_viejo' => null]);
        $cierre = $this->preparar();
        $this->assertSame('preparado', $cierre->estado);
        $this->assertEquals(1100, $cierre->total);
        $this->actingAs($this->actor());
        $this->publicar($cierre);
        DB::table('agencias')->insert(['terminal' => '0013', 'empresa' => 'Grupo Joselito', 'nombre_agencia' => 'Activa sin cruce', 'estatus' => 1]);
        $otro = CierreContable::factory()->create(['revision' => 2]);
        (new CalcularCierreContableJob($otro->id))->handle(app(CalcularCierreContable::class));
        $this->assertSame('fallido', $otro->refresh()->estado);
        $this->assertStringContainsString('13', $otro->error);
        $this->assertStringContainsString('Activa sin cruce', $otro->error);
        $this->assertSame(0, $otro->detalles()->count());
        $this->publicar($otro);
        $this->assertNull($otro->refresh()->publicado_en);
        $this->assertSame('publicado', $cierre->refresh()->estado);
        $this->assertEquals(1100, $cierre->total);
    }

    public function test_ambiguous_centers_linked_to_an_active_terminal_cannot_produce_a_partial_close(): void
    {
        DB::table('centros_de_costo')->insert(['company_id' => '168-Grupo', 'id_centro_costo' => 100, 'descripcion' => 'Conflicto', 'id_viejo' => '13']);
        $otro = CierreContable::factory()->create();
        (new CalcularCierreContableJob($otro->id))->handle(app(CalcularCierreContable::class));
        $this->assertSame('fallido', $otro->refresh()->estado);
        $this->assertStringContainsString('100', $otro->error);
        $this->assertStringContainsString('12', $otro->error);
        $this->assertSame(0, $otro->detalles()->count());
    }

    public function test_only_unique_active_terminals_of_the_selected_company_receive_expenses_and_r20(): void
    {
        DB::table('agencias')->insert([
            ['terminal' => '12', 'empresa' => 'Grupo Joselito', 'estatus' => 1],
            ['terminal' => '14', 'empresa' => 'Grupo Joselito', 'estatus' => 0],
            ['terminal' => '15', 'empresa' => 'Negosur', 'estatus' => 1],
        ]);
        DB::table('centros_de_costo')->insert([
            ['company_id' => '168-Grupo', 'id_centro_costo' => 100, 'descripcion' => 'Registro sin ID viejo', 'id_viejo' => null],
            ['company_id' => '168', 'id_centro_costo' => 200, 'descripcion' => 'Inactiva', 'id_viejo' => '14'],
            ['company_id' => '168', 'id_centro_costo' => 201, 'descripcion' => 'Otra empresa', 'id_viejo' => '15'],
            ['company_id' => '168', 'id_centro_costo' => 202, 'descripcion' => 'Sin agencia', 'id_viejo' => '16'],
            ['company_id' => '168', 'id_centro_costo' => 203, 'descripcion' => 'Sin terminal', 'id_viejo' => ''],
        ]);
        foreach ([200, 201, 202, 203] as $centro) {
            DB::table('entradas_diario')->insert(['company_id' => '168', 'fecha' => '2026-11-15', 'id_centro_costo' => $centro,
                'cuenta' => '7001', 'debito' => 9999, 'credito' => 0]);
        }
        $cierre = $this->preparar();
        $this->assertSame(1, $cierre->terminales);
        $this->assertEquals(1500, $cierre->total);
        $this->assertSame(['12'], $cierre->detalles()->pluck('terminal')->all());
    }

    public function test_matching_active_terminal_requires_a_center_from_the_same_company_even_without_expenses(): void
    {
        DB::table('agencias')->insert(['terminal' => '77', 'empresa' => 'Grupo Joselito', 'estatus' => 1]);
        DB::table('centros_de_costo')->insert(['company_id' => '169', 'id_centro_costo' => 777, 'descripcion' => 'Otra empresa', 'id_viejo' => '77']);
        $cierre = CierreContable::factory()->create();
        (new CalcularCierreContableJob($cierre->id))->handle(app(CalcularCierreContable::class));
        $this->assertSame('fallido', $cierre->refresh()->estado);
        $this->assertStringContainsString('77', $cierre->error);
        $this->assertStringContainsString('sin cruce', $cierre->error);
        $this->assertSame(0, $cierre->detalles()->count());
    }

    public function test_matched_active_terminals_without_expenses_are_included_once_with_their_r20(): void
    {
        DB::table('agencias')->insert(['terminal' => '0077', 'empresa' => 'Grupo Joselito', 'estatus' => 1]);
        DB::table('centros_de_costo')->insert(['company_id' => '168', 'id_centro_costo' => 777, 'descripcion' => 'Sin gasto del mes', 'id_viejo' => '77']);
        $cierre = $this->preparar();
        $this->assertSame(2, $cierre->terminales);
        $this->assertEquals(1600, $cierre->total);
        $detalle = $cierre->detalles()->where('terminal', '77')->sole();
        $this->assertEquals(0, $detalle->gasto_fijo);
        $this->assertEquals(100, $detalle->r20);
    }

    public function test_bi_uses_only_published_snapshots_and_reclassification_creates_a_new_revision(): void
    {
        $this->actingAs($this->actor());
        $agencias = collect([['id' => 1, 'terminal' => '00012', 'empresa' => 'Grupo Joselito']]);
        $desde = CarbonImmutable::parse('2026-12-01');
        $hasta = $desde->endOfMonth();
        $lector = app(BasesGastosCierre::class);
        $v1 = $this->preparar();
        $this->assertNull($lector->consultar($agencias, $desde, $hasta)['referencia']);
        $this->publicar($v1);
        $this->assertEquals(1500, $lector->consultar($agencias, $desde, $hasta)['bases'][1]['2026-12']);
        DB::table('clasificacion_cuentas')->insert(['cuenta' => '7001', 'clasificacion' => 'VARIABLE', 'activo' => true]);
        DB::table('rentabilidad_agencia_r20')->update(['monto' => 200]);
        $this->assertEquals(1500, $lector->consultar($agencias, $desde, $hasta)['bases'][1]['2026-12']);
        $v2 = $this->preparar('168', 2);
        $this->assertEquals(1500, $lector->consultar($agencias, $desde, $hasta)['bases'][1]['2026-12']);
        $this->get(route('contabilidad.cierre-contable.show', $v2))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Contabilidad/CierreContable')->where('anterior.revision', 1)
                ->where('detalles.data.0.diferencia', -1300));
        $this->publicar($v2);
        $this->assertEquals(200, $lector->consultar($agencias, $desde, $hasta)['bases'][1]['2026-12']);
        $this->assertEquals(1500, $v1->detalles()->sole()->total);
        $this->assertSame(2, $lector->consultar($agencias, $desde, $hasta)['referencia']['cierres'][0]['revision']);
    }

    public function test_common_month_and_company_isolation_and_month_order_take_priority_over_publish_date(): void
    {
        foreach ([['168', '2026-10-01', 10], ['169', '2026-10-01', 20], ['168', '2026-11-01', 30]] as [$empresa, $mes, $importe]) {
            $cierre = CierreContable::factory()->create(['company_id' => $empresa, 'mes' => $mes, 'estado' => 'publicado', 'publicado_en' => now()]);
            CierreContableDetalle::factory()->create(['cierre_contable_id' => $cierre->id, 'terminal' => '12', 'total' => $importe]);
        }
        $agencias = collect([['id' => 1, 'terminal' => '12', 'empresa' => 'Grupo Joselito'], ['id' => 2, 'terminal' => '12', 'empresa' => 'Negosur']]);
        $lector = app(BasesGastosCierre::class);
        $desde = CarbonImmutable::parse('2026-12-01');
        $datos = $lector->consultar($agencias, $desde, $desde->endOfMonth());
        $this->assertSame('2026-10', $datos['referencia']['mes']);
        $this->assertEquals(10, $datos['bases'][1]['2026-12']);
        $this->assertEquals(20, $datos['bases'][2]['2026-12']);
        $this->assertSame('2026-11', $lector->consultar($agencias->take(1), $desde, $desde)['referencia']['mes']);
        $this->assertNull($lector->consultar(collect([['id' => 9, 'terminal' => '12', 'empresa' => 'Desconocida']]), $desde, $desde)['referencia']);
    }

    public function test_bi_targets_use_the_same_published_month_for_historical_and_current_sales(): void
    {
        $cierre = CierreContable::factory()->create(['estado' => 'publicado', 'publicado_en' => now()]);
        CierreContableDetalle::factory()->create(['cierre_contable_id' => $cierre->id, 'terminal' => '12', 'total' => 1500]);
        $reporte = ['diasEsperados' => 2, 'encargados' => [['id' => 1, 'total' => 200, 'ventas' => ['tradicional' => 200, 'no_tradicional' => 0],
            'terminales' => [['id' => 1, 'terminal' => '0012', 'empresa' => 'Grupo Joselito', 'total' => 200, 'ventas' => ['tradicional' => 200, 'no_tradicional' => 0]]]]]];
        $datos = app(MetasRentabilidadEncargados::class)->aplicar($reporte, [], CarbonImmutable::parse('2026-09-30'), CarbonImmutable::parse('2026-10-01'), 60);
        $this->assertSame('2026-11', $datos['baseGastos']['mes']);
        $this->assertEquals(1500, $datos['encargados'][0]['rentabilidad']['gastosFijos']);
        $this->assertEqualsWithDelta(1500 / .4 / 30 + 1500 / .4 / 31, $datos['encargados'][0]['rentabilidad']['metaPeriodo'], .00001);
    }

    public function test_empty_months_and_unexpected_failures_never_leave_a_publishable_base(): void
    {
        $cierre = CierreContable::factory()->create(['mes' => '2026-10-01']);
        (new CalcularCierreContableJob($cierre->id))->handle(app(CalcularCierreContable::class));
        $this->assertSame('fallido', $cierre->refresh()->estado);
        $this->assertStringContainsString('No hay movimientos', $cierre->error);
        $this->assertDatabaseCount('cierre_contable_detalles', 0);
        $pendiente = CierreContable::factory()->create();
        (new CalcularCierreContableJob($pendiente->id))->failed(new \RuntimeException('SQL interno que no debe mostrarse'));
        $this->assertSame('fallido', $pendiente->refresh()->estado);
        $this->assertStringNotContainsString('SQL interno', $pendiente->error);
    }

    public function test_publishing_requires_confirmation_and_an_old_revision_cannot_replace_a_newer_one(): void
    {
        $this->actingAs($this->actor());
        $primero = $this->preparar();
        $segundo = $this->preparar('168', 2);
        $this->post(route('contabilidad.cierre-contable.publicar', $segundo), ['confirmado' => false])->assertSessionHasErrors('confirmado');
        $this->publicar($segundo);
        $this->post(route('contabilidad.cierre-contable.publicar', $primero), ['confirmado' => true])->assertSessionHasErrors('confirmado');
        $this->assertNull($primero->refresh()->publicado_en);
        $this->assertNotNull($segundo->refresh()->publicado_en);
        $this->post(route('contabilidad.cierre-contable.publicar', $segundo), ['confirmado' => true])->assertSessionHasErrors('confirmado');
    }

    public function test_confirmed_zero_base_differs_from_an_agency_missing_from_the_snapshot(): void
    {
        $cierre = CierreContable::factory()->create(['estado' => 'publicado', 'publicado_en' => now()]);
        CierreContableDetalle::factory()->create(['cierre_contable_id' => $cierre->id, 'terminal' => '12', 'gasto_fijo' => 0, 'r20' => 0, 'total' => 0]);
        $reporte = ['diasEsperados' => 1, 'encargados' => [['id' => 1, 'total' => 0, 'ventas' => [], 'terminales' => [
            ['id' => 1, 'terminal' => '12', 'empresa' => 'Grupo Joselito', 'total' => 0, 'ventas' => []],
            ['id' => 2, 'terminal' => '13', 'empresa' => 'Grupo Joselito', 'total' => 0, 'ventas' => []],
        ]]]];
        $fecha = CarbonImmutable::parse('2026-11-30');
        $datos = app(MetasRentabilidadEncargados::class)->aplicar($reporte, [], $fecha, $fecha, 60);
        $this->assertTrue($datos['encargados'][0]['terminales'][0]['rentabilidad']['baseCompleta']);
        $this->assertEquals(0, $datos['encargados'][0]['terminales'][0]['rentabilidad']['metaDiaria']);
        $this->assertFalse($datos['encargados'][0]['terminales'][1]['rentabilidad']['baseCompleta']);
        $this->assertNull($datos['encargados'][0]['terminales'][1]['rentabilidad']['metaDiaria']);
    }

    public function test_published_close_feeds_both_the_real_bi_report_and_agency_detail_endpoints(): void
    {
        foreach (['2026_11_27_121812_create_zona_encargados_tables.php',
            '2026_11_27_145609_create_bi_encargado_precalculos_tables.php',
            '2026_11_27_180431_add_porcentaje_pago_to_bi_encargado_configuraciones.php',
            '2026_11_27_183202_add_product_distribution_to_bi_encargado_configuraciones.php',
            '2026_10_21_153703_create_bi_horarios_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        $agencia = \App\Models\Agencia::query()->where('empresa', 'Grupo Joselito')->firstOrFail();
        $encargado = \App\Models\ZonaEncargado::factory()->create(['empleado_id' => 1]);
        $encargado->agencias()->attach($agencia);
        $inactiva = \App\Models\Agencia::query()->create(['terminal' => '0099', 'empresa' => 'Grupo Joselito', 'estatus' => 0]);
        $encargado->agencias()->attach($inactiva);
        DB::table('centros_de_costo')->insert(['company_id' => '168', 'id_centro_costo' => 999, 'descripcion' => 'Inactiva', 'id_viejo' => '99']);
        DB::table('entradas_diario')->insert(['company_id' => '168', 'fecha' => '2026-11-15', 'id_centro_costo' => 999,
            'cuenta' => '7001', 'debito' => 9000, 'credito' => 0]);
        \App\Models\BiEncargadoConfiguracion::factory()->create(['id' => 1, 'porcentaje_pago' => 60,
            'porcentaje_tradicional' => 80, 'porcentaje_no_tradicional' => 20]);
        \App\Models\BiEncargadoDia::factory()->create(['fecha' => '2026-11-30', 'ventas' => ['12' => ['tradicional' => 160, 'no_tradicional' => 40]],
            'horarios' => [], 'con_ventas' => true, 'version_horarios' => app(\App\Services\Bi\PrecalculoEncargados::class)->versionHorarios()]);
        $this->actingAs($this->actor());
        $cierre = $this->preparar();
        $this->publicar($cierre);
        $this->assertSame(1, $cierre->terminales);
        DB::table('rentabilidad_agencia_r20')->update(['monto' => 5000]);
        DB::table('entradas_diario')->update(['debito' => 999999]);
        $this->getJson(route('bi.encargados', ['desde' => '2026-11-30', 'hasta' => '2026-11-30']))
            ->assertOk()->assertJsonCount(1, 'encargados.0.terminales')->assertJsonPath('baseGastos.cierres.0.id', $cierre->id)
            ->assertJsonPath('encargados.0.rentabilidad.metaDiaria', 125);
        foreach ([route('bi.encargados'), route('bi.encargados.detalle')] as $url) {
            $datos = $this->getJson($url.'?'.http_build_query(['desde' => '2026-11-30', 'hasta' => '2026-11-30',
                'encargado_id' => $encargado->id, 'agencia_id' => $agencia->id]))->assertOk()->assertJsonPath('estado', 'listo')
                ->assertJsonPath('baseGastos.mes', '2026-11')->assertJsonPath('baseGastos.cierres.0.id', $cierre->id)->json();
            $meta = $datos['rentabilidad'] ?? $datos['encargados'][0]['terminales'][0]['rentabilidad'];
            $this->assertEquals(1500, $meta['gastosFijos']);
            $this->assertEquals(125, $meta['metaDiaria']);
            $this->assertEquals(200, $meta['venta']);
            $this->assertEquals(100, $meta['productos']['tradicional']['metaDiaria']);
            $this->assertEquals(25, $meta['productos']['no_tradicional']['metaDiaria']);
            $this->assertSame(1, $meta['diasCumplidos']);
        }
        $this->getJson(route('bi.encargados.dia', ['parte' => 'meta', 'encargado_id' => $encargado->id]))
            ->assertOk()->assertJsonPath('baseGastos.mes', '2026-11')->assertJsonPath('baseGastos.cierres.0.id', $cierre->id)
            ->assertJsonPath('metaDiaria', 120.97);
        Schema::create('bi_venta_horas', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->unsignedTinyInteger('hora');
            $table->json('productos_terminales');
            $table->dateTime('capturado_en');
        });
        Schema::create('catalogo_juegos', function (Blueprint $table): void {
            $table->id();
            $table->string('producto_id');
            $table->string('tipo');
        });
        DB::table('catalogo_juegos')->insert([['producto_id' => '1', 'tipo' => 'Tradicional'], ['producto_id' => '2', 'tipo' => 'No tradicional']]);
        DB::table('bi_venta_horas')->insert(['fecha' => '2026-12-01', 'hora' => 9,
            'productos_terminales' => json_encode(['12' => ['1' => 160, '2' => 40]]), 'capturado_en' => '2026-12-01 09:00:00']);
        foreach ([route('bi.encargados'), route('bi.encargados.detalle')] as $url) {
            $datos = $this->getJson($url.'?'.http_build_query(['desde' => '2026-11-30', 'hasta' => '2026-12-01',
                'encargado_id' => $encargado->id, 'agencia_id' => $agencia->id, 'incluir_hoy' => 1]))
                ->assertOk()->assertJsonPath('baseGastos.cierres.0.id', $cierre->id)->json();
            $meta = $datos['rentabilidad'] ?? $datos['encargados'][0]['terminales'][0]['rentabilidad'];
            $this->assertEquals(1500, $meta['gastosFijos']);
            $this->assertEquals(400, $meta['venta']);
            $this->assertSame(1, $meta['diasCumplidos']);
            $this->assertSame(1, $meta['diasParciales']);
            $this->assertSame(0, $meta['diasIncumplidos']);
            if (isset($datos['rentabilidad'])) {
                $this->assertEquals(200, $meta['dias'][1]['venta']);
                $this->assertTrue($meta['dias'][1]['parcial']);
                $this->assertNull($meta['dias'][1]['cumple']);
            }
        }
        $this->getJson(route('bi.encargados.detalle', ['agencia_id' => $inactiva->id, 'encargado_id' => $encargado->id,
            'desde' => '2026-11-30', 'hasta' => '2026-11-30']))->assertNotFound();
    }
}
