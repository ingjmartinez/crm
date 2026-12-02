<?php

namespace Tests\Feature;

use App\Jobs\PrecalcularEncargadosJob;
use App\Models\BiEncargadoConfiguracion;
use App\Models\BiEncargadoDia;
use App\Models\ZonaEncargado;
use App\Services\Bi\ControlHorario;
use App\Services\Bi\PrecalculoEncargados;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BiEncargadosPrecalculoTest extends TestCase
{
    public function test_today_uses_only_latest_hourly_accumulation_in_filtered_reports_and_daily_charts(): void
    {
        $encargado = $this->fixtures();
        $this->travelTo(CarbonImmutable::parse('2026-09-02 13:00:00'));
        $this->createHourlyTable();
        DB::table('catalogo_juegos')->insert([
            ['producto_id' => '1', 'tipo' => 'Tradicional'],
            ['producto_id' => '2', 'tipo' => 'No tradicional'],
            ['producto_id' => '3', 'tipo' => 'Recargas'],
        ]);
        $servicio = app(PrecalculoEncargados::class);
        $servicio->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        foreach ([9 => 100, 12 => 250] as $hora => $monto) {
            DB::table('bi_venta_horas')->insert(['fecha' => '2026-09-02', 'hora' => $hora,
                'productos_terminales' => json_encode(['00012' => ['1' => $monto, '2' => 50, '3' => 900], '13' => ['1' => 9000]]),
                'capturado_en' => '2026-09-02 '.$hora.':00:00']);
        }
        $filtros = ['desde' => '2026-09-01', 'hasta' => '2026-09-02', 'encargado_id' => $encargado->id, 'empresa' => 'A', 'ruta' => 'R1'];
        $this->getJson($this->url($filtros))->assertOk()->assertJsonPath('encargados.0.total', 6000)->assertJsonPath('parcial', false);
        $filtros['incluir_hoy'] = 1;
        $this->getJson($this->url($filtros))->assertOk()->assertJsonPath('parcial', true)
            ->assertJsonPath('encargados.0.total', 6300)->assertJsonPath('diasEsperados', 2)
            ->assertJsonPath('diasConDatos', 1)->assertJsonPath('diasParciales', 1)->assertJsonPath('diasSinDatos', 0)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasIncumplidos', 1)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasParciales', 1);
        $this->getJson(route('bi.encargados.detalle', ['agencia_id' => 1, ...$filtros]))->assertOk()
            ->assertJsonPath('productos.0.total_ventas', 6250)->assertJsonPath('productos.0.dias.1.venta', 250)
            ->assertJsonPath('productos.0.dias.1.parcial', true)->assertJsonPath('productos.0.dias.1.cumple', null)
            ->assertJsonPath('productos.1.dias.1.venta', 50);
        DB::table('bi_venta_horas')->where('hora', 12)->update(['productos_terminales' => json_encode(['12' => ['1' => 500, '2' => 80]])]);
        $this->getJson($this->url($filtros))->assertOk()->assertJsonPath('encargados.0.total', 6580);
        $this->getJson($this->url([...$filtros, 'empresa' => 'B']))->assertOk()->assertJsonCount(0, 'encargados');
        Queue::assertNothingPushed();
    }

    public function test_first_day_of_month_needs_no_closed_precalculation_and_missing_live_reading_remains_partial(): void
    {
        $encargado = $this->financialFixtures();
        $this->travelTo(CarbonImmutable::parse('2026-09-01 07:00:00'));
        $this->createHourlyTable();
        $filtros = ['desde' => '2026-09-01', 'hasta' => '2026-09-01', 'incluir_hoy' => 1, 'encargado_id' => $encargado->id];
        $this->getJson($this->url($filtros))->assertOk()->assertJsonPath('estado', 'listo')->assertJsonPath('diasEsperados', 1)
            ->assertJsonPath('diasParciales', 1)->assertJsonPath('diasSinDatos', 0)->assertJsonPath('lecturaHoyEn', null)
            ->assertJsonPath('encargados.0.total', 0)->assertJsonPath('encargados.0.rentabilidad.diasIncumplidos', 0)
            ->assertJsonPath('encargados.0.rentabilidad.diasParciales', 1)->assertJsonPath('encargados.0.rentabilidad.metaPeriodo', 5000);
        $this->getJson(route('bi.encargados.detalle', ['agencia_id' => 1, ...$filtros]))->assertOk()
            ->assertJsonPath('productos.0.dias.0.venta', null)->assertJsonPath('productos.0.dias.0.cumple', null)
            ->assertJsonPath('rentabilidad.dias.0.parcial', true)->assertJsonPath('rentabilidad.dias.0.venta', null);
        DB::table('catalogo_juegos')->insert(['producto_id' => '1', 'tipo' => 'Tradicional']);
        DB::table('bi_venta_horas')->insert(['fecha' => '2026-09-01', 'hora' => 7,
            'productos_terminales' => json_encode(['12' => ['1' => 7000]]), 'capturado_en' => '2026-09-01 07:00:00']);
        $this->getJson($this->url($filtros))->assertOk()->assertJsonPath('encargados.0.total', 7000)
            ->assertJsonPath('encargados.0.rentabilidad.venta', 7000)->assertJsonPath('encargados.0.rentabilidad.diasCumplidos', 0);
        $this->getJson(route('bi.encargados.detalle', ['agencia_id' => 1, ...$filtros]))->assertOk()
            ->assertJsonPath('rentabilidad.dias.0.venta', 7000)->assertJsonPath('rentabilidad.dias.0.cumple', null);
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('bi_encargado_dias', 0);
    }

    private function createHourlyTable(): void
    {
        Schema::create('bi_venta_horas', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->unsignedTinyInteger('hora');
            $table->json('productos_terminales')->nullable();
            $table->dateTime('capturado_en');
            $table->unique(['fecha', 'hora']);
        });
    }

    public function test_reports_and_details_read_daily_json_by_date_across_chunks(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 13:00:00'));
        $encargado = $this->financialFixtures();
        DB::table('entradas_diario')->insert([
            'id_viejo' => '0012', 'fecha' => '2026-11-01', 'cuenta' => '7001', 'debito' => 59000, 'credito' => 0,
        ]);
        foreach (range(27, 30) as $numero) {
            DB::table('vt_usuarios_bet')->insert([
                'agencia_id' => '12', 'producto_id' => '1', 'tipo' => 'tradicional',
                'monto' => ($numero - 26) * 1000, 'fecha' => '2026-11-'.$numero.' 12:00:00',
            ]);
        }
        $precalculo = app(PrecalculoEncargados::class);
        for ($fecha = CarbonImmutable::parse('2026-11-30'); $fecha->greaterThanOrEqualTo('2026-11-19'); $fecha = $fecha->subDay()) {
            $precalculo->generarDia($fecha);
        }
        DB::enableQueryLog();
        foreach (['2026-11-27' => 4, '2026-11-19' => 12] as $desde => $cantidad) {
            foreach ([[], ['encargado_id' => $encargado->id]] as $filtro) {
                $datos = $this->getJson($this->url(['desde' => $desde, 'hasta' => '2026-11-30', ...$filtro]))
                    ->assertOk()->assertJsonPath('estado', 'listo')->assertJsonPath('diasEsperados', $cantidad)
                    ->assertJsonPath('encargados.0.total', 10000)->json();
                $this->assertEquals($cantidad * 5000, $datos['encargados'][0]['rentabilidad']['metaPeriodo']);
            }
            $detalle = $this->getJson(route('bi.encargados.detalle', [
                'agencia_id' => 1, 'encargado_id' => $encargado->id, 'desde' => $desde, 'hasta' => '2026-11-30',
            ]))->assertOk()->assertJsonPath('estado', 'listo')->assertJsonPath('productos.0.total_ventas', 10000)->json();
            $this->assertEquals(10000, $detalle['rentabilidad']['venta']);
            $this->assertEquals($cantidad * 5000, $detalle['rentabilidad']['metaPeriodo']);
            $this->assertCount($cantidad, $detalle['rentabilidad']['dias']);
            $this->assertSame($desde, $detalle['rentabilidad']['dias'][0]['fecha']);
            $this->assertSame('2026-11-30', $detalle['rentabilidad']['dias'][$cantidad - 1]['fecha']);
        }
        $consultas = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $lecturas = $consultas->filter(fn (string $sql): bool => str_contains($sql, 'select * from "bi_encargado_dias"'));
        $this->assertCount(18, $lecturas);
        foreach ($lecturas as $sql) {
            $this->assertStringContainsString('order by "fecha" asc', $sql);
            $this->assertStringNotContainsString('order by "id"', $sql);
        }
        $this->assertTrue($lecturas->contains(fn (string $sql): bool => str_contains($sql, 'offset 10')));
        $this->assertFalse($consultas->contains(fn (string $sql): bool => str_contains($sql, 'vt_usuarios_bet')));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        CarbonImmutable::setTestNow('2026-11-27 12:00:00');
        Queue::fake();
        Schema::create('agencias', function (Blueprint $table): void {
            $table->id();
            $table->string('terminal');
            $table->string('agencia')->nullable();
            $table->string('nombre_agencia')->nullable();
            $table->string('empresa');
            $table->string('ruta');
            $table->integer('estatus')->default(1);
        });
        (require database_path('migrations/2026_11_27_121812_create_zona_encargados_tables.php'))->up();
        (require database_path('migrations/2026_11_27_145609_create_bi_encargado_precalculos_tables.php'))->up();
        (require database_path('migrations/2026_10_21_153703_create_bi_horarios_table.php'))->up();
        Schema::create('vt_usuarios_bet', function (Blueprint $table): void {
            $table->id();
            $table->string('agencia_id');
            $table->string('producto_id');
            $table->string('tipo');
            $table->decimal('monto', 18, 2);
            $table->dateTime('fecha');
        });
        Schema::create('catalogo_juegos', function (Blueprint $table): void {
            $table->id();
            $table->string('producto_id');
            $table->string('tipo');
        });
        Schema::create('bi_venta_dias', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->integer('registros');
        });
        BiEncargadoConfiguracion::factory()->create(['id' => 1]);
        $this->mock(ControlHorario::class)->shouldReceive('consultar')->andReturn([])->byDefault();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_ready_reports_read_precalculated_data_and_shared_minimums_without_scanning_transactions(): void
    {
        $encargado = $this->fixtures();
        $precalculo = app(PrecalculoEncargados::class);
        $precalculo->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas): void {
            $consultas[] = $consulta->sql;
        });
        $this->getJson($this->url(['encargado_id' => $encargado->id, 'minimo_tradicional' => 1]))
            ->assertOk()->assertJsonPath('estado', 'listo')
            ->assertJsonPath('minimos.tradicional', 7000)
            ->assertJsonPath('encargados.0.ventas.tradicional', 14000)
            ->assertJsonPath('encargados.0.minimos.tradicional.metaPeriodo', 14000)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasCumplidos', 1)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasIncumplidos', 1);
        $this->assertFalse(collect($consultas)->contains(fn (string $sql): bool => str_contains($sql, 'vt_usuarios_bet') || str_contains($sql, 'asistencias_bet')));
        Queue::assertNothingPushed();
    }

    public function test_streaming_precalculated_days_produces_the_same_metrics_as_source_calculations(): void
    {
        $this->fixtures();
        $filtros = ['desde' => '2026-09-01', 'hasta' => '2026-09-02',
            'minimo_tradicional' => 7000, 'minimo_no_tradicional' => 3500, 'minimo_recargas' => 1000];
        $rendimiento = app(\App\Services\Bi\RendimientoEncargados::class);
        $directo = $rendimiento->consultar($filtros);
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $preparado = $rendimiento->consultar($filtros, BiEncargadoDia::query()->lazyById(1));
        $this->assertEquals($directo, $preparado);
    }

    public function test_saved_minimums_are_shared_and_change_targets_without_rebuilding_daily_data(): void
    {
        $this->fixtures();
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $antes = BiEncargadoDia::query()->toBase()->pluck('calculado_en', 'fecha')->toArray();
        $this->postJson(route('bi.encargados.minimos'), ['tradicional' => 9000, 'no_tradicional' => 4000, 'recargas' => 1500])
            ->assertOk()->assertJsonPath('minimos.tradicional', 9000);
        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('minimos.tradicional', 9000)
            ->assertJsonPath('encargados.0.minimos.tradicional.metaPeriodo', 18000)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasCumplidos', 0);
        $this->assertSame($antes, BiEncargadoDia::query()->toBase()->pluck('calculado_en', 'fecha')->toArray());
        $this->assertDatabaseHas('bi_encargado_configuraciones', ['id' => 1, 'tradicional' => 9000]);
    }

    public function test_missing_days_are_queued_without_generating_a_report_in_the_web_request(): void
    {
        $this->mock(ControlHorario::class)->shouldNotReceive('consultar');
        $this->getJson($this->url())->assertStatus(202)->assertJsonPath('estado', 'preparando')
            ->assertJsonPath('minimos.recargas', 1000);
        $this->assertDatabaseCount('bi_encargado_dias', 0);
        Queue::assertPushed(PrecalcularEncargadosJob::class, fn ($job): bool => $job->desde === '2026-09-01' && $job->hasta === '2026-09-02' && $job->queue === 'bi-encargados');
    }

    public function test_new_assignments_use_existing_daily_facts_without_recalculation(): void
    {
        $encargado = $this->fixtures();
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $encargado->agencias()->sync([2]);
        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('encargados.0.terminales.0.terminal', '0013')
            ->assertJsonPath('encargados.0.ventas.tradicional', 1000);
        Queue::assertNothingPushed();
    }

    public function test_changed_schedule_marks_old_daily_data_for_background_refresh(): void
    {
        $this->fixtures();
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        \App\Models\BiHorario::query()->create(['tipo' => 'terminal', 'terminal' => '12', 'clave' => 'terminal::12', 'entrada' => '08:00', 'salida' => '17:00']);
        $this->getJson($this->url())->assertStatus(202)->assertJsonPath('estado', 'preparando');
        Queue::assertPushed(PrecalcularEncargadosJob::class);
    }

    public function test_scheduled_command_is_idempotent_and_runs_at_0530_local_time(): void
    {
        $this->fixtures();
        $this->artisan('bi:precalcular-encargados', ['--desde' => '2026-09-01', '--hasta' => '2026-09-02'])->assertSuccessful();
        $this->artisan('bi:precalcular-encargados', ['--desde' => '2026-09-01', '--hasta' => '2026-09-02'])->assertSuccessful();
        $this->assertDatabaseCount('bi_encargado_dias', 2);
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command ?? '', 'bi:precalcular-encargados'));
        $this->assertNotNull($event);
        $this->assertSame('30 5 * * *', $event->expression);
        $this->assertSame('America/Santo_Domingo', $event->timezone);
        $this->assertFalse($event->runsInEnvironment('local'));
        $this->assertFalse($event->runsInEnvironment('testing'));
        $this->assertTrue($event->runsInEnvironment('production'));
        $worker = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command ?? '', 'queue:work bi-encargados'));
        $this->assertNotNull($worker);
        $this->assertFalse($worker->runsInEnvironment('local'));
        $this->assertTrue($worker->runsInEnvironment('production'));
        $this->artisan('bi:precalcular-encargados', ['--desde' => '2026-09-02'])->assertFailed();
    }

    public function test_daily_modal_reads_precalculated_sales_shared_goals_and_missing_data_states(): void
    {
        $encargado = $this->fixtures();
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-03'));
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas): void {
            $consultas[] = $consulta->sql;
        });
        $this->getJson(route('bi.encargados.detalle', ['desde' => '2026-09-01', 'hasta' => '2026-09-03',
            'agencia_id' => 1, 'encargado_id' => $encargado->id, 'empresa' => 'A', 'ruta' => 'R1', 'minimo_tradicional' => 1]))
            ->assertOk()->assertJsonPath('agencia.terminal', '0012')->assertJsonCount(2, 'productos')
            ->assertJsonPath('productos.0.meta_diaria', 7000)
            ->assertJsonPath('productos.0.ventas', [6000, 8000, null])
            ->assertJsonPath('productos.0.dias_cumplidos', 1)
            ->assertJsonPath('productos.0.dias_no_cumplidos', 1)
            ->assertJsonPath('productos.0.dias_sin_datos', 1)
            ->assertJsonPath('productos.0.dias.2.cumple', null)
            ->assertJsonPath('productos.1.dias.0.venta', 0)
            ->assertJsonPath('productos.1.dias.0.cumple', false);
        $this->assertFalse(collect($consultas)->contains(fn (string $sql): bool => str_contains($sql, 'vt_usuarios_bet') || str_contains($sql, 'asistencias_bet')));
    }

    public function test_table_and_modal_agree_on_daily_compliance_for_each_product(): void
    {
        $encargado = $this->fixtures();
        DB::table('vt_usuarios_bet')->insert([
            ['agencia_id' => '12', 'producto_id' => '2', 'tipo' => 'no tradicional', 'monto' => 4000, 'fecha' => '2026-09-01 12:00:00'],
            ['agencia_id' => '12', 'producto_id' => '2', 'tipo' => 'no tradicional', 'monto' => 4000, 'fecha' => '2026-09-02 12:00:00'],
            ['agencia_id' => '12', 'producto_id' => '3', 'tipo' => 'recargas', 'monto' => 500, 'fecha' => '2026-09-01 12:00:00'],
        ]);
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $tabla = $this->getJson($this->url())->assertOk()->json('encargados.0.terminales.0');
        $modal = $this->getJson(route('bi.encargados.detalle', ['desde' => '2026-09-01', 'hasta' => '2026-09-02',
            'agencia_id' => 1, 'encargado_id' => $encargado->id]))->assertOk()->json('productos');
        $esperados = ['tradicional' => 1, 'no_tradicional' => 2, 'recargas' => 0];
        $this->assertSame(['tradicional', 'no_tradicional'], array_column($modal, 'key'));
        $this->assertArrayNotHasKey('recargas', $tabla['ventas']);
        $this->assertEquals(22000, $tabla['total']);
        $this->assertEquals(500, BiEncargadoDia::query()->where('fecha', '2026-09-01')->firstOrFail()->ventas['12']['recargas']);
        foreach ($modal as $producto) {
            $indicador = $tabla['minimos'][$producto['key']];
            $this->assertSame($esperados[$producto['key']], $indicador['diasCumplidos']);
            $this->assertSame($indicador['diasCumplidos'], $producto['dias_cumplidos']);
            $this->assertSame($indicador['diasIncumplidos'], $producto['dias_no_cumplidos']);
            $this->assertSame($indicador['diasSinDatos'], $producto['dias_sin_datos']);
        }
    }

    public function test_daily_modal_rejects_agencies_outside_manager_company_and_route(): void
    {
        $encargado = $this->fixtures();
        $filtros = ['desde' => '2026-09-01', 'hasta' => '2026-09-02', 'agencia_id' => 1, 'encargado_id' => $encargado->id];
        $this->getJson(route('bi.encargados.detalle', [...$filtros, 'empresa' => 'B']))->assertNotFound();
        $this->getJson(route('bi.encargados.detalle', [...$filtros, 'ruta' => 'R2']))->assertNotFound();
        $this->getJson(route('bi.encargados.detalle', [...$filtros, 'agencia_id' => 2]))->assertNotFound();
        $otro = ZonaEncargado::factory()->create(['empleado_id' => 2]);
        $this->getJson(route('bi.encargados.detalle', [...$filtros, 'encargado_id' => $otro->id]))->assertNotFound();
    }

    public function test_daily_modal_queues_missing_period_without_reading_raw_sales(): void
    {
        $encargado = $this->fixtures();
        $this->mock(ControlHorario::class)->shouldNotReceive('consultar');
        $this->getJson(route('bi.encargados.detalle', ['desde' => '2026-09-01', 'hasta' => '2026-09-02',
            'agencia_id' => 1, 'encargado_id' => $encargado->id]))->assertStatus(202)->assertJsonPath('estado', 'preparando');
        Queue::assertPushed(PrecalcularEncargadosJob::class);
    }

    public function test_minimums_validate_amounts_and_seed_does_not_overwrite_saved_settings(): void
    {
        $this->postJson(route('bi.encargados.minimos'), ['tradicional' => -1, 'no_tradicional' => 3500, 'recargas' => 1000])
            ->assertUnprocessable()->assertJsonValidationErrors('tradicional');
        BiEncargadoConfiguracion::query()->findOrFail(1)->update(['tradicional' => 8000]);
        $this->seed(\Database\Seeders\BiEncargadoConfiguracionSeeder::class);
        $this->assertEquals(8000, BiEncargadoConfiguracion::minimosCompartidos()['tradicional']);
    }

    public function test_local_pending_report_and_detail_do_not_queue_or_claim_background_work(): void
    {
        $this->app->instance('env', 'local');
        $encargado = $this->fixtures();
        $this->mock(ControlHorario::class)->shouldNotReceive('consultar');

        $this->getJson($this->url())->assertOk()->assertJsonPath('estado', 'pendiente_manual')
            ->assertJsonPath('minimos.tradicional', 7000)
            ->assertJsonMissingPath('encargados');
        $this->getJson(route('bi.encargados.detalle', ['desde' => '2026-09-01', 'hasta' => '2026-09-02',
            'agencia_id' => 1, 'encargado_id' => $encargado->id]))
            ->assertOk()->assertJsonPath('estado', 'pendiente_manual');
        Queue::assertNothingPushed();
    }

    public function test_local_prepared_reports_remain_available_without_a_queue_worker(): void
    {
        $this->app->instance('env', 'local');
        $this->fixtures();
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));

        $this->getJson($this->url())->assertOk()->assertJsonPath('estado', 'listo')
            ->assertJsonPath('encargados.0.ventas.tradicional', 14000);
        Queue::assertNothingPushed();
    }

    public function test_local_recalculate_september_prepares_the_report_without_general_bi_summaries(): void
    {
        $this->app->instance('env', 'local');
        $this->fixtures();
        $this->mock(\App\Services\Bi\ResumirVentasDia::class)->shouldNotReceive('resumir');
        $this->mock(\App\Services\Bi\ResumirPremiosDia::class)->shouldNotReceive('resumir');

        $this->post(route('bi.recalcular'), ['desde' => '2026-09-01', 'hasta' => '2026-09-30', 'vista' => 'encargados'])
            ->assertRedirect(route('bi.index', ['desde' => '2026-09-01', 'hasta' => '2026-09-30']));

        $this->assertDatabaseCount('bi_encargado_dias', 30);
        $this->getJson($this->url(['hasta' => '2026-09-30']))->assertOk()
            ->assertJsonPath('estado', 'listo')->assertJsonPath('diasEsperados', 30)
            ->assertJsonPath('encargados.0.ventas.tradicional', 14000);
        Queue::assertNothingPushed();
    }

    public function test_failed_local_recalculation_keeps_the_previous_report_available(): void
    {
        $this->app->instance('env', 'local');
        $this->fixtures();
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $this->mock(PrecalculoEncargados::class)->shouldReceive('generarRango')->once()
            ->andThrow(new \RuntimeException('Fallo de actualización'));

        $this->post(route('bi.recalcular'), ['desde' => '2026-09-01', 'hasta' => '2026-09-02', 'vista' => 'encargados'])
            ->assertStatus(500);

        $this->app->forgetInstance(PrecalculoEncargados::class);
        $this->getJson($this->url())->assertOk()->assertJsonPath('estado', 'listo');
        Queue::assertNothingPushed();
    }

    public function test_saving_active_minimums_preserves_the_disabled_recargas_setting(): void
    {
        $this->postJson(route('bi.encargados.minimos'), ['tradicional' => 8000, 'no_tradicional' => 2000])
            ->assertOk()->assertJsonPath('minimos.tradicional', 8000);
        $this->assertDatabaseHas('bi_encargado_configuraciones', [
            'id' => 1, 'tradicional' => 8000, 'no_tradicional' => 2000, 'recargas' => 1000,
        ]);
    }

    public function test_payment_scenarios_use_v2_fixed_expenses_and_joint_daily_sales(): void
    {
        $encargado = $this->financialFixtures();
        DB::table('vt_usuarios_bet')->where('agencia_id', '12')->where('fecha', '2026-09-01 12:00:00')->update(['monto' => 4000]);
        DB::table('vt_usuarios_bet')->insert([
            ['agencia_id' => '12', 'producto_id' => '2', 'tipo' => 'no tradicional', 'monto' => 2000, 'fecha' => '2026-09-01 12:00:00'],
            ['agencia_id' => '12', 'producto_id' => '3', 'tipo' => 'recargas', 'monto' => 999999, 'fecha' => '2026-09-01 12:00:00'],
        ]);
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-30'));
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas): void {
            $consultas[] = $consulta->sql;
        });
        foreach ([60 => [150000, 2], 70 => [200000, 1], 80 => [300000, 0]] as $pago => [$metaMensual, $cumplidos]) {
            $this->postJson(route('bi.encargados.minimos'), ['porcentaje_pago' => $pago])->assertOk()->assertJsonPath('porcentajePago', $pago);
            $datos = $this->getJson($this->url(['hasta' => '2026-09-30']))->assertOk()->assertJsonPath('evaluacion', 'rentabilidad')->json();
            $agencia = $datos['encargados'][0]['terminales'][0];
            $this->assertEquals(60000, $agencia['rentabilidad']['gastosFijos']);
            $this->assertEqualsWithDelta($metaMensual, $agencia['rentabilidad']['metaPeriodo'], 0.00001);
            $this->assertEqualsWithDelta($metaMensual / 30, $agencia['rentabilidad']['metaDiaria'], 0.00001);
            $this->assertEquals(14000, $agencia['rentabilidad']['venta']);
            $this->assertSame($cumplidos, $agencia['rentabilidad']['diasCumplidos']);
            $this->assertSame(2 - $cumplidos, $agencia['rentabilidad']['diasIncumplidos']);
            $this->assertSame(28, $agencia['rentabilidad']['diasSinDatos']);
            $modal = $this->getJson(route('bi.encargados.detalle', ['agencia_id' => 1, 'encargado_id' => $encargado->id,
                'desde' => '2026-09-01', 'hasta' => '2026-09-30']))->assertOk()->json();
            $this->assertSame($cumplidos, $modal['rentabilidad']['diasCumplidos']);
            $this->assertEquals($agencia['rentabilidad']['metaPeriodo'], $modal['rentabilidad']['metaPeriodo']);
            $this->assertNull($modal['productos'][0]['meta_diaria']);
        }
        $this->assertFalse(collect($consultas)->contains(fn (string $sql): bool => str_contains($sql, 'vt_usuarios_bet')));
        $this->postJson(route('bi.encargados.minimos'), ['porcentaje_pago' => 90])->assertUnprocessable()->assertJsonValidationErrors('porcentaje_pago');
        Queue::assertNothingPushed();
    }

    public function test_payment_targets_prorate_selected_days_and_do_not_evaluate_missing_expenses(): void
    {
        $this->financialFixtures();
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $meta = $this->getJson($this->url())->assertOk()->json('encargados.0.rentabilidad');
        $this->assertEquals(60000, $meta['gastosFijos']);
        $this->assertEqualsWithDelta(10000, $meta['metaPeriodo'], 0.00001);
        DB::table('entradas_diario')->delete();
        DB::table('rentabilidad_agencia_r20')->delete();
        $meta = $this->getJson($this->url())->assertOk()->json('encargados.0.terminales.0.rentabilidad');
        $this->assertFalse($meta['baseCompleta']);
        $this->assertNull($meta['metaPeriodo']);
        $this->assertNull($meta['avanceMeta']);
        $this->assertSame(0, $meta['diasCumplidos']);
        $this->assertSame(0, $meta['diasIncumplidos']);
        $this->assertSame(2, $meta['diasSinGastos']);
    }

    public function test_payment_targets_handle_leap_years_and_different_monthly_expenses(): void
    {
        $this->financialFixtures();
        DB::table('entradas_diario')->insert([
            ['id_viejo' => '0012', 'fecha' => '2024-02-01', 'cuenta' => '7001', 'debito' => 59000, 'credito' => 0],
            ['id_viejo' => '0012', 'fecha' => '2026-10-01', 'cuenta' => '7001', 'debito' => 123000, 'credito' => 0],
        ]);
        $version = app(PrecalculoEncargados::class)->versionHorarios();
        foreach (['2024-02-28', '2024-02-29', '2026-09-30', '2026-10-01'] as $fecha) {
            BiEncargadoDia::factory()->create(['fecha' => $fecha, 'ventas' => ['12' => ['tradicional' => 10000]],
                'horarios' => [], 'con_ventas' => true, 'version_horarios' => $version]);
        }
        $meta = $this->getJson($this->url(['desde' => '2024-02-28', 'hasta' => '2024-02-29']))->assertOk()->json('encargados.0.rentabilidad');
        $this->assertEqualsWithDelta(150000 / 29 * 2, $meta['metaPeriodo'], 0.00001);
        $meta = $this->getJson($this->url(['desde' => '2026-09-30', 'hasta' => '2026-10-01']))->assertOk()->json('encargados.0.rentabilidad');
        $this->assertEqualsWithDelta(5000 + 124000 / 0.4 / 31, $meta['metaPeriodo'], 0.00001);
        $this->assertSame(2, $meta['diasCumplidos']);
    }

    public function test_manager_payment_days_use_sum_of_agency_targets_instead_of_sum_of_passed_days(): void
    {
        $encargado = $this->financialFixtures();
        $encargado->agencias()->sync([1, 2]);
        DB::table('entradas_diario')->insert(['id_viejo' => '0013', 'fecha' => '2026-09-01', 'cuenta' => '7001', 'debito' => 29000, 'credito' => 0]);
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $meta = $this->getJson($this->url())->assertOk()->json('encargados.0.rentabilidad');
        $this->assertEqualsWithDelta(7500, $meta['metaDiaria'], 0.00001);
        $this->assertSame(1, $meta['diasCumplidos']);
        $this->assertSame(1, $meta['diasIncumplidos']);
        $this->assertSame(1, $meta['agenciasIncumplidas']);
        $this->getJson($this->url(['empresa' => 'B', 'ruta' => 'R2']))->assertOk()
            ->assertJsonCount(1, 'encargados.0.terminales')->assertJsonPath('encargados.0.terminales.0.terminal', '0013')
            ->assertJsonPath('encargados.0.rentabilidad.gastosFijos', 30000);
    }

    public function test_product_allocation_requires_each_quota_and_matches_daily_modal(): void
    {
        $encargado = $this->financialFixtures();
        (require database_path('migrations/2026_11_27_183202_add_product_distribution_to_bi_encargado_configuraciones.php'))->up();
        DB::table('entradas_diario')->where('cuenta', '7001')->update(['debito' => 119000]);
        DB::table('vt_usuarios_bet')->where('agencia_id', '12')->where('fecha', '2026-09-01 12:00:00')->update(['monto' => 10000]);
        DB::table('vt_usuarios_bet')->where('agencia_id', '12')->where('fecha', '2026-09-02 12:00:00')->update(['monto' => 8999]);
        DB::table('vt_usuarios_bet')->insert([
            ['agencia_id' => '12', 'producto_id' => '2', 'tipo' => 'no tradicional', 'monto' => 1001, 'fecha' => '2026-09-02 12:00:00'],
            ['agencia_id' => '12', 'producto_id' => '1', 'tipo' => 'tradicional', 'monto' => 9000, 'fecha' => '2026-09-03 12:00:00'],
            ['agencia_id' => '12', 'producto_id' => '2', 'tipo' => 'no tradicional', 'monto' => 1000, 'fecha' => '2026-09-03 12:00:00'],
            ['agencia_id' => '12', 'producto_id' => '3', 'tipo' => 'recargas', 'monto' => 99999, 'fecha' => '2026-09-01 12:00:00'],
        ]);
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-03'));
        $calculados = BiEncargadoDia::query()->toBase()->pluck('calculado_en', 'fecha')->toArray();
        $this->postJson(route('bi.encargados.minimos'), ['porcentaje_pago' => 60, 'porcentaje_tradicional' => 90, 'porcentaje_no_tradicional' => 10])
            ->assertOk()->assertJsonPath('distribucion.tradicional', 90)->assertJsonPath('distribucion.no_tradicional', 10);
        $datos = $this->getJson($this->url(['hasta' => '2026-09-03']))->assertOk()->json();
        $meta = $datos['encargados'][0]['terminales'][0]['rentabilidad'];
        $this->assertEqualsWithDelta(10000, $meta['metaDiaria'], 0.000001);
        $this->assertEqualsWithDelta(9000, $meta['productos']['tradicional']['metaDiaria'], 0.000001);
        $this->assertEqualsWithDelta(1000, $meta['productos']['no_tradicional']['metaDiaria'], 0.000001);
        $this->assertSame(1, $meta['diasCumplidos']);
        $this->assertSame(2, $meta['diasIncumplidos']);
        $this->assertSame(2, $meta['productos']['tradicional']['diasCumplidos']);
        $this->assertSame(2, $meta['productos']['no_tradicional']['diasCumplidos']);
        $this->assertEqualsWithDelta(999, $meta['faltante'], 0.00001);
        $this->assertEqualsWithDelta(96.67, $meta['avanceMeta'], 0.00001);
        $this->assertSame(1, $datos['encargados'][0]['rentabilidad']['diasCumplidos']);
        $this->assertEqualsWithDelta(9000, $datos['encargados'][0]['rentabilidad']['productos']['tradicional']['metaDiaria'], 0.000001);
        $modal = $this->getJson(route('bi.encargados.detalle', ['agencia_id' => 1, 'encargado_id' => $encargado->id,
            'desde' => '2026-09-01', 'hasta' => '2026-09-03']))->assertOk()->json();
        $this->assertSame([false, false, true], array_column($modal['rentabilidad']['dias'], 'cumple'));
        $this->assertSame([true, false, true], array_column($modal['productos'][0]['dias'], 'cumple'));
        $this->assertSame([false, true, true], array_column($modal['productos'][1]['dias'], 'cumple'));
        $this->assertEquals($meta['productos'], $modal['rentabilidad']['productos']);
        $this->assertSame($calculados, BiEncargadoDia::query()->toBase()->pluck('calculado_en', 'fecha')->toArray());
        $this->assertDatabaseHas('bi_encargado_configuraciones', ['id' => 1, 'porcentaje_tradicional' => 90, 'porcentaje_no_tradicional' => 10, 'recargas' => 1000]);
    }

    public function test_allocation_accepts_only_steps_of_ten_and_keeps_zero_quotas(): void
    {
        $this->financialFixtures();
        (require database_path('migrations/2026_11_27_183202_add_product_distribution_to_bi_encargado_configuraciones.php'))->up();
        foreach ([[90, 20], [90, 5], [0, 0], [-1, 101], [33.333, 66.667], [33.33, 66.67], [85, 15], [95, 5]] as [$tradicional, $noTradicional]) {
            $this->postJson(route('bi.encargados.minimos'), ['porcentaje_pago' => 60,
                'porcentaje_tradicional' => $tradicional, 'porcentaje_no_tradicional' => $noTradicional])->assertUnprocessable();
        }
        $this->postJson(route('bi.encargados.minimos'), ['porcentaje_pago' => 60, 'porcentaje_tradicional' => 90])
            ->assertUnprocessable()->assertJsonValidationErrors('porcentaje_no_tradicional');
        app(PrecalculoEncargados::class)->generarRango(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        $this->postJson(route('bi.encargados.minimos'), ['porcentaje_pago' => 60, 'porcentaje_tradicional' => 100, 'porcentaje_no_tradicional' => 0])->assertOk();
        $meta = $this->getJson($this->url())->assertOk()->json('encargados.0.terminales.0.rentabilidad');
        $this->assertSame(2, $meta['diasCumplidos']);
        $this->assertFalse($meta['productos']['no_tradicional']['exigible']);
        $this->assertSame(0, $meta['productos']['no_tradicional']['diasIncumplidos']);
        foreach (range(0, 100, 10) as $tradicional) {
            $this->postJson(route('bi.encargados.minimos'), ['porcentaje_pago' => 60, 'porcentaje_tradicional' => $tradicional, 'porcentaje_no_tradicional' => 100 - $tradicional])
                ->assertOk()->assertJsonPath('distribucion.tradicional', $tradicional)->assertJsonPath('distribucion.no_tradicional', 100 - $tradicional);
        }
        $this->postJson(route('bi.encargados.minimos'), ['porcentaje_pago' => 60, 'porcentaje_tradicional' => 40, 'porcentaje_no_tradicional' => 60])->assertOk();
        $meta = $this->getJson($this->url())->assertOk()->json('encargados.0.terminales.0.rentabilidad');
        $this->assertEqualsWithDelta(2000, $meta['productos']['tradicional']['metaDiaria'], 0.000001);
        $this->assertEqualsWithDelta(3000, $meta['productos']['no_tradicional']['metaDiaria'], 0.000001);
    }

    private function financialFixtures(): ZonaEncargado
    {
        $this->mock(\App\Services\Bi\BasesGastosCierre::class)->shouldReceive('consultar')
            ->andReturnUsing(function ($agencias, $desde, $hasta): array {
                $gastos = app(\App\Services\GastosRentabilidadAgencia::class);
                $r20 = $gastos->r20Global();
                $bases = [];
                for ($mes = $desde->startOfMonth(); $mes->lessThanOrEqualTo($hasta); $mes = $mes->addMonth()) {
                    $filas = $gastos->consultar($agencias->pluck('terminal'), $mes, $mes->endOfMonth(), true);
                    foreach ($agencias as $agencia) {
                        $importe = (float) ($filas->get($agencia['terminal'])['gastos_fijos'] ?? 0) + $r20;
                        if ($importe > 0) {
                            $bases[$agencia['id']][$mes->format('Y-m')] = $importe;
                        }
                    }
                }

                return ['bases' => $bases, 'referencia' => null];
            });
        (require database_path('migrations/2026_11_27_180431_add_porcentaje_pago_to_bi_encargado_configuraciones.php'))->up();
        $encargado = $this->fixtures();
        Schema::create('clasificacion_cuentas', function (Blueprint $table): void {
            $table->id();
            $table->string('cuenta');
            $table->string('clasificacion')->nullable();
            $table->boolean('activo');
        });
        Schema::create('cuentas_contables', function (Blueprint $table): void {
            $table->id();
            $table->string('cuenta');
            $table->string('tipo');
        });
        Schema::create('entradas_diario', function (Blueprint $table): void {
            $table->id();
            $table->string('id_viejo');
            $table->date('fecha');
            $table->string('cuenta');
            $table->decimal('debito', 18, 2);
            $table->decimal('credito', 18, 2);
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
        DB::table('entradas_diario')->insert([
            ['id_viejo' => '0012', 'fecha' => '2026-09-01', 'cuenta' => '7001', 'debito' => 59000, 'credito' => 0],
            ['id_viejo' => '0012', 'fecha' => '2026-09-01', 'cuenta' => '7002', 'debito' => 9000, 'credito' => 0],
            ['id_viejo' => '0012', 'fecha' => '2026-09-01', 'cuenta' => '7003', 'debito' => 20000, 'credito' => 0],
        ]);
        DB::table('rentabilidad_agencia_r20')->insert(['terminal' => '*', 'mes' => 'GLOBAL', 'monto' => 1000]);
        BiEncargadoConfiguracion::query()->findOrFail(1)->update(['porcentaje_pago' => 60]);

        return $encargado;
    }

    private function fixtures(): ZonaEncargado
    {
        DB::table('agencias')->insert([
            ['id' => 1, 'terminal' => '0012', 'empresa' => 'A', 'ruta' => 'R1'],
            ['id' => 2, 'terminal' => '0013', 'empresa' => 'B', 'ruta' => 'R2'],
        ]);
        DB::table('vt_usuarios_bet')->insert([
            ['agencia_id' => '12', 'producto_id' => '1', 'tipo' => 'tradicional', 'monto' => 6000, 'fecha' => '2026-09-01 12:00:00'],
            ['agencia_id' => '12', 'producto_id' => '1', 'tipo' => 'tradicional', 'monto' => 8000, 'fecha' => '2026-09-02 12:00:00'],
            ['agencia_id' => '13', 'producto_id' => '1', 'tipo' => 'tradicional', 'monto' => 1000, 'fecha' => '2026-09-01 12:00:00'],
        ]);
        $encargado = ZonaEncargado::factory()->create(['empleado_id' => 1]);
        $encargado->agencias()->sync([1]);

        return $encargado;
    }

    private function url(array $filtros = []): string
    {
        return route('bi.encargados', ['desde' => '2026-09-01', 'hasta' => '2026-09-02', ...$filtros]);
    }
}
