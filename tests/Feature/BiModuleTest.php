<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureViewPermission;
use App\Http\Middleware\ExpireInactiveSession;
use App\Http\Middleware\PreventDeletionForAdmin2;
use App\Models\Agencia;
use App\Models\BiVentaHora;
use App\Models\BiVentaSnapshot;
use App\Models\User;
use App\Services\Bi\AgenciaTerminalCatalogo;
use App\Services\Bi\ResumenZonaBi;
use App\Services\Bi\ResumirPremiosDia;
use App\Services\Bi\ResumirVentasDia;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BiModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_10_01_123543_create_bi_limite_productos_table.php'))->up();

        Schema::create('agencias', function (Blueprint $table): void {
            $table->id();
            $table->string('terminal')->nullable();
            $table->string('agencia')->nullable();
            $table->string('nombre_agencia')->nullable();
            $table->string('empresa')->nullable();
            $table->string('sistema')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('zona')->nullable();
            $table->string('ruta')->nullable();
            $table->integer('estatus')->default(1);
            $table->timestamps();
        });

        Schema::create('catalogo_juegos', function (Blueprint $table): void {
            $table->id();
            $table->string('producto_id')->unique();
            $table->string('tipo')->nullable();
            $table->string('descripcion')->nullable();
        });

        Schema::create('vt_usuarios_bet', function (Blueprint $table): void {
            $table->id();
            $table->string('producto_id');
            $table->string('agencia_id')->nullable();
            $table->string('tipo')->nullable();
            $table->decimal('monto', 14, 2);
            $table->dateTime('fecha');
        });

        Schema::create('premios_bet', function (Blueprint $table): void {
            $table->id('premio_id');
            $table->decimal('monto', 14, 2);
            $table->string('agencia_id')->nullable();
            $table->date('fecha');
        });

        Schema::create('bi_venta_horas', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->unsignedTinyInteger('hora');
            $table->decimal('tradicional_acumulado', 18, 2);
            $table->decimal('no_tradicional_acumulado', 18, 2);
            $table->decimal('otros_acumulado', 18, 2);
            $table->decimal('externas_acumulado', 18, 2)->default(0);
            $table->decimal('recargas_acumulado', 18, 2)->default(0);
            $table->unsignedInteger('registros');
            $table->dateTime('capturado_en');
            $table->json('rutas')->nullable();
            $table->json('productos')->nullable();
            $table->unsignedInteger('terminales_evaluadas')->nullable();
            $table->unsignedInteger('terminales_con_venta')->nullable();
            $table->json('terminales_categoria')->nullable();
            $table->decimal('quiniela_loteka_acumulado', 18, 2)->nullable();
            $table->decimal('mega_chance_acumulado', 18, 2)->nullable();
            $table->timestamps();
            $table->unique(['fecha', 'hora']);
        });

        Schema::create('bi_venta_dias', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha')->unique();
            $table->decimal('tradicional', 18, 2)->default(0);
            $table->decimal('no_tradicional', 18, 2)->default(0);
            $table->decimal('externas', 18, 2)->default(0);
            $table->decimal('recargas', 18, 2)->default(0);
            $table->decimal('otros', 18, 2)->default(0);
            $table->unsignedInteger('registros')->default(0);
            $table->string('origen')->default('vt_usuarios_bet');
            $table->dateTime('resumido_en');
            $table->timestamps();
        });

        Schema::create('bi_premio_dias', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha')->unique();
            $table->decimal('premios', 18, 2)->default(0);
            $table->unsignedInteger('registros')->default(0);
            $table->string('origen')->default('premios_bet');
            $table->dateTime('resumido_en');
            $table->timestamps();
        });

        Schema::create('bi_producto_dias', function (Blueprint $table): void {
            $table->id();
            $table->string('producto_id');
            $table->date('fecha');
            $table->decimal('monto', 18, 2);
            $table->unsignedInteger('registros');
            $table->timestamps();
            $table->unique(['producto_id', 'fecha']);
        });

        Schema::create('ventas_online_promedios_historicos', function (Blueprint $table): void {
            $table->id();
            $table->string('tipo_categoria');
            $table->decimal('monto_promedio', 18, 2);
            $table->json('meses_incluidos');
            $table->dateTime('calculado_en')->nullable();
            $table->foreignId('calculado_por_id')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_10_01_125650_add_terminal_scope_to_bi_limits.php'))->up();
        (require database_path('migrations/2026_10_03_130148_create_bi_venta_snapshots_table.php'))->up();
        (require database_path('migrations/2026_10_20_170729_add_productos_terminales_to_bi_venta_horas_table.php'))->up();
        (require database_path('migrations/2026_10_21_153703_create_bi_horarios_table.php'))->up();
        (require database_path('migrations/2026_11_27_121812_create_zona_encargados_tables.php'))->up();
        (require database_path('migrations/2026_11_27_145609_create_bi_encargado_precalculos_tables.php'))->up();
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\PrecalcularEncargadosJob::class]);
    }

    public function test_bi_route_is_protected_and_listed_in_dashboard_hub(): void
    {
        $this->assertTrue(Route::has('bi.index'));
        $this->get(route('bi.index'))->assertRedirect(route('login'));

        $item = collect(config('module_hubs.dashboard.items'))->firstWhere('nombre', 'BI');

        $this->assertNotNull($item);
        $this->assertSame('/bi', $item['url']);
        $this->assertTrue(Route::has('bi.tv'));
        $this->assertSame(\App\Http\Controllers\Bi\TvDashboardController::class.'@index', Route::getRoutes()->getByName('bi.tv')->getActionName());
        $this->get(route('bi.tv'))->assertRedirect(route('login'));
        $tvItem = collect(config('module_hubs.dashboard.items'))->firstWhere('nombre', 'BI para TV');
        $this->assertSame('/bi-tv', $tvItem['url']);
        $this->assertSame('dashboard.bi_tv.view', $tvItem['permission']);
    }

    public function test_bi_tv_renders_the_two_daily_sections_without_vite_or_javascript(): void
    {
        $this->withoutMiddleware()->get(route('bi.tv'))
            ->assertOk()
            ->assertSee('DÍA EN CURSO')
            ->assertSee('VENTAS POR TIPO')
            ->assertDontSee('@vite', false)
            ->assertDontSee('<script', false);

        BiVentaHora::factory()->create([
            'fecha' => today()->subDays(7)->toDateString(),
            'hora' => 9,
            'tradicional_acumulado' => 100,
            'no_tradicional_acumulado' => 100,
        ]);
        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(),
            'hora' => 9,
            'tradicional_acumulado' => 120,
            'no_tradicional_acumulado' => 120,
            'terminales_categoria' => ['tradicional' => 2, 'no_tradicional' => 3],
        ]);
        BiVentaSnapshot::query()->create([
            'fecha' => today()->toDateString(),
            'hora' => 9,
            'capturado_en' => now(),
            'rutas' => [['nombre' => 'RUTA TV', 'monto' => 50]],
        ]);

        $this->get(route('bi.tv'))
            ->assertOk()
            ->assertSee('DOP 240')
            ->assertSee('+20.0%')
            ->assertSee('width="900" height="235" viewBox="0 0 900 235"', false)
            ->assertSee('RUTA TV')
            ->assertSee('120')
            ->assertSee('http-equiv="refresh"', false);
    }

    public function test_bi_tv_progress_rings_follow_the_latest_sales(): void
    {
        DB::table('ventas_online_promedios_historicos')->insert([
            ['tipo_categoria' => 'tradicional', 'monto_promedio' => 200, 'meses_incluidos' => '[]'],
            ['tipo_categoria' => 'no_tradicional', 'monto_promedio' => 200, 'meses_incluidos' => '[]'],
        ]);

        $lectura = BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(),
            'hora' => 9,
            'tradicional_acumulado' => 120,
            'no_tradicional_acumulado' => 80,
        ]);

        $this->withoutMiddleware()->get(route('bi.tv'))
            ->assertOk()
            ->assertSee('conic-gradient(var(--ring-color, #00a8cc) var(--progress)', false)
            ->assertSee('style="--progress: 50%;"', false)
            ->assertSee('style="--progress: 60%;"', false)
            ->assertSee('style="--progress: 40%;"', false);

        $lectura->update([
            'tradicional_acumulado' => 160,
            'no_tradicional_acumulado' => 120,
        ]);

        $this->get(route('bi.tv'))
            ->assertOk()
            ->assertSee('style="--progress: 70%;"', false)
            ->assertSee('style="--progress: 80%;"', false)
            ->assertSee('style="--progress: 60%;"', false)
            ->assertDontSee('style="--progress: 50%;"', false);
    }

    public function test_bi_tv_buttons_filter_hourly_sales_by_company_and_zone(): void
    {
        Agencia::query()->create(['terminal' => '101', 'empresa' => 'Grupo Joselito', 'zona' => 'BONAO', 'ruta' => 'Ruta A']);
        Agencia::query()->create(['terminal' => '202', 'empresa' => 'Negosur', 'zona' => 'BONAO', 'ruta' => 'Ruta B']);
        Agencia::query()->create(['terminal' => '303', 'empresa' => 'Negosur', 'zona' => 'ESTE', 'ruta' => 'Ruta C']);

        foreach ([today(), today()->subDays(7)] as $fecha) {
            BiVentaHora::factory()->create([
                'fecha' => $fecha->toDateString(), 'hora' => 10,
                'tradicional_acumulado' => 600,
                'productos_terminales' => ['101' => ['43' => 100], '202' => ['43' => 200], '303' => ['43' => 300]],
            ]);
        }

        $this->withoutMiddleware()->get(route('bi.tv'))
            ->assertOk()->assertSee('DOP 600')->assertSee('Joselito')->assertSee('Bonao');

        $this->get(route('bi.tv', ['empresa' => 'Negosur']))
            ->assertOk()->assertSee('DOP 500')->assertSee('aria-current="page">Negosur', false);

        $this->get(route('bi.tv', ['empresa' => 'Negosur', 'zona' => 'BONAO']))
            ->assertOk()->assertSee('DOP 200')->assertSee('aria-current="page">Bonao', false)
            ->assertDontSee('DOP 600');

        $this->get(route('bi.tv', ['zona' => 'ESTE']))
            ->assertOk()->assertSee('DOP 300');
    }

    public function test_bi_tv_route_filter_applies_to_today_and_previous_week(): void
    {
        Agencia::query()->create(['terminal' => '202', 'empresa' => 'Negosur', 'zona' => 'BONAO', 'ruta' => 'Ruta B']);
        Agencia::query()->create(['terminal' => '404', 'empresa' => 'Negosur', 'zona' => 'BONAO', 'ruta' => 'Ruta D']);

        foreach ([today(), today()->subDays(7)] as $fecha) {
            BiVentaHora::factory()->create([
                'fecha' => $fecha->toDateString(), 'hora' => 10,
                'tradicional_acumulado' => 600,
                'productos_terminales' => ['202' => ['43' => 200], '404' => ['43' => 400]],
            ]);
        }

        $this->withoutMiddleware()->get(route('bi.tv', ['empresa' => 'Negosur', 'zona' => 'BONAO', 'ruta' => 'Ruta B']))
            ->assertOk()
            ->assertSee('name="ruta"', false)
            ->assertSee('value="Ruta B" selected', false)
            ->assertSee('DOP 200')
            ->assertDontSee('DOP 600');
    }

    public function test_bi_controller_renders_its_inertia_page(): void
    {
        $this->assertSame('bi', app(\App\Http\Middleware\HandleBiInertiaRequests::class)->rootView(request()));

        $this->assertStringContainsString('Cargando BI...', view('bi', ['page' => ['component' => 'Bi/Dashboard', 'props' => [], 'url' => '/bi', 'version' => 'test']])->render());

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertOk()
            ->assertJsonPath('component', 'Bi/Dashboard')
            ->assertJsonPath('props.modulo', 'BI')
            ->assertJsonPath('props.limitesProductosUrl', route('bi.limites-productos.guardar'))
            ->assertJsonPath('props.alertasProductos', [])
            ->assertJsonPath('props.productosDisponibles', [])
            ->assertJsonPath('props.menuUrl', route('dashboard.index'))
            ->assertJsonPath('props.biUrl', '/bi')
            ->assertJsonPath('props.recalcularUrl', route('bi.recalcular'))
            ->assertJsonPath('props.catalogoActualizado', null)
            ->assertJsonPath('props.ventasPorCategoria.total', 0)
            ->assertJsonPath('props.ventasPremios.ventas', 0)
            ->assertJsonPath('props.ventasPremios.premios', 0)
            ->assertJsonPath('props.lecturasPorHora', [])
            ->assertJsonPath('props.terminales.total', 0);

        $layout = file_get_contents(resource_path('views/bi.blade.php'));

        $this->assertStringContainsString("@vite('resources/js/bi/app.js')", $layout);
        $this->assertStringNotContainsString('scrollbar', $layout);
    }

    public function test_bi_filter_navigation_uses_the_current_origin_behind_a_proxy(): void
    {
        $this->withoutMiddleware()
            ->withServerVariables(['HTTP_HOST' => 'crm.example.test', 'HTTP_X_FORWARDED_PROTO' => 'https'])
            ->withHeader('X-Inertia', 'true')
            ->get('/bi')
            ->assertOk()
            ->assertJsonPath('props.biUrl', '/bi');
    }

    public function test_bi_filter_navigation_has_loading_feedback_until_the_visit_finishes(): void
    {
        $dashboard = file_get_contents(resource_path('js/bi/pages/Bi/Dashboard.vue'));

        $this->assertStringContainsString('function navigateWithFilters()', $dashboard);
        $this->assertStringContainsString('filterLoading.value = true', $dashboard);
        $this->assertStringContainsString('onFinish: () =>', $dashboard);
        $this->assertStringContainsString('filterLoading.value = false', $dashboard);
        $this->assertStringContainsString('role="status" aria-live="polite"', $dashboard);
        $this->assertStringContainsString('Cargando datos…', $dashboard);
    }

    public function test_bi_initial_page_uses_the_script_data_expected_by_vue(): void
    {
        $this->withoutMiddleware([ExpireInactiveSession::class, PreventDeletionForAdmin2::class, EnsureViewPermission::class]);

        $this->actingAs(new User(['name' => 'Usuario BI', 'email' => 'bi@example.test']))
            ->get(route('bi.index'))
            ->assertOk()
            ->assertSee('data-page="app"', false)
            ->assertSee('"component":"Bi\\/Dashboard"', false);
    }

    public function test_authenticated_bi_page_loads_with_a_today_hourly_snapshot(): void
    {
        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(),
            'hora' => 12,
            'productos' => ['43' => 80],
        ]);
        $this->assertSame(today()->toDateString(), DB::table('bi_venta_horas')->value('fecha'));

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->withoutMiddleware([ExpireInactiveSession::class, PreventDeletionForAdmin2::class, EnsureViewPermission::class]);
        $this->actingAs(new User(['name' => 'Usuario BI', 'email' => 'bi@example.test']))
            ->get(route('bi.index'))
            ->assertOk()
            ->assertSee('"hora":12', false);

        $this->assertTrue(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'bi_venta_horas') && str_contains($sql, '"fecha" = ?') && str_contains($sql, 'order by "hora" asc')));
        $this->assertTrue(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'bi_venta_horas') && str_contains($sql, 'order by "hora" asc') && str_contains($sql, 'productos_terminales')));
    }

    public function test_product_list_offers_category_totals_alongside_individual_products(): void
    {
        \App\Models\CatalogoJuego::query()->create(['producto_id' => '43', 'descripcion' => 'Quiniela Loteka']);

        $this->withoutMiddleware()->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertOk()
            ->assertJsonCount(1, 'props.productosDisponibles')
            ->assertJsonPath('props.productosDisponibles.0.producto_id', '43')
            ->assertJsonCount(2, 'props.gruposDisponibles')
            ->assertJsonPath('props.gruposDisponibles.0.producto_id', 'grupo:tradicional')
            ->assertJsonPath('props.gruposDisponibles.0.descripcion', 'Total Tradicionales')
            ->assertJsonPath('props.gruposDisponibles.1.producto_id', 'grupo:no_tradicional')
            ->assertJsonPath('props.gruposDisponibles.1.descripcion', 'Total No tradicionales');
    }

    public function test_product_alerts_use_latest_today_snapshot_independently_of_selected_period(): void
    {
        \App\Models\CatalogoJuego::query()->create(['producto_id' => '43', 'descripcion' => 'Quiniela Loteka']);
        \App\Models\BiLimiteProducto::factory()->create(['producto_id' => '43', 'monto' => 100]);
        Agencia::query()->create(['terminal' => '00100', 'sistema' => 'LOTOBET', 'nombre_agencia' => 'Agencia Norte']);
        \App\Models\BiLimiteProducto::factory()->create(['producto_id' => '43', 'terminal' => '100', 'monto' => 50]);
        BiVentaHora::factory()->create(['fecha' => today()->subDay()->toDateString(), 'hora' => 22, 'productos' => ['43' => 9999]]);
        BiVentaHora::factory()->create(['fecha' => today()->toDateString(), 'hora' => 6, 'productos' => ['43' => 80]]);
        BiVentaHora::factory()->create(['fecha' => today()->toDateString(), 'hora' => 7, 'productos' => ['43' => 120]]);
        BiVentaSnapshot::query()->create(['fecha' => today()->toDateString(), 'hora' => 7, 'capturado_en' => now(), 'productos_terminales' => ['100' => ['43' => 60]]]);

        $this->withoutMiddleware()->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => today()->subDays(5)->toDateString(), 'hasta' => today()->subDay()->toDateString()]))
            ->assertOk()
            ->assertJsonPath('props.productosDisponibles.0.descripcion', 'Quiniela Loteka')
            ->assertJsonPath('props.alertasProductos.0.ventas', 120)
            ->assertJsonPath('props.alertasProductos.0.eliminarUrl', route('bi.limites-productos.eliminar', \App\Models\BiLimiteProducto::query()->where('terminal', '')->firstOrFail()))
            ->assertJsonPath('props.alertasProductos.0.porcentaje', 120)
            ->assertJsonPath('props.alertasProductos.0.alerta', true)
            ->assertJsonPath('props.alertasProductos.1.terminal', '100')
            ->assertJsonPath('props.alertasProductos.1.ventas', 60)
            ->assertJsonPath('props.alertasProductos.1.alerta', true)
            ->assertJsonPath('props.terminalesLimites.0.terminal', '100')
            ->assertJsonPath('props.terminalesLimites.0.nombre', 'Agencia Norte');

        BiVentaHora::query()->whereDate('fecha', today()->toDateString())->delete();
        $this->get(route('bi.index'))->assertOk()
            ->assertJsonPath('props.alertasProductos.0.ventas', null)
            ->assertJsonPath('props.alertasProductos.0.estado', 'Sin lectura');
    }

    public function test_bi_reads_terminals_from_agencias_and_filters_on_the_server(): void
    {
        Agencia::query()->create(['terminal' => '50091', 'agencia' => 'A-01', 'nombre_agencia' => 'Agencia Norte', 'empresa' => 'Grupo Joselito', 'ciudad' => 'Santiago', 'zona' => 'ZONA NORTE', 'ruta' => 'RUTA NORTE', 'estatus' => 1]);
        Agencia::query()->create(['terminal' => '5719', 'agencia' => 'A-02', 'nombre_agencia' => 'Agencia Sur', 'empresa' => 'Negosur', 'ciudad' => 'Santo Domingo', 'zona' => 'ZONA SUR', 'ruta' => 'RUTA SUR', 'estatus' => 0]);
        Agencia::query()->create(['terminal' => null, 'agencia' => 'A-03', 'nombre_agencia' => 'Sin terminal']);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['q' => 'Norte']))
            ->assertOk()
            ->assertJsonPath('props.busquedaTerminal', 'Norte')
            ->assertJsonPath('props.terminales.total', 1)
            ->assertJsonPath('props.catalogoActualizado', now()->toDateString())
            ->assertJsonPath('props.terminales.data.0.terminal', '50091')
            ->assertJsonPath('props.terminales.data.0.nombre_agencia', 'Agencia Norte');

        $this->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertJsonPath('props.terminales.total', 2)
            ->assertJsonPath('props.zonas', ['ZONA NORTE', 'ZONA SUR'])
            ->assertJsonPath('props.rutas', ['RUTA NORTE', 'RUTA SUR'])
            ->assertJsonPath('props.empresas', ['Grupo Joselito', 'Negosur']);

        $this->get(route('bi.index', ['zona' => 'ZONA SUR']))
            ->assertJsonPath('props.zonaSeleccionada', 'ZONA SUR')
            ->assertJsonPath('props.terminales.total', 1)
            ->assertJsonPath('props.terminales.data.0.terminal', '5719');

        $this->get(route('bi.index', ['empresa' => 'Negosur']))
            ->assertJsonPath('props.empresaSeleccionada', 'Negosur')
            ->assertJsonPath('props.zonas', ['ZONA SUR'])
            ->assertJsonPath('props.rutas', ['RUTA SUR'])
            ->assertJsonPath('props.terminales.total', 1)
            ->assertJsonPath('props.terminales.data.0.terminal', '5719');

        $this->get(route('bi.index', ['ruta' => 'RUTA SUR']))
            ->assertJsonPath('props.rutaSeleccionada', 'RUTA SUR')
            ->assertJsonPath('props.terminales.total', 1)
            ->assertJsonPath('props.terminales.data.0.terminal', '5719');

        $this->get(route('bi.index', ['empresa' => 'Negosur', 'zona' => 'ZONA NORTE']))
            ->assertJsonPath('props.terminales.total', 0);
    }

    public function test_catalog_sales_columns_use_todays_snapshot_for_the_visible_company(): void
    {
        DB::table('catalogo_juegos')->insert([
            ['producto_id' => '43', 'tipo' => 'Tradicional'],
            ['producto_id' => '38', 'tipo' => 'No Tradicional'],
            ['producto_id' => '99', 'tipo' => 'Recarga'],
        ]);
        Agencia::query()->create(['terminal' => '00101', 'empresa' => 'Grupo Joselito']);
        Agencia::query()->create(['terminal' => '202', 'empresa' => 'Negosur']);
        BiVentaHora::factory()->create(['fecha' => today()->toDateString(), 'hora' => 15]);
        $snapshot = BiVentaSnapshot::query()->create([
            'fecha' => today()->toDateString(), 'hora' => 15, 'capturado_en' => now(),
            'productos_terminales' => ['101' => ['43' => 100, '38' => 40, '99' => 10], '202' => ['43' => 300]],
        ]);

        $this->withoutMiddleware()->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Bi/Dashboard',
            'X-Inertia-Partial-Data' => 'terminales,horaVentasCatalogo',
        ])->get(route('bi.index', ['empresa' => 'Grupo Joselito']))
            ->assertOk()
            ->assertJsonPath('props.horaVentasCatalogo', 15)
            ->assertJsonPath('props.terminales.total', 1)
            ->assertJsonPath('props.terminales.data.0.venta_tradicional_hoy', 100)
            ->assertJsonPath('props.terminales.data.0.venta_no_tradicional_hoy', 40)
            ->assertJsonPath('props.terminales.data.0.venta_total_hoy', 150);

        $this->get(route('bi.index', ['empresa' => 'Negosur']))
            ->assertJsonPath('props.terminales.data.0.venta_tradicional_hoy', 300)
            ->assertJsonPath('props.terminales.data.0.venta_no_tradicional_hoy', 0)
            ->assertJsonPath('props.terminales.data.0.venta_total_hoy', 300);

        $snapshot->delete();
        $this->get(route('bi.index', ['empresa' => 'Negosur']))
            ->assertJsonPath('props.terminales.data.0.venta_total_hoy', null);
    }

    public function test_zone_filter_recalculates_sales_prizes_and_hourly_cards(): void
    {
        Agencia::query()->create(['terminal' => '50091', 'empresa' => 'Grupo Joselito', 'zona' => 'ZONA NORTE', 'estatus' => 1]);
        Agencia::query()->create(['terminal' => '5719', 'empresa' => 'Negosur', 'zona' => 'ZONA SUR', 'estatus' => 1]);
        $ayer = today()->subDay()->toDateString();
        DB::table('vt_usuarios_bet')->insert([
            ['agencia_id' => '50091', 'producto_id' => '43', 'tipo' => 'Tradicional', 'monto' => 100, 'fecha' => $ayer],
            ['agencia_id' => '5719', 'producto_id' => '43', 'tipo' => 'Tradicional', 'monto' => 300, 'fecha' => $ayer],
        ]);
        DB::table('premios_bet')->insert([
            ['agencia_id' => '50091', 'monto' => 20, 'fecha' => $ayer],
            ['agencia_id' => '5719', 'monto' => 90, 'fecha' => $ayer],
        ]);
        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(), 'hora' => 10,
            'productos_terminales' => ['50091' => ['43' => 50], '5719' => ['43' => 200]],
        ]);

        $this->withoutMiddleware()->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['zona' => 'ZONA NORTE', 'desde' => $ayer, 'hasta' => $ayer]))
            ->assertOk()
            ->assertJsonPath('props.ventasPorCategoria.total', 100)
            ->assertJsonPath('props.ventasPremios.premios', 20)
            ->assertJsonPath('props.lecturasPorHora.0.total', 50)
            ->assertJsonPath('props.indicadores.ventasHoy', 50);

        $this->get(route('bi.index', ['empresa' => 'Negosur', 'desde' => $ayer, 'hasta' => $ayer]))
            ->assertOk()
            ->assertJsonPath('props.ventasPorCategoria.total', 300)
            ->assertJsonPath('props.ventasPremios.premios', 90)
            ->assertJsonPath('props.lecturasPorHora.0.total', 200)
            ->assertJsonPath('props.indicadores.ventasHoy', 200);

        $this->get(route('bi.index', ['empresa' => 'Negosur', 'zona' => 'ZONA NORTE', 'desde' => $ayer, 'hasta' => $ayer]))
            ->assertJsonPath('props.ventasPorCategoria.total', 0)
            ->assertJsonPath('props.lecturasPorHora.0.total', 0);
    }

    public function test_company_and_zone_filters_apply_together_to_hourly_sales_and_previous_week(): void
    {
        Agencia::query()->create(['terminal' => '101', 'empresa' => 'Grupo Joselito', 'zona' => 'NORTE', 'ruta' => 'RUTA A', 'estatus' => 1]);
        Agencia::query()->create(['terminal' => '202', 'empresa' => 'Negosur', 'zona' => 'NORTE', 'ruta' => 'RUTA B', 'estatus' => 1]);
        Agencia::query()->create(['terminal' => '303', 'empresa' => 'Negosur', 'zona' => 'SUR', 'ruta' => 'RUTA C', 'estatus' => 1]);
        Agencia::query()->create(['terminal' => '404', 'empresa' => 'Negosur', 'zona' => 'NORTE', 'ruta' => 'RUTA D', 'estatus' => 1]);

        foreach ([today(), today()->subDays(7)] as $fecha) {
            BiVentaHora::factory()->create([
                'fecha' => $fecha->toDateString(),
                'hora' => 10,
                'productos_terminales' => ['101' => ['43' => 100], '202' => ['43' => 200], '303' => ['43' => 300], '404' => ['43' => 400]],
            ]);
        }

        $this->withoutMiddleware()->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['empresa' => 'Negosur', 'zona' => 'NORTE']))
            ->assertOk()
            ->assertJsonPath('props.lecturasPorHora.0.total', 600)
            ->assertJsonPath('props.lecturasSemanaAnterior.0.total', 600)
            ->assertJsonPath('props.indicadores.ventasHoy', 600)
            ->assertJsonPath('props.rutas', ['RUTA B', 'RUTA D']);

        $this->get(route('bi.index', ['empresa' => 'Negosur', 'zona' => 'NORTE', 'ruta' => 'RUTA B']))
            ->assertOk()
            ->assertJsonPath('props.lecturasPorHora.0.total', 200)
            ->assertJsonPath('props.lecturasSemanaAnterior.0.total', 200)
            ->assertJsonPath('props.indicadores.ventasHoy', 200)
            ->assertJsonPath('props.terminales.total', 1);

        $this->get(route('bi.index', ['empresa' => 'Negosur']))
            ->assertJsonPath('props.lecturasPorHora.0.total', 900);
    }

    public function test_sales_type_cards_use_the_selected_company_for_hourly_amounts_and_historical_averages(): void
    {
        DB::table('catalogo_juegos')->insert([
            ['producto_id' => '43', 'tipo' => 'Tradicional'],
            ['producto_id' => '38', 'tipo' => 'No Tradicional'],
        ]);
        Agencia::query()->create(['terminal' => '101', 'empresa' => 'Grupo Joselito', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        Agencia::query()->create(['terminal' => '202', 'empresa' => 'Negosur', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(), 'hora' => 15,
            'productos_terminales' => [
                '101' => ['43' => 100, '38' => 50],
                '202' => ['43' => 300, '38' => 150],
            ],
        ]);

        $inicio = CarbonImmutable::today()->startOfMonth()->subMonthsNoOverflow(3);
        $meses = collect(range(0, 2))->map(fn (int $indice): string => $inicio->addMonthsNoOverflow($indice)->format('Y-m'))->all();
        $dias = $inicio->diffInDays($inicio->addMonthsNoOverflow(3));
        DB::table('ventas_online_promedios_historicos')->insert([
            ['tipo_categoria' => 'tradicional', 'monto_promedio' => 999, 'meses_incluidos' => json_encode($meses)],
            ['tipo_categoria' => 'no_tradicional', 'monto_promedio' => 999, 'meses_incluidos' => json_encode($meses)],
        ]);
        DB::table('vt_usuarios_bet')->insert([
            ['agencia_id' => '101', 'producto_id' => '43', 'tipo' => 'Tradicional', 'monto' => $dias * 10, 'fecha' => $inicio->toDateTimeString()],
            ['agencia_id' => '101', 'producto_id' => '38', 'tipo' => 'No Tradicional', 'monto' => $dias * 5, 'fecha' => $inicio->toDateTimeString()],
            ['agencia_id' => '202', 'producto_id' => '43', 'tipo' => 'Tradicional', 'monto' => $dias * 30, 'fecha' => $inicio->toDateTimeString()],
            ['agencia_id' => '202', 'producto_id' => '38', 'tipo' => 'No Tradicional', 'monto' => $dias * 15, 'fecha' => $inicio->toDateTimeString()],
        ]);

        $this->withoutMiddleware()
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Partial-Component' => 'Bi/Dashboard',
                'X-Inertia-Partial-Data' => 'lecturasPorHora,promediosHistoricos',
            ])
            ->get(route('bi.index', ['empresa' => 'Grupo Joselito']))
            ->assertOk()
            ->assertJsonPath('props.lecturasPorHora.0.tradicional', 100)
            ->assertJsonPath('props.lecturasPorHora.0.noTradicional', 50)
            ->assertJsonPath('props.promediosHistoricos.tradicional.monto', 10)
            ->assertJsonPath('props.promediosHistoricos.no_tradicional.monto', 5);

        $this->get(route('bi.index', ['empresa' => 'Negosur']))
            ->assertOk()
            ->assertJsonPath('props.lecturasPorHora.0.tradicional', 300)
            ->assertJsonPath('props.lecturasPorHora.0.noTradicional', 150)
            ->assertJsonPath('props.promediosHistoricos.tradicional.monto', 30)
            ->assertJsonPath('props.promediosHistoricos.no_tradicional.monto', 15);
    }

    public function test_filtered_hourly_sales_decode_terminal_products_once_per_reading(): void
    {
        $lectura = new class extends BiVentaHora
        {
            public int $accesosProductosTerminales = 0;

            public function getAttribute($key)
            {
                if ($key === 'productos_terminales') {
                    $this->accesosProductosTerminales++;
                }

                return parent::getAttribute($key);
            }
        };
        $lectura->hora = 10;
        $lectura->capturado_en = now();
        $lectura->productos_terminales = ['101' => ['43' => 100], '202' => ['43' => 200]];

        $resultado = app(ResumenZonaBi::class)->filtrarLecturas(collect([$lectura]), ['101', '202']);

        $this->assertSame(1, $lectura->accesosProductosTerminales);
        $this->assertSame(300.0, $resultado->first()['total']);
    }

    public function test_bi_exposes_hourly_sales_snapshots_for_today(): void
    {
        DB::table('vt_usuarios_bet')->insert([
            ['producto_id' => '43', 'tipo' => 'Tradicional', 'monto' => 100, 'fecha' => today()->subDays(7)->setTime(9, 0)],
            ['producto_id' => '43', 'tipo' => 'Tradicional', 'monto' => 75, 'fecha' => today()->subDays(7)->setTime(17, 0)],
            ['producto_id' => '44', 'tipo' => 'Tradicional', 'monto' => 500, 'fecha' => today()->subDays(7)->setTime(17, 0)],
            ['producto_id' => '43', 'tipo' => 'Tradicional', 'monto' => 200, 'fecha' => today()->subDays(6)->setTime(9, 0)],
        ]);
        DB::table('bi_producto_dias')->insert([
            ['producto_id' => '43', 'fecha' => today()->subDays(7)->toDateString(), 'monto' => 175, 'registros' => 2],
            ['producto_id' => '43', 'fecha' => today()->subDays(6)->toDateString(), 'monto' => 250, 'registros' => 1],
            ['producto_id' => '44', 'fecha' => today()->subDays(5)->toDateString(), 'monto' => 500, 'registros' => 1],
            ['producto_id' => '38', 'fecha' => today()->subDays(7)->toDateString(), 'monto' => 110, 'registros' => 1],
            ['producto_id' => '38', 'fecha' => today()->subDays(6)->toDateString(), 'monto' => 150, 'registros' => 1],
        ]);
        foreach ([0, 1, 6] as $hora) {
            BiVentaHora::factory()->create([
                'fecha' => today()->toDateString(),
                'hora' => $hora,
            ]);
        }

        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(),
            'hora' => 14,
            'tradicional_acumulado' => 125,
            'no_tradicional_acumulado' => 60,
            'externas_acumulado' => 5,
            'recargas_acumulado' => 10,
            'quiniela_loteka_acumulado' => 35,
            'mega_chance_acumulado' => 45,
            'capturado_en' => today()->setTime(14, 5),
        ]);
        BiVentaSnapshot::query()->create(['fecha' => today()->toDateString(), 'hora' => 14, 'capturado_en' => now(), 'rutas' => [['nombre' => 'RUTA NORTE', 'monto' => 185]]]);

        DB::table('ventas_online_promedios_historicos')->insert([
            'tipo_categoria' => 'tradicional',
            'monto_promedio' => 500,
            'meses_incluidos' => json_encode(['2026-06', '2026-07', '2026-08']),
        ]);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertOk()
            ->assertJsonCount(2, 'props.lecturasPorHora')
            ->assertJsonPath('props.lecturasPorHora.0.hora', 6)
            ->assertJsonPath('props.lecturasPorHora.1.hora', 14)
            ->assertJsonPath('props.lecturasPorHora.1.tradicional', 125)
            ->assertJsonPath('props.lecturasPorHora.1.noTradicional', 60)
            ->assertJsonPath('props.lecturasPorHora.1.total', 200)
            ->assertJsonPath('props.quinielaLotekaHoy', 35)
            ->assertJsonPath('props.quinielaLotekaSemanaAnterior', 175)
            ->assertJsonPath('props.quinielaLotekaRecordAnterior', 250)
            ->assertJsonPath('props.megaChanceHoy', 45)
            ->assertJsonPath('props.megaChanceSemanaAnterior', 110)
            ->assertJsonPath('props.megaChanceRecordAnterior', 150)
            ->assertJsonPath('props.rutasConMasVenta.0.nombre', 'RUTA NORTE')
            ->assertJsonPath('props.rutasConMasVenta.0.monto', 185)
            ->assertJsonPath('props.promediosHistoricos.tradicional.monto', 500)
            ->assertJsonPath('props.promediosHistoricos.tradicional.meses.0', '2026-06');
    }

    public function test_dashboard_sends_same_weekday_hourly_series_from_seven_days_ago(): void
    {
        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertOk()
            ->assertJsonPath('props.lecturasSemanaAnterior', [])
            ->assertJsonPath('props.fechaLecturasSemanaAnterior', today()->subDays(7)->toDateString());

        BiVentaHora::factory()->create([
            'fecha' => today()->subDays(7)->toDateString(),
            'hora' => 10,
            'tradicional_acumulado' => 100,
            'no_tradicional_acumulado' => 50,
            'externas_acumulado' => 5,
            'recargas_acumulado' => 10,
            'otros_acumulado' => 5,
        ]);
        BiVentaHora::factory()->create(['fecha' => today()->subDays(6)->toDateString(), 'hora' => 11]);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertOk()
            ->assertJsonCount(1, 'props.lecturasSemanaAnterior')
            ->assertJsonPath('props.lecturasSemanaAnterior.0.hora', 10)
            ->assertJsonPath('props.lecturasSemanaAnterior.0.total', 170);
    }

    public function test_bi_shows_the_ten_highest_routes_from_the_latest_hourly_snapshot(): void
    {
        $routes = collect(range(1, 12))
            ->map(fn (int $position): array => [
                'nombre' => "RUTA {$position}",
                'monto' => 1300 - ($position * 100),
            ])
            ->all();

        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(),
            'hora' => 10,
        ]);
        BiVentaSnapshot::query()->create(['fecha' => today()->toDateString(), 'hora' => 10, 'capturado_en' => now(), 'rutas' => $routes]);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertOk()
            ->assertJsonCount(10, 'props.rutasConMasVenta')
            ->assertJsonPath('props.rutasConMasVenta.0.nombre', 'RUTA 1')
            ->assertJsonPath('props.rutasConMasVenta.9.nombre', 'RUTA 10');
    }

    public function test_bi_sums_bet_categories_by_date_using_game_catalog_and_type_fallback(): void
    {
        DB::table('catalogo_juegos')->insert([
            ['producto_id' => '1', 'tipo' => 'Tradicional'],
            ['producto_id' => '2', 'tipo' => 'No Tradicional'],
            ['producto_id' => '3', 'tipo' => 'Recargas'],
        ]);
        DB::table('vt_usuarios_bet')->insert([
            ['producto_id' => '1', 'tipo' => 'Otro', 'monto' => 100, 'fecha' => '2026-09-28'],
            ['producto_id' => '2', 'tipo' => null, 'monto' => 40, 'fecha' => '2026-09-28'],
            ['producto_id' => '3', 'tipo' => null, 'monto' => 20, 'fecha' => '2026-09-28'],
            ['producto_id' => '4', 'tipo' => 'Recarga', 'monto' => 10, 'fecha' => '2026-09-28'],
            ['producto_id' => '1', 'tipo' => null, 'monto' => 999, 'fecha' => '2026-09-27'],
        ]);

        app(ResumirVentasDia::class)->resumir(CarbonImmutable::parse('2026-09-27'));
        app(ResumirVentasDia::class)->resumir(CarbonImmutable::parse('2026-09-28'));
        DB::table('vt_usuarios_bet')->delete();

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => '2026-09-28', 'hasta' => '2026-09-28']))
            ->assertOk()
            ->assertJsonPath('props.periodoVentas.desde', '2026-09-28')
            ->assertJsonPath('props.periodoVentas.hasta', '2026-09-28')
            ->assertJsonPath('props.ventasPorCategoria.tradicional', 100)
            ->assertJsonPath('props.ventasPorCategoria.no_tradicional', 40)
            ->assertJsonPath('props.ventasPorCategoria.recargas', 30)
            ->assertJsonPath('props.ventasPorCategoria.diasSinDatos', 0)
            ->assertJsonPath('props.ventasPorCategoria.total', 170)
            ->assertJsonCount(1, 'props.ventasPorCategoria.serie')
            ->assertJsonPath('props.ventasPorCategoria.serie.0.fecha', '2026-09-28')
            ->assertJsonPath('props.ventasPorCategoria.serie.0.tradicional', 100)
            ->assertJsonPath('props.ventasPorCategoria.serie.0.recargas', 30);

        $this->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => '2026-09-27', 'hasta' => '2026-09-28']))
            ->assertJsonPath('props.ventasPorCategoria.tradicional', 1099)
            ->assertJsonCount(2, 'props.ventasPorCategoria.serie');
    }

    public function test_bi_builds_sales_and_prizes_chart_from_historical_tables(): void
    {
        DB::table('vt_usuarios_bet')->insert([
            ['producto_id' => '1', 'tipo' => 'Tradicional', 'monto' => 100, 'fecha' => '2026-09-27'],
            ['producto_id' => '2', 'tipo' => 'No Tradicional', 'monto' => 50, 'fecha' => '2026-09-27'],
            ['producto_id' => '1', 'tipo' => 'Tradicional', 'monto' => 200, 'fecha' => '2026-09-28'],
        ]);
        DB::table('premios_bet')->insert([
            ['monto' => 60, 'fecha' => '2026-09-27'],
            ['monto' => 80, 'fecha' => '2026-09-28'],
        ]);
        foreach (['2026-09-27', '2026-09-28'] as $fecha) {
            app(ResumirVentasDia::class)->resumir(CarbonImmutable::parse($fecha));
            app(ResumirPremiosDia::class)->resumir(CarbonImmutable::parse($fecha));
        }
        DB::table('vt_usuarios_bet')->delete();
        DB::table('premios_bet')->delete();

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => '2026-09-27', 'hasta' => '2026-09-28']))
            ->assertOk()
            ->assertJsonPath('props.ventasPremios.ventas', 350)
            ->assertJsonPath('props.ventasPremios.premios', 140)
            ->assertJsonPath('props.ventasPremios.utilidad', 210)
            ->assertJsonPath('props.ventasPremios.tasaPremiacion', 40)
            ->assertJsonCount(2, 'props.ventasPremios.serie')
            ->assertJsonPath('props.ventasPremios.serie.0.fecha', '2026-09-27')
            ->assertJsonPath('props.ventasPremios.serie.0.ventas', 150)
            ->assertJsonPath('props.ventasPremios.serie.0.premios', 60)
            ->assertJsonPath('props.ventasPremios.serie.1.ventas', 200)
            ->assertJsonPath('props.ventasPremios.serie.1.premios', 80);

        $this->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => '2026-09-28', 'hasta' => '2026-09-28']))
            ->assertOk()
            ->assertJsonCount(1, 'props.ventasPremios.serie')
            ->assertJsonPath('props.ventasPremios.ventas', 200)
            ->assertJsonPath('props.ventasPremios.premios', 80)
            ->assertJsonPath('props.ventasPremios.serie.0.fecha', '2026-09-28');
    }

    public function test_sales_and_prizes_chart_excludes_today_even_when_filter_includes_it(): void
    {
        $ayer = today()->subDay()->toDateString();
        DB::table('bi_venta_dias')->insert([
            [
                'fecha' => $ayer,
                'tradicional' => 100,
                'registros' => 1,
                'resumido_en' => now(),
            ],
            [
                'fecha' => today()->toDateString(),
                'tradicional' => 500,
                'registros' => 1,
                'resumido_en' => now(),
            ],
        ]);
        DB::table('bi_premio_dias')->insert([
            [
                'fecha' => $ayer,
                'premios' => 40,
                'registros' => 1,
                'resumido_en' => now(),
            ],
            [
                'fecha' => today()->toDateString(),
                'premios' => 300,
                'registros' => 1,
                'resumido_en' => now(),
            ],
        ]);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => $ayer, 'hasta' => today()->toDateString()]))
            ->assertOk()
            ->assertJsonPath('props.ventasPremios.ventas', 100)
            ->assertJsonPath('props.ventasPremios.premios', 40)
            ->assertJsonPath('props.ventasPremios.hasta', $ayer)
            ->assertJsonCount(1, 'props.ventasPremios.serie');
    }

    public function test_bi_rejects_an_invalid_sales_period(): void
    {
        $this->withoutMiddleware()
            ->getJson(route('bi.index', ['desde' => '2026-09-29', 'hasta' => '2026-09-28']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hasta');
    }

    public function test_bi_sidebar_uses_hourly_terminal_counts_and_closed_day_average(): void
    {
        DB::table('bi_venta_dias')->insert([
            'fecha' => today()->subDay()->toDateString(),
            'tradicional' => 100,
            'no_tradicional' => 40,
            'externas' => 0,
            'recargas' => 10,
            'otros' => 0,
            'registros' => 3,
            'resumido_en' => now(),
        ]);
        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(),
            'hora' => 8,
            'tradicional_acumulado' => 30,
            'no_tradicional_acumulado' => 20,
            'otros_acumulado' => 5,
            'terminales_evaluadas' => 3,
            'terminales_con_venta' => 2,
            'terminales_categoria' => ['tradicional' => 2, 'no_tradicional' => 1, 'externas' => 0, 'recargas' => 0, 'otros' => 0],
        ]);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => today()->subDay()->toDateString(), 'hasta' => today()->toDateString()]))
            ->assertOk()
            ->assertJsonPath('props.indicadores.ventasHoy', 55)
            ->assertJsonPath('props.indicadores.ventasAyer', 150)
            ->assertJsonPath('props.indicadores.terminalesEvaluadas', 3)
            ->assertJsonPath('props.indicadores.terminalesConVenta', 2)
            ->assertJsonPath('props.indicadores.terminalesSinVenta', 1)
            ->assertJsonPath('props.indicadores.coberturaCategorias.tradicional', 2)
            ->assertJsonPath('props.indicadores.coberturaCategorias.recargas', null)
            ->assertJsonPath('props.indicadores.promedioVentasDiarias', 150)
            ->assertJsonPath('props.indicadores.diasPromedioConDatos', 1)
            ->assertJsonPath('props.indicadores.tendencia7d', null);
    }

    public function test_filtered_zero_sales_card_matches_active_lotobet_terminals_in_the_list(): void
    {
        DB::table('catalogo_juegos')->insert([
            ['producto_id' => '1', 'tipo' => 'Tradicional'],
            ['producto_id' => '2', 'tipo' => 'No Tradicional'],
            ['producto_id' => '3', 'tipo' => 'Externa'],
            ['producto_id' => '4', 'tipo' => 'Recarga'],
        ]);
        foreach ([
            ['terminal' => '001', 'sistema' => 'LOTOBET', 'estatus' => 1],
            ['terminal' => '002', 'sistema' => 'LOTOBET', 'estatus' => 1],
            ['terminal' => '003', 'sistema' => 'LOTOBET', 'estatus' => 0],
            ['terminal' => '004', 'sistema' => '', 'estatus' => 1],
        ] as $agencia) {
            Agencia::query()->create([
                ...$agencia, 'empresa' => 'Grupo Joselito', 'zona' => 'Norte', 'ruta' => 'R1',
            ]);
        }
        Agencia::query()->create([
            'terminal' => '005', 'sistema' => 'LOTOBET', 'estatus' => 1,
            'empresa' => 'Negosur', 'zona' => 'Sur', 'ruta' => 'R2',
        ]);
        $lectura = BiVentaHora::factory()->create([
            'productos_terminales' => [
                '1' => ['1' => 10], '2' => ['4' => 5], '3' => ['2' => 20], '4' => ['3' => 30],
            ],
        ]);
        $hoy = CarbonImmutable::today();
        $resumen = app(ResumenZonaBi::class);
        $catalogo = app(AgenciaTerminalCatalogo::class);

        foreach ([
            [null, 'Grupo Joselito', null],
            ['Norte', null, null],
            [null, null, 'R1'],
            ['Norte', 'Grupo Joselito', 'R1'],
        ] as [$zona, $empresa, $ruta]) {
            $resultado = $resumen->resumir($zona, $empresa, $ruta, $hoy, $hoy, collect([$lectura]));

            $this->assertSame(2, $resultado['indicadores']['terminalesEvaluadas']);
            $this->assertSame(1, $resultado['indicadores']['terminalesConVenta']);
            $this->assertSame(1, $resultado['indicadores']['terminalesSinVenta']);
            $this->assertSame(count($catalogo->sinVentas($lectura, $zona, $empresa, $ruta)), $resultado['indicadores']['terminalesSinVenta']);
            $this->assertSame([
                'tradicional' => 1, 'no_tradicional' => 0, 'externas' => 0, 'recargas' => 1, 'otros' => 0,
            ], $resultado['indicadores']['coberturaCategorias']);
            $this->assertSame(['1', '2', '3', '4'], $resultado['terminales']);
            $this->assertSame(65.0, $resultado['indicadores']['ventasHoy']);
            $this->assertSame(65.0, $resultado['lecturasPorHora'][0]['total']);
            $this->assertSame([['nombre' => 'R1', 'monto' => 65.0]], $resultado['rutasConMasVenta']);
        }
    }

    public function test_managers_daily_cards_count_unique_assigned_terminals_and_list_zero_sales(): void
    {
        $ana = \App\Models\ZonaEncargado::factory()->create(['nombre' => 'Ana', 'apellido' => 'Perez', 'empleado_id' => 1]);
        $luis = \App\Models\ZonaEncargado::factory()->create(['nombre' => 'Luis', 'empleado_id' => 2]);
        \App\Models\ZonaEncargado::factory()->create(['puesto' => 'coordinador', 'empleado_id' => 3]);
        \App\Models\ZonaEncargado::factory()->create(['empleado_id' => null]);
        foreach ([
            ['001', 'Grupo Joselito', 'R1', 'LOTOBET', 1],
            ['1', 'Grupo Joselito', 'R1', 'LOTOBET', 1],
            ['002', 'Grupo Joselito', 'R1', 'LOTOBET', 1],
            ['003', 'Grupo Joselito', 'R1', 'LOTOBET', 0],
            ['004', 'Grupo Joselito', 'R1', 'OTRO', 1],
            ['005', 'Otra', 'R2', 'LOTOBET', 1],
            ['   ', 'Grupo Joselito', 'R1', 'LOTOBET', 1],
        ] as [$terminal, $empresa, $ruta, $sistema, $estatus]) {
            $agencia = Agencia::query()->create(compact('terminal', 'empresa', 'ruta', 'sistema', 'estatus') + ['nombre_agencia' => 'Agencia '.$terminal]);
            $ana->agencias()->attach($agencia);
        }
        DB::table('catalogo_juegos')->insert(['producto_id' => '1', 'tipo' => 'Tradicional']);
        BiVentaHora::factory()->create(['productos_terminales' => ['1' => ['1' => 100], '2' => ['1' => 0]]]);

        $this->withoutMiddleware()->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Bi/Dashboard',
            'X-Inertia-Partial-Data' => 'encargadosTerminalesHoy',
        ])->get(route('bi.index', ['empresa' => 'Grupo Joselito', 'ruta' => 'R1']))
            ->assertOk()->assertJsonCount(2, 'props.encargadosTerminalesHoy')
            ->assertJsonPath('props.encargadosTerminalesHoy.0.id', $ana->id)
            ->assertJsonPath('props.encargadosTerminalesHoy.0.cantidadTerminales', 2)
            ->assertJsonCount(1, 'props.encargadosTerminalesHoy.0.terminalesSinVentas')
            ->assertJsonPath('props.encargadosTerminalesHoy.0.terminalesSinVentas.0.terminal', '2')
            ->assertJsonPath('props.encargadosTerminalesHoy.1.id', $luis->id)
            ->assertJsonPath('props.encargadosTerminalesHoy.1.cantidadTerminales', 0)
            ->assertJsonPath('props.encargadosTerminalesHoy.1.terminalesSinVentas', []);

        $catalogo = app(AgenciaTerminalCatalogo::class);
        $this->assertSame(3, $catalogo->encargadosHoy([], null, null)[0]['cantidadTerminales']);
        $this->assertNull($catalogo->encargadosHoy(null, 'Grupo Joselito', 'R1')[0]['terminalesSinVentas']);
        $this->assertSame(0, $catalogo->encargadosHoy([], 'Grupo Joselito', 'R2')[0]['cantidadTerminales']);
    }

    public function test_zero_sales_identifies_assigned_and_unassigned_terminals(): void
    {
        $ana = \App\Models\ZonaEncargado::factory()->create(['empleado_id' => 1, 'nombre' => 'Ana', 'apellido' => 'Perez']);
        $provisional = \App\Models\ZonaEncargado::factory()->create(['empleado_id' => null]);
        foreach (['001', '1', '002', '003'] as $terminal) {
            $agencia = Agencia::query()->create(['terminal' => $terminal, 'sistema' => 'LOTOBET', 'estatus' => 1]);
            if ($terminal === '1') {
                $ana->agencias()->attach($agencia);
            } elseif ($terminal === '002') {
                $provisional->agencias()->attach($agencia);
            }
        }
        $catalogo = app(AgenciaTerminalCatalogo::class);
        $filas = $catalogo->asignacionesSinVentas($catalogo->activas());
        $this->assertCount(3, $filas);
        $this->assertSame(['Ana Perez'], $filas[0]['encargados']);
        $this->assertSame([], $filas[1]['encargados']);
        $this->assertSame([], $filas[2]['encargados']);
        $this->assertNull($catalogo->asignacionesSinVentas(null));
        $this->assertSame([], $catalogo->asignacionesSinVentas([]));
    }

    public function test_managers_sales_load_without_waiting_for_the_historical_goal(): void
    {
        $encargado = \App\Models\ZonaEncargado::factory()->create(['empleado_id' => 1]);
        $agencia = Agencia::query()->create(['terminal' => '1', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        $encargado->agencias()->attach($agencia);
        DB::table('catalogo_juegos')->insert(['producto_id' => '1', 'tipo' => 'Tradicional']);
        BiVentaHora::factory()->create(['productos_terminales' => ['1' => ['1' => 100]]]);
        DB::table('ventas_online_promedios_historicos')->insert([
            'tipo_categoria' => 'tradicional', 'monto_promedio' => 1, 'meses_incluidos' => '["2026-10"]',
        ]);
        DB::table('vt_usuarios_bet')->insert([
            'agencia_id' => '1', 'producto_id' => '1', 'tipo' => 'Tradicional', 'monto' => 3100, 'fecha' => '2026-10-01 00:00:00',
        ]);
        $this->withoutMiddleware();
        DB::enableQueryLog();
        $this->getJson(route('bi.encargados.dia', ['parte' => 'ventas', 'encargado_id' => $encargado->id]))
            ->assertOk()->assertJsonPath('lecturasPorHora.0.total', 100)->assertJsonPath('metaDiaria', null);
        $this->assertFalse(collect(DB::getQueryLog())->contains(fn (array $query): bool => str_contains($query['query'], 'vt_usuarios_bet') || str_contains($query['query'], 'ventas_online_promedios_historicos')));
        DB::flushQueryLog();
        $this->getJson(route('bi.encargados.dia', ['parte' => 'meta', 'encargado_id' => $encargado->id]))
            ->assertOk()->assertExactJson(['metaDiaria' => 100]);
        $this->assertFalse(collect(DB::getQueryLog())->contains(fn (array $query): bool => str_contains($query['query'], 'bi_venta_horas')));
        DB::disableQueryLog();
        $this->getJson(route('bi.encargados.dia', ['parte' => 'invalida']))->assertUnprocessable()->assertJsonValidationErrors('parte');
    }

    public function test_managers_current_day_chart_filters_assignments_and_comparison_without_changing_dashboard(): void
    {
        $ana = \App\Models\ZonaEncargado::factory()->create(['empleado_id' => 1]);
        $luis = \App\Models\ZonaEncargado::factory()->create(['empleado_id' => 2]);
        foreach ([['0001', 'A', 'R1', $ana], ['002', 'A', 'R2', $ana], ['3', 'B', 'R1', $luis], ['4', 'A', 'R1', null]] as [$terminal, $empresa, $ruta, $encargado]) {
            $agencia = Agencia::query()->create(['terminal' => $terminal, 'empresa' => $empresa, 'ruta' => $ruta, 'sistema' => 'LOTOBET', 'estatus' => 1]);
            $encargado?->agencias()->attach($agencia);
        }
        DB::table('catalogo_juegos')->insert(['producto_id' => '1', 'tipo' => 'Tradicional']);
        BiVentaHora::factory()->create(['fecha' => today()->toDateString(), 'hora' => 9,
            'tradicional_acumulado' => 1000, 'no_tradicional_acumulado' => 0, 'externas_acumulado' => 0, 'recargas_acumulado' => 0, 'otros_acumulado' => 0,
            'productos_terminales' => ['1' => ['1' => 100], '0002' => ['1' => 200], '3' => ['1' => 300], '4' => ['1' => 400]]]);
        BiVentaHora::factory()->create(['fecha' => today()->subDays(7)->toDateString(), 'hora' => 9,
            'productos_terminales' => ['1' => ['1' => 50], '2' => ['1' => 100], '3' => ['1' => 150]]]);
        BiVentaHora::factory()->create(['fecha' => today()->toDateString(), 'hora' => 10, 'productos_terminales' => null]);
        $this->withoutMiddleware();
        $url = route('bi.encargados.dia');
        DB::enableQueryLog();
        $this->getJson($url)->assertOk()->assertJsonPath('cantidadTerminales', 3)
            ->assertJsonPath('lecturasPorHora.0.total', 600)->assertJsonCount(1, 'lecturasPorHora');
        $consultaLecturas = collect(DB::getQueryLog())->first(fn (array $consulta): bool => str_contains($consulta['query'], 'bi_venta_horas'));
        DB::disableQueryLog();
        $this->assertNotNull($consultaLecturas);
        $this->assertStringContainsString('order by fecha asc, hora asc', str_replace(['"', '`'], '', $consultaLecturas['query']));
        $this->getJson($url.'?encargado_id='.$ana->id)->assertOk()
            ->assertJsonPath('cantidadTerminales', 2)->assertJsonPath('lecturasPorHora.0.total', 300)
            ->assertJsonPath('lecturasSemanaAnterior.0.total', 150)
            ->assertJsonPath('rutasConMasVenta.0.nombre', 'R2')->assertJsonPath('rutasConMasVenta.0.monto', 200);
        $this->getJson($url.'?encargado_id='.$ana->id.'&empresa=A&ruta=R1')->assertOk()
            ->assertJsonPath('cantidadTerminales', 1)->assertJsonPath('lecturasPorHora.0.total', 100)
            ->assertJsonPath('lecturasSemanaAnterior.0.total', 50)->assertJsonPath('metaDiaria', null);
        $this->getJson($url.'?encargado_id='.$ana->id.'&empresa=B')->assertOk()
            ->assertJsonPath('cantidadTerminales', 0)->assertJsonPath('lecturasPorHora.0.total', 0);
        $this->getJson($url.'?encargado_id=999999')->assertUnprocessable()->assertJsonValidationErrors('encargado_id');
        $this->getJson($url.'?encargado_id=abc')->assertUnprocessable()->assertJsonValidationErrors('encargado_id');
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Bi/Dashboard',
            'X-Inertia-Partial-Data' => 'lecturasPorHora'])->get(route('bi.index'))
            ->assertOk()->assertJsonPath('props.lecturasPorHora.0.total', 1000);
        $mes = CarbonImmutable::today()->subMonthNoOverflow()->startOfMonth();
        DB::table('ventas_online_promedios_historicos')->insert([
            'tipo_categoria' => 'tradicional', 'monto_promedio' => 9999,
            'meses_incluidos' => json_encode([$mes->format('Y-m')]),
        ]);
        DB::table('vt_usuarios_bet')->insert([
            'agencia_id' => '1', 'producto_id' => '1', 'tipo' => 'Tradicional',
            'monto' => $mes->daysInMonth * 100, 'fecha' => $mes->toDateTimeString(),
        ]);
        $this->getJson($url.'?encargado_id='.$ana->id)->assertOk()->assertJsonPath('metaDiaria', 100);
        $this->getJson($url.'?encargado_id='.$luis->id)->assertOk()->assertJsonPath('metaDiaria', 0);
        BiVentaHora::query()->delete();
        $this->getJson($url.'?encargado_id='.$ana->id)->assertOk()
            ->assertJsonPath('lecturasPorHora', [])->assertJsonPath('lecturasSemanaAnterior', [])
            ->assertJsonPath('rutasConMasVenta', []);
    }

    public function test_managers_daily_goal_cache_varies_by_months_and_terminals_and_expires_at_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30 15:00:00'));
        config(['cache.default' => 'array']);
        $ana = \App\Models\ZonaEncargado::factory()->create(['empleado_id' => 1]);
        $luis = \App\Models\ZonaEncargado::factory()->create(['empleado_id' => 2]);
        foreach ([['1', $ana], ['2', $luis]] as [$terminal, $encargado]) {
            $agencia = Agencia::query()->create(['terminal' => $terminal, 'empresa' => 'A', 'ruta' => 'R1', 'sistema' => 'LOTOBET', 'estatus' => 1]);
            $encargado->agencias()->attach($agencia);
        }
        DB::table('ventas_online_promedios_historicos')->insert([
            'tipo_categoria' => 'tradicional', 'monto_promedio' => 9999, 'meses_incluidos' => '["2026-10"]',
        ]);
        DB::table('vt_usuarios_bet')->insert([
            ['agencia_id' => '1', 'producto_id' => '1', 'tipo' => 'Tradicional', 'monto' => 3100, 'fecha' => '2026-10-01 00:00:00'],
            ['agencia_id' => '2', 'producto_id' => '1', 'tipo' => 'Tradicional', 'monto' => 6200, 'fecha' => '2026-10-01 00:00:00'],
        ]);
        $service = app(\App\Services\Bi\DiaEnCursoEncargados::class);
        DB::enableQueryLog();
        $this->assertSame(100.0, $service->consultar(['encargado_id' => $ana->id])['metaDiaria']);
        $this->assertSame(100.0, $service->consultar(['encargado_id' => $ana->id, 'empresa' => 'A', 'ruta' => 'R1'])['metaDiaria']);
        $this->assertSame(200.0, $service->consultar(['encargado_id' => $luis->id])['metaDiaria']);
        $this->assertSame(300.0, $service->consultar([])['metaDiaria']);
        $sumQueries = fn (): int => collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'SUM(monto) as monto'))->count();
        $this->assertSame(3, $sumQueries());
        DB::table('ventas_online_promedios_historicos')->update(['meses_incluidos' => '["2026-09"]']);
        $this->assertSame(0.0, $service->consultar(['encargado_id' => $ana->id])['metaDiaria']);
        $this->assertSame(0.0, $service->consultar(['encargado_id' => $ana->id])['metaDiaria']);
        $this->assertSame(4, $sumQueries());
        DB::table('ventas_online_promedios_historicos')->update(['meses_incluidos' => '["2026-10"]']);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 23:59:59'));
        $this->assertSame(100.0, $service->consultar(['encargado_id' => $ana->id])['metaDiaria']);
        $this->assertSame(4, $sumQueries());
        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00:01'));
        $this->assertSame(100.0, $service->consultar(['encargado_id' => $ana->id])['metaDiaria']);
        $this->assertSame(5, $sumQueries());
        DB::disableQueryLog();
        $this->travelBack();
    }

    public function test_filtered_zero_sales_card_counts_unique_nonempty_terminals_and_preserves_unavailable_sales(): void
    {
        foreach ([' 001 ', '1', ' 002 ', '2', null, '', '   '] as $terminal) {
            Agencia::query()->create([
                'terminal' => $terminal, 'sistema' => 'LOTOBET', 'estatus' => 1, 'empresa' => 'Grupo Joselito',
            ]);
        }
        $hoy = CarbonImmutable::today();
        $resumen = app(ResumenZonaBi::class);
        $resultado = $resumen->resumir(null, 'Grupo Joselito', null, $hoy, $hoy, collect());

        $this->assertSame(2, $resultado['indicadores']['terminalesEvaluadas']);
        $this->assertNull($resultado['indicadores']['terminalesConVenta']);
        $this->assertNull($resultado['indicadores']['terminalesSinVenta']);

        DB::table('catalogo_juegos')->insert(['producto_id' => '1', 'tipo' => 'Tradicional']);
        $lectura = BiVentaHora::factory()->create(['productos_terminales' => ['1' => ['1' => 10]]]);
        $resultado = $resumen->resumir(null, 'Grupo Joselito', null, $hoy, $hoy, collect([$lectura]));

        $this->assertSame(2, $resultado['indicadores']['terminalesEvaluadas']);
        $this->assertSame(1, $resultado['indicadores']['terminalesConVenta']);
        $this->assertSame(1, $resultado['indicadores']['terminalesSinVenta']);
        $this->assertSame(count(app(AgenciaTerminalCatalogo::class)->sinVentas($lectura, null, 'Grupo Joselito')), $resultado['indicadores']['terminalesSinVenta']);
    }

    public function test_zero_sales_list_accumulates_daily_lottery_sales_for_active_lotobet_terminals(): void
    {
        DB::table('catalogo_juegos')->insert([
            ['producto_id' => '1', 'tipo' => 'Tradicional'],
            ['producto_id' => '2', 'tipo' => 'No Tradicional'],
            ['producto_id' => '3', 'tipo' => 'Externa'],
            ['producto_id' => '4', 'tipo' => 'Recarga'],
        ]);
        foreach (range(1, 9) as $terminal) {
            Agencia::query()->create([
                'terminal' => '00'.$terminal, 'nombre_agencia' => 'Agencia '.$terminal,
                'sistema' => $terminal === 8 ? 'OTRO' : 'LOTOBET',
                'estatus' => $terminal === 9 ? 0 : 1,
                'empresa' => $terminal === 7 ? 'Empresa B' : 'Empresa A',
                'zona' => $terminal === 6 ? 'Sur' : 'Norte', 'ruta' => $terminal === 5 ? 'R2' : 'R1',
            ]);
        }
        Agencia::query()->create(['terminal' => '004', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        Agencia::query()->create(['terminal' => '   ', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(), 'hora' => 8,
            'productos_terminales' => ['4' => ['1' => 100]],
        ]);
        $lectura = BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(), 'hora' => 9,
            'productos_terminales' => ['1' => ['1' => 10], '2' => ['2' => 10], '3' => ['3' => 10], '4' => ['4' => 100]],
        ]);

        $this->withoutMiddleware()->withHeaders([
            'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Bi/Dashboard',
            'X-Inertia-Partial-Data' => 'terminalesSinVentas',
        ])->get(route('bi.index'))->assertOk()->assertJsonPath('props.terminalesSinVentas', [
            ['terminal' => '5', 'nombre' => 'Agencia 5', 'encargados' => []],
            ['terminal' => '6', 'nombre' => 'Agencia 6', 'encargados' => []],
            ['terminal' => '7', 'nombre' => 'Agencia 7', 'encargados' => []],
        ]);

        $this->get(route('bi.index', ['empresa' => 'Empresa A', 'zona' => 'Norte', 'ruta' => 'R1']))
            ->assertOk()->assertJsonPath('props.terminalesSinVentas', []);

        $lectura->update(['productos_terminales' => ['4' => ['1' => 1]]]);
        $this->get(route('bi.index', ['empresa' => 'Empresa A', 'zona' => 'Norte', 'ruta' => 'R1']))
            ->assertOk()->assertJsonPath('props.terminalesSinVentas', [
                ['terminal' => '1', 'nombre' => 'Agencia 1', 'encargados' => []],
                ['terminal' => '2', 'nombre' => 'Agencia 2', 'encargados' => []],
                ['terminal' => '3', 'nombre' => 'Agencia 3', 'encargados' => []],
            ]);
    }

    public function test_zero_sales_decreases_across_hours_and_resets_each_day_for_all_filters(): void
    {
        DB::table('catalogo_juegos')->insert([
            ['producto_id' => '1', 'tipo' => 'Tradicional'],
            ['producto_id' => '2', 'tipo' => 'Recarga'],
        ]);
        foreach (range(1, 3) as $terminal) {
            Agencia::query()->create([
                'terminal' => '00'.$terminal, 'nombre_agencia' => 'Agencia '.$terminal,
                'sistema' => 'LOTOBET', 'estatus' => 1,
                'empresa' => 'Empresa A', 'zona' => 'Norte', 'ruta' => 'R1',
            ]);
        }
        Agencia::query()->create(['terminal' => '1', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        BiVentaHora::factory()->create([
            'fecha' => today()->subDay()->toDateString(), 'hora' => 22,
            'productos_terminales' => ['3' => ['1' => 50]],
        ]);
        BiVentaHora::factory()->create([
            'hora' => 5, 'productos_terminales' => ['3' => ['1' => 50]],
        ]);
        $this->withoutMiddleware()->withHeaders([
            'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Bi/Dashboard',
            'X-Inertia-Partial-Data' => 'indicadores,terminalesSinVentas',
        ]);
        foreach ([
            6 => ['001' => ['1' => 10], '3' => ['2' => 20]],
            7 => ['1' => ['1' => 10], '2' => ['1' => 5]],
            8 => ['1' => ['1' => 0], '3' => ['2' => 30]],
            9 => ['3' => ['1' => 1]],
        ] as $hora => $productos) {
            BiVentaHora::factory()->create(['hora' => $hora, 'productos_terminales' => $productos]);
            $pendientes = $hora === 6 ? 2 : ($hora === 9 ? 0 : 1);
            foreach ([[], ['empresa' => 'Empresa A'], ['zona' => 'Norte'], ['ruta' => 'R1']] as $filtros) {
                $this->get(route('bi.index', $filtros))->assertOk()
                    ->assertJsonPath('props.indicadores.terminalesEvaluadas', 3)
                    ->assertJsonPath('props.indicadores.terminalesConVenta', 3 - $pendientes)
                    ->assertJsonPath('props.indicadores.terminalesSinVenta', $pendientes)
                    ->assertJsonCount($pendientes, 'props.terminalesSinVentas');
            }
        }
    }

    public function test_zero_sales_list_distinguishes_unavailable_detail_from_an_empty_list(): void
    {
        $catalogo = app(\App\Services\Bi\AgenciaTerminalCatalogo::class);
        $this->assertNull($catalogo->sinVentas(null));
        $lectura = BiVentaHora::factory()->create(['productos_terminales' => null]);
        $this->assertNull($catalogo->sinVentas($lectura));
        $lectura->update(['productos_terminales' => []]);
        $this->assertSame([], $catalogo->sinVentas($lectura));

        Agencia::query()->create(['terminal' => '001', 'agencia' => 'Nombre alterno', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        $this->assertSame([['terminal' => '1', 'nombre' => 'Nombre alterno']], $catalogo->sinVentas($lectura));
        DB::table('catalogo_juegos')->insert(['producto_id' => '1', 'tipo' => 'Tradicional']);
        $lectura->update(['productos_terminales' => ['1' => ['1' => 10]]]);
        $this->assertSame([], $catalogo->sinVentas($lectura));
    }

    public function test_daily_sales_comparison_uses_hourly_sales_and_closed_day_summaries(): void
    {
        $ayer = today()->subDay()->toDateString();
        $mesAnterior = today()->subMonthNoOverflow()->toDateString();
        foreach ([[$ayer, 150], [$mesAnterior, 200]] as [$fecha, $venta]) {
            DB::table('bi_venta_dias')->insert([
                'fecha' => $fecha,
                'tradicional' => $venta,
                'registros' => 1,
                'resumido_en' => now(),
            ]);
            DB::table('bi_premio_dias')->insert([
                'fecha' => $fecha,
                'premios' => $venta / 2,
                'registros' => 1,
                'resumido_en' => now(),
            ]);
        }
        Agencia::query()->create(['terminal' => '50091', 'sistema' => 'LOTOBET', 'estatus' => 1]);
        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(),
            'hora' => 11,
            'tradicional_acumulado' => 90,
            'no_tradicional_acumulado' => 30,
        ]);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertOk()
            ->assertJsonPath('props.indicadores.comparativoDia.hoy.ventas', 120)
            ->assertJsonPath('props.indicadores.comparativoDia.hoy.premios', null)
            ->assertJsonPath('props.indicadores.comparativoDia.hoy.resultado', null)
            ->assertJsonPath('props.indicadores.comparativoDia.hoy.agenciasActivas', 1)
            ->assertJsonPath('props.indicadores.comparativoDia.ayer.ventas', 150)
            ->assertJsonPath('props.indicadores.comparativoDia.ayer.premios', 75)
            ->assertJsonPath('props.indicadores.comparativoDia.ayer.resultado', 75)
            ->assertJsonPath('props.indicadores.comparativoDia.ayer.tasa', 50)
            ->assertJsonPath('props.indicadores.comparativoDia.mesAnterior.fecha', $mesAnterior)
            ->assertJsonPath('props.indicadores.comparativoDia.mesAnterior.ventas', 200)
            ->assertJsonPath('props.indicadores.comparativoDia.mesAnterior.agenciasActivas', null);

        DB::table('premios_bet')->insert(['fecha' => today()->toDateString(), 'monto' => 60]);

        $this->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertJsonPath('props.indicadores.comparativoDia.hoy.premios', 60)
            ->assertJsonPath('props.indicadores.comparativoDia.hoy.resultado', 60)
            ->assertJsonPath('props.indicadores.comparativoDia.hoy.tasa', 50);
    }

    public function test_bi_trend_requires_two_complete_weeks(): void
    {
        $dias = [];
        for ($offset = 1; $offset <= 14; $offset++) {
            $dias[] = [
                'fecha' => today()->subDays($offset)->toDateString(),
                'tradicional' => $offset <= 7 ? 200 : 100,
                'no_tradicional' => 0,
                'externas' => 0,
                'recargas' => 0,
                'otros' => 0,
                'registros' => 1,
                'resumido_en' => now(),
            ];
        }
        DB::table('bi_venta_dias')->insert($dias);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index'))
            ->assertOk()
            ->assertJsonPath('props.indicadores.tendencia7d', 100)
            ->assertJsonPath('props.indicadores.diasTendenciaActual', 7)
            ->assertJsonPath('props.indicadores.diasTendenciaAnterior', 7);
    }

    public function test_bi_category_chart_excludes_today_even_when_hourly_snapshot_exists(): void
    {
        DB::table('bi_venta_dias')->insert([
            'fecha' => today()->subDay()->toDateString(),
            'tradicional' => 100,
            'no_tradicional' => 40,
            'externas' => 5,
            'recargas' => 10,
            'otros' => 0,
            'registros' => 4,
            'resumido_en' => now(),
        ]);
        BiVentaHora::factory()->create([
            'fecha' => today()->toDateString(),
            'tradicional_acumulado' => 25,
            'no_tradicional_acumulado' => 15,
            'externas_acumulado' => 2,
            'recargas_acumulado' => 3,
            'otros_acumulado' => 0,
        ]);
        DB::table('bi_venta_dias')->insert([
            'fecha' => today()->toDateString(),
            'tradicional' => 999,
            'no_tradicional' => 0,
            'externas' => 0,
            'recargas' => 0,
            'otros' => 0,
            'registros' => 1,
            'resumido_en' => now(),
        ]);

        $this->withoutMiddleware()
            ->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => today()->subDay()->toDateString(), 'hasta' => today()->toDateString()]))
            ->assertOk()
            ->assertJsonPath('props.ventasPorCategoria.tradicional', 100)
            ->assertJsonPath('props.ventasPorCategoria.no_tradicional', 40)
            ->assertJsonPath('props.ventasPorCategoria.externas', 5)
            ->assertJsonPath('props.ventasPorCategoria.recargas', 10)
            ->assertJsonPath('props.ventasPorCategoria.total', 155)
            ->assertJsonPath('props.ventasPorCategoria.hasta', today()->subDay()->toDateString())
            ->assertJsonPath('props.ventasPorCategoria.diasSinDatos', 0)
            ->assertJsonCount(1, 'props.ventasPorCategoria.serie')
            ->assertJsonPath('props.ventasPorCategoria.serie.0.fecha', today()->subDay()->toDateString());

        $this->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => today()->toDateString(), 'hasta' => today()->toDateString()]))
            ->assertJsonPath('props.ventasPorCategoria.total', 0)
            ->assertJsonPath('props.ventasPorCategoria.hasta', null)
            ->assertJsonPath('props.ventasPorCategoria.serie', []);
    }

    public function test_recalculate_action_updates_closed_day_from_bet_table_without_using_api(): void
    {
        $fecha = today()->subDay()->toDateString();
        DB::table('vt_usuarios_bet')->insert([
            'producto_id' => '1', 'tipo' => 'Tradicional', 'monto' => 100, 'fecha' => $fecha,
        ]);
        app(ResumirVentasDia::class)->resumir(CarbonImmutable::parse($fecha));
        DB::table('vt_usuarios_bet')->insert([
            'producto_id' => '1', 'tipo' => 'Tradicional', 'monto' => 25, 'fecha' => $fecha,
        ]);

        $this->withoutMiddleware()
            ->post(route('bi.recalcular'), ['desde' => $fecha, 'hasta' => today()->toDateString()])
            ->assertRedirect(route('bi.index', ['desde' => $fecha, 'hasta' => today()->toDateString()]));

        $this->assertDatabaseHas('bi_venta_dias', [
            'fecha' => $fecha,
            'tradicional' => 125,
            'registros' => 2,
            'origen' => 'vt_usuarios_bet',
        ]);

        $this->withHeader('X-Inertia', 'true')
            ->get(route('bi.index', ['desde' => $fecha, 'hasta' => today()->toDateString()]))
            ->assertJsonPath('props.ventasPorCategoria.tradicional', 125);
    }

    public function test_local_manual_recalculate_executes_encargados_immediately_without_a_worker(): void
    {
        $this->app->instance('env', 'local');
        $fecha = CarbonImmutable::yesterday()->toDateString();
        $this->mock(\App\Services\Bi\PrecalculoEncargados::class)->shouldReceive('generarRango')->once()
            ->withArgs(fn ($desde, $hasta, bool $forzar): bool => $desde->toDateString() === $fecha && $hasta->toDateString() === $fecha && $forzar)
            ->andReturn(1);

        $this->withoutMiddleware()->post(route('bi.recalcular'), ['desde' => $fecha, 'hasta' => $fecha])
            ->assertRedirect();

        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }

    public function test_recalculate_action_rejects_today_only_and_ranges_over_31_days(): void
    {
        $this->withoutMiddleware()
            ->postJson(route('bi.recalcular'), ['desde' => today()->toDateString(), 'hasta' => today()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('desde');

        $this->postJson(route('bi.recalcular'), [
            'desde' => today()->subDays(32)->toDateString(),
            'hasta' => today()->subDay()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('hasta');
    }
}
