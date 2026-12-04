<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class BiEncargadosPanelTest extends TestCase
{
    public function test_schedule_table_displays_terminal_counts_date_and_colored_missing_and_late_punch_details(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
const source=readFileSync(process.argv[1],'utf8');
const heading=source.indexOf('<h2>RENDIMIENTO DE HORARIOS</h2>');
const start=source.lastIndexOf('<section',heading),end=source.indexOf('</section>',heading)+10;
const template=source.slice(start,end);
const horarios={fecha:'2026-12-04',parcial:true,disponible:true,evaluados:3,cumplen:1,porcentaje:33.3,tardanzas:1,sinPonche:1,detalle:[
{terminal:'12',nombre:'A tiempo',entrada:'2026-12-04 07:15:00',estado:'cumple'},
{terminal:'13',nombre:'Tarde',entrada:'2026-12-04 07:15:01',estado:'tarde'},
{terminal:'14',nombre:'Sin entrada',entrada:null,estado:'sin_ponche'}]};
const state={filas:[{id:1,nombre:'Ana',horarios}],porcentaje:valor=>valor===null?'Sin evaluar':valor+'%'};
const html=await renderToString(createSSRApp({template,setup:()=>state}));
assert.ok(html.includes('Terminales evaluadas'));
assert.ok(html.includes('2026-12-04 · En curso'));
assert.ok(html.includes('33.3%'));
assert.match(html, /class="horario-tarde"[^>]*>1</);
assert.match(html, /class="horario-sin-ponche"[^>]*>1</);
assert.ok(html.includes('07:15:01 · Tardanza'));
assert.ok(html.includes('Sin ponche'));
assert.ok(!html.includes('Salidas anticipadas'));
horarios.disponible=false;horarios.porcentaje=null;
assert.ok((await renderToString(createSSRApp({template,setup:()=>state}))).includes('Sin datos'));
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script, dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/EncargadosPanel.vue']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_live_table_refresh_preserves_data_and_detail_and_does_not_cancel_running_requests(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {computed,ref,reactive,watch,nextTick,effectScope} from 'vue';
const source=readFileSync(process.argv[1],'utf8').match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm,'');
const props=reactive({url:'/reporte',desde:'2026-12-01',hasta:'2026-12-02',encargado:'1',empresa:'A',ruta:'R1',revision:0});
const pending=[];let refresh,cleanup;
globalThis.window={setTimeout(callback){refresh=callback;return 1;}};
const fetch=(url,options)=>new Promise(resolve=>pending.push({url,options,resolve}));
const scope=effectScope();
const panel=scope.run(()=>new Function('computed','ref','watch','onUnmounted','defineProps','fetch',source+'\nreturn {resultado,error,cargando,detalleSeleccionado,soloIncumplidas,cargar};')(computed,ref,watch,callback=>{cleanup=callback;},()=>props,fetch));
const flush=()=>new Promise(resolve=>setTimeout(resolve,0));
assert.equal(new URL(pending[0].url,'http://localhost').searchParams.get('incluir_hoy'),'1');
const result={estado:'listo',parcial:true,encargados:[]};
pending[0].resolve({ok:true,json:async()=>result});await flush();
assert.equal(panel.soloIncumplidas.value,false);
panel.detalleSeleccionado.value={id:1};
refresh();
assert.deepEqual(panel.resultado.value,result);
assert.equal(panel.detalleSeleccionado.value.id,1);
await panel.cargar({silenciosa:true});
assert.equal(pending.length,2);
assert.equal(pending[1].options.signal.aborted,false);
pending[1].resolve({ok:false,json:async()=>({})});await flush();
assert.deepEqual(panel.resultado.value,result);assert.equal(panel.error.value,'');
refresh();props.encargado='2';await nextTick();
assert.equal(pending[2].options.signal.aborted,true);
assert.equal(panel.resultado.value,null);assert.equal(panel.detalleSeleccionado.value,null);
pending[2].resolve({ok:true,json:async()=>result});await flush();
assert.equal(panel.resultado.value,null);
cleanup();scope.stop();
assert.equal(pending[3].options.signal.aborted,true);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/EncargadosPanel.vue']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_sales_remain_visible_while_the_goal_loads_and_old_goals_cannot_cross_filters(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { computed, ref, reactive, watch, nextTick, effectScope } from 'vue';
const source = readFileSync(process.argv[1], 'utf8');
const script = source.match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
const props = reactive({url:'/dia',empresa:'A',ruta:'R1',encargado:'1',revision:0});
const pending=[];
const fetch=(url,options)=>new Promise(resolve=>pending.push({url,options,resolve}));
let cleanup;
const scope=effectScope();
globalThis.window={clearInterval(){}};
const panel=scope.run(()=>new Function('computed','ref','watch','onMounted','onUnmounted','defineProps','compareHourlySales','fetch',script+'\nreturn {datos,cargando,cargandoMeta,errorMeta,promedioHistoricoVentas};')(
computed,ref,watch,()=>{},callback=>{cleanup=callback;},()=>props,()=>null,fetch));
const flush=()=>new Promise(resolve=>setTimeout(resolve,0));
assert.equal(new URL(pending[0].url,'http://localhost').searchParams.get('parte'),'ventas');
const sales={lecturasPorHora:[{hora:9,total:100,tradicional:100,noTradicional:0}],metaDiaria:null};
pending[0].resolve({ok:true,json:async()=>sales});
await flush();
assert.equal(panel.datos.value.lecturasPorHora[0].total,100);
assert.equal(panel.cargando.value,false);
assert.equal(panel.cargandoMeta.value,true);
assert.equal(pending.length,2);
assert.equal(new URL(pending[1].url,'http://localhost').searchParams.get('parte'),'meta');
props.encargado='2';await nextTick();
assert.equal(pending[1].options.signal.aborted,true);
pending[2].resolve({ok:true,json:async()=>sales});await flush();
pending[1].resolve({ok:true,json:async()=>({metaDiaria:999})});await flush();
assert.equal(panel.datos.value.metaDiaria,null);
pending[3].resolve({ok:false,json:async()=>({})});await flush();
assert.ok(panel.errorMeta.value);
assert.equal(panel.datos.value.lecturasPorHora[0].total,100);
assert.equal(panel.cargandoMeta.value,false);
props.revision++;await nextTick();
pending[4].resolve({ok:true,json:async()=>sales});await flush();
pending[5].resolve({ok:true,json:async()=>({metaDiaria:200})});await flush();
assert.equal(panel.promedioHistoricoVentas.value.porcentaje,50);
cleanup();scope.stop();
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/DiaEnCursoEncargados.vue']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_zero_sales_can_filter_unassigned_agencies_and_search_manager_names(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {computed,ref} from 'vue';
const source=readFileSync(process.argv[1],'utf8');
const script=source.slice(source.indexOf('const busquedaSinVentas ='),source.indexOf('function abrirTerminalesSinVentas()'));
const props={terminalesSinVentas:[{terminal:'1',nombre:'Uno',encargados:['Ana Perez']},{terminal:'2',nombre:'Dos',encargados:[]}]};
const panel=new Function('ref','computed','props',script+'return {busquedaSinVentas,soloSinEncargado,terminalesSinVentasFiltradas};')(ref,computed,props);
assert.equal(panel.terminalesSinVentasFiltradas.value.length,2);
panel.soloSinEncargado.value=true;
assert.equal(panel.terminalesSinVentasFiltradas.value[0].terminal,'2');
panel.busquedaSinVentas.value='Uno';
assert.equal(panel.terminalesSinVentasFiltradas.value.length,0);
panel.soloSinEncargado.value=false;panel.busquedaSinVentas.value='Ana';
assert.equal(panel.terminalesSinVentasFiltradas.value[0].terminal,'1');
props.terminalesSinVentas=null;panel.busquedaSinVentas.value='';
assert.deepEqual(panel.terminalesSinVentasFiltradas.value,[]);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/Dashboard.vue']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_independent_current_day_chart_reloads_on_manager_changes_and_ignores_stale_responses(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { computed, ref, reactive, watch, nextTick, effectScope } from 'vue';
const file = process.argv[1];
const { compareHourlySales } = await import(pathToFileURL(file.replace('pages/Bi/DiaEnCursoEncargados.vue', 'hourly-comparison.js')));
const source = readFileSync(file, 'utf8');
assert.ok(source.includes('DÍA EN CURSO ENCARGADOS'));
const script = source.match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
const props = reactive({ url: '/bi/encargados/dia-en-curso', empresa: '', ruta: '', encargado: '', revision: 0 });
const pending = [];
const fetch = (url, options) => new Promise(resolve => pending.push({ url, options, resolve }));
let cleanup;
let mounted;
let refresh;
globalThis.window = { setInterval(callback) { refresh = callback; return 1; }, clearInterval() {} };
const scope = effectScope();
const panel = scope.run(() => new Function('computed', 'ref', 'watch', 'onMounted', 'onUnmounted', 'defineProps', 'compareHourlySales', 'fetch', script + '\nreturn { datos, hourlyCards, hourlyChart, promedioHistoricoVentas, error, cargando };')(
    computed, ref, watch, callback => { mounted = callback; }, callback => { cleanup = callback; }, () => props, compareHourlySales, fetch,
));
mounted();
assert.equal(pending.length, 1);
refresh();
assert.equal(pending.length, 1);
assert.equal(pending[0].options.signal.aborted, false);
props.encargado = '2';
props.empresa = 'A';
props.ruta = 'R1';
await nextTick();
assert.equal(pending.length, 2);
assert.equal(pending[0].options.signal.aborted, true);
const query = new URL(pending[1].url, 'http://localhost').searchParams;
assert.equal(query.get('encargado_id'), '2');
assert.equal(query.get('empresa'), 'A');
assert.equal(query.get('ruta'), 'R1');
const data = { lecturasPorHora: [{ hora: 9, total: 200, tradicional: 200, noTradicional: 0 }], lecturasSemanaAnterior: [{ hora: 9, total: 100 }], metaDiaria: 400 };
pending[1].resolve({ ok: true, json: async () => data });
await new Promise(resolve => setTimeout(resolve, 0));
assert.equal(panel.hourlyChart.value.points[0].total, 200);
assert.equal(panel.hourlyChart.value.previousPoints[0].total, 100);
assert.equal(panel.promedioHistoricoVentas.value.porcentaje, 50);
assert.equal(panel.hourlyCards.value[0].value, 'DOP 200');
pending[0].resolve({ ok: true, json: async () => ({ lecturasPorHora: [{ hora: 9, total: 999 }] }) });
await new Promise(resolve => setTimeout(resolve, 0));
assert.equal(panel.hourlyChart.value.points[0].total, 200);
assert.ok(source.includes('v-if="datos" class="bi-today-body"'));
refresh();
assert.equal(pending.length, 3);
assert.equal(panel.hourlyChart.value.points[0].total, 200);
assert.equal(panel.cargando.value, true);
refresh();
assert.equal(pending.length, 3);
assert.equal(pending[2].options.signal.aborted, false);
pending[2].resolve({ ok: false, json: async () => ({ message: 'Error temporal' }) });
await new Promise(resolve => setTimeout(resolve, 0));
assert.equal(panel.error.value, '');
assert.equal(panel.hourlyChart.value.points[0].total, 200);
refresh();
pending[3].resolve({ ok: true, json: async () => ({ ...data, lecturasPorHora: [{ hora: 10, total: 300, tradicional: 300, noTradicional: 0 }] }) });
await new Promise(resolve => setTimeout(resolve, 0));
assert.equal(panel.hourlyChart.value.points[0].total, 300);
refresh();
const refrescoAnterior = pending.at(-1);
props.encargado = '';
await nextTick();
assert.equal(refrescoAnterior.options.signal.aborted, true);
assert.equal(new URL(pending.at(-1).url, 'http://localhost').searchParams.has('encargado_id'), false);
assert.equal(panel.datos.value, null);
pending.at(-1).resolve({ ok: false, json: async () => ({ errors: { encargado_id: ['Encargado inválido'] } }) });
await new Promise(resolve => setTimeout(resolve, 0));
assert.equal(panel.error.value, 'Encargado inválido');
assert.equal(panel.cargando.value, false);
props.revision++;
await nextTick();
cleanup();
assert.equal(pending.at(-1).options.signal.aborted, true);
scope.stop();
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/DiaEnCursoEncargados.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_managers_show_all_terminal_card_rows_without_clipping(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { parse } from '@vue/compiler-dom';
import { computed, ref } from 'vue';
const source = readFileSync(process.argv[1], 'utf8');
const template = source.match(/<template>([\s\S]*?)<\/template>\s*<style/)[1];
let blocks;
function visit(node) {
    if (node.props?.some(prop => prop.name === 'bind' && prop.exp?.content === "{ 'bi-encargados-blocks': activeTab === 'encargados' }")) blocks = node;
    for (const child of node.children ?? []) visit(child);
}
visit(parse(template));
assert.ok(blocks);
const children = blocks.children.filter(node => node.type === 1 && node.tag !== 'DiaEnCursoEncargados');
assert.equal(children.length, 2);
assert.equal(children[0].tag, 'section');
for (const child of children) {
    const classes = child.props.find(prop => prop.name === 'class').value.content.split(' ');
    assert.ok(classes.includes('bi-panel'));
    assert.ok(classes.includes('bi-today'));
}
assert.equal(children[1].props.find(prop => prop.name === 'if').exp.content, "activeTab === 'encargados'");
assert.equal(children[1].props.find(prop => prop.name === 'aria-label').value.content, 'Terminales por encargado');
assert.ok(source.includes('v-for="encargado in encargadosHoyFiltrados"'));
assert.ok(source.includes('v-for="terminal in encargado.terminalesSinVentas"'));
assert.ok(source.includes('encargado.terminalesSinVentas === null'));
assert.ok(source.includes('encargado.cantidadTerminales'));
const props = { encargadosTerminalesHoy: [{ id: 1 }, { id: 2 }], incidenciasUrl: '/bi/incidencias' };
const filterSource = source.slice(source.indexOf('const encargadoFiltro ='), source.indexOf('const encargadosHoyFiltrados ='))
    + source.match(/const encargadosHoyFiltrados = computed\([\s\S]*?\);/)[0]
    + source.match(/const incidenciasEncargadosUrl = computed\([\s\S]*?\);/)[0];
const panel = new Function('computed', 'ref', 'props', filterSource + '\nreturn { encargadoFiltro, encargadosHoyFiltrados, incidenciasEncargadosUrl };')(computed, ref, props);
assert.equal(panel.encargadosHoyFiltrados.value.length, 2);
assert.equal(panel.incidenciasEncargadosUrl.value, '/bi/incidencias');
panel.encargadoFiltro.value = '2';
assert.deepEqual(panel.encargadosHoyFiltrados.value, [{ id: 2 }]);
assert.equal(panel.incidenciasEncargadosUrl.value, '/bi/incidencias?encargado_id=2');
panel.encargadoFiltro.value = '3';
assert.deepEqual(panel.encargadosHoyFiltrados.value, []);
assert.match(source, /\.bi-encargados-blocks\s*\{\s*display: grid;\s*grid-auto-rows: auto;\s*\}/);
const cardGridStyles = source.match(/\.bi-encargados-mini-grid\s*\{([^}]+)\}/)[1];
assert.doesNotMatch(cardGridStyles, /(?:max-)?height\s*:|overflow(?:-y)?\s*:/);
assert.match(cardGridStyles, /repeat\(auto-fill, minmax\(min\(230px, 100%\), 1fr\)\)/);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/Dashboard.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_opening_managers_removes_a_previously_selected_zone_and_preserves_other_filters(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const source = readFileSync(process.argv[1], 'utf8');
const handler = source.slice(source.indexOf('function selectTab(tab)'), source.indexOf('function resetPeriod()'));
const activeTab = { value: 'metricas' };
const search = { value: 'Ana' };
const zone = { value: 'Norte' };
let requests = 0;
const from = {value:'2026-11-20'}, until = {value:'2026-11-24'}, activePeriod = {value:'5 días'};
const props = {periodoVentas:{desde:from.value,hasta:until.value},fechaLecturas:'2026-12-02'};
const defaults = source.slice(source.indexOf('const periodoEncargados ='),source.indexOf('const periodError ='));
const selectTab = new Function('activeTab', 'search', 'zone', 'navigateWithFilters','from','until','activePeriod','props','ref','watch', defaults + handler + 'return selectTab;')(
    activeTab, search, zone, () => { requests++; },from,until,activePeriod,props,value=>({value}),()=>{},
);
selectTab('encargados');
assert.equal(activeTab.value, 'encargados');
assert.equal(from.value,'2026-12-01');
assert.equal(until.value,'2026-12-02');
assert.equal(activePeriod.value,'Mes actual');
assert.equal(zone.value, '');
assert.equal(requests, 1);
selectTab('encargados');
assert.equal(requests, 1);
zone.value = 'Sur';
selectTab('dashboard');
assert.equal(from.value,'2026-11-20');
assert.equal(until.value,'2026-11-24');
assert.equal(activePeriod.value,'5 días');
assert.equal(zone.value, 'Sur');
assert.equal(requests, 1);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/Dashboard.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_agency_rows_group_active_products_and_exclude_recargas(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { ref, computed } from 'vue';
const source = readFileSync(process.argv[1], 'utf8').match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
const panel = new Function('ref', 'computed', 'watch', 'onUnmounted', 'defineProps', source + '\nreturn { resultado, resumen, filasResumen, filasAgencias, soloIncumplidas, productoDetalle, cantidadAgenciasIncumplidas, abrirDetalle, detalleSeleccionado };')(
    ref, computed, () => {}, () => {}, () => ({}),
);
const keys = ['tradicional', 'no_tradicional', 'recargas'];
const indicador = (fallos) => ({ metaDiaria: 100, metaPeriodo: 300, diasIncumplidos: fallos });
const terminal = (id, fallos) => ({ terminal: id, nombre: 'Agencia ' + id, ventas: Object.fromEntries(keys.map(key => [key, 150])), minimos: Object.fromEntries(keys.map(key => [key, indicador(key === 'tradicional' ? fallos : 0)])) });
panel.resultado.value = { minimos: { tradicional: 100, no_tradicional: null, recargas: null }, encargados: [{
    id: 1, nombre: 'Encargado Uno', total: 900, ventas: { tradicional: 300, no_tradicional: 300, recargas: 300 },
    terminales: [terminal('0012', 2), terminal('0013', 0)],
    minimos: Object.fromEntries(keys.map(key => [key, { metaDiaria: 200, metaPeriodo: 600 }])),
}] };
assert.equal(panel.filasResumen.value.length, 2);
assert.equal(panel.resumen.value[0].metaDiaria, 200);
assert.equal(panel.resumen.value[0].metaPeriodo, 600);
assert.equal(panel.resumen.value[0].avance, 50);
assert.equal(panel.resumen.value[0].faltante, 300);
assert.equal(panel.resumen.value[1].metaPeriodo, null);
assert.equal(panel.filasAgencias.value.length, 1);
assert.equal(panel.filasAgencias.value[0].terminal.terminal, '0012');
assert.equal(panel.cantidadAgenciasIncumplidas.value, 1);
panel.abrirDetalle(panel.filasAgencias.value[0]);
assert.equal(panel.detalleSeleccionado.value.productoKey, '');
assert.equal(panel.detalleSeleccionado.value.encargadoId, 1);
assert.deepEqual(panel.filasAgencias.value[0].productos.map(producto => producto.categoria.key), ['tradicional', 'no_tradicional']);
assert.equal(panel.filasAgencias.value[0].productos[0].indicador.diasIncumplidos, 2);
assert.equal(panel.filasAgencias.value[0].productos[1].indicador.diasIncumplidos, 0);
panel.productoDetalle.value = 'no_tradicional';
assert.equal(panel.filasAgencias.value.length, 0);
panel.soloIncumplidas.value = false;
assert.equal(panel.filasAgencias.value.length, 2);
assert.equal(panel.filasAgencias.value[0].productos.length, 2);
assert.equal(panel.cantidadAgenciasIncumplidas.value, 0);
panel.productoDetalle.value = '';
assert.equal(panel.cantidadAgenciasIncumplidas.value, 1);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/EncargadosPanel.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_meta_button_opens_shared_minimums_in_a_dialog_and_dashboard_is_reused(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { ref, reactive, computed, watch, nextTick, effectScope } from 'vue';
const parent = readFileSync(process.argv[1], 'utf8');
const { parse } = await import('@vue/compiler-dom');
const template = parent.match(/<template>([\s\S]*?)<\/template>\s*<style/)[1];
const conditions = new Map();
function visit(node, ancestors = []) {
    const condition = node.props?.find(prop => prop.type === 7 && prop.name === 'if')?.exp?.content;
    const current = condition ? [...ancestors, condition] : ancestors;
    const classes = node.props?.find(prop => prop.type === 6 && prop.name === 'class')?.value?.content?.split(' ') ?? [];
    for (const name of ['bi-today', 'bi-sales-types', 'bi-dashboard-layout', 'bi-catalog-panel']) {
        if (classes.includes(name) && !conditions.has(name)) conditions.set(name, current);
    }
    for (const child of node.children ?? []) visit(child, current);
}
visit(parse(template));
assert.deepEqual(conditions.get('bi-today'), ["activeTab === 'dashboard' || activeTab === 'encargados'", "activeTab === 'dashboard'"]);
assert.ok(parent.includes(`<DiaEnCursoEncargados v-if="activeTab === 'encargados'"`));
assert.ok(parent.includes(':encargado="encargadoFiltro"'));
for (const name of ['bi-sales-types', 'bi-dashboard-layout', 'bi-catalog-panel']) {
    assert.ok(conditions.get(name).includes("activeTab === 'dashboard'"), name + ' debe permanecer solo en Dashboard');
}
assert.ok(parent.indexOf('class="bi-meta-button"') < parent.indexOf('class="bi-recalculate"'));
assert.ok(parent.includes(`v-if="activeTab === 'dashboard' || activeTab === 'encargados'"`));
assert.ok(parent.includes(':meta-abierta="metaEncargadosAbierta"'));
assert.ok(parent.includes('@cerrar-meta="metaEncargadosAbierta = false"'));
const child = readFileSync(process.argv[2], 'utf8');
assert.ok(child.includes('<dialog ref="modalMeta"'));
assert.ok(child.includes('<select v-model="distribucion.tradicional"'));
assert.ok(child.includes('<select v-model="distribucion.no_tradicional"'));
const source = child.match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
const props = reactive({ url: '/bi/encargados', guardarUrl: '/bi/encargados/minimos', desde: '2026-09-01', hasta: '2026-09-30', metaAbierta: false });
const minimums = { tradicional: 7000, no_tradicional: 1500, recargas: 1000 };
let saved;
let publicaciones = 0;
let reparto = { tradicional: 80, no_tradicional: 20 };
let opened = 0;
let closed = 0;
const scope = effectScope();
const panel = scope.run(() => new Function('ref', 'computed', 'watch', 'onUnmounted', 'defineProps', 'fetch', 'document', source + '\nreturn { modalMeta, minimos, guardarMinimos, resultado, distribucion, distribucionValida, totalDistribucion, minimosEditados, error, opcionesDistribucion, actualizarDistribucion };')(
    ref, computed, watch, () => {}, () => props,
    async (url, options) => {
        if (options.method === 'POST') { saved = JSON.parse(options.body); publicaciones++; reparto = { tradicional: saved.porcentaje_tradicional, no_tradicional: saved.porcentaje_no_tradicional }; }
        return { ok: true, json: async () => ({ estado: 'listo', minimos: minimums, distribucion: reparto, encargados: [], mensaje: 'Metas guardadas' }) };
    }, { querySelector: () => ({ getAttribute: () => 'csrf' }) },
));
panel.modalMeta.value = { open: false, showModal() { this.open = true; opened++; }, close() { this.open = false; closed++; } };
const settle = async () => { await new Promise(resolve => setImmediate(resolve)); await nextTick(); };
await settle();
assert.equal(opened, 0);
props.metaAbierta = true;
await settle();
assert.equal(opened, 1);
assert.equal(panel.modalMeta.value.open, true);
assert.deepEqual({ ...panel.minimos.value }, { tradicional: 7000, no_tradicional: 1500 });
assert.deepEqual({ ...panel.distribucion.value }, { tradicional: 80, no_tradicional: 20 });
assert.deepEqual(panel.opcionesDistribucion, [0, 10, 20, 30, 40, 50, 60, 70, 80, 90, 100]);
panel.distribucion.value.tradicional = 70;
panel.actualizarDistribucion('tradicional');
assert.equal(panel.distribucion.value.no_tradicional, 30);
panel.distribucion.value.no_tradicional = 40;
panel.actualizarDistribucion('no_tradicional');
assert.equal(panel.distribucion.value.tradicional, 60);
panel.distribucion.value = { tradicional: 90, no_tradicional: 10 };
panel.minimosEditados.value = true;
await panel.guardarMinimos();
assert.deepEqual(saved, { porcentaje_pago: 60, porcentaje_tradicional: 90, porcentaje_no_tradicional: 10 });
assert.equal(Object.hasOwn(saved, 'recargas'), false);
assert.equal(closed, 1);
assert.equal(panel.modalMeta.value.open, false);
assert.equal(panel.resultado.value.estado, 'listo');
panel.distribucion.value = { tradicional: 90, no_tradicional: 20 };
assert.equal(panel.distribucionValida.value, false);
assert.equal(panel.totalDistribucion.value, 110);
await panel.guardarMinimos();
assert.equal(publicaciones, 1);
assert.equal(panel.error.value, 'Tradicional y No tradicional deben sumar exactamente 100%.');
panel.distribucion.value = { tradicional: 85, no_tradicional: 15 };
assert.equal(panel.distribucionValida.value, false);
panel.distribucion.value = { tradicional: 100, no_tradicional: 0 };
assert.equal(panel.distribucionValida.value, true);
panel.distribucion.value = { tradicional: 90, no_tradicional: 10 };
props.metaAbierta = false;
await settle();
props.metaAbierta = true;
await settle();
assert.equal(opened, 2);
props.metaAbierta = false;
await settle();
assert.equal(closed, 2);
scope.stop();
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/Dashboard.vue',
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/EncargadosPanel.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_financial_report_renders_fixed_expenses_payment_formula_and_filters_agencies(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { computed, ref, watch, createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
const source = readFileSync(process.argv[1], 'utf8');
const script = source.match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
const template = source.match(/<template>([\s\S]*?)<\/template>\s*<style/)[1];
const meta = { gastosFijos: 60000, metaDiaria: 5000, metaPeriodo: 150000, avanceMeta: 50, faltante: 75000, diasCumplidos: 10, diasIncumplidos: 20, diasSinDatos: 0, diasSinGastos: 0, baseCompleta: true, agenciasSinGastos: 1 };
meta.productos = { tradicional: { porcentaje: 90, metaDiaria: 4500, metaPeriodo: 135000, faltante: 85000, diasCumplidos: 10, diasIncumplidos: 20, exigible: true }, no_tradicional: { porcentaje: 10, metaDiaria: 500, metaPeriodo: 15000, faltante: 0, diasCumplidos: 20, diasIncumplidos: 10, exigible: true } };
const terminal = (id, cambios) => ({ id, terminal: id, nombre: 'Agencia ' + id, ventas: { tradicional: 50000, no_tradicional: 25000 }, total: 75000, rentabilidad: { ...meta, ...cambios } });
const resultado = { porcentajePago: 70, distribucion: { tradicional: 90, no_tradicional: 10 }, formula: 'Meta mensual = gastos fijos ÷ (1 − pago / 100).', encargados: [{ id: 1, nombre: 'Ana', ventas: { tradicional: 150000, no_tradicional: 75000 }, total: 225000, rentabilidad: meta,
    terminales: [terminal('0012', {}), terminal('0013', { diasIncumplidos: 0 }), terminal('0014', { baseCompleta: false, metaPeriodo: null, diasIncumplidos: 0 })] }] };
const panel = new Function('computed', 'ref', 'watch', 'defineProps', script + '\nreturn { encargados, agencias, visibles, buscar, buscarAgencia, soloIncumplidas, pagina, paginas, moneda, porcentaje, sinGastos };')(computed, ref, watch, () => ({ resultado }));
assert.equal(panel.agencias.value.length, 2);
const html = await renderToString(createSSRApp({ template, setup: () => ({ ...panel, resultado }) }));
assert.ok(html.includes('Gastos fijos del cierre'));
assert.ok(html.includes('PAGO 70%'));
assert.ok(html.includes('Meta mensual = gastos fijos'));
assert.ok(html.includes('60,000.00'));
assert.ok(html.includes('Sin base de gastos'));
assert.ok(html.includes('Cuota 90%'));
assert.ok(html.includes('Cuota 10%'));
assert.ok(html.includes('4,500.00'));
assert.ok(html.includes('un producto no compensa al otro'));
panel.soloIncumplidas.value = false;
assert.equal(panel.agencias.value.length, 3);
panel.buscarAgencia.value = '0013';
assert.equal(panel.visibles.value.length, 1);
assert.equal(panel.visibles.value[0].terminal.terminal, '0013');
panel.buscar.value = 'No existe';
assert.equal(panel.agencias.value.length, 0);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/RentabilidadEncargados.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_shared_minimums_load_save_and_pending_periods_refresh_without_user_input(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { ref, computed } from 'vue';
const source = readFileSync(process.argv[1], 'utf8').match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
const calls = [];
let retry;
const fetch = (url, options) => new Promise(resolve => calls.push({ url, options, resolve }));
const props = { url: '/bi/encargados', guardarUrl: '/bi/encargados/minimos', desde: '2026-09-01', hasta: '2026-09-30' };
const panel = new Function('ref', 'computed', 'watch', 'onUnmounted', 'defineProps', 'fetch', 'document', 'setTimeout', 'clearTimeout', source + '\nreturn { cargar, guardarMinimos, minimos, minimosEditados, resultado, preparando, mensajeGuardado };')(
    ref, computed, () => {}, () => {}, () => props, fetch,
    { querySelector: () => ({ getAttribute: () => 'csrf-token' }) }, callback => { retry = callback; return 1; }, () => {},
);
const ready = { estado: 'listo', encargados: [], minimos: { tradicional: 7000, no_tradicional: 3500, recargas: 1000 } };
const first = panel.cargar();
calls[0].resolve({ ok: true, json: async () => ready });
await first;
assert.equal(panel.minimos.value.tradicional, 7000);
panel.minimos.value.tradicional = 7500;
panel.minimosEditados.value = true;
const saving = panel.guardarMinimos();
assert.equal(calls[1].url, '/bi/encargados/minimos');
assert.equal(calls[1].options.method, 'POST');
assert.equal(calls[1].options.headers['X-CSRF-TOKEN'], 'csrf-token');
assert.deepEqual(JSON.parse(calls[1].options.body), { porcentaje_pago: 60, porcentaje_tradicional: 90, porcentaje_no_tradicional: 10 });
const updated = { ...ready, minimos: { ...ready.minimos, tradicional: 7500 } };
calls[1].resolve({ ok: true, json: async () => ({ minimos: updated.minimos, mensaje: 'Guardados para todos' }) });
await new Promise(resolve => setImmediate(resolve));
calls[2].resolve({ ok: true, json: async () => updated });
await saving;
assert.equal(panel.minimosEditados.value, false);
assert.equal(panel.mensajeGuardado.value, 'Guardados para todos');
const pending = panel.cargar();
calls[3].resolve({ ok: true, json: async () => ({ estado: 'preparando', minimos: updated.minimos }) });
await pending;
assert.equal(panel.preparando.value, true);
assert.equal(panel.resultado.value, null);
const refresh = retry();
calls[4].resolve({ ok: true, json: async () => updated });
await refresh;
assert.equal(panel.preparando.value, false);
assert.equal(panel.minimos.value.tradicional, 7500);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/EncargadosPanel.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_recalculating_the_same_period_refreshes_an_empty_panel_after_success_only(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { ref, computed, watch, nextTick, effectScope } from 'vue';
const dashboard = readFileSync(process.argv[1], 'utf8');
assert.ok(dashboard.includes(':revision="revisionEncargados"'));
const handler = dashboard.slice(dashboard.indexOf('function recalcularVentas()'), dashboard.indexOf('</script>'));
const revision = ref(0);
let post;
const recalcular = new Function('router', 'props', 'from', 'until', 'recalculoError', 'recalculando', 'revisionEncargados', 'activeTab', handler + '\nreturn recalcularVentas;')(
    { post: (url, body, options) => { post = { url, body, options }; } }, { recalcularUrl: '/bi/recalcular' },
    ref('2026-09-01'), ref('2026-09-30'), ref(''), ref(false), revision, ref('encargados'),
);
const source = readFileSync(process.argv[2], 'utf8').match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
const requests = [];
const props = { url: '/bi/encargados', desde: '2026-09-01', hasta: '2026-09-30', get revision() { return revision.value; } };
const scope = effectScope();
const panel = scope.run(() => new Function('ref', 'computed', 'watch', 'onUnmounted', 'defineProps', 'fetch', source + '\nreturn { resultado, error };')(
    ref, computed, watch, () => {}, () => props,
    (url, options) => new Promise(resolve => requests.push({ url, options, resolve })),
));
const settle = async () => { await new Promise(resolve => setImmediate(resolve)); await nextTick(); };
requests[0].resolve({ ok: true, json: async () => ({ estado: 'pendiente_manual', mensaje: 'Usa Recalcular.' }) });
await settle();
assert.equal(panel.resultado.value, null);
assert.equal(panel.error.value, 'Usa Recalcular.');
recalcular();
assert.deepEqual(post.body, { desde: '2026-09-01', hasta: '2026-09-30', vista: 'encargados' });
post.options.onError({ hasta: 'Error' });
post.options.onFinish();
await settle();
assert.equal(requests.length, 1);
recalcular();
post.options.onSuccess();
await settle();
assert.equal(requests.length, 2);
assert.equal(requests[1].url, requests[0].url);
requests[1].resolve({ ok: true, json: async () => ({ estado: 'listo', encargados: [{ id: 1, nombre: 'Encargado', total: 0, terminales: [] }] }) });
await settle();
assert.equal(panel.error.value, '');
assert.equal(panel.resultado.value.encargados.length, 1);
scope.stop();
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/Dashboard.vue',
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/EncargadosPanel.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_local_pending_period_stops_polling_and_shows_manual_update_instructions(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { ref, computed } from 'vue';
const source = readFileSync(process.argv[1], 'utf8').match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
let retries = 0;
const panel = new Function('ref', 'computed', 'watch', 'onUnmounted', 'defineProps', 'fetch', 'setTimeout', source + '\nreturn { cargar, error, preparando, resultado, minimos };')(
    ref, computed, () => {}, () => {}, () => ({ url: '/bi/encargados', desde: '2026-09-01', hasta: '2026-09-30' }),
    async () => ({ ok: true, json: async () => ({ estado: 'pendiente_manual', mensaje: 'Usa Recalcular.', minimos: { tradicional: 7000, no_tradicional: 1500, recargas: 1000 } }) }),
    () => { retries++; },
);
await panel.cargar();
assert.equal(panel.error.value, 'Usa Recalcular.');
assert.equal(panel.preparando.value, false);
assert.equal(panel.resultado.value, null);
assert.equal(panel.minimos.value.no_tradicional, 1500);
assert.equal(retries, 0);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/EncargadosPanel.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_panel_filters_requests_rejects_stale_results_and_reports_validation_errors(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { ref, computed } from 'vue';
const source = readFileSync(process.argv[1], 'utf8').match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm, '');
const requests = [];
let observer;
const props = { url: '/bi/encargados', empresa: 'A', ruta: 'R1', encargado: '4', desde: '2026-11-25', hasta: '2026-11-26' };
const fetch = (url, options) => new Promise(resolve => requests.push({ url, options, resolve }));
const panel = new Function('ref', 'computed', 'watch', 'onUnmounted', 'defineProps', 'fetch', source + '\nreturn { cargar, minimos, resultado, error, cargando };')(
    ref, computed, (getter, callback) => { observer = callback; }, () => {}, () => props, fetch,
);
panel.minimos.value.tradicional = '250';
panel.minimos.value.recargas = 0;
const first = panel.cargar();
const url = new URL(requests[0].url, 'http://localhost');
assert.equal(url.searchParams.get('empresa'), 'A');
assert.equal(url.searchParams.get('ruta'), 'R1');
assert.equal(url.searchParams.get('encargado_id'), '4');
assert.equal(url.searchParams.has('minimo_tradicional'), false);
assert.equal(url.searchParams.has('minimo_recargas'), false);
assert.equal(url.searchParams.has('minimo_no_tradicional'), false);
assert.equal(url.searchParams.has('zona'), false);
props.ruta = 'R2';
const second = observer();
assert.equal(requests[0].options.signal.aborted, true);
requests[1].resolve({ ok: true, json: async () => ({ encargados: [], version: 'new' }) });
await second;
requests[0].resolve({ ok: true, json: async () => ({ encargados: [], version: 'old' }) });
await first;
assert.equal(panel.resultado.value.version, 'new');
assert.equal(panel.cargando.value, false);
const invalid = panel.cargar();
requests[2].resolve({ ok: false, json: async () => ({ errors: { minimo_recargas: ['Valor no valido'] } }) });
await invalid;
assert.equal(panel.resultado.value, null);
assert.equal(panel.error.value, 'Valor no valido');
assert.equal(panel.cargando.value, false);
JS;

        $process = new Process(['node', '--input-type=module', '-e', $script,
            dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/EncargadosPanel.vue']);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }
}
