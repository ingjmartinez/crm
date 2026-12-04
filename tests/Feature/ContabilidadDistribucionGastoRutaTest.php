<?php

namespace Tests\Feature;

use App\Models\CentroCostoCuentaRuta;
use App\Models\CuentaContable;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ContabilidadDistribucionGastoRutaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $usuario = User::factory()->make();
        $usuario->setRelation('roles', new Collection([
            new \Spatie\Permission\Models\Role(['name' => 'superadmin', 'guard_name' => 'web']),
        ]));
        $this->actingAs($usuario);
        Cache::put('cuentas_ruta_empresa:168', [], now()->addMinute());
        Cache::put('cuentas_ruta_empresa:169', [], now()->addMinute());
        $this->crearEsquema();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('distribucion_gasto_ruta_mapeos');
        Schema::dropIfExists('ruta_agencia');
        Schema::dropIfExists('centros_de_costo');
        Schema::dropIfExists('movimientos_rutas_v2_gastos');
        Schema::dropIfExists('movimientos_rutas_v2_depositos');
        Schema::dropIfExists('bancos_operaciones');
        Schema::dropIfExists('centro_costo_cuenta_rutas');
        Schema::dropIfExists('cuentas_contables');
        Schema::dropIfExists('movimientos_rutas_v2_transacciones');
        Schema::dropIfExists('agencias');
        Schema::dropIfExists('rutas');

        parent::tearDown();
    }

    public function test_excel_exporta_la_pestana_activa_con_sus_encabezados_y_filtros(): void
    {
        $contenido = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()->getContent();
        $documento = new \DOMDocument;
        @$documento->loadHTML($contenido);
        $xpath = new \DOMXPath($documento);
        $script = $xpath->query('//script[contains(text(), "const tablasDistribucion = {}")]')->item(0)->textContent;
        $encabezados = [];
        foreach (['tablaSocios', 'tablaAgencias', 'tablaRutas', 'tablaIncidencias', 'tablaDepositosRuta', 'tablaGastosRuta'] as $id) {
            $encabezados['#'.$id] = [];
            foreach ($xpath->query('//*[@id="'.$id.'"]/thead/tr/th') as $celda) {
                $encabezados['#'.$id][] = trim($celda->textContent);
            }
        }
        $codigo = <<<'JS'
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const entrada = JSON.parse(readFileSync(0, 'utf8'));
const elementos = new Map();
let activa = 'socios';
let iniciar;
const pestanas = Object.fromEntries(['socios', 'agencias', 'rutas', 'incidencias', 'depositos', 'gastos'].map((clave) => [clave, {
    dataset: { tablaExportar: clave }, eventos: {}, addEventListener(nombre, accion) { this.eventos[nombre] = accion; },
}]));
function get(id) {
    if (!elementos.has(id)) elementos.set(id, { value: '', disabled: true, eventos: {}, addEventListener(nombre, accion) { this.eventos[nombre] = accion; } });
    return elementos.get(id);
}
globalThis.document = {
    getElementById: get, addEventListener(nombre, accion) { iniciar = accion; },
    querySelector() { return pestanas[activa]; },
    querySelectorAll(selector) { return selector.includes('pestanasDistribucion') ? Object.values(pestanas) : []; },
};
const tablas = new Map();
const exportaciones = [];
globalThis.$ = (selector) => ({ DataTable(opciones) {
    const tabla = {
        opciones, cantidad: opciones.data.length, eventos: {},
        rows(modificador) { if (modificador.search !== 'applied') throw new Error('Debe respetar la búsqueda.'); return { count: () => this.cantidad }; },
        on(nombre, accion) { this.eventos[nombre] = accion; },
        button(selectorBoton) {
            if (selectorBoton !== '.buttons-excel') throw new Error('Debe exportar Excel.');
            return { trigger() { exportaciones.push({ selector, archivo: opciones.buttons[0].filename, encabezados: entrada.encabezados[selector] }); } };
        },
    };
    tablas.set(selector, tabla);
    return tabla;
} });
$.fn = { DataTable: { isDataTable() { return false; } } };
vm.runInThisContext(entrada.script);
iniciar();
get('btnExcel').eventos.click();
const sinDatosIniciales = exportaciones.length === 0;
renderizarReporte({ meta: {}, data: [], detalle: [{}], rutas: [{}], incidencias: [{}], depositos_ruta: [{}], gastos_ruta: [{}] });
const sociosVacio = get('btnExcel').disabled;
const estados = [];
for (const clave of ['agencias', 'rutas', 'incidencias', 'depositos', 'gastos']) {
    activa = clave;
    pestanas[clave].eventos['shown.bs.tab']();
    estados.push(!get('btnExcel').disabled);
    get('btnExcel').eventos.click();
}
const depositos = tablas.get('#tablaDepositosRuta').opciones;
const gastos = tablas.get('#tablaGastosRuta').opciones;
const formatos = {
    deposito: depositos.buttons[0], gasto: gastos.buttons[0],
    debito: depositos.columns[2].render(1234.5, 'export'),
    creditoVacio: depositos.columns[3].render(null, 'export'),
    cuenta: depositos.columns[0].render('000123', 'export'),
};
const tablaGastos = tablas.get('#tablaGastosRuta');
tablaGastos.cantidad = 0;
tablaGastos.eventos['draw.dt']();
const busquedaVacia = get('btnExcel').disabled;
get('btnExcel').eventos.click();
tablaGastos.cantidad = 1;
tablaGastos.eventos['draw.dt']();
const busquedaConDatos = !get('btnExcel').disabled;
activa = 'socios';
pestanas.socios.eventos['shown.bs.tab']();
const regresaAVacio = get('btnExcel').disabled;
process.stdout.write(JSON.stringify({ sinDatosIniciales, sociosVacio, estados, exportaciones, formatos, busquedaVacia, busquedaConDatos, regresaAVacio }));
JS;
        $proceso = new Process(['node', '--input-type=module', '-e', $codigo]);
        $proceso->setInput(json_encode(['script' => $script, 'encabezados' => $encabezados], JSON_THROW_ON_ERROR));
        $proceso->mustRun();
        $resultado = json_decode($proceso->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        foreach (['sinDatosIniciales', 'sociosVacio', 'busquedaVacia', 'busquedaConDatos', 'regresaAVacio'] as $comprobacion) {
            $this->assertTrue($resultado[$comprobacion], $comprobacion);
        }
        $this->assertSame([true, true, true, true, true], $resultado['estados']);
        $this->assertCount(5, $resultado['exportaciones']);
        $this->assertSame('deposito_ruta_asiento', $resultado['exportaciones'][3]['archivo']);
        $this->assertSame(['Cuenta', 'Descripción', 'Débito', 'Crédito', 'Centro de costo', 'Movimiento'], $resultado['exportaciones'][3]['encabezados']);
        $this->assertSame('gasto_ruta_asiento', $resultado['exportaciones'][4]['archivo']);
        $this->assertSame(['Fecha', 'Ruta', 'Terminal', 'Cuenta', 'Nombre', 'Descripción', 'Débito', 'Crédito', 'IdCentroCosto', 'Centro de Costo'], $resultado['exportaciones'][4]['encabezados']);
        foreach (['deposito', 'gasto'] as $tipo) {
            $this->assertSame('excelHtml5', $resultado['formatos'][$tipo]['extend']);
            $this->assertNull($resultado['formatos'][$tipo]['title']);
            $this->assertSame('export', $resultado['formatos'][$tipo]['exportOptions']['orthogonal']);
            $this->assertSame(['search' => 'applied', 'order' => 'applied', 'page' => 'all', 'selected' => null], $resultado['formatos'][$tipo]['exportOptions']['modifier']);
        }
        $this->assertSame(1234.5, $resultado['formatos']['debito']);
        $this->assertSame('', $resultado['formatos']['creditoVacio']);
        $this->assertSame('000123', $resultado['formatos']['cuenta']);
    }

    public function test_distribuye_el_gasto_en_partes_iguales_por_agencia_y_agrupa_por_socio(): void
    {
        $rutaId = DB::table('rutas')->insertGetId([
            'nombre_ruta' => 'RUTA 05',
            'empresa' => 'Joselito',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (range(1, 10) as $indice) {
            $agenciaId = DB::table('agencias')->insertGetId([
                'agencia' => "AG-{$indice}",
                'nombre_agencia' => "Agencia {$indice}",
                'terminal' => (string) (1000 + $indice),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('ruta_agencia')->insert(['ruta_id' => $rutaId, 'agencia_id' => $agenciaId]);

            $socio = match (true) {
                $indice <= 4 => '1-Socio A',
                $indice <= 7 => '2-Socio B',
                default => '3-Socio C',
            };
            DB::table('centros_de_costo')->insert([
                'id_centro_costo' => $indice,
                'company_id' => '168',
                'id_viejo' => '00'.(1000 + $indice),
                'id_sub_grupo' => $socio,
                'inactivo' => false,
                'ocultar' => false,
            ]);
        }

        DB::table('movimientos_rutas_v2_gastos')->insert([
            'fecha' => '2026-08-10',
            'ruta_key' => 'RUTA 05 GJ',
            'ruta' => 'RUTA 05 GJ',
            'monto' => 5000,
            'concepto' => 'Combustible',
            'estado' => 'aplicado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-08-01',
            'fecha_fin' => '2026-08-31',
            'empresa' => 'GJ',
        ]))->assertOk();

        $payload = $response->json();
        $socios = collect($payload['data'])->keyBy('socio');

        $this->assertSame(5000.0, (float) $payload['meta']['total_gastos']);
        $this->assertSame(5000.0, (float) $payload['meta']['total_asignado_socios']);
        $this->assertSame(0.0, (float) $payload['meta']['total_pendiente']);
        $this->assertSame(10, $payload['meta']['total_agencias']);
        $this->assertSame(3, $payload['meta']['total_socios']);
        $this->assertSame(4, $socios['Socio A']['agencias']);
        $this->assertSame(2000.0, (float) $socios['Socio A']['gasto_socio']);
        $this->assertSame(1500.0, (float) $socios['Socio B']['gasto_socio']);
        $this->assertSame(1500.0, (float) $socios['Socio C']['gasto_socio']);
        $this->assertSame(5000.0, (float) collect($payload['detalle'])->sum('gasto_agencia'));
    }

    public function test_conserva_el_monto_de_una_agencia_sin_socio_como_pendiente(): void
    {
        $rutaId = DB::table('rutas')->insertGetId(['nombre_ruta' => 'RUTA 01', 'empresa' => 'Negosur']);

        foreach ([2001, 2002] as $terminal) {
            $agenciaId = DB::table('agencias')->insertGetId([
                'agencia' => "AG-{$terminal}",
                'nombre_agencia' => "Agencia {$terminal}",
                'terminal' => (string) $terminal,
            ]);
            DB::table('ruta_agencia')->insert(['ruta_id' => $rutaId, 'agencia_id' => $agenciaId]);
        }

        DB::table('centros_de_costo')->insert([
            'id_centro_costo' => 20,
            'company_id' => '169',
            'id_viejo' => '002001',
            'id_sub_grupo' => '20-Socio Unico',
            'inactivo' => false,
            'ocultar' => false,
        ]);
        DB::table('movimientos_rutas_v2_gastos')->insert([
            'fecha' => '2026-08-11',
            'ruta_key' => 'RUTA 01 NG',
            'ruta' => 'RUTA 01 NG',
            'monto' => 100,
            'concepto' => 'Peaje',
            'estado' => 'aplicado',
        ]);

        $payload = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-08-01',
            'fecha_fin' => '2026-08-31',
        ]))->assertOk()->json();

        $this->assertSame(50.0, (float) $payload['meta']['total_asignado_socios']);
        $this->assertSame(50.0, (float) $payload['meta']['total_pendiente']);
        $this->assertSame(1, $payload['meta']['total_incidencias']);
        $this->assertSame('sin_socio', $payload['incidencias'][0]['tipo']);
        $this->assertCount(2, $payload['gastos_ruta']);
        $this->assertEqualsWithDelta(50.0, collect($payload['gastos_ruta'])->sum('debito'), 0.001);
        $this->assertEqualsWithDelta(50.0, collect($payload['gastos_ruta'])->sum('credito'), 0.001);
    }

    public function test_ajusta_los_centavos_para_que_el_detalle_cuadre_con_el_gasto(): void
    {
        $rutaId = DB::table('rutas')->insertGetId(['nombre_ruta' => 'RUTA 09', 'empresa' => 'Joselito']);

        foreach ([3001, 3002, 3003] as $indice => $terminal) {
            $agenciaId = DB::table('agencias')->insertGetId(['agencia' => "AG-{$terminal}", 'terminal' => (string) $terminal]);
            DB::table('ruta_agencia')->insert(['ruta_id' => $rutaId, 'agencia_id' => $agenciaId]);
            DB::table('centros_de_costo')->insert([
                'id_centro_costo' => 30 + $indice,
                'company_id' => '168',
                'id_viejo' => (string) $terminal,
                'id_sub_grupo' => '30-Socio Redondeo',
                'inactivo' => false,
                'ocultar' => false,
            ]);
        }

        DB::table('movimientos_rutas_v2_gastos')->insert([
            'fecha' => '2026-08-12', 'ruta_key' => 'RUTA 09', 'ruta' => 'RUTA 09',
            'monto' => 100, 'concepto' => 'Prueba', 'estado' => 'aplicado',
        ]);

        $payload = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-08-01', 'fecha_fin' => '2026-08-31',
        ]))->assertOk()->json();

        $montos = collect($payload['detalle'])->pluck('gasto_agencia')->sortDesc()->values()->all();
        $this->assertSame([33.34, 33.33, 33.33], $montos);
        $this->assertSame(100.0, (float) collect($payload['detalle'])->sum('gasto_agencia'));
    }

    public function test_permite_relacionar_una_ruta_del_gasto_con_varios_socios_usando_id_grupo_e_id_sub_grupo(): void
    {
        DB::table('movimientos_rutas_v2_gastos')->insert([
            'fecha' => '2026-08-11', 'ruta_key' => 'TAMAYO', 'ruta' => 'Tamayo',
            'monto' => 600, 'concepto' => 'Combustible', 'estado' => 'aplicado',
        ]);

        foreach (range(1, 6) as $indice) {
            DB::table('centros_de_costo')->insert([
                'id_centro_costo' => 100 + $indice,
                'company_id' => '168-Grupo Joselito',
                'id_grupo' => '61-Ruta Contable Tamayo',
                'id_sub_grupo' => $indice <= 4 ? '45-Socio A' : '46-Socio B',
                'id_viejo' => (string) (5000 + $indice),
                'descripcion' => "Agencia {$indice}",
                'inactivo' => false,
                'ocultar' => false,
            ]);
        }

        $this->get(route('operaciones.distribucion-gastos-ruta'))
            ->assertOk()
            ->assertSee('Tamayo');
        $this->postJson(route('operaciones.distribucion-gastos-ruta.mapeos.store'), [
            'ruta_key' => 'TAMAYO', 'id_grupo' => '61', 'id_sub_grupo' => '45',
        ])->assertUnprocessable()->assertJsonValidationErrors('company_id');

        $this->getJson(route('operaciones.distribucion-gastos-ruta.subgrupos', [
            'id_grupo' => '61',
            'company_id' => '168',
        ]))
            ->assertOk()
            ->assertJsonPath('subgrupos.0.id', '45')
            ->assertJsonPath('subgrupos.0.nombre', 'Socio A')
            ->assertJsonPath('subgrupos.0.terminales', 4)
            ->assertJsonPath('subgrupos.1.id', '46')
            ->assertJsonPath('subgrupos.1.terminales', 2);

        $this->postJson(route('operaciones.distribucion-gastos-ruta.mapeos.store'), [
            'ruta_key' => 'TAMAYO', 'id_grupo' => '61', 'id_sub_grupos' => ['45', '46'], 'company_id' => '168',
        ])->assertOk()
            ->assertJsonCount(2, 'mapeos')
            ->assertJsonPath('terminales', 6);

        $this->assertDatabaseCount('distribucion_gasto_ruta_mapeos', 2);

        $this->get(route('operaciones.distribucion-gastos-ruta'))
            ->assertOk()
            ->assertViewHas('mapeosAgrupados', function ($mapeosAgrupados): bool {
                return $mapeosAgrupados->count() === 1
                    && $mapeosAgrupados->first()['ruta_nombre'] === 'Tamayo'
                    && count($mapeosAgrupados->first()['socios']) === 2;
            })
            ->assertSee('Socios relacionados')
            ->assertSee('Ver socios')
            ->assertSee('Buscar ruta agregada')
            ->assertSee('id="buscarRutaAgregada"', false)
            ->assertSee('function filtrarRutasAgregadas(event)', false)
            ->assertSee('id="modalSociosRuta0"', false)
            ->assertSee('45 - Socio A')
            ->assertSee('46 - Socio B');

        $this->postJson(route('operaciones.distribucion-gastos-ruta.mapeos.store'), [
            'ruta_key' => 'TAMAYO', 'id_grupo' => '61', 'id_sub_grupo' => '45', 'company_id' => '168',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('ruta_key')
            ->assertJsonPath('errors.ruta_key.0', 'Esta ruta ya fue agregada. Elimine su configuración actual antes de volver a registrarla.');

        $payload = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-08-01', 'fecha_fin' => '2026-08-31',
        ]))->assertOk()->json();
        $socios = collect($payload['data'])->keyBy('socio');

        $this->assertSame(6, $payload['meta']['total_agencias']);
        $this->assertSame(600.0, (float) $payload['meta']['total_asignado_socios']);
        $this->assertSame(4, $socios['Socio A']['agencias']);
        $this->assertSame(400.0, (float) $socios['Socio A']['gasto_socio']);
        $this->assertSame(200.0, (float) $socios['Socio B']['gasto_socio']);

        $pdf = $this->get(route('operaciones.distribucion-gastos-ruta.pdf', [
            'fecha_ini' => '2026-08-01',
            'fecha_fin' => '2026-08-31',
            'empresa' => 'todas',
            'ruta_key' => 'TAMAYO',
        ]))->assertOk();

        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringContainsString('distribucion_gastos_tamayo', (string) $pdf->headers->get('content-disposition'));
    }

    public function test_combina_combustible_general_gasto_directo_y_excluye_el_heredado_sin_clasificar(): void
    {
        foreach ([5001, 5002] as $indice => $terminal) {
            DB::table('centros_de_costo')->insert([
                'id_centro_costo' => 500 + $indice,
                'company_id' => '168-Grupo Joselito',
                'id_grupo' => '61-Ruta Tamayo',
                'id_sub_grupo' => '45-Socio A',
                'id_viejo' => (string) $terminal,
                'descripcion' => "Agencia {$terminal}",
                'inactivo' => false,
                'ocultar' => false,
            ]);
        }
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            'ruta_key' => 'TAMAYO', 'ruta_nombre' => 'Tamayo', 'company_id' => '168',
            'id_grupo' => '61', 'nombre_grupo' => 'Ruta Tamayo', 'id_sub_grupo' => '45',
            'nombre_socio' => 'Socio A', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('movimientos_rutas_v2_gastos')->insert([
            'fecha' => '2026-08-11', 'ruta_key' => 'TAMAYO', 'ruta' => 'Tamayo', 'monto' => 1000,
            'concepto' => 'Combustibles Y Lubricantes', 'cuenta_codigo' => '600120005',
            'cuenta_descripcion' => 'Combustibles Y Lubricantes', 'distribucion_tipo' => 'ruta', 'estado' => 'aplicado',
        ]);
        DB::table('movimientos_rutas_v2_gastos')->insert([
            'fecha' => '2026-08-11', 'ruta_key' => 'TAMAYO', 'ruta' => 'Tamayo', 'monto' => 300,
            'concepto' => 'Mantenimiento De Vehículos', 'cuenta_codigo' => '600120016',
            'cuenta_descripcion' => 'Mantenimiento De Vehículos', 'distribucion_tipo' => 'terminal',
            'terminal_destino' => '5001', 'agencia_destino' => 'Agencia 5001',
            'socio_codigo' => '45', 'socio_nombre' => 'Socio A', 'estado' => 'aplicado',
        ]);
        DB::table('movimientos_rutas_v2_gastos')->insert([
            'fecha' => '2026-08-11', 'ruta_key' => 'TAMAYO', 'ruta' => 'Tamayo', 'monto' => 50,
            'concepto' => 'Concepto anterior', 'cuenta_codigo' => null, 'cuenta_descripcion' => null,
            'distribucion_tipo' => null, 'estado' => 'aplicado',
        ]);

        $payload = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-08-01', 'fecha_fin' => '2026-08-31',
        ]))->assertOk()->json();

        $this->assertSame(1300.0, (float) $payload['meta']['total_gastos']);
        $this->assertSame(1300.0, (float) $payload['meta']['total_asignado_socios']);
        $this->assertSame(50.0, (float) $payload['meta']['total_pendiente_clasificar']);
        $this->assertSame('pendiente_clasificacion', $payload['incidencias'][0]['tipo']);
        $this->assertSame(2, $payload['rutas'][0]['gastos']);
        $this->assertSame(1300.0, (float) $payload['rutas'][0]['gasto_ruta']);
        $this->assertSame(['600120005', '600120016'], collect($payload['data'])->pluck('cuenta_codigo')->sort()->values()->all());
        $this->assertSame(800.0, (float) collect($payload['detalle'])->where('terminal', '5001')->sum('gasto_agencia'));
        $this->assertSame(500.0, (float) collect($payload['detalle'])->where('terminal', '5002')->sum('gasto_agencia'));
    }

    public function test_el_reporte_esta_registrado_en_el_modulo_de_operaciones(): void
    {
        $this->get(route('operaciones.distribucion-gastos-ruta'))
            ->assertOk()
            ->assertViewIs('contabilidad.reportes.distribucion-gastos-ruta');

        $item = collect(config('module_hubs.operaciones.items'))
            ->firstWhere('nombre', 'Distribucion de Gastos de Ruta');

        $this->assertNotNull($item);
        $this->assertSame('/operaciones/distribucion-gastos-ruta', $item['url']);
        $this->assertNull(
            collect(config('module_hubs.contabilidad.items'))->firstWhere('nombre', 'Distribucion de Gastos de Ruta')
        );
    }

    public function test_muestra_una_sola_fila_por_ruta_y_los_socios_en_un_modal(): void
    {
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            [
                'ruta_key' => 'RUTA HAINA', 'ruta_nombre' => 'Ruta Haina', 'company_id' => '168',
                'id_grupo' => '84', 'nombre_grupo' => 'Ruta Haina', 'id_sub_grupo' => '64',
                'nombre_socio' => 'Socio Uno', 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'ruta_key' => 'RUTA HAINA', 'ruta_nombre' => 'Ruta Haina', 'company_id' => '169',
                'id_grupo' => '84', 'nombre_grupo' => 'Ruta Haina', 'id_sub_grupo' => '65',
                'nombre_socio' => 'Socio Dos', 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);
        DB::table('centros_de_costo')->insert([
            [
                'id_centro_costo' => 701, 'company_id' => '168-Grupo Joselito', 'id_grupo' => '84-Ruta Haina',
                'id_sub_grupo' => '64-Socio Uno', 'id_viejo' => '7001', 'descripcion' => 'Terminal 7001',
                'inactivo' => false, 'ocultar' => false,
            ],
            [
                'id_centro_costo' => 702, 'company_id' => '168-Grupo Joselito', 'id_grupo' => '84-Ruta Haina',
                'id_sub_grupo' => '64-Socio Uno', 'id_viejo' => '7002', 'descripcion' => 'Terminal 7002',
                'inactivo' => false, 'ocultar' => false,
            ],
            [
                'id_centro_costo' => 703, 'company_id' => '169-Negosur', 'id_grupo' => '84-Ruta Haina',
                'id_sub_grupo' => '65-Socio Dos', 'id_viejo' => '7003', 'descripcion' => 'Terminal 7003',
                'inactivo' => false, 'ocultar' => false,
            ],
        ]);

        $response = $this->get(route('operaciones.distribucion-gastos-ruta'))
            ->assertOk()
            ->assertViewHas('mapeosAgrupados', function ($mapeosAgrupados): bool {
                return $mapeosAgrupados->count() === 1
                    && collect($mapeosAgrupados->first()['company_ids'])->map(fn ($id): string => (string) $id)->sort()->values()->all() === ['168', '169']
                    && count($mapeosAgrupados->first()['socios']) === 2;
            })
            ->assertSee('Terminales')
            ->assertSee('Ver socios')
            ->assertSee('Socio Uno')
            ->assertSee('Socio Dos');

        $grupoMapeo = $response->viewData('mapeosAgrupados')->first();
        $this->assertSame(3, $grupoMapeo['terminales']);
        $this->assertSame([64 => 2, 65 => 1], collect($grupoMapeo['socios'])->pluck('terminales', 'id_sub_grupo')->sortKeys()->all());

        $this->assertSame(1, substr_count($response->getContent(), 'data-bs-target="#modalSociosRuta'));
        $this->assertSame(2, substr_count($response->getContent(), 'class="btn btn-sm btn-outline-danger btn-eliminar-mapeo"'));

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);

        $this->assertCount(1, $xpath->query('//*[@id="modalesSociosRuta"]'));
        $this->assertCount(0, $xpath->query('//*[@id="modalesSociosRuta"]//ancestor::*[contains(concat(" ", normalize-space(@class), " "), " main-content ")]'));
    }

    public function test_muestra_el_centro_de_costo_de_la_ruta_importado_del_api(): void
    {
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            'ruta_key' => 'RUTA DISTRITO', 'ruta_nombre' => 'Ruta Distrito', 'company_id' => '168',
            'id_grupo' => '68', 'nombre_grupo' => 'Gj Ruta 02 - Distrito', 'id_sub_grupo' => '65',
            'nombre_socio' => 'Consorcio De Bancas Joselito', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('centros_de_costo')->insert([
            [
                'id_centro_costo' => 1101, 'company_id' => '168-Consorcio Joselito Srl',
                'id_grupo' => '68-05 - Gj Ruta 02 - Distrito', 'id_sub_grupo' => '65-Consorcio De Bancas Joselito',
                'id_viejo' => '001101', 'descripcion' => 'Grupo: Ruta Distrito 2 Euris',
                'inactivo' => false, 'ocultar' => false,
            ],
            [
                'id_centro_costo' => 1102, 'company_id' => '168-Consorcio Joselito Srl',
                'id_grupo' => '68-05 - Gj Ruta 02 - Distrito', 'id_sub_grupo' => '65-Consorcio De Bancas Joselito',
                'id_viejo' => '7001', 'descripcion' => 'Terminal 7001',
                'inactivo' => false, 'ocultar' => false,
            ],
            [
                'id_centro_costo' => 1103, 'company_id' => '169-Otra Empresa',
                'id_grupo' => '68-05 - Gj Ruta 02 - Distrito', 'id_sub_grupo' => '65-Consorcio De Bancas Joselito',
                'id_viejo' => null, 'descripcion' => 'Grupo: Ruta Distrito 2 Euris',
                'inactivo' => false, 'ocultar' => false,
            ],
        ]);

        $response = $this->get(route('operaciones.distribucion-gastos-ruta'))
            ->assertOk()
            ->assertSee('Centro de costo ruta');

        $grupoMapeo = $response->viewData('mapeosAgrupados')->first();
        $this->assertSame([1101], $grupoMapeo['centros_costo_ruta']);
        $this->assertSame([1101], $grupoMapeo['socios'][0]['centros_costo_ruta']);
        $this->assertSame(2, substr_count($response->getContent(), '<td>1101</td>'));
        $response->assertDontSee('form-centro-costo-ruta', false)->assertDontSee('Guardar centro');
    }

    public function test_muestra_centro_de_ruta_cibao_sin_dos_puntos_y_conserva_charles_y_el_aislamiento_por_empresa(): void
    {
        foreach (['153' => 'Cibao', '164' => 'Charles'] as $grupo => $nombre) {
            DB::table('distribucion_gasto_ruta_mapeos')->insert([
                'ruta_key' => 'RUTA '.strtoupper($nombre), 'ruta_nombre' => 'Ruta '.$nombre, 'company_id' => '168',
                'id_grupo' => (string) $grupo, 'nombre_grupo' => $nombre, 'id_sub_grupo' => '65',
                'nombre_socio' => 'Consorcio De Bancas Joselito', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach ([
            [4059, '168', '153-05 - Gj Ruta Cibao', 'Grupo Cibao (waner)', null, false, false],
            [5182, '168', '164-05 - Gj Ruta Charles', 'Grupo: Ruta Charles', null, false, false],
            [6001, '169', '153-05 - Gj Ruta Cibao', 'Grupo Cibao otra empresa', null, false, false],
            [6002, '168', '153-05 - Gj Ruta Cibao', 'Grupo Cibao inactivo', null, true, false],
            [6003, '168', '153-05 - Gj Ruta Cibao', 'Grupo Cibao oculto', null, false, true],
            [6004, '168', '153-05 - Gj Ruta Cibao', 'Grupo Cibao agencia', '12345', false, false],
            [6005, '168', '155-Otra ruta', 'Grupo Cibao otra ruta', null, false, false],
        ] as [$codigo, $empresa, $grupo, $descripcion, $terminal, $inactivo, $ocultar]) {
            DB::table('centros_de_costo')->insert(['id_centro_costo' => $codigo, 'company_id' => $empresa,
                'id_grupo' => $grupo, 'descripcion' => $descripcion, 'id_viejo' => $terminal,
                'inactivo' => $inactivo, 'ocultar' => $ocultar]);
        }
        $grupos = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()->viewData('mapeosAgrupados');
        $cibao = $grupos->firstWhere('ruta_key', 'RUTA CIBAO');
        $charles = $grupos->firstWhere('ruta_key', 'RUTA CHARLES');
        $this->assertSame([4059], $cibao['centros_costo_ruta']);
        $this->assertSame([4059], $cibao['socios'][0]['centros_costo_ruta']);
        $this->assertSame([5182], $charles['centros_costo_ruta']);
    }

    public function test_distribucion_reconoce_ruta_bani_03_de_empresa_169(): void
    {
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            'ruta_key' => 'NG RUTA BANI 3', 'ruta_nombre' => '05 - Ng Ruta Bani 3', 'company_id' => '169',
            'id_grupo' => '148', 'nombre_grupo' => 'Ng Ruta Bani 3', 'id_sub_grupo' => '103',
            'nombre_socio' => 'Negosur', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('centros_de_costo')->insert(['id_centro_costo' => 2650, 'company_id' => '169',
            'id_grupo' => '148-05 - Ng Ruta Bani 3', 'descripcion' => 'Ruta Bani 03', 'id_viejo' => null,
            'id_sub_grupo' => null, 'inactivo' => false, 'ocultar' => false]);
        $grupo = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()->viewData('mapeosAgrupados')->first();
        $this->assertSame([2650], $grupo['centros_costo_ruta']);
        $this->assertSame([2650], $grupo['socios'][0]['centros_costo_ruta']);
    }

    public function test_apertura_no_asigna_cuentas_por_nombre_si_no_fueron_configuradas(): void
    {
        Cache::forget('cuentas_ruta_empresa:168');
        Cache::forget('cuentas_ruta_empresa:169');
        Http::fake(['*' => Http::response([], 500)]);
        CuentaContable::query()->create(['company_id' => '168', 'cuenta' => '100130007', 'descripcion' => 'Ruta Distrito 2']);
        CuentaContable::query()->create(['company_id' => '169', 'cuenta' => '100130003', 'descripcion' => 'Ruta Bani 9']);

        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            ['ruta_key' => 'RUTA DISTRITO', 'ruta_nombre' => 'Ruta Distrito', 'company_id' => '168',
                'id_grupo' => '68', 'nombre_grupo' => 'Distrito 02 Euris', 'id_sub_grupo' => '65',
                'nombre_socio' => 'Socio', 'created_at' => now(), 'updated_at' => now()],
            ['ruta_key' => 'RUTA BANI 9', 'ruta_nombre' => 'Ruta Bani 9', 'company_id' => '169',
                'id_grupo' => '42', 'nombre_grupo' => '05 - Ng Ruta Bani 9', 'id_sub_grupo' => '66',
                'nombre_socio' => 'Socio', 'created_at' => now(), 'updated_at' => now()],
            ['ruta_key' => 'RUTA SIN CUENTA', 'ruta_nombre' => 'Ruta Sin Cuenta', 'company_id' => '169',
                'id_grupo' => '43', 'nombre_grupo' => '05 - Ng Ruta Sin Cuenta', 'id_sub_grupo' => '67',
                'nombre_socio' => 'Socio', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()
            ->assertSee('Cuenta contable de ruta (crédito)')
            ->assertSee('Sin Cuenta Ruta (Atr8) única en Centros de costo')
            ->assertDontSee('100130007 - Ruta Distrito 2')
            ->assertDontSee('100130003 - Ruta Bani 9');
        $rutas = $response->viewData('mapeosAgrupados')->keyBy('ruta_key');
        $this->assertNull($rutas['RUTA DISTRITO']['cuentas_credito'][0]['cuenta_codigo']);
        $this->assertNull($rutas['RUTA BANI 9']['cuentas_credito'][0]['cuenta_codigo']);
        $this->assertNull($rutas['RUTA SIN CUENTA']['cuentas_credito'][0]['cuenta_codigo']);
        Http::assertNothingSent();
    }

    public function test_apertura_con_muchas_rutas_y_cache_vacia_no_depende_del_api(): void
    {
        Cache::forget('cuentas_ruta_empresa:168');
        Cache::forget('cuentas_ruta_empresa:169');
        Http::fake(['*' => Http::response([], 500)]);
        foreach (range(1, 40) as $numero) {
            \App\Models\DistribucionGastoRutaMapeo::query()->create([
                'ruta_key' => 'RUTA '.$numero, 'ruta_nombre' => 'Ruta '.$numero, 'company_id' => '168',
                'id_grupo' => (string) $numero, 'nombre_grupo' => 'Ruta '.$numero,
                'id_sub_grupo' => '65', 'nombre_socio' => 'Socio',
            ]);
        }
        DB::enableQueryLog();
        try {
            $response = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk();
            $this->assertCount(40, $response->viewData('mapeosAgrupados'));
            $consultasCatalogo = collect(DB::getQueryLog())->filter(fn (array $consulta): bool => str_contains($consulta['query'], 'from "cuentas_contables"'));
            $this->assertCount(0, $consultasCatalogo);
            Http::assertNothingSent();
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_indices_de_catalogo_de_rutas_son_reversibles_y_no_reemplazan_indices_existentes(): void
    {
        Schema::table('movimientos_rutas_v2_transacciones', function (Blueprint $table): void {
            $table->index(['fecha', 'ruta_key'], 'mrv2_fecha_ruta_existente');
        });
        $archivo = glob(database_path('migrations/*_add_route_catalog_indexes_to_movimientos_rutas_v2_tables.php'))[0];
        $migracion = require $archivo;
        $migracion->up();
        $migracion->up();
        $this->assertTrue(Schema::hasIndex('movimientos_rutas_v2_transacciones', 'mrv2_transacciones_catalogo_ruta_idx'));
        $this->assertTrue(Schema::hasIndex('movimientos_rutas_v2_gastos', 'mrv2_gastos_catalogo_ruta_idx'));
        $migracion->down();
        $migracion->down();
        $this->assertFalse(Schema::hasIndex('movimientos_rutas_v2_transacciones', 'mrv2_transacciones_catalogo_ruta_idx'));
        $this->assertFalse(Schema::hasIndex('movimientos_rutas_v2_gastos', 'mrv2_gastos_catalogo_ruta_idx'));
        $this->assertTrue(Schema::hasIndex('movimientos_rutas_v2_transacciones', 'mrv2_fecha_ruta_existente'));
    }

    public function test_muestra_depositos_aplicados_del_periodo_con_su_centro_de_costo_de_ruta(): void
    {
        $cuentaId = DB::table('cuentas_contables')->insertGetId(['cuenta' => '100210003', 'descripcion' => 'Banreservas']);
        DB::table('bancos_operaciones')->insert(['nombre' => 'Ban Reservas', 'empresa_id' => '168', 'cuenta_codigo' => '100210003', 'cuenta_contable_id' => $cuentaId]);
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            'ruta_key' => 'RUTA DISTRITO', 'ruta_nombre' => 'Ruta Distrito', 'company_id' => '168',
            'id_grupo' => '68', 'nombre_grupo' => 'Distrito', 'id_sub_grupo' => '65',
            'nombre_socio' => 'Socio', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('centros_de_costo')->insert([
            'id_centro_costo' => 1101, 'company_id' => '168-Consorcio Joselito Srl',
            'id_grupo' => '68-05 - Gj Ruta 02 - Distrito', 'descripcion' => 'Grupo: Ruta Distrito 2',
            'inactivo' => false, 'ocultar' => false,
        ]);
        DB::table('movimientos_rutas_v2_depositos')->insert([
            ['fecha' => '2026-08-10', 'ruta_key' => 'RUTA DISTRITO', 'ruta' => 'Ruta Distrito', 'banco' => 'Ban Reservas', 'cuenta_banco' => '100210003', 'monto' => 87051, 'estado' => 'aplicado'],
            ['fecha' => '2026-08-12', 'ruta_key' => 'RUTA DISTRITO', 'ruta' => 'Ruta Distrito', 'banco' => 'Ban Reservas', 'cuenta_banco' => null, 'monto' => 125, 'estado' => 'aplicado'],
            ['fecha' => '2026-08-11', 'ruta_key' => 'RUTA DISTRITO', 'ruta' => 'Ruta Distrito', 'banco' => 'Ban Reservas', 'cuenta_banco' => null, 'monto' => 500, 'estado' => 'anulado'],
            ['fecha' => '2026-09-01', 'ruta_key' => 'RUTA DISTRITO', 'ruta' => 'Ruta Distrito', 'banco' => 'Ban Reservas', 'cuenta_banco' => null, 'monto' => 100, 'estado' => 'aplicado'],
            ['fecha' => '2026-08-10', 'ruta_key' => 'RUTA NORTE NG', 'ruta' => 'Ruta Norte NG', 'banco' => 'Ban Reservas', 'cuenta_banco' => null, 'monto' => 200, 'estado' => 'aplicado'],
        ]);

        $payload = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-08-01', 'fecha_fin' => '2026-08-31', 'empresa' => 'GJ',
        ]))->assertOk()->json();

        $this->assertCount(4, $payload['depositos_ruta']);
        $this->assertSame('001101', $payload['depositos_ruta'][0]['centro_costo']);
        $this->assertSame('100210003', $payload['depositos_ruta'][0]['cuenta']);
        $this->assertSame('Deposito Ruta Distrito Ban Reservas al 10/08/2026', $payload['depositos_ruta'][0]['descripcion']);
        $this->assertSame(87051.0, (float) $payload['depositos_ruta'][0]['debito']);
        $this->assertNull($payload['depositos_ruta'][0]['credito']);
        $this->assertNull($payload['depositos_ruta'][1]['debito']);
        $this->assertSame(87051.0, (float) $payload['depositos_ruta'][1]['credito']);
        $this->assertSame('Deposito', $payload['depositos_ruta'][0]['movimiento']);
        $this->assertSame('Validar cuenta de ruta', $payload['depositos_ruta'][1]['cuenta']);
        $this->assertSame('Deposito', $payload['depositos_ruta'][1]['movimiento']);
        $this->assertSame('100210003', $payload['depositos_ruta'][2]['cuenta']);
        $this->assertSame(125.0, (float) $payload['depositos_ruta'][2]['debito']);
    }

    public function test_gasto_ruta_genera_un_asiento_balanceado_por_agencia_asignada(): void
    {
        Cache::put('cuentas_ruta_empresa:168', [
            ['cuenta' => '100130010', 'descripcion' => 'Ruta Tamayo'],
        ], now()->addMinute());
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            'ruta_key' => 'TAMAYO', 'ruta_nombre' => 'Tamayo', 'company_id' => '168',
            'id_grupo' => '61', 'nombre_grupo' => 'Ruta Tamayo', 'id_sub_grupo' => '45',
            'nombre_socio' => 'Socio A', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cuentaManual = CuentaContable::query()->create(['company_id' => '168', 'cuenta' => '100130099', 'descripcion' => 'Cuenta manual Tamayo']);
        CentroCostoCuentaRuta::factory()->create(['company_id' => '168', 'ruta_key' => '61', 'cuenta_ruta_id' => $cuentaManual->id]);
        foreach ([5001 => 101, 5002 => 102] as $terminal => $centroId) {
            DB::table('centros_de_costo')->insert([
                'id_centro_costo' => $centroId, 'company_id' => '168', 'id_grupo' => '61',
                'id_sub_grupo' => '45', 'id_viejo' => (string) $terminal,
                'descripcion' => "Agencia {$terminal}", 'inactivo' => false, 'ocultar' => false,
                'atributos' => json_encode(['Atr8' => '100130010']),
            ]);
        }
        DB::table('movimientos_rutas_v2_gastos')->insert([
            'fecha' => '2026-08-11', 'ruta_key' => 'TAMAYO', 'ruta' => 'Tamayo',
            'monto' => 100.01, 'concepto' => 'Combustible', 'cuenta_codigo' => '600120005',
            'cuenta_descripcion' => 'Combustibles Y Lubricantes', 'distribucion_tipo' => 'ruta', 'estado' => 'aplicado',
        ]);

        $response = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-08-01', 'fecha_fin' => '2026-08-31', 'empresa' => 'GJ',
        ]))->assertOk();
        $asiento = collect($response->json('gastos_ruta'));

        $this->assertCount(4, $asiento);
        $this->assertEqualsWithDelta(100.01, $asiento->sum('debito'), 0.001);
        $this->assertEqualsWithDelta(100.01, $asiento->sum('credito'), 0.001);
        $this->assertSame(['000101', '000102'], $asiento->pluck('centro_costo')->unique()->values()->all());
        $this->assertSame(['600120005', '100130010'], $asiento->take(2)->pluck('cuenta')->all());
        $this->assertSame('2026-08-11', $asiento->first()['fecha']);
        $plantilla = file_get_contents(resource_path('views/contabilidad/reportes/distribucion-gastos-ruta.blade.php'));
        $this->assertStringContainsString('Gasto ruta</button>', $plantilla);
        $this->assertStringContainsString('id="tablaGastosRuta"', $plantilla);
    }

    public function test_muestra_cuenta_ruta_del_api_y_la_usa_en_credito_del_deposito(): void
    {
        $cuenta = CuentaContable::query()->create(['company_id' => '169', 'cuenta' => '100130017', 'descripcion' => 'Ruta San Cristobal 1 Rafaela']);
        CentroCostoCuentaRuta::factory()->create(['company_id' => '169', 'ruta_key' => '113', 'cuenta_ruta_id' => $cuenta->id]);
        $otraCuenta = CuentaContable::query()->create(['company_id' => '168', 'cuenta' => '100139999', 'descripcion' => 'Cuenta de otra empresa']);
        CentroCostoCuentaRuta::factory()->create(['company_id' => '168', 'ruta_key' => '113', 'cuenta_ruta_id' => $otraCuenta->id]);
        $centro = \App\Models\CentroDeCosto::query()->create([
            'id_centro_costo' => 1101, 'company_id' => '169-Negosur',
            'id_grupo' => '113 - Ruta San Cristobal 1', 'atributos' => ['atr8' => '00100130020'],
            'descripcion' => 'Grupo: Ruta San Cristobal 1',
        ]);
        \App\Models\CentroDeCosto::query()->create([
            'id_centro_costo' => 1103, 'company_id' => '169',
            'id_grupo' => '113', 'atributos' => ['Atr8' => '100130019'],
            'descripcion' => 'Agencia con otra cuenta',
        ]);
        \App\Models\CentroDeCosto::query()->create([
            'id_centro_costo' => 1102, 'company_id' => '168',
            'id_grupo' => '113', 'atributos' => ['Atr8' => '100139999'],
        ]);
        Cache::put('cuentas_ruta_empresa:169', [['cuenta' => '100130099', 'descripcion' => 'Ruta San Cristobal 1']], now()->addMinute());
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            'ruta_key' => '05 - NG RUTA SAN CRISTOBAL 1', 'ruta_nombre' => '05 - NG RUTA SAN CRISTOBAL 1',
            'company_id' => '169', 'id_grupo' => '113', 'nombre_grupo' => '05 - NG Ruta San Cristobal 1',
            'id_sub_grupo' => '2', 'nombre_socio' => 'Socio', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('movimientos_rutas_v2_depositos')->insert([
            'fecha' => '2026-10-08', 'ruta_key' => '05 - NG RUTA SAN CRISTOBAL 1', 'ruta' => '05 - NG Ruta San Cristobal 1',
            'banco' => 'Santa Cruz', 'cuenta_banco' => '100210001', 'empresa_id' => '169', 'monto' => 100, 'estado' => 'aplicado',
        ]);

        $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()
            ->assertSee('00100130020')->assertDontSee('100130017')->assertDontSee('100130099');
        $depositos = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-10-08', 'fecha_fin' => '2026-10-08', 'empresa' => 'todas',
        ]))->assertOk()->json('depositos_ruta');
        $this->assertSame('00100130020', $depositos[1]['cuenta']);
        $this->assertSame(100.0, (float) $depositos[1]['credito']);
        $cuentaNueva = CuentaContable::query()->create(['company_id' => '169', 'cuenta' => '100130018', 'descripcion' => 'Cuenta manual actualizada']);
        CentroCostoCuentaRuta::query()->where('company_id', '169')->where('ruta_key', '113')->update(['cuenta_ruta_id' => $cuentaNueva->id]);
        $centro->update(['atributos' => ['Atr8' => '100130021']]);
        $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()
            ->assertSee('100130021')->assertDontSee('100130018');
        $depositosActualizados = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-10-08', 'fecha_fin' => '2026-10-08', 'empresa' => 'todas',
        ]))->assertOk()->json('depositos_ruta');
        $this->assertSame('100130021', $depositosActualizados[1]['cuenta']);
        Http::assertNothingSent();
    }

    public function test_cuenta_quitada_manualmente_no_se_reemplaza_por_coincidencia_de_nombre(): void
    {
        CentroCostoCuentaRuta::factory()->create(['company_id' => '169', 'ruta_key' => '113', 'cuenta_ruta_id' => null]);
        Cache::put('cuentas_ruta_empresa:169', [['cuenta' => '100130099', 'descripcion' => 'Ruta San Cristobal 1']], now()->addMinute());
        $this->assertNull(app(\App\Services\Operaciones\CatalogoCuentasRutaEmpresa::class)->resolverAsignada('169', '113'));
    }

    public function test_cuenta_ruta_del_api_requiere_un_valor_unico_y_omite_centros_inactivos_y_ocultos(): void
    {
        foreach ([
            [1, '1', ['Atr8' => '100130001'], false, false],
            [2, '1', ['Atr8' => '100130001'], false, false],
            [3, '1', ['Atr8' => 'OTRA'], true, false],
            [4, '1', ['Atr8' => 'OTRA'], false, true],
            [5, '2', ['Atr8' => '100130002'], false, false],
            [6, '2', ['Atr8' => '100130003'], false, false],
            [7, '3', ['Atr8' => null], false, false],
            [8, '4', [], false, false],
        ] as [$id, $grupo, $atributos, $inactivo, $ocultar]) {
            \App\Models\CentroDeCosto::query()->create([
                'id_centro_costo' => $id, 'company_id' => '168', 'id_grupo' => $grupo,
                'atributos' => $atributos, 'inactivo' => $inactivo, 'ocultar' => $ocultar,
            ]);
        }

        $catalogo = app(\App\Services\Operaciones\CatalogoCuentasRutaEmpresa::class);
        $this->assertSame('100130001', $catalogo->resolverDesdeCentroCosto('168', '1')['cuenta']);
        foreach (['2', '3', '4', '5'] as $grupo) {
            $this->assertNull($catalogo->resolverDesdeCentroCosto('168', $grupo));
        }
        $this->assertNull($catalogo->resolverDesdeCentroCosto('169', '1'));
    }

    public function test_cuenta_bani_3_usa_atr8_del_centro_general_sin_mezclar_cuentas_de_agencias(): void
    {
        foreach ([
            [2650, '169', '148-05 - Ng Ruta Bani 3', 'Ruta Bani 03', null, null, '100130015'],
            [1529, '169', '148-05 - Ng Ruta Bani 3', 'Peguero-86 Ltk', '051125', '56-Peguero', '100130009'],
            [3067, '169', '148-05 - Ng Ruta Bani 3', 'Mayra 140', '05502486', '120-Mayra', '100130020'],
            [4000, '168', '148-05 - Gj Ruta Romana', 'Grupo: Romana', null, '65-Consorcio', '100139999'],
        ] as [$id, $empresa, $grupo, $descripcion, $terminal, $socio, $cuenta]) {
            \App\Models\CentroDeCosto::query()->create(['id_centro_costo' => $id, 'company_id' => $empresa,
                'id_grupo' => $grupo, 'descripcion' => $descripcion, 'id_viejo' => $terminal, 'id_sub_grupo' => $socio,
                'atributos' => ['Atr8' => $cuenta], 'inactivo' => false, 'ocultar' => false]);
        }
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            'ruta_key' => '05 - NG RUTA BANI 3', 'ruta_nombre' => '05 - NG RUTA BANI 3',
            'company_id' => '169', 'id_grupo' => '148', 'nombre_grupo' => '05 - Ng Ruta Bani 3',
            'id_sub_grupo' => '56', 'nombre_socio' => 'Peguero', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $grupo = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()->viewData('mapeosAgrupados')->first();
        $this->assertSame('100130015', $grupo['cuentas_credito'][0]['cuenta_codigo']);
        $this->assertSame([2650], $grupo['centros_costo_ruta']);
        DB::table('movimientos_rutas_v2_depositos')->insert([
            'fecha' => '2026-10-08', 'ruta_key' => '05 - NG RUTA BANI 3', 'ruta' => '05 - NG RUTA BANI 3',
            'banco' => 'Santa Cruz', 'cuenta_banco' => '100210001', 'empresa_id' => '169', 'monto' => 100, 'estado' => 'aplicado',
        ]);
        $depositos = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-10-08', 'fecha_fin' => '2026-10-08', 'empresa' => 'todas',
        ]))->assertOk()->json('depositos_ruta');
        $this->assertSame('100130015', $depositos[1]['cuenta']);
        $this->assertSame(100.0, (float) $depositos[1]['credito']);
        $centro = \App\Models\CentroDeCosto::query()->where('company_id', '169')->where('id_centro_costo', 2650)->firstOrFail();
        $centro->update(['atributos' => []]);
        $sinCuenta = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()->viewData('mapeosAgrupados')->first();
        $this->assertNull($sinCuenta['cuentas_credito'][0]['cuenta_codigo']);
        $centro->update(['atributos' => ['Atr8' => '100130015']]);
        \App\Models\CentroDeCosto::query()->create(['id_centro_costo' => 2651, 'company_id' => '169',
            'id_grupo' => '148-05 - Ng Ruta Bani 3', 'descripcion' => 'Segundo centro general',
            'id_viejo' => null, 'id_sub_grupo' => null, 'atributos' => ['Atr8' => '100130099']]);
        $ambiguo = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk()->viewData('mapeosAgrupados')->first();
        $this->assertNull($ambiguo['cuentas_credito'][0]['cuenta_codigo']);
    }

    public function test_cuenta_ruta_prioriza_el_grupo_y_deja_pendientes_grupos_sin_cuenta_o_con_conflicto(): void
    {
        foreach ([
            [1, '84', '  grupo: Haina 5 Jose Luis Flores', '100130031', false],
            [2, '84', 'Ole-6', '100130019', false],
            [3, '84', 'Grupo: Anterior', '100130019', true],
            [4, '85', 'Grupo: Sin cuenta', null, false],
            [5, '85', 'Agencia', '100130031', false],
            [6, '86', 'Grupo: Uno', '100130031', false],
            [7, '86', 'Grupo: Dos', '100130019', false],
        ] as [$id, $grupo, $descripcion, $cuenta, $inactivo]) {
            \App\Models\CentroDeCosto::query()->create([
                'id_centro_costo' => $id, 'company_id' => '168', 'id_grupo' => $grupo,
                'descripcion' => $descripcion, 'atributos' => ['Atr8' => $cuenta], 'inactivo' => $inactivo,
            ]);
        }

        $catalogo = app(\App\Services\Operaciones\CatalogoCuentasRutaEmpresa::class);
        $this->assertSame('100130031', $catalogo->resolverDesdeCentroCosto('168', '84')['cuenta']);
        $this->assertNull($catalogo->resolverDesdeCentroCosto('168', '85'));
        $this->assertNull($catalogo->resolverDesdeCentroCosto('168', '86'));
    }

    public function test_credito_del_deposito_queda_pendiente_sin_asociacion_aunque_exista_en_cache(): void
    {
        Cache::put('cuentas_ruta_empresa:168', [
            ['cuenta' => '10013010', 'descripcion' => 'Ruta Villa Mella'],
        ], now()->addMinute());

        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            ['ruta_key' => 'RUTA VILLA MELLA', 'ruta_nombre' => 'Ruta Villa Mella', 'company_id' => '168',
                'id_grupo' => '1294', 'nombre_grupo' => '05 - GJ Ruta Villa Mella', 'id_sub_grupo' => '1',
                'nombre_socio' => 'Socio', 'created_at' => now(), 'updated_at' => now()],
            ['ruta_key' => 'RUTA SAN CRISTOBAL', 'ruta_nombre' => 'Ruta San Cristobal', 'company_id' => '169',
                'id_grupo' => '2694', 'nombre_grupo' => '05 - NG Ruta San Cristobal', 'id_sub_grupo' => '2',
                'nombre_socio' => 'Socio', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('movimientos_rutas_v2_depositos')->insert([
            ['fecha' => '2026-10-08', 'ruta_key' => 'RUTA VILLA MELLA', 'ruta' => 'GJ Ruta Villa Mella',
                'banco' => 'Santa Cruz', 'cuenta_banco' => '100210001', 'empresa_id' => '168', 'monto' => 578024, 'estado' => 'aplicado'],
            ['fecha' => '2026-10-08', 'ruta_key' => 'RUTA SAN CRISTOBAL', 'ruta' => 'NG Ruta San Cristobal',
                'banco' => 'Coopcentral', 'cuenta_banco' => '100210003', 'empresa_id' => '169', 'monto' => 162040, 'estado' => 'aplicado'],
        ]);

        $depositos = $this->getJson(route('operaciones.distribucion-gastos-ruta.data', [
            'fecha_ini' => '2026-10-08', 'fecha_fin' => '2026-10-08', 'empresa' => 'todas',
        ]))->assertOk()->json('depositos_ruta');

        $this->assertCount(4, $depositos);
        $this->assertSame('Validar cuenta de ruta', $depositos[1]['cuenta']);
        $this->assertSame(578024.0, (float) $depositos[1]['credito']);
        $this->assertSame('Deposito', $depositos[1]['movimiento']);
        $this->assertSame('Validar cuenta de ruta', $depositos[3]['cuenta']);
        $this->assertSame('Deposito', $depositos[3]['movimiento']);
    }

    public function test_selector_busca_rutas_unicas_importadas_y_con_gastos_aplicados(): void
    {
        DB::table('movimientos_rutas_v2_transacciones')->insert([
            'fecha' => '2026-09-01',
            'ruta_key' => 'RUTA NUEVA',
            'ruta' => 'Ruta Nueva',
        ]);
        DB::table('movimientos_rutas_v2_gastos')->insert([
            [
                'fecha' => '2026-09-01', 'ruta_key' => 'RUTA NORTE', 'ruta' => 'Ruta Norte',
                'monto' => 100, 'concepto' => 'Combustible', 'estado' => 'aplicado',
            ],
            [
                'fecha' => '2026-09-02', 'ruta_key' => 'RUTA NORTE', 'ruta' => 'Ruta Norte',
                'monto' => 200, 'concepto' => 'Peaje', 'estado' => 'aplicado',
            ],
            [
                'fecha' => '2026-09-03', 'ruta_key' => 'RUTA SUR', 'ruta' => 'Ruta Sur',
                'monto' => 300, 'concepto' => 'Combustible', 'estado' => 'pendiente',
            ],
        ]);
        DB::table('centros_de_costo')->insert([
            'id_centro_costo' => 900,
            'company_id' => '168-Grupo Joselito',
            'id_viejo' => '009001',
            'id_grupo' => '61-Ruta Nueva',
            'id_sub_grupo' => '45-Socio Nuevo',
            'inactivo' => false,
            'ocultar' => false,
        ]);

        $response = $this->get(route('operaciones.distribucion-gastos-ruta'))
            ->assertOk()
            ->assertViewHas('rutasDisponibles', function ($rutas): bool {
                return $rutas->pluck('ruta_key')->all() === ['RUTA NORTE', 'RUTA NUEVA'];
            });

        $response->assertSee('Ruta Norte')
            ->assertSee('Ruta Nueva')
            ->assertDontSee('Ruta Sur')
            ->assertSee('Buscar ruta...')
            ->assertSee('searchResultLimit: selector.options.length', false)
            ->assertSee('selector-ruta-con-busqueda')
            ->assertSee("itemSelectText: ''", false)
            ->assertSee('.choices__list--dropdown .choices__placeholder', false)
            ->assertSee('padding: 10px 16px 10px 24px !important', false)
            ->assertSee("habilitarBusquedaRutas('mapeoRutaKey')", false)
            ->assertSee("habilitarBusquedaRutas('rutaPdf')", false)
            ->assertSee('Socios disponibles para la ruta')
            ->assertSee('id="listaSubgrupos"', false)
            ->assertSee('id="seleccionarTodosSubgrupos"', false)
            ->assertSee('function cargarSubgruposRuta()', false)
            ->assertSee('id_sub_grupos: idSubGrupos', false)
            ->assertSee('const subgruposMapeoUrl =', false);

        $this->postJson(route('operaciones.distribucion-gastos-ruta.mapeos.store'), [
            'ruta_key' => 'RUTA INVENTADA',
            'id_grupo' => '61',
            'id_sub_grupo' => '45',
            'company_id' => '168',
        ])->assertUnprocessable()->assertJsonValidationErrors('ruta_key');

        $this->postJson(route('operaciones.distribucion-gastos-ruta.mapeos.store'), [
            'ruta_key' => 'RUTA NUEVA',
            'id_grupo' => '61',
            'id_sub_grupo' => '45',
            'company_id' => '168',
        ])->assertOk()->assertJsonPath('terminales', 1);

        $this->assertDatabaseHas('distribucion_gasto_ruta_mapeos', [
            'ruta_key' => 'RUTA NUEVA',
            'nombre_socio' => 'Socio Nuevo',
        ]);
    }

    public function test_selector_conserva_nombre_importado_con_varias_rutas_similares(): void
    {
        foreach (range(1, 6) as $numero) {
            $nombre = '05 - NG RUTA SAN CRISTOBAL '.$numero;
            \App\Models\MovimientoRutaV2Transaccion::query()->create([
                'fecha' => '2026-10-08', 'ruta_key' => $nombre, 'ruta' => $nombre,
            ]);
        }
        \App\Models\MovimientoRutaV2Transaccion::query()->create([
            'fecha' => '2026-08-05', 'ruta_key' => 'RUTA SAN CRISTOBAL 1 NEGOSUR', 'ruta' => 'RUTA SAN CRISTOBAL 1 NEGOSUR',
        ]);

        $response = $this->get(route('operaciones.distribucion-gastos-ruta'))->assertOk();
        $documento = new \DOMDocument;
        @$documento->loadHTML($response->getContent());
        $xpath = new \DOMXPath($documento);
        $opciones = $xpath->query("//select[@id='mapeoRutaKey']/option");

        $this->assertSame(8, $opciones->length);
        $rutaReal = $xpath->query("//select[@id='mapeoRutaKey']/option[@value='05 - NG RUTA SAN CRISTOBAL 1']");
        $this->assertSame(1, $rutaReal->length);
        $this->assertSame('05 - NG RUTA SAN CRISTOBAL 1', trim($rutaReal->item(0)->textContent));
        $response->assertSee('searchResultLimit: selector.options.length', false);
    }

    public function test_permite_eliminar_una_ruta_completa_de_la_lista(): void
    {
        DB::table('distribucion_gasto_ruta_mapeos')->insert([
            [
                'ruta_key' => 'RUTA NORTE', 'ruta_nombre' => 'Ruta Norte', 'company_id' => '168',
                'id_grupo' => '61', 'nombre_grupo' => 'Ruta Norte', 'id_sub_grupo' => '45',
                'nombre_socio' => 'Socio Uno', 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'ruta_key' => 'RUTA NORTE', 'ruta_nombre' => 'Ruta Norte', 'company_id' => '168',
                'id_grupo' => '61', 'nombre_grupo' => 'Ruta Norte', 'id_sub_grupo' => '46',
                'nombre_socio' => 'Socio Dos', 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'ruta_key' => 'RUTA SUR', 'ruta_nombre' => 'Ruta Sur', 'company_id' => '169',
                'id_grupo' => '62', 'nombre_grupo' => 'Ruta Sur', 'id_sub_grupo' => '47',
                'nombre_socio' => 'Socio Tres', 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $this->get(route('operaciones.distribucion-gastos-ruta'))
            ->assertOk()
            ->assertSee('Eliminar ruta')
            ->assertSee('data-ruta-key="RUTA NORTE"', false)
            ->assertSee('¿Eliminar la ruta completa?');

        $this->deleteJson(route('operaciones.distribucion-gastos-ruta.rutas.destroy'), [
            'ruta_key' => 'RUTA NORTE',
        ])->assertOk()
            ->assertJsonPath('relaciones_eliminadas', 2);

        $this->assertDatabaseMissing('distribucion_gasto_ruta_mapeos', ['ruta_key' => 'RUTA NORTE']);
        $this->assertDatabaseHas('distribucion_gasto_ruta_mapeos', ['ruta_key' => 'RUTA SUR']);
    }

    public function test_no_permite_eliminar_una_ruta_que_no_existe_en_la_lista(): void
    {
        $this->deleteJson(route('operaciones.distribucion-gastos-ruta.rutas.destroy'), [
            'ruta_key' => 'RUTA INEXISTENTE',
        ])->assertUnprocessable()->assertJsonValidationErrors('ruta_key');
    }

    private function crearEsquema(): void
    {
        Schema::create('rutas', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre_ruta');
            $table->string('empresa')->nullable();
            $table->unsignedBigInteger('operador_ruta_id')->nullable();
            $table->timestamps();
        });
        Schema::create('agencias', function (Blueprint $table): void {
            $table->id();
            $table->string('agencia')->nullable();
            $table->string('nombre_agencia')->nullable();
            $table->string('terminal')->nullable();
            $table->timestamps();
        });
        Schema::create('ruta_agencia', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('ruta_id');
            $table->unsignedBigInteger('agencia_id');
            $table->timestamps();
        });
        Schema::create('movimientos_rutas_v2_gastos', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->string('ruta_key');
            $table->string('ruta');
            $table->decimal('monto', 15, 2);
            $table->string('concepto');
            $table->string('cuenta_codigo')->nullable()->default('600120005');
            $table->string('cuenta_descripcion')->nullable()->default('Combustibles Y Lubricantes');
            $table->string('distribucion_tipo')->nullable()->default('ruta');
            $table->unsignedBigInteger('centro_costo_id')->nullable();
            $table->string('terminal_destino')->nullable();
            $table->string('agencia_destino')->nullable();
            $table->string('socio_codigo')->nullable();
            $table->string('socio_nombre')->nullable();
            $table->string('estado')->default('aplicado');
            $table->timestamps();
        });
        Schema::create('movimientos_rutas_v2_depositos', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->string('ruta_key');
            $table->string('ruta');
            $table->decimal('monto', 15, 2);
            $table->string('banco');
            $table->string('empresa_id', 3)->nullable();
            $table->string('cuenta_banco')->nullable();
            $table->string('estado')->default('aplicado');
            $table->timestamps();
        });
        Schema::create('cuentas_contables', function (Blueprint $table): void {
            $table->id();
            $table->string('company_id', 3)->default('168');
            $table->string('cuenta')->unique();
            $table->string('descripcion');
            $table->timestamps();
        });
        Schema::create('centro_costo_cuenta_rutas', function (Blueprint $table): void {
            $table->id();
            $table->string('company_id');
            $table->string('ruta_key');
            $table->unsignedBigInteger('cuenta_ruta_id')->nullable();
            $table->timestamps();
        });
        Schema::create('bancos_operaciones', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre')->unique();
            $table->string('empresa_id', 3)->nullable();
            $table->string('cuenta_codigo')->nullable();
            $table->unsignedBigInteger('cuenta_contable_id')->nullable();
            $table->timestamps();
        });
        Schema::create('movimientos_rutas_v2_transacciones', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->string('ruta_key');
            $table->string('ruta');
            $table->timestamps();
        });
        Schema::create('centros_de_costo', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('id_centro_costo');
            $table->string('company_id')->nullable();
            $table->string('id_viejo')->nullable();
            $table->string('id_grupo')->nullable();
            $table->string('id_sub_grupo')->nullable();
            $table->string('descripcion')->nullable();
            $table->boolean('inactivo')->default(false);
            $table->boolean('ocultar')->default(false);
            $table->json('atributos')->nullable();
            $table->timestamps();
        });
        Schema::create('distribucion_gasto_ruta_mapeos', function (Blueprint $table): void {
            $table->id();
            $table->string('ruta_key');
            $table->string('ruta_nombre');
            $table->string('company_id');
            $table->string('id_grupo');
            $table->string('nombre_grupo');
            $table->string('id_sub_grupo');
            $table->string('nombre_socio');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->unique(['ruta_key', 'company_id', 'id_grupo', 'id_sub_grupo']);
        });
    }
}
