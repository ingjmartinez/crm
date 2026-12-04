<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import ReporteIncidenciaRapida from '../../Components/ReporteIncidenciaRapida.vue';

const props = defineProps({ incidencias: Object, seleccionado: Object, encargados: Array, terminales: Array, reporte: Object,
    filtros: Object, motivos: Object, estados: Object, permisos: Object,
    indiceUrl: String, crearUrl: String, vincularUrl: String, biUrl: String, abrirReporte: Boolean, pdfUrl: String });
const filtros = ref({ ...props.filtros });
const reporteEnEdicion = ref(false);
const contenidoPdf = ref('completo');
const seguimiento = useForm({ estado: 'comentario', nota: '' });

const moneda = valor => valor === null ? 'Sin captura' : new Intl.NumberFormat('es-DO', {style:'currency', currency:'DOP',maximumFractionDigits:0}).format(valor);
const fecha = valor => valor ? new Date(valor).toLocaleString('es-DO') : '—';
const variante = estado => ({reportada:'warning', en_atencion:'info', requiere_informacion:'danger', solucion_reportada:'primary', resuelta:'success', rechazada:'secondary'}[estado]);
const maxVenta = computed(() => Math.max(1, ...props.reporte.dias.map(dia => dia.ventas ?? 0), ...props.reporte.dias.map(dia => dia.ventasAnterior ?? 0)));
const maxCeros = computed(() => Math.max(1, ...props.reporte.dias.map(dia => dia.sinVentas ?? 0)));
const descargaPdf = computed(() => {
    const encargado = props.filtros.encargado_id || (props.encargados.length === 1 ? props.encargados[0].id : null);
    return encargado && props.pdfUrl ? props.pdfUrl + '?' + new URLSearchParams({encargado_id: encargado, semana: props.filtros.semana, contenido: contenidoPdf.value}) : null;
});
function filtrar() { router.get(props.indiceUrl, filtros.value, {preserveState:true, preserveScroll:true}); }
function abrir(caso) { router.get(props.indiceUrl, {...filtros.value, caso:caso.id}, {preserveState:true,preserveScroll:true}); }
function actualizar() { seguimiento.patch(props.seleccionado.actualizarUrl, {preserveScroll:true,onSuccess:()=>seguimiento.reset()}); }
function enfocarCaso() { document.getElementById('inc-detalle')?.scrollIntoView({behavior:'smooth',block:'start'}); }
watch(() => props.seleccionado?.id, () => { seguimiento.reset(); nextTick(enfocarCaso); });
let temporizador, consultando = false;
onMounted(() => {
    temporizador = window.setInterval(() => {
        if (consultando || document.hidden || reporteEnEdicion.value || seguimiento.processing || seguimiento.isDirty) return;
        consultando = true;
        router.reload({only:['incidencias','seleccionado','reporte','terminales'],onFinish:()=>{consultando=false;}});
    },60000);
    if (props.seleccionado) nextTick(enfocarCaso);
});
onUnmounted(() => window.clearInterval(temporizador));
</script>

<template>
    <Head title="Incidencias de terminales" />
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <div><h1 class="h3 mb-1">Incidencias de terminales</h1><p class="text-muted mb-0">Encargados y Monitoreo · Seguimiento y evolución semanal</p></div>
        <a v-if="biUrl" :href="biUrl" class="btn btn-outline-primary">Volver a BI</a>
    </div>
    <ReporteIncidenciaRapida v-if="permisos.reportar" :terminales="terminales" :motivos="motivos" :crear-url="crearUrl" :terminal-inicial="filtros.terminal" :auto-abrir="abrirReporte" @actividad="reporteEnEdicion = $event" />
    <details class="card inc-filtros" :open="permisos.gestionar"><summary class="card-header">Filtrar incidencias y semana</summary>
    <form class="card-body" @submit.prevent="filtrar">
        <div class="row g-3 align-items-end">
            <div class="col-lg-3"><label for="inc-semana" class="form-label">Semana de referencia</label><input id="inc-semana" v-model="filtros.semana" type="date" class="form-control" required></div>
            <div class="col-lg-3"><label for="inc-encargado" class="form-label">Encargado</label><select id="inc-encargado" v-model="filtros.encargado_id" class="form-select"><option value="">Todos los disponibles</option><option v-for="encargado in encargados" :key="encargado.id" :value="encargado.id">{{ encargado.nombre }}</option></select></div>
            <div class="col-lg-2"><label for="inc-estado" class="form-label">Estado</label><select id="inc-estado" v-model="filtros.estado" class="form-select"><option value="abiertas">Todas las abiertas</option><option value="todas">Todas en la semana</option><option v-for="(nombre,estado) in estados" :key="estado" :value="estado">{{ nombre }}</option></select></div>
            <div class="col-lg-2"><label for="inc-terminal" class="form-label">Terminal</label><input id="inc-terminal" v-model="filtros.terminal" type="search" class="form-control"></div>
            <div class="col-lg-2"><button class="btn btn-primary w-100">Consultar</button></div>
        </div>
    </form>
    </details>
    <div v-if="!encargados.length" class="alert alert-warning">Su cuenta todavía no tiene un encargado vinculado. Solicite la vinculación al superadministrador.</div>
    <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
        <label for="contenido-pdf" class="mb-0">Contenido del PDF</label>
        <select id="contenido-pdf" v-model="contenidoPdf" class="form-select w-auto">
            <option value="completo">Reporte completo</option>
            <option value="ceros">Solo agencias con venta cero</option>
            <option value="ceros_con_incidencia">En cero con incidencia</option>
            <option value="ceros_sin_incidencia">En cero sin incidencia</option>
        </select>
        <a v-if="descargaPdf" :href="descargaPdf" class="btn btn-outline-primary">Descargar PDF del encargado</a>
        <span v-else class="text-muted small">Seleccione un encargado y pulse Consultar para descargar su PDF.</span>
        <small v-if="descargaPdf" class="text-muted">Semana consultada. Las opciones en cero generan un PDF resumido por día.</small>
    </div>
    <details class="inc-resumen" :open="permisos.gestionar"><summary class="card card-body mb-3">Ver reporte semanal</summary>
    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="card card-body h-100"><span class="text-muted">Ventas registradas · Semana</span><strong class="fs-4">{{ moneda(reporte.totalVentas) }}</strong><small>{{ reporte.inicio }} al {{ reporte.fin }}</small></div></div>
        <div class="col-md-3"><div class="card card-body h-100"><span class="text-muted">Frente a semana anterior</span><strong class="fs-4">{{ reporte.variacionVentas === null ? 'Sin comparación' : (reporte.variacionVentas > 0 ? '+' : '') + reporte.variacionVentas + '%' }}</strong><small>Mismos días y misma hora para hoy</small></div></div>
        <div class="col-md-3"><div class="card card-body h-100"><span class="text-muted">Incidencias reportadas / resueltas</span><strong class="fs-4">{{ reporte.nuevas }} / {{ reporte.resueltas }}</strong><small>Durante la semana consultada</small></div></div>
        <div class="col-md-3"><div class="card card-body h-100"><span class="text-muted">Pendientes al final del período</span><strong class="fs-4">{{ reporte.abiertas }}</strong><small>Incluye casos iniciados antes de la semana</small></div></div>
    </div>
    <section class="card"><div class="card-header"><h2 class="h5 mb-0">Evolución semanal</h2></div><div class="card-body">
        <p class="text-muted">Ventas tradicionales y no tradicionales. Hoy es parcial. Un día cerrado sin lectura de las 22:00 se marca incompleto y no se utiliza para comparar. Una incidencia reportada explica el caso; no modifica ventas, metas ni cumplimiento.</p>
        <div class="row g-4">
            <div class="col-lg-6"><h3 class="h6">Ventas por día</h3><div class="semana-grafico" role="img" aria-label="Ventas diarias de esta semana y de la anterior">
                <div v-for="dia in reporte.dias" :key="dia.fecha" class="semana-columna">
                    <div class="semana-barras"><div v-if="dia.ventas !== null" class="semana-barra bg-primary" :style="{height: Math.max(2,dia.ventas/maxVenta*100)+'%'}" :title="moneda(dia.ventas)"></div><div v-if="dia.ventasAnterior !== null" class="semana-barra bg-warning" :style="{height:Math.max(2,dia.ventasAnterior/maxVenta*100)+'%'}" :title="'Anterior: '+moneda(dia.ventasAnterior)"></div><span v-if="dia.ventas === null" class="text-muted small">—</span></div>
                    <small>{{ dia.fecha.slice(8) }}/{{ dia.fecha.slice(5,7) }}{{ dia.parcial ? '*' : '' }}</small>
                </div>
            </div><small><span class="text-primary">■ Semana consultada</span> · <span class="text-warning">■ Semana anterior</span></small></div>
            <div class="col-lg-6"><h3 class="h6">Terminales sin ventas</h3><p class="text-muted small">{{ reporte.cambioSinVentas == null ? 'Sin comparación disponible para el último día.' : reporte.cambioSinVentas < 0 ? Math.abs(reporte.cambioSinVentas) + ' terminales menos que el mismo día de la semana anterior.' : reporte.cambioSinVentas > 0 ? reporte.cambioSinVentas + ' terminales más que el mismo día de la semana anterior.' : 'La cantidad se mantiene frente al mismo día de la semana anterior.' }}</p><div class="semana-grafico" role="img" aria-label="Cantidad diaria de terminales sin ventas">
                <div v-for="dia in reporte.dias" :key="dia.fecha" class="semana-columna"><div class="semana-barras"><div v-if="dia.sinVentas !== null" class="semana-barra bg-danger" :style="{height:Math.max(2,dia.sinVentas/maxCeros*100)+'%'}" :title="String(dia.sinVentas)"></div><span class="small">{{ dia.sinVentas ?? '—' }}</span></div><small>{{ dia.fecha.slice(8) }}/{{ dia.fecha.slice(5,7) }}</small></div>
            </div></div>
        </div>
        <div class="table-responsive mt-4"><table class="table table-striped align-middle"><caption>Las fechas sin captura se muestran vacías; no se interpretan como cero. * Hoy en curso.</caption><thead><tr><th>Día</th><th>Venta</th><th>Terminales</th><th>Sin ventas</th><th>% sin ventas</th><th>Con incidencia</th><th>Sin incidencia</th><th>Nuevas</th><th>Afectaron el día</th><th>En atención</th><th>Resueltas</th><th>Resolución media</th></tr></thead><tbody>
            <tr v-for="dia in reporte.dias" :key="dia.fecha"><td>{{ dia.fecha }} <UiBadge v-if="dia.parcial" variant="info">En curso{{ dia.hora ? ' · '+dia.hora+':00' : '' }}</UiBadge><UiBadge v-if="dia.incompleta" variant="warning">Captura incompleta</UiBadge></td><td>{{ moneda(dia.ventas) }}</td><td>{{ dia.terminales ?? '—' }}</td><td>{{ dia.sinVentas ?? '—' }}</td><td>{{ dia.terminales ? (dia.sinVentas/dia.terminales*100).toFixed(1)+'%' : '—' }}</td><td>{{ dia.conIncidencia ?? '—' }}</td><td>{{ dia.sinJustificar ?? '—' }}</td><td>{{ dia.nuevas }}</td><td>{{ dia.afectaron }}</td><td>{{ dia.enAtencion }}</td><td>{{ dia.resueltas }}</td><td>{{ dia.horasResolucion === null ? '—' : dia.horasResolucion+' h' }}</td></tr>
        </tbody></table></div>
        <p class="text-muted small mb-0">El histórico conserva las terminales asignadas al comenzar la captura de cada día. Un caso de tres días cuenta como una incidencia nueva y puede afectar tres días. «Con incidencia» incluye reportes pendientes de validar; los rechazados no justifican terminales.</p>
    </div></section>
    </details>
    <div class="row">
        <div v-if="permisos.vincular" class="col-xl-4">
            <section class="card"><div class="card-header"><h2 class="h5 mb-0">Encargados y usuarios</h2></div><div class="card-body">
                <p class="text-muted">En Zona encargados, elige la cuenta en la columna Usuario del sistema. Se guarda en la misma fila.</p>
                <a :href="vincularUrl" class="btn btn-outline-primary">Ir a Zona encargados</a>
            </div></section>

        </div>
        <div :class="permisos.vincular ? 'col-xl-8' : 'col-12'" class="inc-bandeja">
            <section class="card inc-casos"><div class="card-header"><h2 class="h5 mb-0">{{ permisos.gestionar ? 'Bandeja de Monitoreo' : 'Mis incidencias' }}</h2></div><div class="table-responsive inc-tabla-casos">
                <table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Terminal / encargado</th><th>Motivo</th><th>Estado</th><th>Tiempo</th><th></th></tr></thead><tbody>
                    <tr v-for="caso in incidencias.data" :key="caso.id"><td><strong>{{ caso.terminal }} · {{ caso.agencia_nombre }}</strong><small class="d-block text-muted">{{ caso.encargado_nombre }}</small></td><td>{{ motivos[caso.motivo] }}<small class="d-block text-muted">{{ fecha(caso.inicio_en) }}</small></td><td><UiBadge :variant="variante(caso.estado)">{{ estados[caso.estado] }}</UiBadge></td><td>{{ caso.horasAbierta }} h</td><td><button class="btn btn-sm btn-outline-primary" @click="abrir(caso)">Ver caso</button></td></tr>
                    <tr v-if="!incidencias.data.length"><td colspan="5" class="text-center text-muted py-4">No hay incidencias para esta selección.</td></tr>
                </tbody></table>
            </div><div class="inc-lista-movil">
                <article v-for="caso in incidencias.data" :key="caso.id" class="inc-caso-movil">
                    <div class="d-flex justify-content-between gap-2 mb-2"><strong>{{ caso.terminal }} · {{ caso.agencia_nombre }}</strong><UiBadge :variant="variante(caso.estado)">{{ estados[caso.estado] }}</UiBadge></div>
                    <p class="text-muted mb-2">{{ caso.encargado_nombre }}</p>
                    <p class="mb-1">{{ motivos[caso.motivo] }} · {{ caso.horasAbierta }} h</p><small class="d-block text-muted mb-3">{{ fecha(caso.inicio_en) }}</small>
                    <button type="button" class="btn btn-outline-primary w-100" @click="abrir(caso)">Ver y actualizar incidencia</button>
                </article>
                <p v-if="!incidencias.data.length" class="text-muted mb-0">No hay incidencias para esta selección.</p>
            </div><nav v-if="incidencias.last_page > 1" class="card-body d-flex justify-content-between"><Link v-if="incidencias.prev_page_url" :href="incidencias.prev_page_url" preserve-scroll>Anterior</Link><span>{{ incidencias.current_page }} / {{ incidencias.last_page }}</span><Link v-if="incidencias.next_page_url" :href="incidencias.next_page_url" preserve-scroll>Siguiente</Link></nav></section>
            <section v-if="seleccionado" id="inc-detalle" class="card inc-detalle"><div class="card-header d-flex justify-content-between"><h2 class="h5 mb-0">Caso #{{ seleccionado.id }} · {{ seleccionado.terminal }}</h2><UiBadge :variant="variante(seleccionado.estado)">{{ estados[seleccionado.estado] }}</UiBadge></div><div class="card-body">
                <p class="inc-observacion">{{ seleccionado.observacion }}</p>
                <a v-if="seleccionado.evidenciaUrl" :href="seleccionado.evidenciaUrl" class="btn btn-sm btn-outline-secondary mb-3">Descargar evidencia</a>
                <ol class="list-unstyled"><li v-for="evento in seleccionado.eventos" :key="evento.id" class="border-start border-primary ps-3 pb-3"><strong>{{ evento.usuario_nombre }}</strong> · {{ estados[evento.estado] }}<small class="d-block text-muted">{{ fecha(evento.created_at) }}</small><p class="mb-0 inc-observacion">{{ evento.nota }}</p></li></ol>
                <form v-if="seleccionado.abierta && (permisos.gestionar || permisos.reportar)" @submit.prevent="actualizar">
                    <label for="inc-accion" class="form-label">Seguimiento</label><select id="inc-accion" v-model="seguimiento.estado" class="form-select mb-3"><option value="comentario">Añadir información</option><option v-if="!permisos.gestionar" value="solucion_reportada">Informar solución a Monitoreo</option><template v-if="permisos.gestionar"><option value="en_atencion">Tomar en atención</option><option value="requiere_informacion">Solicitar información</option><option value="resuelta">Confirmar resolución</option><option value="rechazada">Rechazar reporte</option></template></select>
                    <label for="inc-nota" class="form-label">Observación del seguimiento</label><textarea id="inc-nota" v-model="seguimiento.nota" class="form-control mb-3" rows="3" minlength="5" maxlength="2000" required></textarea>
                    <p v-for="(error,key) in seguimiento.errors" :key="key" class="text-danger" role="alert">{{ error }}</p><button class="btn btn-primary" :disabled="seguimiento.processing">Guardar seguimiento</button>
                </form>
                <p v-else class="text-muted mb-0">Caso cerrado. El historial se conserva.</p>
            </div></section>
        </div>
    </div>
</template>

<style scoped>
.semana-grafico{display:flex;gap:12px;height:180px;align-items:stretch;margin:20px 0 12px}
.semana-columna{flex:1;min-width:0;text-align:center}
.semana-barras{height:150px;display:flex;gap:4px;justify-content:center;align-items:flex-end;padding-bottom:4px}
.semana-barra{width:24%;max-width:28px;min-height:2px;border-radius:3px 3px 0 0}
.inc-observacion{white-space:pre-wrap;overflow-wrap:anywhere}
.inc-bandeja{display:flex;flex-direction:column;min-width:0}
.inc-casos{order:2}
.inc-detalle{order:1;scroll-margin-top:95px}
.inc-lista-movil{display:none}
.inc-filtros>summary,.inc-resumen>summary{cursor:pointer;min-height:48px;font-weight:600}
@media(max-width:767px){
    .inc-tabla-casos{display:none}
    .inc-lista-movil{display:grid;gap:12px;padding:16px}
    .inc-caso-movil{border:1px solid var(--vz-border-color,#e9ebec);border-radius:10px;padding:14px;overflow-wrap:anywhere}
    .inc-caso-movil .btn,.inc-bandeja .btn,.inc-filtros .btn{min-height:48px}
    .inc-bandeja input,.inc-bandeja select,.inc-bandeja textarea,.inc-filtros input,.inc-filtros select{font-size:16px}
    .inc-bandeja .card-header{flex-wrap:wrap;gap:10px}
}
</style>
