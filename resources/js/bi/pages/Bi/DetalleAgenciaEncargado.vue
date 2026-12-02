<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { cargarApexCharts } from '../../apexcharts-loader.js';

const props = defineProps({
    url: { type: String, required: true },
    agencia: { type: Object, required: true },
    desde: { type: String, required: true },
    hasta: { type: String, required: true },
    empresa: { type: String, default: '' },
    ruta: { type: String, default: '' },
});
const emit = defineEmits(['cerrar']);
const modal = ref(null);
const grafico = ref(null);
const datos = ref(null);
const cargando = ref(false);
const error = ref('');
const pendiente = ref(false);
const mes = ref('');
const productoSeleccionado = ref(props.agencia.productoKey || '');
let controlador;
let reintento;
let refresco;
let chart;
let revisionGrafico = 0;
const colores = ['#405189', '#299cdb', '#0ab39c'];
// Al reactivar Recargas, añadir { key: 'recargas', nombre: 'Recargas' } y habilitar
// la misma categoría en EncargadosPanel y RendimientoEncargados (ver su PHPDoc).
const opcionesProductos = [{ key: 'tradicional', nombre: 'Tradicional' }, { key: 'no_tradicional', nombre: 'No tradicional' }];
const colorProducto = (key) => colores[opcionesProductos.findIndex((producto) => producto.key === key)] || colores[0];
const moneda = (valor) => new Intl.NumberFormat('es-DO', { style: 'currency', currency: 'DOP', maximumFractionDigits: 2 }).format(valor);
const meses = computed(() => [...new Set((datos.value?.productos[0]?.dias ?? []).map((dia) => dia.fecha.slice(0, 7)))]);
const productos = computed(() => (datos.value?.productos ?? []).filter((producto) => opcionesProductos.some(({ key }) => key === producto.key)).map((producto) => {
    const dias = producto.dias.filter((dia) => !mes.value || dia.fecha.startsWith(mes.value));
    return { ...producto, dias,
        total: dias.reduce((total, dia) => total + (dia.venta ?? 0), 0),
        cumplidos: dias.filter((dia) => dia.cumple === true).length,
        incumplidos: dias.filter((dia) => dia.cumple === false).length,
        sinDatos: dias.filter((dia) => !dia.con_datos && !dia.parcial).length,
        sinMeta: dias.filter((dia) => dia.con_datos && !dia.parcial && dia.cumple === null).length };
}).filter((producto) => !productoSeleccionado.value || producto.key === productoSeleccionado.value));
const diasTabla = computed(() => (productos.value[0]?.dias ?? []).map((dia, index) => ({
    fecha: dia.fecha, etiqueta: dia.etiqueta, valores: productos.value.map((producto) => ({ ...producto.dias[index], key: producto.key })),
})));
const estado = (dia) => dia.parcial ? 'En curso' : dia.cumple === true ? 'Cumple' : dia.cumple === false ? 'No cumple' : dia.con_datos ? 'Sin meta' : 'Sin datos';
const claseDia = (dia) => dia.cumple === true ? 'dia-cumplido' : dia.cumple === false ? 'dia-incumplido' : 'dia-pendiente';

function cerrar() { modal.value?.close(); }

async function consultar({ silenciosa = false } = {}) {
    if (silenciosa && controlador) return;
    clearTimeout(reintento);
    clearTimeout(refresco);
    controlador?.abort();
    const actual = new AbortController();
    controlador = actual;
    cargando.value = true;
    if (!silenciosa) error.value = '';
    try {
        const params = new URLSearchParams({ agencia_id: props.agencia.id, encargado_id: props.agencia.encargadoId, desde: props.desde, hasta: props.hasta, incluir_hoy: '1' });
        if (props.empresa) params.set('empresa', props.empresa);
        if (props.ruta) params.set('ruta', props.ruta);
        const respuesta = await fetch(`${props.url}?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: actual.signal });
        if (!respuesta.ok) throw new Error('No se pudo consultar el detalle diario de esta agencia.');
        const contenido = await respuesta.json();
        if (controlador !== actual) return;
        pendiente.value = contenido.estado === 'preparando';
        if (contenido.estado === 'pendiente_manual') throw new Error(contenido.mensaje);
        if (pendiente.value) {
            reintento = setTimeout(() => consultar({ silenciosa: true }), 5000);
        } else {
            datos.value = contenido;
            if (!silenciosa) mes.value = '';
            error.value = '';
        }
    } catch (fallo) {
        if ((!silenciosa || !datos.value) && fallo.name !== 'AbortError' && controlador === actual) error.value = fallo.message;
    } finally {
        if (controlador === actual) {
            cargando.value = false;
            controlador = null;
            if (!pendiente.value && typeof window !== 'undefined') {
                refresco = window.setTimeout(() => consultar({ silenciosa: true }), 60000);
            }
        }
    }
}

async function dibujarGrafico() {
    const revision = ++revisionGrafico;
    if (!datos.value || !grafico.value) return;
    const ApexCharts = await cargarApexCharts(datos.value.graficoUrl);
    if (revision !== revisionGrafico || controlador?.signal.aborted || !grafico.value) return;
    chart?.destroy();
    chart = new ApexCharts(grafico.value, {
        chart: { type: 'bar', height: 360, toolbar: { show: true }, animations: { enabled: false } },
        series: productos.value.map((producto) => ({ name: producto.nombre, data: producto.dias.map((dia) => dia.venta) })),
        colors: productos.value.map((producto) => colorProducto(producto.key)),
        plotOptions: { bar: { columnWidth: '70%', borderRadius: 2 } },
        dataLabels: { enabled: false },
        xaxis: { categories: diasTabla.value.map((dia) => `${dia.fecha.slice(8)}/${dia.fecha.slice(5, 7)}`), title: { text: 'Día del período' } },
        yaxis: { labels: { formatter: (valor) => 'RD$ ' + Number(valor).toLocaleString('es-DO', { maximumFractionDigits: 0 }) } },
        tooltip: { y: { formatter: (valor) => valor === null ? 'Sin datos' : moneda(valor) } },
        legend: { position: 'top' },
        noData: { text: 'No hay ventas en el período' },
    });
    await chart.render();
}
watch([datos, mes, productoSeleccionado], () => dibujarGrafico().catch((fallo) => { error.value = fallo.message; }), { flush: 'post' });
onMounted(() => { modal.value.showModal(); consultar(); });
onUnmounted(() => { revisionGrafico++; controlador?.abort(); controlador = null; clearTimeout(reintento); clearTimeout(refresco); chart?.destroy(); });
</script>

<template>
    <dialog ref="modal" class="detalle-modal" aria-labelledby="detalle-agencia-titulo" @close="emit('cerrar')" @click="(evento) => { if (evento.target === evento.currentTarget) cerrar(); }">
        <header class="detalle-header">
            <div><span class="detalle-kicker">SEGUIMIENTO DE AGENCIA</span><h2 id="detalle-agencia-titulo">Detalle diario de ventas{{ productoSeleccionado ? ' · ' + opcionesProductos.find((producto) => producto.key === productoSeleccionado)?.nombre : '' }}</h2><p>{{ agencia.nombre }} · Terminal {{ agencia.terminal }} · {{ agencia.encargadoNombre }}</p></div>
            <button type="button" class="detalle-cerrar" aria-label="Cerrar detalle de agencia" @click="cerrar">×</button>
        </header>
        <div class="detalle-body">
            <p class="detalle-periodo">{{ datos?.periodo.inicio || desde }} — {{ datos ? (datos.periodo.fin || 'Sin días cerrados') : hasta }} · {{ [empresa, ruta].filter(Boolean).join(' · ') || 'Todas las empresas y rutas' }}</p>
            <p v-if="cargando && !datos" class="bi-notice" role="status">Consultando ventas diarias precalculadas…</p>
            <p v-if="pendiente && !error" class="bi-notice" role="status">Preparando el detalle en segundo plano. Se actualizará automáticamente.</p>
            <p v-if="error" class="bi-period-error" role="alert">{{ error }} <button class="bi-primary" type="button" @click="consultar">Reintentar</button></p>
            <template v-if="datos">
                <p v-if="datos.periodo.parcial" class="bi-notice" role="status">Hoy está en curso. Su venta incluye la última captura disponible{{ datos.periodo.lecturaHoyEn ? ` (${datos.periodo.lecturaHoyEn})` : ', esperando lectura' }}. El día se evaluará al cerrar.</p>
                <section v-if="datos.rentabilidad" class="detalle-finanzas">
                    <h3>Gastos fijos y meta · Pago {{ datos.porcentajePago }}%</h3>
                    <p class="bi-caption">{{ datos.formula }}</p>
                    <p v-if="datos.baseGastos" class="bi-caption">Base de gastos: {{ datos.baseGastos.mes }} · {{ datos.baseGastos.cierres.map(cierre => `${cierre.empresa} · revisión ${cierre.revision}`).join(' / ') }} · Cierre publicado.</p>
                    <p v-else class="bi-period-error">Sin cierre publicado para esta empresa. Publique la base en Cierre contable.</p>
                    <p v-if="datos.distribucion" class="bi-caption">Tradicional {{ datos.distribucion.tradicional }}% · No tradicional {{ datos.distribucion.no_tradicional }}%. Cada producto debe cubrir su cuota para cumplir el día.</p>
                    <p>Gastos fijos: <b>{{ moneda(datos.rentabilidad.gastosFijos) }}</b> · Meta diaria: <b>{{ datos.rentabilidad.metaDiaria === null ? 'Sin base de gastos' : moneda(datos.rentabilidad.metaDiaria) }}</b> · Meta del período: <b>{{ datos.rentabilidad.metaPeriodo === null ? 'Sin base de gastos' : moneda(datos.rentabilidad.metaPeriodo) }}</b></p>
                    <p><span class="leyenda-cumple">{{ datos.rentabilidad.diasCumplidos }} días cumplidos</span> · <span class="leyenda-incumple">{{ datos.rentabilidad.diasIncumplidos }} días incumplidos</span> · {{ datos.rentabilidad.diasSinDatos }} sin datos · {{ datos.rentabilidad.diasSinGastos }} sin base de gastos.</p>
                    <div class="bi-table-scroll"><table><thead><tr><th>Día</th><template v-if="datos.distribucion"><template v-for="producto in opcionesProductos" :key="producto.key"><th>{{ producto.nombre }} · Venta / meta</th><th>Estado</th></template></template><th>Venta total</th><th>Meta diaria total</th><th>Estado del día</th></tr></thead><tbody><tr v-for="dia in datos.rentabilidad.dias" :key="dia.fecha"><td>{{ dia.fecha }}</td><template v-if="datos.distribucion"><template v-for="producto in opcionesProductos" :key="producto.key"><td>{{ dia.productos[producto.key].venta === null ? 'Sin datos' : moneda(dia.productos[producto.key].venta) }} / {{ dia.productos[producto.key].meta === null ? 'Sin base de gastos' : moneda(dia.productos[producto.key].meta) }}</td><td :class="dia.productos[producto.key].cumple === true ? 'leyenda-cumple' : dia.productos[producto.key].cumple === false ? 'leyenda-incumple' : ''">{{ dia.parcial ? 'En curso' : !dia.productos[producto.key].exigible ? 'Sin exigencia' : !dia.con_datos ? 'Sin datos' : dia.productos[producto.key].meta === null ? 'Sin base de gastos' : dia.productos[producto.key].cumple ? 'Cumple' : 'No cumple' }}</td></template></template><td>{{ dia.venta === null ? 'Sin datos' : moneda(dia.venta) }}</td><td>{{ dia.meta === null ? 'Sin base de gastos' : moneda(dia.meta) }}</td><td :class="dia.cumple === true ? 'leyenda-cumple' : dia.cumple === false ? 'leyenda-incumple' : ''">{{ dia.parcial ? 'En curso' : !dia.con_datos ? 'Sin datos' : dia.meta === null ? 'Sin base de gastos' : dia.cumple ? 'Cumple' : 'No cumple' }}</td></tr></tbody></table></div>
                </section>
                <div class="detalle-controles">
                    <div v-if="!datos.rentabilidad" class="detalle-leyenda"><span class="leyenda-cumple">● Día cumplido</span><span class="leyenda-incumple">● Día no cumplido o sin venta</span><span class="leyenda-pendiente">● Sin datos / sin meta</span></div>
                    <label>Mes <select v-model="mes"><option value="">Todo el período</option><option v-for="opcion in meses" :key="opcion" :value="opcion">{{ opcion }}</option></select></label>
                    <label>Producto <select v-model="productoSeleccionado"><option value="">Todos los productos</option><option v-for="producto in opcionesProductos" :key="producto.key" :value="producto.key">{{ producto.nombre }}</option></select></label>
                </div>
                <p class="bi-caption">{{ datos.distribucion ? 'El cumplimiento exige alcanzar la cuota de cada producto y se muestra arriba para todo el período. Abajo puedes explorar las ventas por producto.' : datos.rentabilidad ? 'El cumplimiento se evalúa con la venta conjunta y se muestra arriba para todo el período. Abajo puedes explorar las ventas por producto.' : 'Los conteos coinciden con la tabla al consultar el mismo producto y todo el período. Seleccionar un mes limita el detalle a ese mes.' }}</p>
                <div ref="grafico" class="detalle-grafico" aria-label="Gráfico diario de ventas por producto"></div>
                <div class="detalle-productos">
                    <section v-for="producto in productos" :key="producto.key" class="detalle-producto" :style="{ '--producto-color': colorProducto(producto.key) }">
                        <h3>{{ producto.nombre }}</h3><p v-if="!datos.rentabilidad || datos.distribucion">Meta diaria: <b>{{ producto.meta_diaria === null ? 'Sin base de gastos' : moneda(producto.meta_diaria) }}</b><span v-if="datos.distribucion"> · Cuota {{ datos.distribucion[producto.key] }}%</span></p>
                        <strong>{{ producto.dias.some((dia) => dia.con_datos) ? moneda(producto.total) : 'Sin datos' }}</strong><small>Venta del período mostrado</small>
                        <div v-if="datos.distribucion?.[producto.key] === 0" class="detalle-estados">Sin exigencia de venta</div>
                        <div v-else-if="!datos.rentabilidad || datos.distribucion" class="detalle-estados"><span class="leyenda-cumple">{{ producto.cumplidos }} cumplidos</span><span class="leyenda-incumple">{{ producto.incumplidos }} no cumplidos</span><span v-if="producto.sinDatos">{{ producto.sinDatos }} sin datos</span><span v-if="producto.sinMeta">{{ producto.sinMeta }} sin meta</span></div>
                    </section>
                </div>
                <section v-for="producto in (datos.rentabilidad ? [] : productos)" :key="producto.key" class="detalle-calendario">
                    <h3>{{ producto.nombre }}</h3>
                    <div class="detalle-dias"><span v-for="dia in producto.dias" :key="dia.fecha" class="detalle-dia" :class="claseDia(dia)" :title="`${dia.fecha}: ${estado(dia)}`"><span>{{ dia.etiqueta }}</span><b>{{ dia.venta === null ? 'Sin datos' : moneda(dia.venta) }}</b></span></div>
                </section>
                <div v-if="!datos.rentabilidad" class="bi-table-scroll detalle-tabla"><table><thead><tr><th>Día</th><template v-for="producto in productos" :key="producto.key"><th>{{ producto.nombre }}</th><th>Estado</th></template></tr></thead>
                    <tbody><tr v-for="dia in diasTabla" :key="dia.fecha"><td>{{ dia.fecha }}</td><template v-for="valor in dia.valores" :key="valor.key"><td>{{ valor.venta === null ? '—' : moneda(valor.venta) }}</td><td><span class="detalle-estado" :class="claseDia(valor)">{{ estado(valor) }}</span></td></template></tr></tbody>
                </table></div>
                <p class="bi-caption">La meta utiliza la configuración compartida del BI. Los días sin datos quedan sin evaluar y no se cuentan como incumplidos.</p>
            </template>
        </div>
    </dialog>
</template>

<style scoped>
.detalle-modal { width: min(1250px, calc(100vw - 32px)); max-width: none; max-height: 92vh; margin: auto; padding: 0; border: 0; border-radius: 18px; color: #243b53; box-shadow: 0 25px 90px #102a4355; }
.detalle-modal::backdrop { background: #102a4399; backdrop-filter: blur(3px); }
.detalle-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; padding: 22px 28px; background: linear-gradient(120deg, #f1f5ff, #effbff); border-bottom: 1px solid #dbe5f1; }
.detalle-kicker { color: #405189; font-size: 11px; font-weight: 800; letter-spacing: 1px; }
.detalle-header h2 { margin: 6px 0; font-size: 24px; color: #243b53; }
.detalle-header p { margin: 0; color: #64748b; font-size: 13px; }
.detalle-cerrar { border: 0; background: white; border-radius: 50%; width: 34px; height: 34px; font-size: 24px; color: #64748b; }
.detalle-body { max-height: calc(92vh - 126px); overflow: auto; padding: 22px 28px; background: #fff; }
.detalle-periodo { color: #64748b; font-size: 13px; margin-top: 0; }
.detalle-controles, .detalle-leyenda, .detalle-estados { display: flex; align-items: center; flex-wrap: wrap; gap: 14px; }
.detalle-controles { justify-content: space-between; margin-bottom: 16px; font-size: 12px; }
.detalle-controles select { padding: 7px; border: 1px solid #dbe5ef; border-radius: 6px; background: #fff; color: #334155; }
.leyenda-cumple { color: #07865d; }.leyenda-incumple { color: #d83650; }.leyenda-pendiente { color: #64748b; }
.detalle-grafico { min-height: 360px; }
.detalle-productos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin: 18px 0 28px; }
.detalle-producto { border: 1px solid #e2e8f0; border-top: 4px solid var(--producto-color); border-radius: 10px; padding: 18px; }
.detalle-producto h3 { color: var(--producto-color); margin: 0 0 8px; font-size: 16px; }.detalle-producto p { font-size: 12px; color: #64748b; }
.detalle-producto > strong { display: block; font-size: 22px; }.detalle-producto > small { color: #64748b; font-size: 11px; }.detalle-estados { gap: 10px; margin-top: 16px; font-size: 12px; font-weight: 600; }
.detalle-calendario { margin: 24px 0; }.detalle-calendario h3 { font-size: 15px; margin: 0 0 12px; }.detalle-dias { display: flex; flex-wrap: wrap; gap: 8px; }
.detalle-dia { display: grid; gap: 5px; border: 1px solid; border-radius: 8px; padding: 9px 10px; min-width: 112px; font-size: 11px; text-align: center; }
.dia-cumplido { background: #eaf8f0; color: #08754e; border-color: #b7e7ca; }.dia-incumplido { background: #fff0f1; color: #bf3046; border-color: #f3bfc6; }.dia-pendiente { background: #f1f5f9; color: #64748b; border-color: #dbe3ed; }
.detalle-tabla { margin: 24px 0 16px; }.detalle-tabla table { min-width: 850px; }.detalle-estado { display: inline-block; padding: 4px 8px; border: 1px solid; border-radius: 6px; font-size: 11px; }
@media (max-width: 760px) { .detalle-productos { grid-template-columns: 1fr; }.detalle-header, .detalle-body { padding: 18px; }.detalle-header h2 { font-size: 20px; }.detalle-dia { min-width: 98px; } }
</style>
