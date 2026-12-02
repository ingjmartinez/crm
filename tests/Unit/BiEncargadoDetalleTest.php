<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class BiEncargadoDetalleTest extends TestCase
{
    public function test_daily_modal_filters_its_request_builds_the_chart_and_keeps_missing_days_separate(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { ref, computed } from 'vue';
const source = readFileSync(process.argv[1], 'utf8').match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
let request;
let chartOptions;
let destroyed = false;
let unmount;
let bloquear = false;
class Chart {
    constructor(element, options) { chartOptions = options; }
    async render() {}
    destroy() { destroyed = true; }
}
const keys = ['tradicional', 'no_tradicional', 'recargas'];
const dias = [
    { fecha: '2026-09-01', etiqueta: 'mar 01', venta: 6000, cumple: false, con_datos: true },
    { fecha: '2026-10-01', etiqueta: 'jue 01', venta: 8000, cumple: true, con_datos: true },
    { fecha: '2026-10-02', etiqueta: 'vie 02', venta: null, cumple: null, con_datos: false },
];
const data = { estado: 'listo', periodo: { inicio: '2026-09-01', fin: '2026-10-02' }, graficoUrl: '/libs/apexcharts/apexcharts.min.js',
    productos: keys.map(key => ({ key, nombre: key, meta_diaria: 7000, dias })) };
const props = { url: '/bi/encargados/detalle', agencia: { id: 7, terminal: '0012', encargadoId: 4, productoKey: '' },
    desde: '2026-09-01', hasta: '2026-10-02', empresa: 'A', ruta: 'R1' };
const component = new Function('ref', 'computed', 'watch', 'onMounted', 'onUnmounted', 'defineProps', 'defineEmits', 'fetch', 'cargarApexCharts', source +
    '\nreturn { consultar, dibujarGrafico, productos, productoSeleccionado, diasTabla, grafico, modal, cerrar, estado, claseDia, mes };')(
    ref, computed, () => {}, () => {}, callback => { unmount = callback; }, () => props, () => () => {},
    async (url, options) => { request = { url, options }; if (bloquear) return new Promise(()=>{}); return { ok: true, json: async () => data }; },
    async () => Chart,
);
await component.consultar();
const url = new URL(request.url, 'http://localhost');
assert.equal(url.searchParams.get('agencia_id'), '7');
assert.equal(url.searchParams.get('encargado_id'), '4');
assert.equal(url.searchParams.get('empresa'), 'A');
assert.equal(url.searchParams.get('ruta'), 'R1');
assert.equal(url.searchParams.get('incluir_hoy'), '1');
assert.equal(url.searchParams.has('minimo_tradicional'), false);
assert.equal(component.productos.value[0].cumplidos, 1);
assert.equal(component.productos.value[0].incumplidos, 1);
assert.equal(component.productos.value[0].sinDatos, 1);
assert.equal(component.productos.value[0].total, 14000);
assert.equal(component.productos.value.length, 2);
assert.deepEqual(component.productos.value.map(producto => producto.key), ['tradicional', 'no_tradicional']);
assert.equal(component.productoSeleccionado.value, '');
assert.equal(component.diasTabla.value.length, 3);
assert.equal(component.estado(dias[2]), 'Sin datos');
assert.equal(component.claseDia(dias[0]), 'dia-incumplido');
component.grafico.value = {};
await component.dibujarGrafico();
assert.equal(chartOptions.chart.type, 'bar');
assert.equal(chartOptions.series.length, 2);
assert.equal(chartOptions.colors[0], '#405189');
assert.deepEqual(chartOptions.series[0].data, [6000, 8000, null]);
assert.equal(chartOptions.chart.toolbar.show, true);
component.productoSeleccionado.value = 'no_tradicional';
await component.dibujarGrafico();
assert.equal(component.productos.value.length, 1);
assert.equal(chartOptions.series.length, 1);
assert.equal(chartOptions.colors[0], '#299cdb');
component.productoSeleccionado.value = '';
await component.dibujarGrafico();
assert.equal(chartOptions.series.length, 2);
component.mes.value = '2026-10';
dias.push({fecha:'2026-10-03',etiqueta:'sab 03',venta:500,cumple:null,con_datos:true,parcial:true});
await component.consultar({silenciosa:true});
assert.equal(component.mes.value,'2026-10');
assert.equal(component.productos.value[0].total,8500);
assert.equal(component.productos.value[0].cumplidos,1);
assert.equal(component.productos.value[0].incumplidos,0);
assert.equal(component.productos.value[0].sinMeta,0);
assert.equal(component.estado(dias[3]),'En curso');
let closed = false;
component.modal.value = { close() { closed = true; } };
component.cerrar();
assert.equal(closed, true);
bloquear = true;
component.consultar({silenciosa:true});
unmount();
assert.equal(request.options.signal.aborted, true);
assert.equal(destroyed, true);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/DetalleAgenciaEncargado.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_apex_loader_reuses_the_existing_library_and_recovers_from_loading_errors(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
let script;
let appends = 0;
globalThis.window = {};
globalThis.document = { createElement() { script = { remove() {} }; return script; }, head: { appendChild() { appends++; } } };
const { cargarApexCharts } = await import(pathToFileURL(process.argv[1]).href);
const first = cargarApexCharts('/libs/apexcharts/apexcharts.min.js');
assert.equal(cargarApexCharts('/libs/apexcharts/apexcharts.min.js'), first);
script.onerror();
await assert.rejects(first);
const second = cargarApexCharts('/libs/apexcharts/apexcharts.min.js');
window.ApexCharts = class Chart {};
script.onload();
assert.equal(await second, window.ApexCharts);
assert.equal(await cargarApexCharts('/libs/apexcharts/apexcharts.min.js'), window.ApexCharts);
assert.equal(appends, 2);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/apexcharts-loader.js']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }
}
