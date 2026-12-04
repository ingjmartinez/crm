<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class IncidenciasTerminalesVistaTest extends TestCase
{
    public function test_zero_sales_report_links_use_orange_for_existing_cases_and_red_for_unreported_agencies(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
const source=readFileSync(process.argv[1],'utf8');
const template=source.match(/<ul><li v-for="terminal in encargado.terminalesSinVentas"[\s\S]*?<\/ul>/)[0];
const state={encargado:{terminalesSinVentas:[{terminal:'0012',nombre:'Con reporte'},{terminal:'13',nombre:'Sin reporte'}]},incidenciasUrl:'/bi/incidencias',incidenciasActivas:{12:[{id:7}]},formatDop:()=> 'DOP 0'};
const html=await renderToString(createSSRApp({template,setup:()=>state}));
assert.match(html, /class="bi-incidencia-reportada"[^>]*href="\/bi\/incidencias\?caso=7"[^>]*>Incidencia reportada/);
assert.match(html, /class="bi-incidencia-pendiente"[^>]*href="\/bi\/incidencias\?terminal=13&amp;reportar=1"[^>]*>Reportar incidencia/);
assert.match(source, /a\.bi-incidencia-reportada\s*\{[^}]*color:\s*#b45309/);
assert.match(source, /a\.bi-incidencia-pendiente\s*\{[^}]*color:\s*#dc2626/);
state.incidenciasUrl=null;
assert.ok(!(await renderToString(createSSRApp({template,setup:()=>state}))).includes('<a '));
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script, dirname(__DIR__, 2).'/resources/js/bi/pages/Bi/Dashboard.vue']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_general_employee_linking_view_prevents_conflicting_selection_and_ignores_stale_searches(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {computed,ref,reactive,watch,effectScope,createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
const source=readFileSync(process.argv[1],'utf8');
const script=source.match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm,'');
const template=source.match(/<template>([\s\S]*?)<\/template>\s*<style/)[1];
const props={cuentas:[{id:1,name:'Ana',email:'ana@example.test'},{id:2,name:'Otra',email:'otra@example.test',vinculo_empleado:{empleado_id:9,empleado:{nombres:'Otra',apellidos:'Persona'}}}],usuarioInicial:1,vinculos:{data:[],last_page:1},historial:[],buscarUrl:'/buscar',guardarUrl:'/vincular'};
let submitted,cleanup;
const useForm=defaults=>reactive({...defaults,errors:{},processing:false,reset(...keys){for(const key of keys.length ? keys : Object.keys(defaults))this[key]=defaults[key];},clearErrors(){this.errors={};},post(url,options){submitted={url,options};}});
const pending=[];
const fetch=(url,options)=>new Promise(resolve=>pending.push({url,options,resolve}));
const scope=effectScope();
const view=scope.run(()=>new Function('computed','ref','watch','onUnmounted','defineProps','useForm','fetch',script+'\nreturn {buscar,resultados,empleado,cargando,error,form,retiro,cuenta,conflicto,empresa,fecha,seleccionar,guardar,consultar,prepararRetiro,desvincular};')(computed,ref,watch,callback=>{cleanup=callback;},()=>props,useForm,fetch));
const ana={id:3,nombre:'Ana Perez',empresa:'168',codigo:'123',encargado:{id:7,terminales:12},cuentaActual:null,sugerencias:[]};
view.seleccionar(ana);view.form.confirmado=true;view.form.user_id=2;
assert.equal(view.conflicto.value,true);view.guardar();assert.equal(submitted,undefined);
view.form.user_id=1;
assert.equal(view.conflicto.value,false);
view.form.habilitar_incidencias=true;
view.seleccionar({...ana,id:4,nombre:'Otro empleado'});
assert.equal(view.form.confirmado,false);assert.equal(view.form.habilitar_incidencias,false);
view.seleccionar(ana);view.form.confirmado=true;view.guardar();assert.equal(submitted.url,'/vincular');
submitted.options.onSuccess();assert.equal(view.empleado.value,null);
const first=view.consultar(), second=view.consultar();
assert.equal(pending[0].options.signal.aborted,true);
pending[1].resolve({ok:true,json:async()=>({empleados:[ana]})});await second;
pending[0].resolve({ok:true,json:async()=>({empleados:[]})});await first;
assert.equal(view.resultados.value[0].id,3);
view.seleccionar(ana);
const app=createSSRApp({template,setup:()=>({...view,...props})});app.component('Head',{template:'<span/>'});app.component('Link',{template:'<a><slot/></a>'});
const html=await renderToString(app);
assert.ok(html.includes('Confirmo que esta cuenta pertenece'));
assert.ok(html.includes('Código 123'));
assert.ok(html.includes('12 terminales activas'));
assert.ok(html.includes('Habilitar consulta y reporte'));
cleanup();scope.stop();
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script, dirname(__DIR__, 2).'/resources/js/v2/pages/Usuarios/VincularEmpleado.vue']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_vue_view_renders_weekly_report_and_restricts_management_controls_to_monitoring(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {computed,ref,createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
const source=readFileSync(process.argv[1],'utf8');
const script=source.match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm,'');
const template=source.match(/<template>([\s\S]*?)<\/template>\s*<style/)[1];
const props={incidencias:{data:[],last_page:1},seleccionado:{id:1,terminal:'12',estado:'reportada',abierta:1,observacion:'Sin internet',eventos:[]},
encargados:[{id:1,nombre:'Ana'}],terminales:[{id:1,terminal:'0012',nombre:'Centro',encargado:'Ana',venta:0},{id:2,terminal:'13',nombre:'Otra',encargado:'Ana',venta:null}],
reporte:{inicio:'2026-11-30',fin:'2026-12-02',dias:[{fecha:'2026-12-02',parcial:true,ventas:100,ventasAnterior:80,terminales:2,sinVentas:1,conIncidencia:1,sinJustificar:0,nuevas:1,afectaron:1,enAtencion:1,resueltas:0,horasResolucion:null}],variacionVentas:25,totalVentas:100,nuevas:1,resueltas:0,abiertas:1},
filtros:{terminal:'12',semana:'2026-11-30'},motivos:{sin_internet:'Sin internet'},estados:{reportada:'Reportada'},permisos:{reportar:true,gestionar:false,vincular:false},cuentas:[],vinculos:[],indiceUrl:'/bi/incidencias'};
const form=datos=>({...datos,errors:{},isDirty:false,processing:false});
props.pdfUrl='/bi/incidencias/reporte-pdf';
const view=new Function('computed','ref','watch','onMounted','onUnmounted','defineProps','useForm','router',script+'\nreturn {filtros,reporteEnEdicion,contenidoPdf,seguimiento,moneda,fecha,variante,maxVenta,maxCeros,descargaPdf,filtrar,abrir,actualizar};')(computed,ref,()=>{},()=>{},()=>{},()=>props,form,{});
assert.ok(view.descargaPdf.value.includes('encargado_id=1'));
view.filtros.value.semana='2026-11-23';
assert.ok(view.descargaPdf.value.includes('semana=2026-11-30'));
view.contenidoPdf.value='ceros_sin_incidencia';
assert.ok(view.descargaPdf.value.includes('contenido=ceros_sin_incidencia'));
const render=async()=>{const app=createSSRApp({template,setup:()=>({...view,...props})});app.component('Head',{template:'<span/>'});app.component('Link',{template:'<a><slot/></a>'});app.component('UiBadge',{template:'<span><slot/></span>'});app.component('ReporteIncidenciaRapida',{template:'<button>Reportar incidencia</button>'});return renderToString(app);};
const html=await render();
assert.ok(html.includes('Evolución semanal'));
assert.ok(html.includes('Mis incidencias'));
assert.ok(html.includes('Descargar PDF del encargado'));
assert.ok(html.includes('En cero con incidencia'));
assert.ok(html.includes('En cero sin incidencia'));
assert.ok(!html.includes('De lunes a domingo'));
assert.ok(html.includes('Informar solución a Monitoreo'));
assert.ok(!html.includes('Confirmar resolución'));
assert.ok(!html.includes('Encargados y usuarios'));
assert.ok(html.includes('Hoy es parcial'));
assert.ok(html.indexOf('Reportar incidencia') < html.indexOf('Ver reporte semanal'));
assert.ok(!html.match(/class="inc-resumen" open/));
props.permisos.gestionar=true;props.permisos.vincular=true;
const monitor=await render();
assert.ok(monitor.includes('Bandeja de Monitoreo'));
assert.ok(monitor.includes('Confirmar resolución'));
assert.ok(monitor.includes('Encargados y usuarios'));
assert.ok(monitor.includes('Ir a Zona encargados'));
assert.ok(!monitor.includes('Vincular usuario con empleado'));
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script, dirname(__DIR__, 2).'/resources/js/v2/pages/Bi/Incidencias.vue']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }

    public function test_mobile_quick_report_preselects_terminal_handles_camera_and_submits_without_a_note_or_client_time(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {computed,ref,nextTick,createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
const source=readFileSync(process.argv[1],'utf8');
const script=source.match(/<script setup>([\s\S]*?)<\/script>/)[1].replace(/^import .*;$/gm,'');
const template=source.match(/<template>([\s\S]*?)<\/template>\s*<style/)[1];
const props={terminales:[{id:1,terminal:'0012',nombre:'Centro',encargado:'Ana',venta:0},{id:2,terminal:'13',nombre:'Sur',venta:null}],motivos:{sin_internet:'Sin internet',otro:'Otro'},terminalInicial:'12',autoAbrir:true,crearUrl:'/bi/incidencias'};
let mounted,submitted,transform;
const useForm=defaults=>{const form={...defaults,errors:{},processing:false,isDirty:false,clearErrors(){},reset(...keys){for(const key of keys.length ? keys : Object.keys(defaults))form[key]=defaults[key];form.isDirty=false;},transform(callback){transform=callback;return form;},post(url,options){submitted={url,options,data:transform({...defaults,...form})};}};return form;};
const panel=new Function('computed','ref','nextTick','watch','onMounted','defineProps','defineEmits','useForm',script+'\nreturn {formulario,dialogo,abierto,otraHora,elegir,candidatas,busqueda,soloCero,cambiarTerminal,abrir,cerrar,enviar,mensaje,adjuntar,quitarArchivo,errorArchivo,foto,archivo,iconos,dinero,seleccionada,visibles,limite,titulo};')(computed,ref,nextTick,()=>{},callback=>{mounted=callback;},()=>props,()=>()=>{},useForm);
let opens=0,closes=0;
panel.dialogo.value={showModal(){opens++;},close(){closes++;}};
mounted();await nextTick();
assert.equal(opens,1);assert.equal(panel.formulario.agencia_id,1);
panel.soloCero.value=true;assert.equal(panel.candidatas.value.length,1);
panel.soloCero.value=false;panel.busqueda.value='Sur';assert.equal(panel.candidatas.value[0].id,2);
panel.formulario.motivo='sin_internet';
panel.enviar();
assert.equal(submitted.url,'/bi/incidencias');
assert.equal(Object.hasOwn(submitted.data,'inicio_en'),false);
assert.equal(submitted.data.observacion,'');
assert.equal(submitted.data.agencia_id,1);
const input={files:[{name:'grande.jpg',size:6*1024*1024}],value:'grande.jpg'};
panel.adjuntar({target:input});assert.ok(panel.errorArchivo.value);assert.equal(input.value,'');
panel.quitarArchivo();assert.equal(panel.errorArchivo.value,'');
panel.adjuntar({target:{files:[{name:'foto.jpg',size:1024}]}});
assert.equal(panel.formulario.evidencia.name,'foto.jpg');
panel.otraHora.value=true;panel.formulario.inicio_en='2026-12-02T09:00';panel.enviar();
assert.equal(submitted.data.inicio_en,'2026-12-02T09:00');
panel.formulario.processing=true;panel.cerrar();assert.equal(closes,0);
panel.formulario.processing=false;submitted.options.onSuccess();
assert.equal(closes,1);assert.equal(panel.abierto.value,false);assert.ok(panel.mensaje.value.includes('Incidencia enviada'));
assert.equal(panel.formulario.evidencia,null);
assert.equal(panel.formulario.motivo,'');
assert.equal(panel.formulario.isDirty,false);
panel.formulario.motivo='otro';
const html=await renderToString(createSSRApp({template,setup:()=>({...panel,...props})}));
assert.ok(html.includes('capture="environment"'));
assert.ok(html.includes('Tomar foto'));
assert.ok(html.includes('minlength="10"'));
assert.ok(source.includes('min-height:48px'));
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script, dirname(__DIR__, 2).'/resources/js/v2/Components/ReporteIncidenciaRapida.vue']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }
}
