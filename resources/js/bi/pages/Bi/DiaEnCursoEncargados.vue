<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { compareHourlySales } from '../../hourly-comparison.js';
const props = defineProps({
    url: { type: String, required: true },
    empresa: { type: String, default: '' },
    ruta: { type: String, default: '' },
    encargado: { type: String, default: '' },
    revision: { type: Number, default: 0 },
});
const datos = ref(null);
const cargando = ref(false);
const error = ref('');
const cargandoMeta = ref(false);
const errorMeta = ref('');
let consulta;
let consultaMeta;
let versionCarga = 0;
let temporizador;
const formatDop = (amount) => 'DOP ' + new Intl.NumberFormat('es-DO', { maximumFractionDigits: 0 }).format(amount);
const lecturasPorHora = computed(() => datos.value?.lecturasPorHora ?? []);
const lecturasSemanaAnterior = computed(() => datos.value?.lecturasSemanaAnterior ?? []);
const fechaLecturas = computed(() => datos.value?.fecha ?? '');
const fechaLecturasSemanaAnterior = computed(() => datos.value?.fechaSemanaAnterior ?? '');
const rutasConMasVenta = computed(() => datos.value?.rutasConMasVenta ?? []);
const hourlyLatest = computed(() => lecturasPorHora.value.at(-1) ?? null);
const promedioHistoricoVentas = computed(() => {
    const promedio = datos.value?.metaDiaria;
    if (!hourlyLatest.value || !(promedio > 0)) return null;
    const ventaHoy = Number(hourlyLatest.value.tradicional) + Number(hourlyLatest.value.noTradicional);
    return { promedio, porcentaje: ventaHoy / promedio * 100 };
});
async function cargarMeta(parametros, version) {
    if (consultaMeta) return;
    const actual = new AbortController();
    consultaMeta = actual;
    cargandoMeta.value = true;
    errorMeta.value = '';
    const filtros = new URLSearchParams(parametros);
    filtros.set('parte', 'meta');
    try {
        const respuesta = await fetch(props.url + '?' + filtros, {
            headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: actual.signal,
        });
        const resultado = await respuesta.json();
        if (!respuesta.ok) throw new Error('No se pudo actualizar la meta diaria. Las ventas siguen disponibles.');
        if (version === versionCarga && datos.value) {
            datos.value = { ...datos.value, metaDiaria: resultado.metaDiaria, baseGastos: resultado.baseGastos };
        }
    } catch (fallo) {
        if (fallo.name !== 'AbortError' && version === versionCarga) errorMeta.value = fallo.message;
    } finally {
        if (consultaMeta === actual) {
            consultaMeta = null;
            cargandoMeta.value = false;
        }
    }
}
async function cargar({ silenciosa = false } = {}) {
    if (silenciosa && consulta) return;
    if (!silenciosa) consulta?.abort();
    const actual = new AbortController();
    consulta = actual;
    cargando.value = true;
    if (!silenciosa) {
        versionCarga++;
        consultaMeta?.abort();
        consultaMeta = null;
        cargandoMeta.value = false;
        errorMeta.value = '';
        error.value = '';
        datos.value = null;
    }
    try {
        const parametros = new URLSearchParams();
        parametros.set('parte', 'ventas');
        if (props.empresa) parametros.set('empresa', props.empresa);
        if (props.ruta) parametros.set('ruta', props.ruta);
        if (props.encargado) parametros.set('encargado_id', props.encargado);
        const respuesta = await fetch(props.url + '?' + parametros, {
            headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: actual.signal,
        });
        const resultado = await respuesta.json();
        if (!respuesta.ok) throw new Error(Object.values(resultado.errors ?? {}).flat().join(' ') || 'No se pudo consultar el día en curso de encargados.');
        if (consulta === actual) {
            datos.value = { ...resultado,
                metaDiaria: silenciosa ? datos.value?.metaDiaria ?? resultado.metaDiaria : resultado.metaDiaria,
                baseGastos: silenciosa ? datos.value?.baseGastos ?? resultado.baseGastos : resultado.baseGastos };
            error.value = '';
            if (resultado.metaDiaria == null) cargarMeta(parametros, versionCarga);
        }
    } catch (fallo) {
        if (!silenciosa && fallo.name !== 'AbortError' && consulta === actual) error.value = fallo.message;
    } finally {
        if (consulta === actual) {
            cargando.value = false;
            consulta = null;
        }
    }
}
watch(() => [props.url, props.empresa, props.ruta, props.encargado, props.revision], () => cargar(), { immediate: true });
onMounted(() => { temporizador = window.setInterval(() => cargar({ silenciosa: true }), 60000); });
onUnmounted(() => { versionCarga++; consulta?.abort(); consulta = null; consultaMeta?.abort(); consultaMeta = null; window.clearInterval(temporizador); });
const hourlyCards = computed(() => [
    { name: 'VENTAS ACUMULADAS', value: hourlyLatest.value ? formatDop(hourlyLatest.value.total) : '—', detail: 'Todas las categorías disponibles' },
    { name: 'PROMEDIO POR HORA', value: hourlyLatest.value ? formatDop(hourlyLatest.value.total / (Number(hourlyLatest.value.hora) - 6 + 1)) : '—', detail: hourlyLatest.value ? `Desde las 06:00 · ${Number(hourlyLatest.value.hora) - 6 + 1} horas` : 'Esperando captura' },
]);
const hourlyChart = computed(() => {
    const values = lecturasPorHora.value.map((reading) => ({
        hora: Number(reading.hora),
        total: Number(reading.total),
    }));
    const previousValues = lecturasSemanaAnterior.value.map((reading) => ({
        hora: Number(reading.hora),
        total: Number(reading.total),
    }));
    const highest = Math.max(1, ...values.map((reading) => reading.total), ...previousValues.map((reading) => reading.total));
    const magnitude = 10 ** Math.floor(Math.log10(highest / 5));
    const step = [1, 2, 2.5, 5, 10].map((factor) => factor * magnitude).find((candidate) => Math.ceil(highest / candidate) <= 5);
    const intervals = Math.max(1, Math.ceil(highest / step));
    const maximum = step * intervals;
    const formatAxis = (amount) => amount >= 1_000_000
        ? `DOP ${(amount / 1_000_000).toFixed(1).replace('.0', '')}M`
        : amount >= 1_000 ? `DOP ${Math.round(amount / 1_000)}K` : formatDop(amount);
    const ticks = Array.from({ length: intervals + 1 }, (_, index) => ({ y: 180 - index * (160 / intervals), label: formatAxis(index * step) }));
    const hours = Array.from({ length: 17 }, (_, index) => ({ hour: index + 6, x: 72 + index * 34.5 }));
    const previousByHour = new Map(previousValues.map((reading) => [reading.hora, reading.total]));
    const points = values.map((reading) => ({
        ...reading,
        x: 72 + (reading.hora - 6) * 34.5,
        y: 180 - (reading.total / maximum) * 160,
        comparison: compareHourlySales(reading.total, previousByHour.get(reading.hora)),
    }));
    const line = points.map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`).join(' ');
    const area = points.length > 1 ? `${line} L ${points.at(-1).x} 180 L ${points[0].x} 180 Z` : '';

    const previousPoints = previousValues.map((reading) => ({
        ...reading,
        x: 72 + (reading.hora - 6) * 34.5,
        y: 180 - (reading.total / maximum) * 160,
    }));
    const previousLine = previousPoints.map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`).join(' ');

    return { ticks, hours, points, line, area, previousPoints, previousLine };
});
</script>

<template>
    <section class="bi-panel bi-today" :aria-busy="cargando" aria-label="Día en curso encargados">
        <div class="bi-title"><h2>DÍA EN CURSO ENCARGADOS <em>PARCIAL</em></h2><span>Lecturas horarias de LotoBet · {{ fechaLecturas }} · {{ lecturasPorHora.length }} lecturas hoy</span></div>
        <p v-if="error" class="bi-period-error" role="alert">{{ error }}</p>
        <p v-if="cargando" class="bi-caption" role="status">{{ datos ? 'Actualizando…' : 'Actualizando ventas del encargado…' }}</p>
        <p v-if="cargandoMeta && datos" class="bi-caption" role="status">Calculando meta diaria…</p>
        <p v-if="errorMeta && datos" class="bi-caption" role="status">{{ errorMeta }}</p>
        <p v-if="datos?.baseGastos" class="bi-caption">Base de gastos: {{ datos.baseGastos.mes }} · {{ datos.baseGastos.cierres.map(cierre => `${cierre.empresa} · revisión ${cierre.revision}`).join(' / ') }} · Cierre publicado.</p>
        <p v-if="datos && !cargandoMeta && !errorMeta && datos.metaDiaria == null" class="bi-caption">{{ datos.baseGastos ? 'Hay agencias sin base de gastos o un porcentaje de pago pendiente de configurar.' : 'Publique un cierre contable para disponer de la meta diaria de encargados.' }}</p>
        <div v-if="datos" class="bi-today-body">
            <div class="bi-today-cards">
                <div v-for="card in hourlyCards" :key="card.name" class="bi-today-card">
                    <span>{{ card.name }}</span><strong>{{ card.value }}</strong><small>{{ card.detail }}</small>
                    <div v-if="card.name === 'PROMEDIO POR HORA' && promedioHistoricoVentas" class="bi-hour-average-comparison">
                        <div><span>META DIARIA</span><b>{{ formatDop(promedioHistoricoVentas.promedio) }}</b></div>
                        <div class="bi-sales-type-ring" :style="{ '--progress': Math.min(100, Math.max(0, promedioHistoricoVentas.porcentaje)) + '%', '--ring-color': '#00a8cc' }" role="img" :aria-label="`Avance de ventas de hoy frente a la meta del cierre contable: ${promedioHistoricoVentas.porcentaje.toFixed(1)}%`"><b>{{ Math.min(100, Math.max(0, promedioHistoricoVentas.porcentaje)).toFixed(0) }}%</b></div>
                    </div>
                </div>
            </div>
            <div class="bi-hour-chart">
                <span>VENTAS ACUMULADAS POR HORA</span>
                <div v-if="lecturasPorHora.length" class="bi-hour-legend"><span class="blue">● Ventas totales</span><span v-if="hourlyChart.previousPoints.length" class="orange">● Mismo día semana anterior ({{ fechaLecturasSemanaAnterior }})</span><small>Última lectura {{ String(hourlyLatest.hora).padStart(2, '0') }}:00</small></div>
                <svg v-if="lecturasPorHora.length" viewBox="0 0 640 218" role="img" :aria-label="`Ventas acumuladas desde las 06:00 hasta las 22:00. Última lectura: ${formatDop(hourlyLatest.total)} a las ${String(hourlyLatest.hora).padStart(2, '0')}:00`">
                    <g v-for="tick in hourlyChart.ticks" :key="tick.y"><line x1="72" :y1="tick.y" x2="624" :y2="tick.y" stroke="#d9eaf0"/><text x="65" :y="tick.y + 4" text-anchor="end" fill="#789bab" font-size="10">{{ tick.label }}</text></g>
                    <path v-if="hourlyChart.area" :d="hourlyChart.area" fill="#bce9f6" fill-opacity="0.65"/>
                    <path :d="hourlyChart.line" fill="none" stroke="#0092bf" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    <path v-if="hourlyChart.previousPoints.length" :d="hourlyChart.previousLine" fill="none" stroke="#f59e0b" stroke-opacity="0.8" stroke-width="2.5" stroke-dasharray="6 4" stroke-linecap="round" stroke-linejoin="round" style="filter: blur(1px)"/>
                    <circle v-for="point in hourlyChart.previousPoints" :key="`prev-${point.hora}`" :cx="point.x" :cy="point.y" r="2.5" fill="#f59e0b" stroke="white" stroke-width="1"><title>Semana anterior · {{ String(point.hora).padStart(2, '0') }}:00 · {{ formatDop(point.total) }}</title></circle>
                    <g v-for="point in hourlyChart.points" :key="point.hora">
                        <circle :cx="point.x" :cy="point.y" r="4" :fill="point.comparison && point.comparison.direction === 'above' ? '#159447' : point.comparison && point.comparison.direction === 'below' ? '#dc3545' : '#0092bf'" stroke="white" stroke-width="1.5"><title>{{ String(point.hora).padStart(2, '0') }}:00 · {{ formatDop(point.total) }}{{ point.comparison ? ` · ${point.comparison.label} frente a la misma hora de la semana anterior` : '' }}</title></circle>
                        <text v-if="point.comparison && point.comparison.direction !== 'equal'" :x="point.x" :y="Math.max(14, point.y - 10)" text-anchor="middle" :fill="point.comparison.direction === 'above' ? '#159447' : '#dc3545'" font-size="9" font-weight="700">{{ point.comparison.label }}</text>
                    </g>
                    <text v-for="hour in hourlyChart.hours" :key="hour.hour" :x="hour.x" y="208" text-anchor="middle" fill="#789bab" font-size="9">{{ String(hour.hour).padStart(2, '0') }}:00</text>
                </svg>
                <p v-else class="bi-hour-empty">Esperando la primera captura horaria.</p>
            </div>
            <div class="bi-group-list"><span>RUTAS CON MÁS VENTA HOY</span><div v-for="ruta in rutasConMasVenta" :key="ruta.nombre"><span>{{ ruta.nombre }}</span><b>{{ formatDop(ruta.monto) }}</b></div><p v-if="!rutasConMasVenta.length">Aún no hay ventas asociadas a rutas en la lectura de hoy.</p></div>
        </div>
    </section>
</template>

<style scoped>

.bi-today-cards { grid-template-columns: 1fr; align-content: start; gap: 10px; }
.bi-today-card { padding: 13px 16px; gap: 5px; }
.bi-today-card strong { color: #008fb8; font-size: 29px; }
.bi-today-card span, .bi-today-card small { font-size: 13px; }
.bi-hour-chart svg { display: block; width: 100%; height: auto; margin-top: 8px; }
.bi-hour-average-comparison { display: flex; flex-direction: column; gap: 8px; margin-top: 8px; padding-top: 8px; border-top: 1px solid #dbe8ed; }
.bi-hour-average-comparison > div:first-child { display: flex; flex-direction: column; gap: 4px; }
.bi-hour-average-comparison span { font-size: 11px; }
.bi-hour-average-comparison > div:first-child b { color: #008fb8; font-size: 20px; }
.bi-sales-type-ring { width: 108px; height: 108px; align-self: center; border-radius: 50%; background: conic-gradient(#00a8cc var(--progress), #e2e8f0 0); display: grid; place-items: center; position: relative; }
.bi-sales-type-ring::before { content: ''; position: absolute; inset: 8px; background: white; border-radius: 50%; }
.bi-sales-type-ring b { position: relative; font-size: 19px; color: #1e293b; }
.bi-today-body > * { min-width: 0; }
@media (min-width: 1251px) { .bi-today-body { grid-template-columns: minmax(250px, .75fr) minmax(0, 1.8fr) minmax(300px, .8fr); } }
</style>
