<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { currencyInputCaret, formatCurrencyInput, normalizeCurrencyInput } from '../../currency-input.js';
import { cantidadTerminalesAl80, limitesTerminalesAl80 } from '../../terminales-limites.js';
import { compareHourlySales } from '../../hourly-comparison.js';
import { paginateEntries, rankLiveEntries } from '../../entry-rankings.js';
import EncargadosPanel from './EncargadosPanel.vue';
import DiaEnCursoEncargados from './DiaEnCursoEncargados.vue';

const props = defineProps({
    modulo: { type: String, required: true },
    menuUrl: { type: String, required: true },
    biUrl: { type: String, required: true },
    incidenciasUrl: { type: String, default: null },
    zonaEncargadosUrl: { type: String, default: null },
    incidenciasActivas: { type: Object, default: () => ({}) },
    encargadosUrl: { type: String, required: true },
    diaEncargadosUrl: { type: String, required: true },
    encargadosMinimosUrl: { type: String, required: true },
    encargadosDetalleUrl: { type: String, required: true },
    encargadosDisponibles: { type: Array, default: () => [] },
    encargadosTerminalesHoy: { type: Array, default: () => [] },
    controlHorarioUrl: { type: String, required: true },
    vigilanciaHorarioUrl: { type: String, required: true },
    generarTokenLotobetUrl: { type: String, required: true },
    guardarHorarioUrl: { type: String, required: true },
    eliminarHorarioUrl: { type: String, required: true },
    horarios: { type: Array, default: () => [] },
    mensajeHorario: { type: String, default: null },
    recalcularUrl: { type: String, required: true },
    mensajeRecalculo: { type: String, default: null },
    terminales: { type: Object, required: true },
    zonas: { type: Array, default: () => [] },
    zonaSeleccionada: { type: String, default: '' },
    empresas: { type: Array, default: () => [] },
    empresaSeleccionada: { type: String, default: '' },
    rutas: { type: Array, default: () => [] },
    rutaSeleccionada: { type: String, default: '' },
    busquedaTerminal: { type: String, default: '' },
    catalogoActualizado: { type: String, default: null },
    periodoVentas: { type: Object, required: true },
    ventasPorCategoria: { type: Object, required: true },
    ventasPremios: { type: Object, required: true },
    indicadores: { type: Object, required: true },
    fechaLecturas: { type: String, required: true },
    horaVentasCatalogo: { type: Number, default: null },
    lecturasPorHora: { type: Array, required: true },
    lecturasSemanaAnterior: { type: Array, default: () => [] },
    fechaLecturasSemanaAnterior: { type: String, default: '' },
    rutasConMasVenta: { type: Array, required: true },
    promediosHistoricos: { type: Object, required: true },
    quinielaLotekaHoy: { type: Number, default: null },
    quinielaLotekaSemanaAnterior: { type: Number, default: null },
    quinielaLotekaRecordAnterior: { type: Number, default: null },
    megaChanceHoy: { type: Number, default: null },
    megaChanceSemanaAnterior: { type: Number, default: null },
    megaChanceRecordAnterior: { type: Number, default: null },
    limitesProductosUrl: { type: String, required: true },
    mensajeLimite: { type: String, default: null },
    productosDisponibles: { type: Array, default: () => [] },
    gruposDisponibles: { type: Array, default: () => [] },
    alertasProductos: { type: Array, default: () => [] },
    terminalesLimites: { type: Array, default: () => [] },
    terminalesSinVentas: { type: Array, default: null },
});

const terminalesSinVentasDialog = ref(null);
const busquedaSinVentas = ref('');
const soloSinEncargado = ref(false);
const terminalesSinVentasFiltradas = computed(() => (props.terminalesSinVentas ?? []).filter((row) =>
    (!soloSinEncargado.value || row.encargados?.length === 0)
    && `${row.terminal} ${row.nombre} ${(row.encargados ?? []).join(' ')}`.toLocaleLowerCase('es').includes(busquedaSinVentas.value.trim().toLocaleLowerCase('es'))));
function abrirTerminalesSinVentas() {
    busquedaSinVentas.value = '';
    soloSinEncargado.value = false;
    terminalesSinVentasDialog.value?.showModal();
}

const tabs = [
    { key: 'dashboard', name: 'Dashboard', color: 'blue' },
    { key: 'productos', name: 'Record de Productos', color: 'blue' },
    { key: 'entrada', name: 'Control de Entrada', color: 'gold' },
    { key: 'limites', name: 'Límite de Ventas', color: 'red' },
    { key: 'metricas', name: 'Métricas', color: 'violet' },
    { key: 'encargados', name: 'Encargados', color: 'green' },
];
const periods = ['5 días', '15 días', 'Último mes', '30 días', '60 días', '90 días', 'Todo'];
const activeTab = ref('dashboard');
const periodosDisponibles = computed(() => activeTab.value === 'encargados' ? ['Mes actual', ...periods] : periods);
const activePeriod = ref('5 días');
const activeView = ref('Monto');
const activeSalesView = ref('Monto');
const activeEntry = ref('Vigilancia');
const limiteForm = useForm({ producto_id: '', alcance: 'global', terminal: '', monto: '', activo: true });
const filtroAlcance = ref('todos');
const nombresTerminales = computed(() => Object.fromEntries(props.terminalesLimites.map((row) => [row.terminal, row.nombre])));
const soloAlertas = ref(false);
const limiteGuardado = ref(false);
const eliminandoLimite = ref(null);
const cantidadAlertas = computed(() => props.alertasProductos.filter((row) => row.alerta).length);
const productosVigilados = computed(() => props.alertasProductos.filter((row) => row.activo).length);
const terminalesAl80 = computed(() => limitesTerminalesAl80(props.alertasProductos));
const totalTerminalesAl80 = computed(() => cantidadTerminalesAl80(props.alertasProductos));
const terminalesAl80Abierto = ref(false);
const abrirTerminalesAl80Button = ref(null);
const cerrarTerminalesAl80Button = ref(null);
async function abrirTerminalesAl80() {
    terminalesAl80Abierto.value = true;
    await nextTick();
    cerrarTerminalesAl80Button.value?.focus();
}
function cerrarTerminalesAl80() {
    terminalesAl80Abierto.value = false;
    abrirTerminalesAl80Button.value?.focus();
}
const filteredLimits = computed(() => props.alertasProductos.filter((row) =>
    `${row.producto_id} ${row.nombre} ${row.terminal} ${nombresTerminales.value[row.terminal] || ''}`.toLowerCase().includes(search.value.toLowerCase())
    && (!soloAlertas.value || row.alerta) && (filtroAlcance.value === 'todos' || row.alcance === filtroAlcance.value)));

function editarLimite(row) {
    limiteForm.clearErrors();
    limiteGuardado.value = false;
    limiteForm.producto_id = row.producto_id;
    limiteForm.alcance = row.alcance;
    limiteForm.terminal = row.terminal;
    limiteForm.monto = row.monto;
    limiteForm.activo = row.activo;
    document.getElementById('limite-monto')?.focus();
}

function eliminarLimite(row) {
    if (eliminandoLimite.value !== null || limiteForm.processing) return;
    const alcance = row.alcance === 'global' ? 'Global — Consorcio' : `Terminal ${row.terminal}`;
    if (!window.confirm(`¿Eliminar la configuración de ${row.nombre} (${alcance})?`)) return;

    limiteGuardado.value = false;
    eliminandoLimite.value = row.id;
    router.delete(row.eliminarUrl, {
        preserveScroll: true,
        onSuccess: () => {
            const terminal = limiteForm.alcance === 'global' ? '' : limiteForm.terminal;
            if (limiteForm.producto_id === row.producto_id && terminal === row.terminal) {
                limiteForm.reset();
                limiteForm.clearErrors();
            }
            limiteGuardado.value = true;
        },
        onFinish: () => { eliminandoLimite.value = null; },
    });
}

function seleccionarProductoLimite() {
    const terminal = limiteForm.alcance === 'global' ? '' : limiteForm.terminal;
    const row = props.alertasProductos.find((item) => item.producto_id === limiteForm.producto_id && item.terminal === terminal);
    limiteForm.clearErrors();
    limiteGuardado.value = false;
    limiteForm.monto = row?.monto ?? '';
    limiteForm.activo = row?.activo ?? true;
}

function cambiarAlcanceLimite() {
    limiteForm.terminal = '';
    seleccionarProductoLimite();
}

async function actualizarMontoLimite(event) {
    const input = event.target;
    const caret = currencyInputCaret(input.value, input.selectionStart ?? input.value.length);
    limiteForm.monto = normalizeCurrencyInput(input.value);
    input.value = formatCurrencyInput(limiteForm.monto);
    await nextTick();
    input.setSelectionRange(caret, caret);
}

function completarMontoLimite(event) {
    const formatted = formatCurrencyInput(limiteForm.monto, true);
    limiteForm.monto = normalizeCurrencyInput(formatted);
    event.target.value = formatted;
}

function borrarSeparadorMonto(event) {
    const input = event.target;
    const caret = input.selectionStart;
    if (caret !== input.selectionEnd) return;
    if (event.key === 'Backspace' && input.value[caret - 1] === ',') {
        event.preventDefault();
        input.value = input.value.slice(0, caret - 2) + input.value.slice(caret);
        input.setSelectionRange(caret - 2, caret - 2);
        actualizarMontoLimite(event);
    } else if (event.key === 'Delete' && input.value[caret] === ',') {
        event.preventDefault();
        input.value = input.value.slice(0, caret) + input.value.slice(caret + 2);
        input.setSelectionRange(caret, caret);
        actualizarMontoLimite(event);
    }
}

function guardarLimite() {
    limiteGuardado.value = false;
    limiteForm.post(props.limitesProductosUrl, {
        preserveScroll: true,
        onSuccess: () => { limiteForm.reset(); limiteGuardado.value = true; },
    });
}
const zone = ref(props.zonaSeleccionada);
const company = ref(props.empresaSeleccionada);
const routeFilter = ref(props.rutaSeleccionada);
const encargadoFiltro = ref('');
const encargadosHoyFiltrados = computed(() => props.encargadosTerminalesHoy.filter((encargado) =>
    !encargadoFiltro.value || String(encargado.id) === String(encargadoFiltro.value)));
const incidenciasEncargadosUrl = computed(() => !props.incidenciasUrl ? '' : props.incidenciasUrl
    + (encargadoFiltro.value ? `?encargado_id=${encodeURIComponent(encargadoFiltro.value)}` : ''));
const filtroActivo = computed(() => Boolean(company.value || zone.value || routeFilter.value));
const alcancePanel = computed(() => [company.value, zone.value, routeFilter.value].filter(Boolean).join(' · ') || 'Consorcio');
const search = ref('');
const catalogSearch = ref(props.busquedaTerminal);
const toDate = (date) => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
const referenceDate = () => new Date(`${activeTab.value === 'encargados' ? props.fechaLecturas : props.periodoVentas.ultimaFecha || props.periodoVentas.hasta}T12:00:00`);
const from = ref(props.periodoVentas.desde);
const until = ref(props.periodoVentas.hasta);
const periodoEncargados = ref({ desde: props.fechaLecturas.slice(0, 7) + '-01', hasta: props.fechaLecturas });
let periodoGeneralAnterior;
let periodoEncargadosAutomatico = true;
watch(() => props.fechaLecturas, (fecha) => {
    if (!periodoEncargadosAutomatico) return;
    periodoEncargados.value = { desde: fecha.slice(0, 7) + '-01', hasta: fecha };
    if (activeTab.value === 'encargados') {
        from.value = periodoEncargados.value.desde;
        until.value = fecha;
    }
});
const periodError = ref('');
const filterLoading = ref(false);
let filterRequestId = 0;
const recalculando = ref(false);
const recalculoError = ref('');
const revisionEncargados = ref(0);
const metaEncargadosAbierta = ref(false);
const comparativoAbierto = ref(false);
const abrirComparativoButton = ref(null);
const cerrarComparativoButton = ref(null);
let hourlyRefreshTimer;
let entryRefreshTimer;

async function abrirComparativo() {
    comparativoAbierto.value = true;
    await nextTick();
    cerrarComparativoButton.value?.focus();
}

function cerrarComparativo() {
    comparativoAbierto.value = false;
    abrirComparativoButton.value?.focus();
}

function handleModalKeydown(event) {
    if (event.key === 'Escape' && !terminalesSinVentasDialog.value?.open) {
        cerrarComparativo();
        if (terminalesAl80Abierto.value) cerrarTerminalesAl80();
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleModalKeydown);
    hourlyRefreshTimer = window.setInterval(() => {
        if (!document.hidden) {
            router.get(props.biUrl, {
                q: catalogSearch.value || undefined,
                zona: zone.value || undefined,
                empresa: company.value || undefined,
                ruta: routeFilter.value || undefined,
                page: new URLSearchParams(window.location.search).get('page') || undefined,
                desde: from.value,
                hasta: until.value,
            }, {
                only: ['lecturasPorHora', 'lecturasSemanaAnterior', 'rutasConMasVenta', 'indicadores', 'quinielaLotekaHoy', 'megaChanceHoy', 'alertasProductos', 'promediosHistoricos', 'terminales', 'horaVentasCatalogo', 'terminalesSinVentas', 'encargadosTerminalesHoy', 'incidenciasActivas'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }
    }, 120_000);
    entryRefreshTimer = window.setInterval(() => {
        if (activeTab.value === 'entrada' && !document.hidden && !entryLoading.value) loadEntries();
    }, 60_000);
});

onUnmounted(() => {
    window.clearInterval(hourlyRefreshTimer);
    window.clearInterval(entryRefreshTimer);
    window.removeEventListener('keydown', handleModalKeydown);
});
const formatDop = (amount) => `DOP ${new Intl.NumberFormat('es-DO', { maximumFractionDigits: 0 }).format(amount)}`;
const formatLimiteDop = (amount) => `DOP ${new Intl.NumberFormat('es-DO', { maximumFractionDigits: 2 }).format(amount)}`;
const formatNumber = (amount) => new Intl.NumberFormat('es-DO', { maximumFractionDigits: 0 }).format(amount);
const formatCompactDop = (amount) => amount === null ? '—' : Math.abs(amount) >= 1_000_000 ? `DOP ${(amount / 1_000_000).toFixed(2)}M` : formatDop(amount);
const shortDate = (date) => date ? date.slice(5) : '—';
const percentChange = (current, previous) => current === null || previous === null || previous === 0 ? null : ((current / previous) - 1) * 100;
const salesComparisons = computed(() => {
    const data = props.indicadores.comparativoDia;
    return [
        { label: `VS ${shortDate(data.ayer.fecha)}`, amount: data.ayer.ventas, change: percentChange(data.hoy.ventas, data.ayer.ventas) },
        { label: `MES ANT ${shortDate(data.mesAnterior.fecha)}`, amount: data.mesAnterior.ventas, change: percentChange(data.hoy.ventas, data.mesAnterior.ventas) },
    ];
});
const comparisonRows = [
    { label: 'Ventas', key: 'ventas', color: 'blue', format: formatCompactDop },
    { label: 'Premios', key: 'premios', color: 'red', format: formatCompactDop },
    { label: 'Resultado', key: 'resultado', color: 'green', format: formatCompactDop },
    { label: 'Tasa de premiación', key: 'tasa', color: '', format: (value) => value === null ? '—' : `${value.toFixed(1)}%` },
    { label: 'Agencias activas', key: 'agenciasActivas', color: '', format: (value) => value === null ? '—' : formatNumber(value) },
];
const includesToday = computed(() => props.periodoVentas.desde <= props.fechaLecturas && props.periodoVentas.hasta >= props.fechaLecturas);
const hourlyLatest = computed(() => props.lecturasPorHora.at(-1) || null);
const recordsProductos = computed(() => [
    { name: 'Quiniela Loteka', hoy: props.quinielaLotekaHoy, semanaAnterior: props.quinielaLotekaSemanaAnterior, recordAnterior: props.quinielaLotekaRecordAnterior },
    { name: 'Mega Chance', hoy: props.megaChanceHoy, semanaAnterior: props.megaChanceSemanaAnterior, recordAnterior: props.megaChanceRecordAnterior },
].map(({ name, hoy, semanaAnterior, recordAnterior }) => ({
        name,
        hoy,
        semanaAnterior,
        record: recordAnterior === null ? hoy : hoy === null ? recordAnterior : Math.max(hoy, recordAnterior),
        diferencia: hoy !== null && semanaAnterior > 0 ? ((hoy / semanaAnterior) - 1) * 100 : null,
        alcanzado: hoy !== null && recordAnterior !== null && recordAnterior > 0 ? (hoy / recordAnterior) * 100 : null,
        nuevoRecord: hoy !== null && recordAnterior !== null && recordAnterior > 0 && hoy >= recordAnterior,
    })));
const hourlyCards = computed(() => [
    { name: 'VENTAS ACUMULADAS', value: hourlyLatest.value ? formatDop(hourlyLatest.value.total) : '—', detail: 'Todas las categorías disponibles' },
    { name: 'PROMEDIO POR HORA', value: hourlyLatest.value ? formatDop(hourlyLatest.value.total / (Number(hourlyLatest.value.hora) - 6 + 1)) : '—', detail: hourlyLatest.value ? `Desde las 06:00 · ${Number(hourlyLatest.value.hora) - 6 + 1} horas` : 'Esperando captura' },
]);
const promedioHistoricoVentas = computed(() => {
    const tradicional = props.promediosHistoricos.tradicional?.monto;
    const noTradicional = props.promediosHistoricos.no_tradicional?.monto;
    if (!hourlyLatest.value || tradicional == null || noTradicional == null) return null;

    const promedio = Number(tradicional) + Number(noTradicional);
    const ventaHoy = Number(hourlyLatest.value.tradicional) + Number(hourlyLatest.value.noTradicional);
    return promedio > 0 ? { promedio, porcentaje: (ventaHoy / promedio) * 100 } : null;
});
const ventasPorTipoHoy = computed(() => {
    const lectura = hourlyLatest.value;
    if (!lectura) return [];

    return [
        { key: 'tradicional', title: 'VENTAS TRADICIONALES', amount: lectura.tradicional, count: props.indicadores.coberturaCategorias.tradicional, color: 'blue' },
        { key: 'no_tradicional', title: 'VENTAS NO TRADICIONALES', amount: lectura.noTradicional, count: props.indicadores.coberturaCategorias.no_tradicional, color: 'pink' },
    ].map((tipo) => {
        const average = props.promediosHistoricos[tipo.key]?.monto ?? null;
        const progress = average > 0 ? (tipo.amount / average) * 100 : null;
        return {
            ...tipo,
            share: lectura.total > 0 ? (tipo.amount / lectura.total) * 100 : 0,
            average,
            progress,
            remaining: average === null ? null : Math.max(0, average - tipo.amount),
            perAgency: tipo.count > 0 ? tipo.amount / tipo.count : 0,
        };
    });
});
const asideCards = computed(() => {
    const data = props.indicadores;
    const trend = data.tendencia7d;

    return [
        {
            name: 'TERMINALES CON VENTA',
            value: data.terminalesConVenta === null ? '—' : `${formatNumber(data.terminalesConVenta)} / ${formatNumber(data.terminalesEvaluadas)}`,
            detail: 'Con venta de loterías / activas LotoBet',
            color: 'green',
        },
        {
            name: 'TENDENCIA 7D',
            value: trend === null ? 'Sin comparativo' : trend > 0 ? '▲ Subiendo' : trend < 0 ? '▼ Bajando' : '● Estable',
            detail: trend === null ? `${data.diasTendenciaActual}/7 y ${data.diasTendenciaAnterior}/7 días con ventas` : `${Math.abs(trend).toFixed(1)}% vs. 7 días anteriores`,
            color: trend === null ? '' : trend > 0 ? 'green' : trend < 0 ? 'red' : 'gold',
        },
        {
            name: 'PROM. VENTAS DIARIAS',
            value: data.promedioVentasDiarias === null ? '—' : formatDop(data.promedioVentasDiarias),
            detail: `${data.diasPromedioConDatos} de ${data.diasPromedioEsperados} días cerrados con ventas`,
            color: 'violet',
        },
    ];
});
const coverageCards = computed(() => [
    { name: 'Tradicional', key: 'tradicional', color: 'blue' },
    { name: 'No Tradicional', key: 'no_tradicional', color: 'pink' },
    { name: 'Externas', key: 'externas', color: 'gold' },
    { name: 'Recargas', key: 'recargas', color: 'violet' },
].map((category) => {
    const count = props.indicadores.coberturaCategorias[category.key];
    const evaluated = props.indicadores.terminalesEvaluadas;

    return {
        ...category,
        value: count === null || !evaluated ? '—' : `${((count / evaluated) * 100).toFixed(1)}%`,
        count: count === null ? 'Sin dato' : formatNumber(count),
    };
}));
const hourlyChart = computed(() => {
    const values = props.lecturasPorHora.map((reading) => ({
        hora: Number(reading.hora),
        total: Number(reading.total),
    }));
    const previousValues = props.lecturasSemanaAnterior.map((reading) => ({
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
const categories = computed(() => [
    { key: 'tradicional', name: 'Tradicional', amount: props.ventasPorCategoria.tradicional, color: 'blue' },
    { key: 'no_tradicional', name: 'No Tradicional', amount: props.ventasPorCategoria.no_tradicional, color: 'pink' },
    { key: 'externas', name: 'Externas', amount: props.ventasPorCategoria.externas, color: 'gold' },
    { key: 'recargas', name: 'Recargas', amount: props.ventasPorCategoria.recargas, color: 'violet' },
].map((category) => ({
    ...category,
    value: activeView.value === 'Participación %'
        ? `${((category.amount / (props.ventasPorCategoria.total || 1)) * 100).toFixed(1)}%`
        : formatDop(category.amount),
    detail: activeView.value === 'Participación %'
        ? formatDop(category.amount)
        : `${((category.amount / (props.ventasPorCategoria.total || 1)) * 100).toFixed(1)}% del total`,
    percentage: (category.amount / (props.ventasPorCategoria.total || 1)) * 100,
})));
const metrics = computed(() => [
    { key: 'ventas', name: 'Ventas', value: formatDop(props.ventasPremios.ventas), change: props.ventasPremios.desde ? `${props.ventasPremios.desde} — ${props.ventasPremios.hasta}` : 'Sin días cerrados', color: 'blue' },
    { key: 'premios', name: 'Premios', value: formatDop(props.ventasPremios.premios), change: 'Premios pagados en el período', color: 'red' },
    { key: 'utilidad', name: 'Utilidad', value: formatDop(props.ventasPremios.utilidad), change: 'Ventas − premios', color: 'green' },
    { key: 'tasaPremiacion', name: 'Tasa de premiación', value: `${Number(props.ventasPremios.tasaPremiacion).toFixed(1)}%`, change: 'Premios / ventas', color: 'gold' },
]);
function metricSparkline(key, serie) {
    if (!serie.length) {
        return null;
    }

    const groupSize = Math.max(1, Math.ceil(serie.length / 40));
    const values = [];
    for (let index = 0; index < serie.length; index += groupSize) {
        const group = serie.slice(index, index + groupSize);
        const sales = group.reduce((sum, day) => sum + Number(day.ventas), 0);
        const prizes = group.reduce((sum, day) => sum + Number(day.premios), 0);
        const value = key === 'tasaPremiacion'
            ? (sales > 0 ? (prizes / sales) * 100 : 0)
            : group.reduce((sum, day) => sum + Number(day[key]), 0) / group.length;
        values.push({ value, firstDate: group[0].fecha, lastDate: group.at(-1).fecha });
    }

    const minimum = Math.min(...values.map((point) => point.value));
    const maximum = Math.max(...values.map((point) => point.value));
    const spread = maximum - minimum;
    const points = values.map((point, index) => ({
        ...point,
        x: values.length === 1 ? 140 : 4 + (index / (values.length - 1)) * 272,
        y: spread === 0 ? 23 : 40 - ((point.value - minimum) / spread) * 34,
    }));
    const line = points.map((point) => `${point.x},${point.y}`).join(' ');
    const area = `4,44 ${line} 276,44`;

    return { line, area, points, last: points.at(-1) };
}
const metricSparklines = computed(() => Object.fromEntries(metrics.value.map((metric) => [metric.key, metricSparkline(metric.key, props.ventasPremios.serie)])));
const categorySparklines = computed(() => Object.fromEntries(categories.value.map((category) => [category.key, metricSparkline(category.key, props.ventasPorCategoria.serie)])));
const categoryChart = computed(() => {
    const serie = props.ventasPorCategoria.serie;
    const groupSize = Math.max(1, Math.ceil(serie.length / 30));
    const rows = [];
    for (let index = 0; index < serie.length; index += groupSize) {
        const group = serie.slice(index, index + groupSize);
        const totals = Object.fromEntries(['tradicional', 'no_tradicional', 'externas', 'recargas', 'otros'].map((key) => [
            key,
            group.reduce((sum, day) => sum + Number(day[key]), 0),
        ]));
        rows.push({
            key: group[0].fecha,
            label: group.length === 1 ? group[0].fecha.slice(5) : `${group[0].fecha.slice(5)}–${group.at(-1).fecha.slice(5)}`,
            total: Object.values(totals).reduce((sum, value) => sum + value, 0),
            ...totals,
        });
    }

    const maximum = Math.max(1, ...rows.map((row) => row.total));
    return rows.map((row) => ({
        ...row,
        height: activeView.value === 'Participación %' ? (row.total > 0 ? 100 : 0) : (row.total / maximum) * 100,
        segments: [
            { key: 'otros', name: 'Otros', color: 'other' },
            { key: 'recargas', name: 'Recargas', color: 'violet' },
            { key: 'externas', name: 'Externas', color: 'gold' },
            { key: 'no_tradicional', name: 'No Tradicional', color: 'pink' },
            { key: 'tradicional', name: 'Tradicional', color: 'blue' },
        ].filter((segment) => row[segment.key] > 0).map((segment) => ({
            ...segment,
            height: (row[segment.key] / row.total) * 100,
            title: `${segment.name}: ${activeView.value === 'Participación %' ? `${((row[segment.key] / row.total) * 100).toFixed(1)}%` : formatDop(row[segment.key])}`,
        })),
    }));
});
const salesPrizeChart = computed(() => {
    const isRate = activeSalesView.value === 'Tasa de premiación';
    const rows = props.ventasPremios.serie.map((row) => ({
        ...row,
        salesValue: isRate ? (Number(row.ventas) > 0 ? 100 : 0) : Number(row.ventas),
        prizesValue: isRate ? Number(row.tasaPremiacion) : Number(row.premios),
    }));
    const maximum = Math.max(1, ...rows.flatMap((row) => [row.salesValue, row.prizesValue]));

    return rows.map((row) => ({
        ...row,
        salesHeight: (row.salesValue / maximum) * 100,
        prizesHeight: (row.prizesValue / maximum) * 100,
        salesTitle: isRate ? 'Ventas: 100%' : `Ventas: ${formatDop(row.ventas)}`,
        prizesTitle: isRate ? `Tasa: ${Number(row.tasaPremiacion).toFixed(1)}%` : `Premios: ${formatDop(row.premios)}`,
    }));
});
const sales = [82, 60, 74, 77, 58];
const prizes = [56, 33, 47, 44, 37];
const dates = ['09-23', '09-24', '09-25', '09-26', '09-27'];
const entryRows = ref([]);
const entryDate = ref(null);
const entryUpdatedAt = ref(null);
const entryLoading = ref(false);
const entryError = ref('');
const tokenLoading = ref(false);
const tokenMessage = ref('');
const entrySystem = ref('todos');
const entryCedula = ref('');
const scheduledEntry = ref('08:00');
const horarioForm = useForm({ tipo: 'empleado_terminal', cedula: '', terminal: '', entrada: '08:00', salida: '17:00' });
function guardarHorario() {
    horarioForm.post(props.guardarHorarioUrl, { preserveScroll: true, preserveState: true, onSuccess: () => { horarioForm.reset(); loadEntries(); } });
}
function eliminarHorario(id) {
    router.delete(props.eliminarHorarioUrl.replace('__ID__', id), { preserveScroll: true, preserveState: true, onSuccess: loadEntries });
}
const filteredEntries = computed(() => entryRows.value.filter((row) =>
    `${row.cedula || ''} ${row.nombre || ''} ${row.terminal} ${row.agencia || ''}`.toLowerCase().includes(search.value.toLowerCase())
    && (!entryCedula.value || row.cedula?.includes(entryCedula.value.replace(/\D/g, '')))));
const visibleEntries = computed(() => activeEntry.value === 'Sin personal' ? filteredEntries.value.filter((row) => row.estado === 'sin_personal') : filteredEntries.value);
const entryPage = ref(1);
const entryPagination = computed(() => paginateEntries(visibleEntries.value, entryPage.value));
const entryPageCount = computed(() => entryPagination.value.pageCount);
const paginatedEntries = computed(() => entryPagination.value.rows);
const entryRankings = computed(() => rankLiveEntries(filteredEntries.value));
const entryTop = computed(() => activeEntry.value === 'Top 25 mejores' ? entryRankings.value.mejores : entryRankings.value.peores);
watch([search, entryRows], () => { entryPage.value = 1; });
const earlyCount = computed(() => entryRows.value.filter((row) => row.estado === 'temprano').length);
const lateEntryCount = computed(() => entryRows.value.filter((row) => row.estado === 'tarde').length);
const withoutStaffCount = computed(() => entryRows.value.filter((row) => row.estado === 'sin_personal').length);
const onTimeCount = computed(() => entryRows.value.filter((row) => row.estado === 'a_tiempo').length);
watch([activeEntry, entryCedula], () => { entryPage.value = 1; });

let entryRequestId = 0;
async function loadEntries() {
    const requestId = ++entryRequestId;
    entryLoading.value = true;
    entryError.value = '';
    try {
        const params = new URLSearchParams({ entrada: scheduledEntry.value, sistema: entrySystem.value });
        if (company.value) params.set('empresa', company.value);
        if (zone.value) params.set('zona', zone.value);
        if (routeFilter.value) params.set('ruta', routeFilter.value);
        const response = await fetch(`${props.vigilanciaHorarioUrl}?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error((await response.json()).message || 'No se pudo consultar el control de horario.');
        const data = await response.json();
        if (requestId !== entryRequestId) return;
        entryRows.value = data.terminales;
        entryDate.value = data.fecha;
        entryUpdatedAt.value = data.actualizado_en;
    } catch (error) {
        if (requestId !== entryRequestId) return;
        entryError.value = error.message;
        entryRows.value = [];
        entryUpdatedAt.value = null;
    } finally {
        if (requestId === entryRequestId) entryLoading.value = false;
    }
}

async function generarTokenLotobet() {
    tokenLoading.value = true;
    tokenMessage.value = '';
    entryError.value = '';
    try {
        const response = await fetch(props.generarTokenLotobetUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'No se pudo generar el token de Lotobet.');
        tokenMessage.value = data.success || 'Token de Lotobet generado.';
        await loadEntries();
    } catch (error) {
        entryError.value = error.message;
    } finally {
        tokenLoading.value = false;
    }
}

function entryDelta(minutes, positive, negative) {
    if (minutes === null) return '—';
    if (minutes === 0) return 'A tiempo';
    return `${Math.abs(minutes)} min ${minutes > 0 ? positive : negative}`;
}
function entryStatusLabel(status) {
    return { sin_personal: 'Sin personal', temprano: 'Temprano', a_tiempo: 'A tiempo', tarde: 'Tarde' }[status] || status;
}
watch([activeTab, company, zone, routeFilter], () => {
    if (activeTab.value === 'entrada') loadEntries();
});

function selectPeriod(period) {
    activePeriod.value = period;
    const days = { '5 días': 5, '15 días': 15, 'Último mes': 30, '30 días': 30, '60 días': 60, '90 días': 90 }[period];
    const end = referenceDate();
    from.value = period === 'Mes actual' ? toDate(new Date(end.getFullYear(), end.getMonth(), 1))
        : days ? toDate(new Date(end.getFullYear(), end.getMonth(), end.getDate() - days + 1)) : (props.periodoVentas.primeraFecha || toDate(end));
    until.value = toDate(end);
    applyPeriod();
}

function selectTab(tab) {
    const anterior = activeTab.value;
    if (tab === 'encargados' && anterior !== 'encargados') {
        periodoGeneralAnterior = { desde: from.value, hasta: until.value, periodo: activePeriod.value };
        from.value = periodoEncargados.value.desde;
        until.value = periodoEncargados.value.hasta;
        activePeriod.value = periodoEncargadosAutomatico ? 'Mes actual' : 'Personalizado';
    }
    activeTab.value = tab;
    search.value = '';
    if (anterior === 'encargados' && tab !== 'encargados' && periodoGeneralAnterior) {
        from.value = periodoGeneralAnterior.desde;
        until.value = periodoGeneralAnterior.hasta;
        activePeriod.value = periodoGeneralAnterior.periodo;
        if (props.periodoVentas.desde !== from.value || props.periodoVentas.hasta !== until.value) navigateWithFilters();
    }
    if (tab === 'encargados' && zone.value) {
        zone.value = '';
        navigateWithFilters();
    }
}

function resetPeriod() {
    selectPeriod('Todo');
}

function searchCatalog() {
    navigateWithFilters();
}

function selectZone() {
    routeFilter.value = '';
    navigateWithFilters();
}

function selectCompany() {
    zone.value = '';
    routeFilter.value = '';
    navigateWithFilters();
}

function navigateWithFilters() {
    const requestId = ++filterRequestId;
    filterLoading.value = true;
    router.get(props.biUrl, { q: catalogSearch.value || undefined, empresa: company.value || undefined, zona: zone.value || undefined, ruta: routeFilter.value || undefined, desde: from.value, hasta: until.value }, {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => {
            if (requestId === filterRequestId) filterLoading.value = false;
        },
    });
}

function applyPeriod() {
    if (!from.value || !until.value || from.value > until.value) {
        periodError.value = 'Selecciona un rango de fechas válido.';
        return;
    }

    periodError.value = '';
    if (activeTab.value === 'encargados') {
        periodoEncargadosAutomatico = activePeriod.value === 'Mes actual';
        periodoEncargados.value = { desde: from.value, hasta: until.value };
        return;
    }
    navigateWithFilters();
}

function recalcularVentas() {
    recalculoError.value = '';
    router.post(props.recalcularUrl, { desde: from.value, hasta: until.value, ...(activeTab.value === 'encargados' ? { vista: 'encargados' } : {}) }, {
        preserveScroll: true,
        onStart: () => { recalculando.value = true; },
        onSuccess: () => { revisionEncargados.value++; },
        onFinish: () => { recalculando.value = false; },
        onError: (errors) => { recalculoError.value = errors.hasta || errors.desde || 'No se pudo recalcular el período.'; },
    });
}
</script>

<template>
    <div class="bi-shell">
        <div v-if="filterLoading" class="bi-filter-loading" role="status" aria-live="polite">
            <div class="bi-filter-loading-card">
                <span class="bi-filter-spinner" aria-hidden="true"></span>
                <strong>Cargando datos…</strong>
                <small>Aplicando los filtros seleccionados</small>
            </div>
        </div>
        <header class="bi-header">
            <div class="bi-brand"><span class="bi-logo">BI</span><strong>CONSORCIO JOSELITO</strong><small>Portal de KPIs</small></div>
            <div class="bi-header-actions"><span class="bi-updated">LotoBet: {{ periodoVentas.ultimaFecha || 'sin datos' }} · Datos desde {{ periodoVentas.primeraFecha || '—' }}<br>Catálogo actualizado: {{ catalogoActualizado || 'sin fecha' }}</span><a class="bi-back" :href="menuUrl">← Volver al menú</a></div>
        </header>
        <nav class="bi-nav" aria-label="Secciones BI">
            <button v-for="tab in tabs" :key="tab.key" type="button" class="bi-nav-item" :class="{ active: activeTab === tab.key }" @click="selectTab(tab.key)"><span :class="tab.color">■</span>{{ tab.name }}<b v-if="tab.key === 'limites' && cantidadAlertas" class="bi-nav-badge" title="Productos con alerta">{{ cantidadAlertas }}</b></button>
            <select v-model="encargadoFiltro" class="bi-zone" aria-label="Elegir encargado" :disabled="activeTab !== 'encargados'" :title="activeTab !== 'encargados' ? 'Disponible en la vista Encargados' : 'Filtrar por encargado'"><option value="">— Todos los encargados —</option><option v-for="encargado in encargadosDisponibles" :key="encargado.id" :value="String(encargado.id)">{{ encargado.nombre }} {{ encargado.apellido }}</option></select>
            <select v-model="company" class="bi-zone" aria-label="Elegir empresa" @change="selectCompany"><option value="">— Ambas empresas —</option><option v-for="empresa in empresas" :key="empresa" :value="empresa">{{ empresa }}</option></select>
            <select v-model="zone" class="bi-zone" aria-label="Elegir zona" :disabled="activeTab === 'encargados'" :title="activeTab === 'encargados' ? 'El filtro de zona se habilitará más adelante' : ''" @change="selectZone"><option value="">{{ activeTab === 'encargados' ? 'Zona — Próximamente' : '— Todas las zonas —' }}</option><option v-for="zona in zonas" :key="zona" :value="zona">{{ zona }}</option></select>
            <select v-model="routeFilter" class="bi-zone" aria-label="Elegir ruta" @change="navigateWithFilters"><option value="">— Todas las rutas —</option><option v-for="ruta in rutas" :key="ruta" :value="ruta">{{ ruta }}</option></select>
        </nav>
<div v-if="activeTab !== 'entrada'" class="bi-filters"><strong>FILTRAR POR PERÍODO</strong><input v-model="from" type="date" aria-label="Fecha inicial"><input v-model="until" type="date" aria-label="Fecha final"><button class="bi-primary" type="button" @click="activePeriod = 'Personalizado'; applyPeriod()">Aplicar</button><button class="bi-clear" type="button" @click="resetPeriod">✕ Todo</button><div class="bi-periods"><button v-for="period in periodosDisponibles" :key="period" type="button" :class="{ active: activePeriod === period }" @click="selectPeriod(period)">{{ period }}</button></div><button v-if="activeTab === 'encargados'" class="bi-meta-button" type="button" aria-haspopup="dialog" @click="metaEncargadosAbierta = true">Meta</button><button class="bi-recalculate" :class="{ 'bi-recalculate-with-meta': activeTab === 'encargados' }" type="button" :disabled="recalculando" title="Recalcula hasta 31 días cerrados de ventas y premios" @click="recalcularVentas">{{ recalculando ? 'Recalculando…' : '↻ Recalcular datos' }}</button></div>
        <main class="bi-main" :aria-busy="filterLoading">
            <div v-if="periodError" class="bi-period-error" role="alert">{{ periodError }}</div>
            <div v-if="recalculoError" class="bi-period-error" role="alert">{{ recalculoError }}</div>
            <div v-if="mensajeRecalculo" class="bi-recalculate-success" role="status">{{ mensajeRecalculo }}</div>
            <div v-if="activeTab === 'metricas'" class="bi-notice"><b>BI EN CONSTRUCCIÓN</b> Algunas métricas esperan sus fuentes.</div>
            <div v-if="activeTab !== 'productos' && activeTab !== 'limites' && activeTab !== 'encargados' && ventasPorCategoria.diasSinDatos" class="bi-period-error" role="status">Faltan {{ ventasPorCategoria.diasSinDatos }} día(s) de datos históricos en este período. El total mostrado es parcial.</div>
            <div v-if="activeTab !== 'productos' && activeTab !== 'limites' && activeTab !== 'encargados' && includesToday" class="bi-notice">El día en curso se muestra arriba. Los gráficos históricos usan días cerrados hasta ayer.</div>
            <div v-if="activeTab === 'encargados'" class="bi-heading"><h1>Encargados — {{ [empresaSeleccionada, rutaSeleccionada].filter(Boolean).join(' · ') || 'Todas las empresas y rutas' }}</h1><p>Metas diarias y del período, ventas y días de cumplimiento. El bloque Día en curso encargados muestra las ventas de hoy por encargado, empresa y ruta.</p></div>
            <template v-if="activeTab === 'dashboard' || activeTab === 'encargados'">
                <div :class="{ 'bi-encargados-blocks': activeTab === 'encargados' }">
                <DiaEnCursoEncargados v-if="activeTab === 'encargados'" :url="diaEncargadosUrl" :empresa="empresaSeleccionada" :ruta="rutaSeleccionada" :encargado="encargadoFiltro" :revision="revisionEncargados" />
                <section v-if="activeTab === 'dashboard'" class="bi-panel bi-today">
                    <div class="bi-title"><h2>DÍA EN CURSO <em>PARCIAL</em></h2><span>Lecturas horarias de LotoBet · {{ fechaLecturas }} · {{ lecturasPorHora.length }} lecturas hoy</span></div>
                    <div class="bi-today-body">
                        <div class="bi-today-cards">
                            <div v-for="card in hourlyCards" :key="card.name" class="bi-today-card">
                                <span>{{ card.name }}</span><strong>{{ card.value }}</strong><small>{{ card.detail }}</small>
                                <div v-if="card.name === 'PROMEDIO POR HORA' && promedioHistoricoVentas" class="bi-hour-average-comparison">
                                    <div><span>META DIARIA</span><b>{{ formatDop(promedioHistoricoVentas.promedio) }}</b></div>
                                    <div class="bi-sales-type-ring" :style="{ '--progress': Math.min(100, Math.max(0, promedioHistoricoVentas.porcentaje)) + '%', '--ring-color': '#00a8cc' }" role="img" :aria-label="`Avance de ventas de hoy frente al promedio diario histórico: ${promedioHistoricoVentas.porcentaje.toFixed(1)}%`"><b>{{ Math.min(100, Math.max(0, promedioHistoricoVentas.porcentaje)).toFixed(0) }}%</b></div>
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
                <section v-if="activeTab === 'encargados'" class="bi-panel bi-today bi-encargados-terminales" aria-label="Terminales por encargado">
                    <div class="bi-title"><h2>TERMINALES POR ENCARGADO</h2><a v-if="zonaEncargadosUrl" :href="zonaEncargadosUrl" class="bi-meta-button">Encargados y usuarios</a><a v-if="incidenciasUrl" :href="incidenciasEncargadosUrl" class="bi-meta-button">Incidencias y reporte semanal</a><span>Día en curso · {{ fechaLecturas }}</span></div>
                    <p class="bi-caption">Terminales activas de LotoBet asignadas, según empresa y ruta. Ventas de loterías acumuladas de hoy.</p>
                    <div class="bi-encargados-mini-grid">
                        <article v-for="encargado in encargadosHoyFiltrados" :key="encargado.id" class="bi-encargado-mini">
                            <h3>{{ encargado.nombre }}</h3><p v-if="encargado.vinculacionDisponible" class="bi-caption">Usuario: {{ encargado.usuarioSistema?.nombre || 'Sin usuario vinculado' }}</p>
                            <strong>{{ formatNumber(encargado.cantidadTerminales) }}</strong>
                            <span>Terminales asignadas</span>
                            <p v-if="encargado.terminalesSinVentas === null" class="bi-caption" role="status">Esperando captura de ventas.</p>
                            <details v-else-if="encargado.terminalesSinVentas.length">
                                <summary>{{ formatNumber(encargado.terminalesSinVentas.length) }} con ventas en cero</summary>
                                <ul><li v-for="terminal in encargado.terminalesSinVentas" :key="terminal.terminal"><b>{{ terminal.terminal }}</b> · {{ terminal.nombre }} <span>{{ formatDop(0) }}</span><a v-if="incidenciasUrl" :class="incidenciasActivas[String(terminal.terminal).replace(/^0+/, '') || '0']?.length ? 'bi-incidencia-reportada' : 'bi-incidencia-pendiente'" :href="incidenciasActivas[String(terminal.terminal).replace(/^0+/, '') || '0']?.length ? `${incidenciasUrl}?caso=${incidenciasActivas[String(terminal.terminal).replace(/^0+/, '') || '0'][0].id}` : `${incidenciasUrl}?terminal=${encodeURIComponent(terminal.terminal)}&reportar=1`">{{ incidenciasActivas[String(terminal.terminal).replace(/^0+/, '') || '0']?.length ? 'Incidencia reportada' : 'Reportar incidencia' }}</a></li></ul>
                            </details>
                            <p v-else class="bi-caption">{{ encargado.cantidadTerminales ? 'Todas tienen ventas hoy.' : 'Sin terminales asignadas para estos filtros.' }}</p>
                        </article>
                        <p v-if="!encargadosHoyFiltrados.length" class="bi-caption">No hay encargados para los filtros seleccionados.</p>
                    </div>
                </section>
                </div>
                <template v-if="activeTab === 'dashboard'">
                <section class="bi-panel bi-today bi-sales-types" aria-label="Reporte de ventas tradicionales y no tradicionales">
                    <div class="bi-title"><h2>VENTAS POR TIPO · DÍA EN CURSO <em>PARCIAL</em></h2><span>Lectura LotoBet · {{ fechaLecturas }} · {{ hourlyLatest ? `${String(hourlyLatest.hora).padStart(2, '0')}:00` : 'sin lectura' }}</span></div>
                    <div v-if="ventasPorTipoHoy.length" class="bi-sales-types-grid">
                        <article v-for="tipo in ventasPorTipoHoy" :key="tipo.key" class="bi-sales-type-card" :class="tipo.color">
                            <div class="bi-sales-type-heading"><span>{{ tipo.title }}</span><b>{{ tipo.share.toFixed(1) }}% del total</b></div>
                            <strong>{{ formatDop(tipo.amount) }}</strong>
                            <small>{{ formatNumber(tipo.count ?? 0) }} agencias · Promedio: {{ formatDop(tipo.perAgency) }}</small>
                            <div class="bi-sales-type-bottom">
                                <div>
                                    <span>PROMEDIO DE VENTA DIARIO · ÚLTIMOS 3 MESES CALCULADOS</span>
                                    <b>{{ tipo.average === null ? 'Sin calcular' : formatDop(tipo.average) }}</b>
                                    <small v-if="tipo.average !== null" :class="tipo.remaining > 0 ? 'red' : 'green'">{{ tipo.remaining > 0 ? `Faltan ${formatDop(tipo.remaining)} para llegar al 100%` : `Meta diaria superada por ${formatDop(tipo.amount - tipo.average)}` }}</small>
                                </div>
                                <div class="bi-sales-type-ring" :style="{ '--progress': Math.min(100, Math.max(0, tipo.progress ?? 0)) + '%', '--ring-color': tipo.color === 'blue' ? '#00a8cc' : '#db0c81' }" role="img" :aria-label="tipo.progress === null ? 'Promedio sin calcular' : `Cumplimiento ${tipo.progress.toFixed(1)}%`"><b>{{ tipo.progress === null ? '—' : `${Math.min(100, Math.max(0, tipo.progress)).toFixed(0)}%` }}</b></div>
                            </div>
                        </article>
                    </div>
                    <p v-else class="bi-hour-empty">Esperando la primera captura horaria.</p>
                </section>
                <div class="bi-dashboard-layout">
                    <aside class="bi-aside">
                        <button ref="abrirComparativoButton" type="button" class="bi-panel bi-stat bi-day-sales-card" aria-haspopup="dialog" @click="abrirComparativo">
                            <span>VENTAS {{ shortDate(indicadores.comparativoDia.hoy.fecha) }}</span>
                            <strong class="blue">{{ formatCompactDop(indicadores.ventasHoy) }}</strong>
                            <small v-if="indicadores.horaLectura !== null">PARCIAL {{ String(indicadores.horaLectura).padStart(2, '0') }}:00</small>
                            <small v-else>Esperando lectura horaria</small>
                            <small v-for="item in salesComparisons" :key="item.label" class="bi-day-comparison">{{ item.label }}: <b>{{ formatCompactDop(item.amount) }}</b> <b v-if="item.change !== null" :class="item.change >= 0 ? 'green' : 'red'">{{ item.change >= 0 ? '▲' : '▼' }} {{ Math.abs(item.change).toFixed(1) }}%</b></small>
                            <span class="bi-day-card-hint">Ver comparativo ›</span>
                        </button>
                        <div v-for="card in asideCards" :key="card.name" class="bi-panel bi-stat">
                            <span>{{ card.name }}</span><strong :class="card.color">{{ card.value }}</strong><small>{{ card.detail }}</small>
                        </div>
                        <button type="button" class="bi-panel bi-stat bi-zero-sales-card" aria-haspopup="dialog" @click="abrirTerminalesSinVentas">
                            <span>VENTAS 0</span><strong class="red">{{ indicadores.terminalesSinVenta === null ? '—' : formatNumber(indicadores.terminalesSinVenta) }}</strong><small>Sin venta de loterías LotoBet · acumulado del día</small>
                            <span class="bi-day-card-hint">Ver terminales ›</span>
                        </button>
                        <div class="bi-panel bi-stat bi-agency-percent">
                            <span>TERMINALES %</span><small>Con venta por categoría · última lectura</small>
                            <div v-for="category in coverageCards" :key="category.name" class="bi-agency-percent-row">
                                <span><i :class="category.color"></i>{{ category.name }}</span><b :class="category.color">{{ category.value }}</b><small>{{ category.count }}</small>
                            </div>
                        </div>
                    </aside>
                    <div class="bi-content-stack">
                    <section class="bi-panel bi-chart-panel"><div class="bi-title"><h2>VENTAS · PREMIOS — {{ alcancePanel.toUpperCase() }}</h2><div class="bi-toggle"><button :class="{ active: activeSalesView === 'Monto' }" @click="activeSalesView = 'Monto'">Monto</button><button :class="{ active: activeSalesView === 'Tasa de premiación' }" @click="activeSalesView = 'Tasa de premiación'">Tasa de premiación</button></div></div><div class="bi-chips"><span class="blue">● Ventas</span><span class="red">● Premios</span></div><div class="bi-metric-grid"><div v-for="metric in metrics" :key="metric.name" class="bi-metric"><span :class="metric.color">● {{ metric.name }}</span><strong>{{ metric.value }}</strong><small :class="metric.color">{{ metric.change }}</small><svg v-if="metricSparklines[metric.key]" class="bi-metric-sparkline" :class="metric.color" viewBox="0 0 280 46" preserveAspectRatio="none" role="img" :aria-label="`Evolución diaria de ${metric.name.toLowerCase()} entre ${ventasPremios.desde} y ${ventasPremios.hasta}`"><polygon :points="metricSparklines[metric.key].area" fill="currentColor" opacity="0.1"/><polyline :points="metricSparklines[metric.key].line" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/><circle :cx="metricSparklines[metric.key].last.x" :cy="metricSparklines[metric.key].last.y" r="2.5" fill="currentColor"/><title>{{ metric.name }} · {{ ventasPremios.desde }} — {{ ventasPremios.hasta }}</title></svg><div v-else class="bi-metric-sparkline-empty">Sin días cerrados</div></div></div><div v-if="salesPrizeChart.length" class="bi-bars-chart real-series" :class="{ dense: salesPrizeChart.length > 15 }"><div v-for="row in salesPrizeChart" :key="row.fecha" class="bi-bar-set"><div class="bi-bars"><div class="bi-bar sales" :style="{ height: `${row.salesHeight}%` }"><span class="bi-tooltip">{{ row.salesTitle }}</span></div><div class="bi-bar prizes" :style="{ height: `${row.prizesHeight}%` }"><span class="bi-tooltip">{{ row.prizesTitle }}</span></div></div><small>{{ row.etiqueta }}</small></div></div><div v-else class="bi-empty">No hay datos para el período seleccionado.</div></section>
<section class="bi-panel bi-chart-panel">
    <div class="bi-title"><h2>DESGLOSE POR CATEGORÍA — LOTOBET · DATOS REALES</h2><div class="bi-toggle"><button :class="{ active: activeView === 'Monto' }" @click="activeView = 'Monto'">Monto</button><button :class="{ active: activeView === 'Participación %' }" @click="activeView = 'Participación %'">Participación %</button></div></div>
    <div class="bi-category-strip"><span v-for="category in categories" :key="category.key" :class="category.color" :style="{ width: `${category.percentage}%` }"></span><span v-if="ventasPorCategoria.otros" class="other" :style="{ width: `${(ventasPorCategoria.otros / ventasPorCategoria.total) * 100}%` }"></span></div>
    <div class="bi-metric-grid"><div v-for="category in categories" :key="category.key" class="bi-metric"><span :class="category.color">● {{ category.name }}</span><strong>{{ category.value }}</strong><small>{{ category.detail }}</small><svg v-if="categorySparklines[category.key]" class="bi-metric-sparkline" :class="category.color" viewBox="0 0 280 46" preserveAspectRatio="none" role="img" :aria-label="`Evolución de ${category.name.toLowerCase()} entre ${from} y ${until}`"><polygon :points="categorySparklines[category.key].area" fill="currentColor" opacity="0.1"/><polyline :points="categorySparklines[category.key].line" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/><circle :cx="categorySparklines[category.key].last.x" :cy="categorySparklines[category.key].last.y" r="2.5" fill="currentColor"/><title>{{ category.name }} · {{ from }} — {{ until }}</title></svg><div v-else class="bi-metric-sparkline-empty">Sin datos en el período</div></div></div>
    <p class="bi-caption">Total del período: <b>{{ formatDop(ventasPorCategoria.total) }}</b> · {{ ventasPorCategoria.desde && ventasPorCategoria.hasta ? `${ventasPorCategoria.desde} — ${ventasPorCategoria.hasta}` : 'Sin días cerrados' }}</p>
    <div v-if="categoryChart.length" class="bi-bars-chart real-series category-series" :class="{ dense: categoryChart.length > 15 }"><div v-for="row in categoryChart" :key="row.key" class="bi-bar-set"><div class="bi-stack" :style="{ height: `${row.height}%` }"><span v-for="segment in row.segments" :key="segment.key" :class="segment.color" :style="{ height: `${segment.height}%` }" :title="segment.title"></span></div><small>{{ row.label }}</small></div></div><div v-else class="bi-empty">No hay ventas para el período seleccionado.</div>
</section>
                </div></div>
                <section class="bi-panel bi-table-panel bi-catalog-panel">
                    <div class="bi-title"><h2>CATÁLOGO DE TERMINALES — AGENCIAS <small class="bi-real-tag">DATOS REALES · {{ terminales.total }} TERMINALES</small></h2><form class="bi-catalog-search" @submit.prevent="searchCatalog"><input v-model="catalogSearch" placeholder="Buscar terminal o agencia…" aria-label="Buscar terminal o agencia"><button type="submit">Buscar</button></form></div>
                    <p class="bi-caption">Ventas acumuladas de hoy · {{ fechaLecturas }} · {{ horaVentasCatalogo === null ? 'Sin lectura por terminal' : `Lectura ${String(horaVentasCatalogo).padStart(2, '0')}:00` }}. El total incluye las demás categorías.</p>
                    <div class="bi-table-scroll"><table><thead><tr><th>#</th><th>Terminal</th><th>Agencia</th><th>Código</th><th>Empresa</th><th>Ciudad</th><th>Estado</th><th>Tradicional</th><th>No tradicional</th><th>Total</th></tr></thead><tbody><tr v-for="(row, index) in terminales.data" :key="row.id"><td>{{ terminales.from + index }}</td><td><b>{{ row.terminal }}</b></td><td>{{ row.nombre_agencia || 'Sin nombre' }}</td><td>{{ row.agencia || '—' }}</td><td>{{ row.empresa || '—' }}</td><td>{{ row.ciudad || '—' }}</td><td><span :class="row.estatus === 1 ? 'green' : 'red'">{{ row.estatus === 1 ? 'Activa' : 'Inactiva' }}</span></td><td>{{ row.venta_tradicional_hoy === null ? '—' : formatDop(row.venta_tradicional_hoy) }}</td><td>{{ row.venta_no_tradicional_hoy === null ? '—' : formatDop(row.venta_no_tradicional_hoy) }}</td><td><b>{{ row.venta_total_hoy === null ? '—' : formatDop(row.venta_total_hoy) }}</b></td></tr><tr v-if="!terminales.data.length"><td colspan="10" class="bi-empty">No se encontraron terminales</td></tr></tbody></table></div>
                    <div class="bi-pagination"><span>Mostrando {{ terminales.from || 0 }}–{{ terminales.to || 0 }} de {{ terminales.total }}</span><div><a v-if="terminales.prev_page_url" :href="terminales.prev_page_url">← Anterior</a><span>Página {{ terminales.current_page }} de {{ terminales.last_page }}</span><a v-if="terminales.next_page_url" :href="terminales.next_page_url">Siguiente →</a></div></div>
                </section>
            </template>
            </template>
            <template v-else-if="activeTab === 'productos'">
                <section class="bi-panel bi-products-empty" aria-label="Record de Productos">
                    <h1>Record de Productos</h1>
                    <article v-for="producto in recordsProductos" :key="producto.name" class="bi-product-record" :class="{ achieved: producto.nuevoRecord }">
                        <div class="bi-product-goal"><span>% Alcanzado de la Meta</span><div class="bi-product-goal-ring" :style="{ '--progress': Math.min(100, Math.max(0, producto.alcanzado ?? 0)) + '%' }" role="img" :aria-label="producto.alcanzado === null ? 'Sin récord histórico disponible' : `Meta alcanzada: ${producto.alcanzado.toFixed(2)}%`"><b>{{ producto.alcanzado === null ? '—' : `${producto.alcanzado.toFixed(2)}%` }}</b></div></div>
                        <div class="bi-product-data"><h2>{{ producto.name }}</h2><div class="bi-product-record-grid">
                            <div><span>Venta del día</span><strong>{{ producto.hoy === null ? '—' : formatNumber(producto.hoy) }}</strong></div>
                            <div><span>Venta sem ant</span><strong>{{ producto.semanaAnterior === null ? '—' : formatNumber(producto.semanaAnterior) }}</strong></div>
                            <div><span>Record</span><strong>{{ producto.record === null ? '—' : formatNumber(producto.record) }}</strong></div>
                            <div><span>Diferencia</span><strong :class="producto.diferencia === null ? '' : producto.diferencia < 0 ? 'red' : 'green'">{{ producto.diferencia === null ? '—' : `${producto.diferencia > 0 ? '+' : ''}${producto.diferencia.toFixed(2)}%` }}</strong></div>
                        </div></div>
                    </article>
                </section>
            </template>
            <template v-else-if="activeTab === 'entrada'">
<div class="bi-heading"><h1>Vigilancia de entrada en vivo — {{ alcancePanel }}</h1><p>Primer ponche de la mañana por terminal activa. Sin ponche antes de las 12:00 se presume sin personal.</p><small v-if="entryUpdatedAt">Datos del {{ entryDate }} · Consultados a las {{ entryUpdatedAt.slice(11, 19) }} · Actualización automática cada minuto</small></div>
<section class="bi-panel bi-table-panel"><div class="bi-title"><h2>Filtros de vigilancia</h2></div><div class="bi-entry-filters"><label>Entrada general <input v-model="scheduledEntry" type="time"></label><label>Sistema <select v-model="entrySystem"><option value="todos">Todos</option><option value="lotobet">Lotobet</option><option value="lotonet">Lotonet</option></select></label><label>Cédula en resultados <input v-model="entryCedula" inputmode="numeric" placeholder="Todas"></label><button class="bi-primary" type="button" :disabled="entryLoading" @click="loadEntries">{{ entryLoading ? 'Consultando…' : 'Actualizar ahora' }}</button><button v-if="entrySystem !== 'lotonet'" class="bi-token-button" type="button" :disabled="tokenLoading || entryLoading" @click="generarTokenLotobet">{{ tokenLoading ? 'Generando token...' : 'Generar token Lotobet' }}</button></div><p v-if="tokenMessage" class="green" role="status">{{ tokenMessage }}</p><p v-if="entryError" class="red" role="alert">{{ entryError }}</p></section>
<section class="bi-panel bi-table-panel"><div class="bi-title"><h2>Horarios por empleado o terminal</h2></div><p>El horario de empleado en terminal tiene prioridad; luego el de empleado y el de terminal. Los demás usan la entrada general.</p><form class="bi-entry-filters" @submit.prevent="guardarHorario"><label>Asignar a <select v-model="horarioForm.tipo"><option value="empleado_terminal">Empleado en terminal</option><option value="empleado">Empleado</option><option value="terminal">Terminal</option></select></label><label v-if="horarioForm.tipo !== 'terminal'">Cédula <input v-model="horarioForm.cedula" inputmode="numeric" required></label><label v-if="horarioForm.tipo !== 'empleado'">Terminal <input v-model="horarioForm.terminal" inputmode="numeric" required></label><label>Entrada <input v-model="horarioForm.entrada" type="time" required></label><label>Salida <input v-model="horarioForm.salida" type="time" required></label><button class="bi-primary" type="submit" :disabled="horarioForm.processing">Guardar horario</button></form><p v-if="mensajeHorario" class="green">{{ mensajeHorario }}</p><p v-for="(error, field) in horarioForm.errors" :key="field" class="red">{{ error }}</p><div v-if="horarios.length" class="bi-table-scroll"><table><thead><tr><th>Asignación</th><th>Cédula</th><th>Terminal</th><th>Entrada</th><th>Salida</th><th></th></tr></thead><tbody><tr v-for="horario in horarios" :key="horario.id"><td>{{ horario.tipo }}</td><td>{{ horario.cedula || '—' }}</td><td>{{ horario.terminal || '—' }}</td><td>{{ horario.entrada }}</td><td>{{ horario.salida }}</td><td><button type="button" @click="eliminarHorario(horario.id)">Eliminar</button></td></tr></tbody></table></div></section>
<template v-if="entryUpdatedAt"><div class="bi-kpi-grid four"><div v-for="card in [{ name: 'SIN PERSONAL', value: withoutStaffCount, color: 'red' }, { name: 'TEMPRANO', value: earlyCount, color: 'green' }, { name: 'A TIEMPO', value: onTimeCount, color: 'blue' }, { name: 'TARDE', value: lateEntryCount, color: 'gold' }]" :key="card.name" class="bi-panel bi-stat"><span>{{ card.name }}</span><strong :class="card.color">{{ card.value }}</strong><small>de {{ entryRows.length }} terminales activas</small></div></div>
<div class="bi-subnav"><button v-for="view in ['Vigilancia', 'Sin personal', 'Top 25 mejores', 'Top 25 peores']" :key="view" type="button" :class="{ active: activeEntry === view }" @click="activeEntry = view">{{ view }}</button></div>
<section v-if="activeEntry === 'Vigilancia' || activeEntry === 'Sin personal'" class="bi-panel bi-table-panel"><div class="bi-title"><h2>{{ activeEntry.toUpperCase() }} · {{ visibleEntries.length }} TERMINALES</h2><input v-model="search" placeholder="Buscar terminal, agencia o empleado…"></div><div class="bi-table-scroll"><table><thead><tr><th>Terminal</th><th>Agencia</th><th>Empresa</th><th>Zona</th><th>Ruta</th><th>Entrada esperada</th><th>Primer ponche AM</th><th>Empleado</th><th>Cédula</th><th>Diferencia</th><th>Estado</th></tr></thead><tbody><tr v-for="row in paginatedEntries" :key="row.terminal"><td>{{ row.terminal }}</td><td>{{ row.agencia }}</td><td>{{ row.empresa || '—' }}</td><td>{{ row.zona || '—' }}</td><td>{{ row.ruta || '—' }}</td><td>{{ row.horario_entrada }}</td><td>{{ row.primer_login || '—' }}</td><td>{{ row.nombre || '—' }}</td><td>{{ row.cedula || '—' }}</td><td :class="row.minutos_entrada > 0 ? 'red' : 'green'">{{ entryDelta(row.minutos_entrada, 'tarde', 'temprano') }}</td><td><span class="bi-entry-state" :class="row.estado">{{ entryStatusLabel(row.estado) }}</span></td></tr><tr v-if="!visibleEntries.length"><td colspan="11" class="bi-empty">Sin terminales para estos filtros.</td></tr></tbody></table></div><div v-if="visibleEntries.length" class="bi-entry-pagination"><span>Mostrando {{ (entryPage - 1) * 25 + 1 }}–{{ Math.min(entryPage * 25, visibleEntries.length) }} de {{ visibleEntries.length }}</span><div><button type="button" :disabled="entryPage === 1" @click="entryPage--">Anterior</button><span>Página {{ entryPage }} de {{ entryPageCount }}</span><button type="button" :disabled="entryPage === entryPageCount" @click="entryPage++">Siguiente</button></div></div></section>
<section v-else class="bi-panel bi-table-panel"><div class="bi-title"><h2>{{ activeEntry.toUpperCase() }} · {{ entryTop.length }} TERMINALES</h2><input v-model="search" placeholder="Buscar terminal, agencia o empleado…"></div><p>Clasificación de hoy por minutos frente a la entrada esperada. Las terminales sin ponche figuran en su propia vista.</p><div class="bi-table-scroll"><table><thead><tr><th>#</th><th>Terminal</th><th>Agencia</th><th>Empleado</th><th>Entrada esperada</th><th>Primer ponche AM</th><th>Diferencia</th></tr></thead><tbody><tr v-for="(row, index) in entryTop" :key="row.terminal"><td>{{ index + 1 }}</td><td>{{ row.terminal }}</td><td>{{ row.agencia }}</td><td>{{ row.nombre || '—' }}</td><td>{{ row.horario_entrada }}</td><td>{{ row.primer_login }}</td><td>{{ entryDelta(row.minutos_entrada, 'tarde', 'temprano') }}</td></tr><tr v-if="!entryTop.length"><td colspan="7" class="bi-empty">Sin ponches para clasificar.</td></tr></tbody></table></div></section></template>
</template>
<template v-else-if="activeTab === 'limites'">
                <div class="bi-heading"><h1>Límite de Ventas — {{ alcancePanel }}</h1><p>Alertas diarias por producto · {{ filtroActivo ? 'Terminales de la selección' : 'Globales y por terminal' }} · {{ fechaLecturas }}.</p></div>
                <div class="bi-kpi-grid four">
                    <div class="bi-panel bi-stat"><span>LÍMITES ACTIVOS</span><strong>{{ productosVigilados }}</strong><small>Globales y por terminal</small></div>
                    <button ref="abrirTerminalesAl80Button" type="button" class="bi-panel bi-stat bi-limit-card" aria-haspopup="dialog" @click="abrirTerminalesAl80"><span>TERMINALES AL 80 %</span><strong class="gold">{{ totalTerminalesAl80 }}</strong><small>Del límite diario configurado · Ver terminales</small></button>
                    <div class="bi-panel bi-stat"><span>LÍMITES ALCANZADOS</span><strong class="red">{{ cantidadAlertas }}</strong><small>Alertas que requieren atención</small></div>
                    <div class="bi-panel bi-stat"><span>ÚLTIMA LECTURA</span><strong>{{ alertasProductos[0]?.capturadoEn?.slice(11, 16) || '—' }}</strong><small>Ventas acumuladas del día</small></div>
                </div>
                <section class="bi-panel bi-table-panel">
                    <div class="bi-title"><h2>CONFIGURAR ALERTA POR PRODUCTO</h2></div>
                    <p class="bi-caption">Selecciona un producto o el total de Tradicionales o No tradicionales. El límite global vigila la venta total en el consorcio; el límite por terminal vigila únicamente esa terminal. Puedes configurar ambos a la vez; son diarios y no bloquean ventas.</p>
                    <form class="bi-limit-form" @submit.prevent="guardarLimite">
                        <div><label for="limite-alcance">Aplicar límite</label><select id="limite-alcance" v-model="limiteForm.alcance" @change="cambiarAlcanceLimite"><option value="global">Global — Consorcio</option><option value="terminal">Por terminal</option></select><small v-if="limiteForm.errors.alcance" class="red" role="alert">{{ limiteForm.errors.alcance }}</small></div>
                        <div v-if="limiteForm.alcance === 'terminal'"><label for="limite-terminal">Terminal</label><input id="limite-terminal" v-model="limiteForm.terminal" list="terminales-limites" placeholder="Escribe el código de terminal" required @change="seleccionarProductoLimite"><datalist id="terminales-limites"><option v-for="terminal in terminalesLimites" :key="terminal.terminal" :value="terminal.terminal">{{ terminal.nombre }}</option></datalist><small v-if="nombresTerminales[limiteForm.terminal]">{{ nombresTerminales[limiteForm.terminal] }}</small><small v-if="limiteForm.errors.terminal" class="red" role="alert">{{ limiteForm.errors.terminal }}</small></div>
                        <div>
                            <label for="limite-producto">Producto a vigilar</label>
                            <select id="limite-producto" v-model="limiteForm.producto_id" required @change="seleccionarProductoLimite">
                                <option value="" disabled>Seleccionar producto…</option>
                                <optgroup v-if="gruposDisponibles.length" label="Totales por tipo">
                                    <option v-for="grupo in gruposDisponibles" :key="grupo.producto_id" :value="grupo.producto_id">{{ grupo.descripcion }}</option>
                                </optgroup>
                                <optgroup v-if="productosDisponibles.length" label="Productos individuales">
                                    <option v-for="producto in productosDisponibles" :key="producto.producto_id" :value="producto.producto_id">{{ producto.descripcion || 'Producto ' + producto.producto_id }} ({{ producto.producto_id }})</option>
                                </optgroup>
                            </select>
                            <small v-if="limiteForm.errors.producto_id" class="red" role="alert">{{ limiteForm.errors.producto_id }}</small>
                        </div>
                        <div><label for="limite-monto">Límite diario (DOP)</label><div class="bi-currency-input"><span aria-hidden="true">DOP</span><input id="limite-monto" :value="formatCurrencyInput(limiteForm.monto)" type="text" inputmode="decimal" placeholder="100,000.00" required @input="actualizarMontoLimite" @blur="completarMontoLimite" @keydown="borrarSeparadorMonto"></div><small v-if="limiteForm.errors.monto" class="red" role="alert">{{ limiteForm.errors.monto }}</small></div>
                        <div><label for="limite-activo">Estado</label><select id="limite-activo" v-model="limiteForm.activo"><option :value="true">Activa</option><option :value="false">Pausada</option></select><small v-if="limiteForm.errors.activo" class="red" role="alert">{{ limiteForm.errors.activo }}</small></div>
                        <button type="submit" class="bi-primary" :disabled="limiteForm.processing || eliminandoLimite !== null || (!productosDisponibles.length && !gruposDisponibles.length)">{{ limiteForm.processing ? 'Guardando…' : 'Guardar alerta' }}</button>
                    </form>
                    <p v-if="!productosDisponibles.length" class="bi-caption">No hay productos disponibles en el catálogo.</p>
                    <p v-if="limiteGuardado && mensajeLimite" class="bi-recalculate-success" role="status">{{ mensajeLimite }}</p>
                </section>
                <section class="bi-panel bi-table-panel">
                    <div class="bi-title"><h2>PRODUCTOS EN VIGILANCIA</h2><input v-model="search" placeholder="Buscar producto o terminal…" aria-label="Buscar producto o terminal"></div>
                    <div class="bi-subnav compact"><button v-for="option in [{ key: 'todos', label: 'Todos los límites' }, { key: 'global', label: 'Globales' }, { key: 'terminal', label: 'Por terminal' }]" :key="option.key" type="button" :class="{ active: filtroAlcance === option.key }" @click="filtroAlcance = option.key">{{ option.label }}</button></div>
                    <div class="bi-subnav compact"><button type="button" :class="{ active: !soloAlertas }" @click="soloAlertas = false">Todos</button><button type="button" :class="{ active: soloAlertas }" @click="soloAlertas = true">Con alerta ({{ cantidadAlertas }})</button></div>
                    <div class="bi-table-scroll"><table><thead><tr><th>Estado</th><th>Producto</th><th>Alcance / Terminal</th><th>Límite diario</th><th>Venta de hoy</th><th>Consumo</th><th>Acciones</th></tr></thead><tbody>
                        <tr v-for="row in filteredLimits" :key="row.id">
                            <td><span :class="row.alerta ? 'bi-alert' : ''">{{ row.estado }}</span></td><td><b>{{ row.nombre }}</b><template v-if="!row.esGrupo"><br><small>{{ row.producto_id }}</small></template></td>
                            <td><b>{{ row.alcance === 'global' ? 'Global — Consorcio' : 'Terminal ' + row.terminal }}</b><br><small v-if="row.terminal">{{ nombresTerminales[row.terminal] || 'Sin nombre en catálogo' }}</small></td>
                            <td>{{ formatLimiteDop(row.monto) }}</td><td>{{ row.ventas === null ? 'Sin lectura' : formatLimiteDop(row.ventas) }}</td>
                            <td><b :class="{ red: row.alerta }">{{ row.porcentaje === null ? '—' : row.porcentaje + '%' }}</b><div v-if="row.porcentaje !== null" class="bi-progress"><span :class="row.alerta ? 'red' : 'blue'" :style="{ width: Math.max(0, Math.min(row.porcentaje, 100)) + '%' }"></span></div></td>
                            <td>
                                <button type="button" :disabled="limiteForm.processing || eliminandoLimite !== null" @click="editarLimite(row)">Editar</button>
                                <button type="button" class="red" :disabled="limiteForm.processing || eliminandoLimite !== null" @click="eliminarLimite(row)">{{ eliminandoLimite === row.id ? 'Eliminando…' : 'Eliminar' }}</button>
                            </td>
                        </tr>
                        <tr v-if="!filteredLimits.length"><td colspan="7" class="bi-empty">{{ alertasProductos.length ? 'Sin resultados para este filtro.' : 'Agrega una alerta para empezar a vigilar productos.' }}</td></tr>
                    </tbody></table></div>
                    <p class="bi-caption">La venta se actualiza con las capturas del día. Sin una lectura nueva por producto, se muestra “Sin lectura”.</p>
                </section>
            </template>

            <template v-else><div class="bi-heading"><h1>Métricas — {{ alcancePanel }}</h1><p>Indicadores comparativos del período seleccionado.</p></div><div class="bi-kpi-grid four"><div v-for="metric in metrics" :key="metric.name" class="bi-panel bi-stat"><span>{{ metric.name.toUpperCase() }}</span><strong :class="metric.color">{{ metric.value }}</strong><small>{{ metric.change }}</small></div></div><section class="bi-panel bi-chart-panel"><div class="bi-title"><h2>EVOLUCIÓN DE INDICADORES</h2></div><span v-if="!filtroActivo" class="bi-demo-label">Gráfico ilustrativo pendiente de datos comparativos</span><div v-if="!filtroActivo" class="bi-bars-chart"><div v-for="(height, index) in sales" :key="index" class="bi-bar-set"><div class="bi-bars"><div class="bi-bar sales" :style="{ height: `${height}%` }"></div><div class="bi-bar prizes" :style="{ height: `${prizes[index]}%` }"></div></div><small>{{ dates[index] }}</small></div></div></section></template>
            <EncargadosPanel v-if="activeTab === 'encargados'" :revision="revisionEncargados" :meta-abierta="metaEncargadosAbierta" @cerrar-meta="metaEncargadosAbierta = false" :url="encargadosUrl" :guardar-url="encargadosMinimosUrl" :detalle-url="encargadosDetalleUrl" :encargado="encargadoFiltro" :empresa="empresaSeleccionada" :ruta="rutaSeleccionada" :desde="periodoEncargados.desde" :hasta="periodoEncargados.hasta" />
        </main>
        <dialog ref="terminalesSinVentasDialog" class="bi-comparison-modal bi-zero-sales-modal" aria-labelledby="bi-zero-sales-title" aria-describedby="bi-zero-sales-description">
            <div class="bi-comparison-header">
                <h2 id="bi-zero-sales-title">Terminales sin ventas</h2>
                <button type="button" aria-label="Cerrar terminales sin ventas" autofocus @click="terminalesSinVentasDialog.close()">×</button>
            </div>
            <p id="bi-zero-sales-description" class="bi-comparison-note">{{ alcancePanel }} · {{ fechaLecturas }} · Lectura {{ indicadores.horaLectura === null ? 'pendiente' : `${String(indicadores.horaLectura).padStart(2, '0')}:00` }}. Agencias activas LotoBet que no han registrado venta de loterías tradicionales, no tradicionales ni externas en las lecturas del día desde las 06:00.</p>
            <template v-if="terminalesSinVentas !== null">
                <label class="bi-zero-sales-search">Buscar terminal o nombre
                    <input v-model="busquedaSinVentas" type="search" placeholder="Terminal o nombre de agencia">
                </label>
                <label class="bi-zero-sales-unassigned"><input v-model="soloSinEncargado" type="checkbox"> Solo agencias sin encargado asignado</label>
                <p class="bi-comparison-note" aria-live="polite">{{ formatNumber(terminalesSinVentasFiltradas.length) }} de {{ formatNumber(terminalesSinVentas.length) }} terminales</p>
                <div v-if="terminalesSinVentasFiltradas.length" class="bi-comparison-scroll">
                    <table><thead><tr><th scope="col">Terminal</th><th scope="col">Nombre de agencia</th><th scope="col">Encargado</th></tr></thead>
                        <tbody><tr v-for="row in terminalesSinVentasFiltradas" :key="row.terminal"><td><b>{{ row.terminal }}</b></td><td>{{ row.nombre }}</td><td>{{ row.encargados?.join(', ') || 'Sin encargado asignado' }}</td></tr></tbody>
                    </table>
                </div>
                <p v-else class="bi-caption">{{ busquedaSinVentas.trim() || soloSinEncargado ? 'No hay agencias que coincidan con los filtros.' : 'Todas las terminales activas tienen ventas de loterías.' }}</p>
            </template>
            <p v-else class="bi-caption">El detalle de terminales no está disponible. Espera la próxima lectura de ventas.</p>
        </dialog>
        <div v-if="terminalesAl80Abierto" class="bi-modal-backdrop" @click.self="cerrarTerminalesAl80">
            <section class="bi-comparison-modal" role="dialog" aria-modal="true" aria-labelledby="bi-terminales-limites-title">
                <div class="bi-comparison-header"><h2 id="bi-terminales-limites-title">Terminales al 80 % del límite · {{ totalTerminalesAl80 }}</h2><button ref="cerrarTerminalesAl80Button" type="button" aria-label="Cerrar listado de terminales" @click="cerrarTerminalesAl80">×</button></div>
                <p class="bi-comparison-note">Límites activos por terminal con venta de hoy igual o superior al 80 %. Una terminal puede aparecer varias veces si tiene varios productos en este nivel.</p>
                <div v-if="terminalesAl80.length" class="bi-comparison-scroll"><table><thead><tr><th>Terminal / Agencia</th><th>Producto</th><th>Límite diario</th><th>Venta de hoy</th><th>Consumo</th></tr></thead><tbody><tr v-for="row in terminalesAl80" :key="row.id"><td><b>{{ row.terminal }}</b><br><small>{{ nombresTerminales[row.terminal] || 'Sin nombre en catálogo' }}</small></td><td>{{ row.nombre }}</td><td>{{ formatLimiteDop(row.monto) }}</td><td>{{ formatLimiteDop(row.ventas) }}</td><td><b :class="{ red: row.alerta }">{{ row.porcentaje }} %</b></td></tr></tbody></table></div>
                <p v-else class="bi-caption">Ninguna terminal ha alcanzado el 80 % de un límite activo.</p>
            </section>
        </div>
        <div v-if="comparativoAbierto" class="bi-modal-backdrop" @click.self="cerrarComparativo">
            <section class="bi-comparison-modal" role="dialog" aria-modal="true" aria-labelledby="bi-comparison-title">
                <div class="bi-comparison-header"><h2 id="bi-comparison-title">Comparativo — {{ alcancePanel }} · {{ indicadores.comparativoDia.hoy.fecha }}</h2><button ref="cerrarComparativoButton" type="button" aria-label="Cerrar comparativo" @click="cerrarComparativo">×</button></div>
                <p class="bi-comparison-note">Ventas de hoy: lectura parcial {{ indicadores.horaLectura === null ? 'pendiente' : `${String(indicadores.horaLectura).padStart(2, '0')}:00` }}. Los días anteriores usan resúmenes cerrados.</p>
                <div class="bi-comparison-scroll"><table><thead><tr><th>Métrica</th><th>{{ shortDate(indicadores.comparativoDia.hoy.fecha) }}</th><th>{{ shortDate(indicadores.comparativoDia.ayer.fecha) }}</th><th>{{ shortDate(indicadores.comparativoDia.mesAnterior.fecha) }} (mes ant.)</th></tr></thead><tbody><tr v-for="row in comparisonRows" :key="row.key"><td>{{ row.label }}</td><td v-for="period in ['hoy', 'ayer', 'mesAnterior']" :key="period" :class="row.color" :title="indicadores.comparativoDia[period][row.key] === null ? 'Dato no disponible' : undefined">{{ row.format(indicadores.comparativoDia[period][row.key]) }}</td></tr></tbody></table></div>
                <p class="bi-comparison-note">— indica que aún no hay datos de esa métrica. Las agencias activas de fechas anteriores no tienen histórico disponible.</p>
            </section>
        </div>
    </div>
</template>

<style scoped>
.bi-encargados-blocks { display: grid; grid-auto-rows: auto; }
.bi-encargados-mini-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(230px, 100%), 1fr)); gap: 12px; }
.bi-encargado-mini { padding: 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 15px; min-width: 0; }
.bi-encargado-mini h3 { margin: 0 0 10px; font-size: 14px; color: #475569; overflow-wrap: anywhere; }
.bi-encargado-mini > strong { display: block; color: #008fb8; font-size: 29px; }
.bi-encargado-mini > span { color: #64748b; font-size: 13px; }
.bi-encargado-mini details { margin-top: 12px; color: #e11d48; font-size: 13px; }
.bi-encargado-mini summary { cursor: pointer; font-weight: 700; }
.bi-encargado-mini ul { list-style: none; padding: 0; margin-bottom: 0; color: #475569; }
.bi-encargado-mini li { padding: 8px 0; border-top: 1px solid #e2e8f0; overflow-wrap: anywhere; }
.bi-encargado-mini li span { display: block; color: #e11d48; }
.bi-zero-sales-card { width: 100%; border: 0; text-align: left; cursor: pointer; }
.bi-zero-sales-card:hover, .bi-zero-sales-card:focus-visible { outline: 2px solid #e51a48; outline-offset: 2px; }
.bi-zero-sales-modal { margin: auto; width: min(640px, calc(100% - 24px)); max-height: 85dvh; box-sizing: border-box; }
.bi-zero-sales-modal::backdrop { background: #08242cb5; }
.bi-zero-sales-modal table { width: 100%; min-width: 0; table-layout: fixed; }
.bi-zero-sales-modal th:first-child { width: 30%; }
.bi-zero-sales-modal th, .bi-zero-sales-modal td { overflow-wrap: anywhere; text-align: left; }
.bi-zero-sales-modal th:not(:first-child), .bi-zero-sales-modal td:not(:first-child) { text-align: left; }
.bi-zero-sales-search { display: grid; gap: 8px; color: #153e50; font-size: 13px; }
.bi-zero-sales-search input { width: 100%; min-width: 0; box-sizing: border-box; padding: 10px 12px; border: 1px solid #cce5ef; border-radius: 8px; font: inherit; }
@media (max-width: 480px) { .bi-zero-sales-modal { padding: 16px; } }
.bi-limit-card { width: 100%; border: 0; text-align: left; cursor: pointer; }
.bi-limit-card:hover, .bi-limit-card:focus-visible { outline: 2px solid #d69e27; outline-offset: 2px; }
.bi-catalog-search { display: flex; gap: 8px; flex-wrap: wrap; }
.bi-catalog-panel table { min-width: 1120px; }
.bi-catalog-panel th:nth-last-child(-n+3), .bi-catalog-panel td:nth-last-child(-n+3) { text-align: right; white-space: nowrap; }
.bi-catalog-search button { border: 0; border-radius: 8px; background: #05abc8; color: white; font-weight: 700; padding: 8px 14px; }
.bi-real-tag { display: inline-block; margin-left: 8px; color: #15904d; font-size: 11px; font-weight: 700; }
.bi-pagination { display: flex; justify-content: space-between; gap: 12px; align-items: center; flex-wrap: wrap; padding-top: 18px; color: #6a8c9e; font-size: 13px; }
.bi-pagination div { display: flex; align-items: center; gap: 14px; }
.bi-pagination a { border: 1px solid #cce5ef; border-radius: 8px; padding: 7px 10px; color: #008fbc; text-decoration: none; }
.bi-recalculate { margin-left: auto; border: 1px solid #00a8cc; border-radius: 8px; background: white; color: #008fac; font-weight: 700; padding: 8px 12px; white-space: nowrap; }
.bi-recalculate:disabled { opacity: .6; cursor: wait; }
.bi-meta-button { margin-left: auto; border: 1px solid #00a8cc; border-radius: 8px; background: #e8f8fc; color: #008fac; font-weight: 700; padding: 8px 18px; white-space: nowrap; }
.bi-recalculate-with-meta { margin-left: 0; }
.bi-recalculate-success { margin-bottom: 14px; padding: 9px 13px; border: 1px solid #a8dec2; border-radius: 9px; background: #ecfbf2; color: #167043; font-size: 13px; }
.bi-hour-chart svg { display: block; height: auto; margin-top: 8px; }
.bi-hour-legend { align-items: center; flex-wrap: wrap; }
.bi-hour-legend small { color: #789bab; }
.bi-products-empty { min-height: 380px; padding: 30px 32px; }
.bi-products-empty h1 { margin: 0; color: #1e293b; font-size: 22px; }
.bi-product-record { display: grid; grid-template-columns: 240px minmax(0, 430px); gap: 28px; max-width: 780px; margin-top: 22px; padding: 22px 26px; border: 1px solid #cdeaf1; border-radius: 24px; background: linear-gradient(135deg, #f0fbfe, #fff 70%); }
.bi-product-record.achieved { border-color: #34d399; background: linear-gradient(135deg, #dcfce7, #bbf7d0); }
.bi-product-goal { display: flex; flex-direction: column; align-items: center; gap: 15px; color: #328e9c; font-weight: 800; font-size: 17px; }
.bi-product-goal-ring { width: 145px; height: 145px; display: grid; place-items: center; border-radius: 50%; background: conic-gradient(#00a8cc var(--progress), #e2e8f0 0); position: relative; }
.bi-product-goal-ring::before { content: ''; position: absolute; inset: 13px; border-radius: 50%; background: white; }
.bi-product-record.achieved .bi-product-goal-ring { background: conic-gradient(#059669 100%, #d1fae5 0); }
.bi-product-goal-ring b { position: relative; z-index: 1; color: #64748b; font-size: 23px; }
.bi-product-data h2 { margin: 0 0 17px; color: #328e9c; font-size: 28px; text-align: center; }
.bi-product-record-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 14px; }
.bi-product-record-grid > div { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 5px; min-height: 82px; border: 1px solid #cbd5e1; border-radius: 12px; background: white; box-shadow: 0 5px 12px #0f172a12; text-align: center; }
.bi-product-record-grid span { color: #334155; font-weight: 700; }
.bi-product-record-grid strong { color: #1e293b; font-size: 24px; }
.bi-product-record-grid strong.red { color: #e11d48; }
.bi-product-record-grid strong.green { color: #059669; }
@media (max-width: 760px) { .bi-product-record { grid-template-columns: 1fr; padding: 18px; } .bi-product-data h2 { font-size: 24px; } }
.bi-today-cards { grid-template-columns: 1fr; align-content: start; gap: 10px; }
.bi-today-card { padding: 13px 16px; gap: 5px; }
.bi-today-card strong { color: #008fb8; font-size: 29px; }
.bi-today-card span { font-size: 13px; }
.bi-today-card small { font-size: 13px; }
.bi-hour-average-comparison { display: flex; flex-direction: column; align-items: stretch; gap: 8px; margin-top: 8px; padding-top: 8px; border-top: 1px solid #dbe8ed; }
.bi-hour-average-comparison > div:first-child { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.bi-hour-average-comparison span { font-size: 11px; }
.bi-hour-average-comparison > div:first-child b { color: #008fb8; font-size: 20px; font-weight: 800; }
.bi-hour-average-comparison .bi-sales-type-ring { width: 108px; height: 108px; flex-basis: 108px; align-self: center; }
.bi-hour-average-comparison .bi-sales-type-ring b { font-size: 19px; color: #1e293b; }
@media (min-width: 1251px) { .bi-today-body { grid-template-columns: minmax(250px, .75fr) minmax(0, 1.8fr) minmax(300px, .8fr); } }
.bi-sales-types { min-height: 285px; }
.bi-sales-types-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
.bi-sales-type-card { border: 1px solid #bce8f2; border-radius: 16px; padding: 21px 24px; background: #fff; min-width: 0; }
.bi-sales-type-card.pink { border-color: #f2c3df; }
.bi-sales-type-heading { display: flex; justify-content: space-between; gap: 12px; color: #64748b; font-size: 12px; font-weight: 700; }
.bi-sales-type-heading b { color: #0891b2; white-space: nowrap; }
.bi-sales-type-card.pink .bi-sales-type-heading b { color: #db0c81; }
.bi-sales-type-card > strong { display: block; margin-top: 12px; font-size: clamp(22px, 2vw, 31px); color: #008fb8; }
.bi-sales-type-card.pink > strong { color: #db0c81; }
.bi-sales-type-card > small { color: #64748b; font-weight: 700; }
.bi-sales-type-bottom { display: flex; align-items: center; justify-content: space-between; gap: 16px; border-top: 1px solid #e2e8f0; margin-top: 18px; padding-top: 16px; }
.bi-sales-type-bottom > div:first-child { display: flex; flex-direction: column; gap: 4px; }
.bi-sales-type-bottom span { font-size: 11px; color: #64748b; }
.bi-sales-type-bottom b { color: #1e293b; }
.bi-sales-type-bottom small { font-size: 12px; color: #64748b; }
.bi-sales-type-bottom small.red { color: #e11d48; font-weight: 700; }.bi-sales-type-bottom small.green { color: #059669; font-weight: 700; }
.bi-sales-type-ring { width: 76px; height: 76px; flex: 0 0 76px; border-radius: 50%; background: conic-gradient(var(--ring-color) var(--progress), #e2e8f0 0); display: grid; place-items: center; position: relative; }
.bi-sales-type-ring::before { content: ''; position: absolute; inset: 8px; background: white; border-radius: 50%; }
.bi-sales-type-ring b { position: relative; color: #1e293b; }
@media (max-width: 760px) { .bi-sales-types-grid { grid-template-columns: 1fr; } }
.bi-encargados-terminales a.bi-incidencia-reportada { color: #b45309; font-weight: 700; }
.bi-encargados-terminales a.bi-incidencia-pendiente { color: #dc2626; font-weight: 700; }
</style>



