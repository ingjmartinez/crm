<?php

namespace Tests\Feature;

use App\Models\ZonaEncargado;
use App\Services\Bi\ControlHorario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BiEncargadosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        CarbonImmutable::setTestNow('2026-11-27 12:00:00');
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
        $this->mock(ControlHorario::class)->shouldReceive('consultar')->andReturn([])->byDefault();
        $this->mock(\App\Services\Bi\PrecalculoEncargados::class)->shouldReceive('reporte')
            ->andReturnUsing(fn (array $filtros, \App\Services\Bi\RendimientoEncargados $rendimiento): array => $rendimiento->consultar($filtros));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_report_uses_independent_assignments_company_route_and_product_catalog(): void
    {
        $encargado = $this->encargado();
        $this->venta('00012', '1', 'no tradicional', 300);
        $this->venta('12', '2', 'no_tradicional', 100);
        $this->venta('12', '3', 'recarga', 50);
        $this->venta('13', '1', 'tradicional', 900);
        $this->venta('14', '1', 'tradicional', 800);
        $this->venta('15', '1', 'tradicional', 700);
        $this->venta('12', '1', 'tradicional', 2000, '2026-11-27');
        DB::table('catalogo_juegos')->insert(['producto_id' => '1', 'tipo' => 'Tradicional']);

        $this->getJson($this->url(['empresa' => 'A', 'ruta' => 'R1']))->assertOk()
            ->assertJsonCount(1, 'encargados')->assertJsonPath('encargados.0.id', $encargado->id)
            ->assertJsonCount(1, 'encargados.0.terminales')
            ->assertJsonPath('encargados.0.ventas.tradicional', 300)
            ->assertJsonPath('encargados.0.ventas.no_tradicional', 100)
            ->assertJsonMissingPath('encargados.0.ventas.recargas')
            ->assertJsonPath('encargados.0.total', 400)
            ->assertJsonPath('encargados.0.minimos.tradicional.porcentaje', null)
            ->assertJsonPath('encargados.0.horarios.porcentaje', null);
    }

    public function test_minimum_sales_evaluate_each_terminal_day_and_exclude_days_without_data(): void
    {
        $this->encargado();
        $this->venta('12', '1', 'tradicional', 300);
        DB::table('bi_venta_dias')->insert(['fecha' => '2026-11-25', 'registros' => 100]);
        $this->getJson($this->url(['desde' => '2026-11-24', 'empresa' => 'A', 'ruta' => 'R1',
            'minimo_tradicional' => 200, 'minimo_no_tradicional' => 0,
        ]))->assertOk()->assertJsonPath('diasEsperados', 3)->assertJsonPath('diasConDatos', 2)
            ->assertJsonPath('encargados.0.minimos.tradicional.evaluados', 2)
            ->assertJsonPath('encargados.0.minimos.tradicional.cumplen', 1)
            ->assertJsonPath('encargados.0.minimos.tradicional.porcentaje', 50)
            ->assertJsonPath('encargados.0.minimos.tradicional.brecha', 200)
            ->assertJsonPath('encargados.0.minimos.no_tradicional.cumplen', 2)
            ->assertJsonMissingPath('encargados.0.minimos.recargas');
    }

    public function test_targets_distinguish_actual_agencies_calendar_days_and_daily_failures(): void
    {
        $this->encargado();
        DB::table('agencias')->where('id', 2)->update(['empresa' => 'A', 'ruta' => 'R1']);
        $this->venta('12', '1', 'tradicional', 300, '2026-11-25');
        $this->venta('13', '1', 'tradicional', 250, '2026-11-26');

        $respuesta = $this->getJson($this->url(['desde' => '2026-11-24', 'empresa' => 'A', 'ruta' => 'R1', 'minimo_tradicional' => 100]))
            ->assertOk()->assertJsonCount(2, 'encargados.0.terminales')
            ->assertJsonPath('encargados.0.minimos.tradicional.metaDiaria', 200)
            ->assertJsonPath('encargados.0.minimos.tradicional.metaPeriodo', 600)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasCumplidos', 2)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasIncumplidos', 0)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasSinDatos', 1)
            ->assertJsonPath('encargados.0.minimos.tradicional.agenciasIncumplidas', 2)
            ->assertJsonPath('encargados.0.minimos.tradicional.faltante', 50)
            ->assertJsonPath('encargados.0.minimos.tradicional.avanceMeta', 91.7)
            ->assertJsonMissingPath('encargados.0.minimos.recargas');
        $terminales = collect($respuesta->json('encargados.0.terminales'))->keyBy('terminal');
        $tradicional = $terminales['0012']['minimos']['tradicional'];
        $this->assertEquals(300, $tradicional['metaPeriodo']);
        $this->assertEquals(100, $tradicional['avanceMeta']);
        $this->assertSame(1, $tradicional['diasCumplidos']);
        $this->assertSame(1, $tradicional['diasIncumplidos']);
        $this->assertSame(1, $tradicional['diasSinDatos']);
    }

    public function test_missing_sales_days_keep_the_period_target_without_marking_agencies_as_failed(): void
    {
        $this->encargado();
        $this->getJson($this->url(['desde' => '2026-11-24', 'empresa' => 'A', 'ruta' => 'R1', 'minimo_tradicional' => 100]))
            ->assertOk()->assertJsonPath('encargados.0.minimos.tradicional.metaPeriodo', 300)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasCumplidos', 0)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasIncumplidos', 0)
            ->assertJsonPath('encargados.0.minimos.tradicional.diasSinDatos', 3)
            ->assertJsonPath('encargados.0.minimos.tradicional.agenciasIncumplidas', 0)
            ->assertJsonPath('encargados.0.terminales.0.minimos.tradicional.diasIncumplidos', 0);
    }

    public function test_schedule_metrics_only_evaluate_complete_records_with_configured_schedules(): void
    {
        $this->encargado();
        $this->mock(ControlHorario::class)->shouldReceive('consultar')->once()->withArgs(fn (array $filters): bool => $filters['empresa'] === 'A' && $filters['ruta'] === 'R1' && ! isset($filters['zona'])
        )->andReturn([
            ['terminal' => '12', 'horario_tipo' => 'terminal', 'minutos_entrada' => -5, 'minutos_salida' => 0],
            ['terminal' => '12', 'horario_tipo' => 'empleado', 'minutos_entrada' => 10, 'minutos_salida' => -15],
            ['terminal' => '12', 'horario_tipo' => 'general', 'minutos_entrada' => 0, 'minutos_salida' => 0],
            ['terminal' => '12', 'horario_tipo' => 'terminal', 'minutos_entrada' => 0, 'minutos_salida' => null],
            ['terminal' => '99', 'horario_tipo' => 'terminal', 'minutos_entrada' => 0, 'minutos_salida' => 0],
        ]);
        $this->getJson($this->url(['empresa' => 'A', 'ruta' => 'R1']))->assertOk()
            ->assertJsonPath('encargados.0.horarios.evaluados', 2)
            ->assertJsonPath('encargados.0.horarios.cumplen', 1)
            ->assertJsonPath('encargados.0.horarios.porcentaje', 50)
            ->assertJsonPath('encargados.0.horarios.tardanzas', 1)
            ->assertJsonPath('encargados.0.horarios.cierresAnticipados', 1)
            ->assertJsonPath('encargados.0.horarios.sinHorario', 1);
    }

    public function test_empty_scope_and_today_only_do_not_query_operational_data(): void
    {
        $this->mock(ControlHorario::class)->shouldNotReceive('consultar');
        $this->getJson($this->url())->assertOk()->assertJsonCount(0, 'encargados');
        $this->encargado();
        $this->getJson($this->url(['empresa' => 'Sin empresa']))->assertOk()->assertJsonCount(0, 'encargados');
        $this->getJson($this->url(['desde' => '2026-11-27', 'hasta' => '2026-11-27']))
            ->assertOk()->assertJsonPath('diasEsperados', 0)->assertJsonPath('hasta', null);
    }

    public function test_selected_manager_limits_the_report_and_attendance_queries_to_their_terminals(): void
    {
        $primero = $this->encargado();
        $segundo = ZonaEncargado::factory()->create(['empleado_id' => 2]);
        $primero->agencias()->detach(2);
        $segundo->agencias()->sync([2]);
        $this->mock(ControlHorario::class)->shouldReceive('consultar')->once()
            ->withArgs(fn (array $filtros): bool => $filtros['terminales'] === ['13'])
            ->andReturn([]);
        $this->getJson($this->url(['encargado_id' => $segundo->id]))->assertOk()
            ->assertJsonCount(1, 'encargados')->assertJsonPath('encargados.0.id', $segundo->id)
            ->assertJsonCount(1, 'encargados.0.terminales');
        $this->getJson($this->url(['encargado_id' => 99999]))->assertUnprocessable()->assertJsonValidationErrors('encargado_id');
    }

    public function test_full_month_processes_one_day_at_a_time_without_accumulating_attendance_records(): void
    {
        $encargado = $this->encargado();
        $dias = [];
        $this->mock(ControlHorario::class)->shouldReceive('consultar')->times(31)
            ->andReturnUsing(function (array $filtros) use (&$dias): array {
                $this->assertSame($filtros['desde'], $filtros['hasta']);
                $this->assertSame(['12'], $filtros['terminales']);
                $dias[] = $filtros['desde'];

                return [['terminal' => '12', 'horario_tipo' => 'terminal', 'minutos_entrada' => -5, 'minutos_salida' => 0]];
            });
        $this->venta('12', '1', 'tradicional', 100, '2026-10-01');
        $this->venta('12', '1', 'tradicional', 200, '2026-10-31');
        $rangosVentas = [];
        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $consulta) use (&$rangosVentas): void {
            if (str_contains($consulta->sql, 'vt_usuarios_bet') && str_contains($consulta->sql, 'SUM(monto)')) {
                $rangosVentas[] = array_slice($consulta->bindings, 0, 2);
            }
        });
        $this->getJson($this->url(['desde' => '2026-10-01', 'hasta' => '2026-10-31',
            'encargado_id' => $encargado->id, 'empresa' => 'A', 'ruta' => 'R1',
        ]))->assertOk()->assertJsonPath('encargados.0.ventas.tradicional', 300)
            ->assertJsonPath('encargados.0.horarios.evaluados', 31)
            ->assertJsonPath('encargados.0.horarios.cumplen', 31);
        $this->assertCount(31, array_unique($dias));
        $this->assertCount(31, $rangosVentas);
        foreach ($rangosVentas as [$inicio, $fin]) {
            $this->assertSame(1, (int) CarbonImmutable::parse($inicio)->diffInDays(CarbonImmutable::parse($fin)));
        }
    }

    public function test_report_rejects_zone_filter_invalid_period_and_negative_minimum(): void
    {
        $this->getJson($this->url(['zona' => 'Norte']))->assertUnprocessable()->assertJsonValidationErrors('zona');
        $this->getJson($this->url(['minimo_recargas' => -1]))->assertUnprocessable()->assertJsonValidationErrors('minimo_recargas');
        $this->getJson($this->url(['desde' => '2026-11-27', 'hasta' => '2026-11-26']))->assertUnprocessable()->assertJsonValidationErrors('hasta');
    }

    public function test_endpoint_requires_authentication_and_bi_permission(): void
    {
        $route = Route::getRoutes()->getByName('bi.encargados');
        $this->assertContains(\App\Http\Middleware\EnsureViewPermission::class, $route->gatherMiddleware());
        $this->withMiddleware()->get($this->url())->assertRedirect(route('login'));
    }

    private function encargado(): ZonaEncargado
    {
        $encargado = ZonaEncargado::factory()->create(['empleado_id' => 1]);
        DB::table('agencias')->insert([
            ['id' => 1, 'terminal' => '0012', 'empresa' => 'A', 'ruta' => 'R1', 'estatus' => 1],
            ['id' => 2, 'terminal' => '13', 'empresa' => 'B', 'ruta' => 'R1', 'estatus' => 1],
            ['id' => 3, 'terminal' => '14', 'empresa' => 'A', 'ruta' => 'R2', 'estatus' => 1],
            ['id' => 4, 'terminal' => '15', 'empresa' => 'A', 'ruta' => 'R1', 'estatus' => 0],
        ]);
        $encargado->agencias()->sync([1, 2, 3, 4]);

        return $encargado;
    }

    private function venta(string $terminal, string $producto, string $tipo, float $monto, string $fecha = '2026-11-26'): void
    {
        DB::table('vt_usuarios_bet')->insert(['agencia_id' => $terminal, 'producto_id' => $producto,
            'tipo' => $tipo, 'monto' => $monto, 'fecha' => $fecha.' 15:00:00']);
    }

    /** @param array<string, mixed> $filtros */
    private function url(array $filtros = []): string
    {
        return route('bi.encargados', array_merge(['desde' => '2026-11-26', 'hasta' => '2026-11-26'], $filtros));
    }
}
