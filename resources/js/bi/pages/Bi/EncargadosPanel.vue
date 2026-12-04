<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import DetalleAgenciaEncargado from './DetalleAgenciaEncargado.vue';
import RentabilidadEncargados from './RentabilidadEncargados.vue';

const props = defineProps({
    url: { type: String, required: true },
    guardarUrl: { type: String, required: true },
    detalleUrl: { type: String, required: true },
    empresa: { type: String, default: '' },
    ruta: { type: String, default: '' },
    encargado: { type: String, default: '' },
    desde: { type: String, required: true },
    hasta: { type: String, required: true },
    revision: { type: Number, default: 0 },
    metaAbierta: { type: Boolean, default: false },
});
// Recargas queda desactivada en esta vista. Sus hechos y mínimo se conservan.
// Para reactivarla, añadir { key: 'recargas', nombre: 'Recargas', color: 'violet' }
// aquí y habilitarla en RendimientoEncargados y el detalle diario de la agencia.
const categorias = [
    { key: 'tradicional', nombre: 'Tradicional', color: 'blue' },
    { key: 'no_tradicional', nombre: 'No tradicional', color: 'pink' },
];
const minimos = ref({ tradicional: '', no_tradicional: '' });
const porcentajePago = ref(60);
const distribucion = ref({ tradicional: 90, no_tradicional: 10 });
const opcionesDistribucion = Array.from({ length: 11 }, (_, indice) => indice * 10);
const totalDistribucion = computed(() => Number(distribucion.value.tradicional) + Number(distribucion.value.no_tradicional));
const distribucionValida = computed(() => Object.values(distribucion.value).every(valor => valor !== '' && valor != null && opcionesDistribucion.includes(Number(valor)))
    && Math.abs(totalDistribucion.value - 100) < 0.000001);
function actualizarDistribucion(producto) {
    const valor = Number(distribucion.value[producto]);
    if (!opcionesDistribucion.includes(valor)) return;
    distribucion.value[producto === 'tradicional' ? 'no_tradicional' : 'tradicional'] = 100 - valor;
    minimosEditados.value = true;
}
const modalMeta = ref(null);
const resultado = ref(null);
const cargando = ref(false);
const error = ref('');
const guardando = ref(false);
const mensajeGuardado = ref('');
const preparando = ref(false);
const minimosEditados = ref(false);
const detalleSeleccionado = ref(null);
let reintento;
let refresco;
const buscar = ref('');
const buscarAgencia = ref('');
const productoDetalle = ref('');
const soloIncumplidas = ref(true);
const pagina = ref(1);
const filasPorPagina = 30;
let consulta;
const moneda = (monto) => new Intl.NumberFormat('es-DO', { style: 'currency', currency: 'DOP', maximumFractionDigits: 2 }).format(monto);
const porcentaje = (valor) => valor === null ? 'Sin evaluar' : `${valor.toFixed(1)}%`;
const filas = computed(() => (resultado.value?.encargados ?? [])
    .filter((fila) => fila.nombre.toLocaleLowerCase('es').includes(buscar.value.trim().toLocaleLowerCase('es')))
    .toSorted((a, b) => b.total - a.total));
const resumen = computed(() => categorias.map((categoria) => {
    const encargados = resultado.value?.encargados ?? [];
    const total = encargados.reduce((suma, fila) => suma + fila.ventas[categoria.key], 0);
    const definido = resultado.value?.minimos?.[categoria.key] !== null && resultado.value?.minimos?.[categoria.key] !== undefined;
    const metaDiaria = definido ? encargados.reduce((suma, fila) => suma + fila.minimos[categoria.key].metaDiaria, 0) : null;
    const metaPeriodo = definido ? encargados.reduce((suma, fila) => suma + fila.minimos[categoria.key].metaPeriodo, 0) : null;
    return { ...categoria, total, metaDiaria, metaPeriodo,
        avance: metaPeriodo > 0 ? total / metaPeriodo * 100 : null,
        faltante: metaPeriodo === null ? null : Math.max(0, metaPeriodo - total) };
}));
const filasResumen = computed(() => filas.value.flatMap((encargado) => categorias.map((categoria) => ({
    encargado, categoria, indicador: encargado.minimos[categoria.key],
}))));
const minimosDefinidos = computed(() => categorias.some(({ key }) => resultado.value?.minimos?.[key] != null));
const diasIncumplidosAgencia = (fila) => Math.max(0, ...fila.productos
    .filter(({ categoria }) => !productoDetalle.value || categoria.key === productoDetalle.value)
    .map(({ indicador }) => indicador.diasIncumplidos ?? 0));
const filasAgencias = computed(() => filas.value.flatMap((encargado) => encargado.terminales.map((terminal) => ({
    encargado, terminal, productos: categorias.map((categoria) => ({ categoria, indicador: terminal.minimos[categoria.key] })),
})))
    .filter((fila) => (!soloIncumplidas.value || diasIncumplidosAgencia(fila) > 0)
        && `${fila.terminal.terminal} ${fila.terminal.nombre || ''}`.toLocaleLowerCase('es').includes(buscarAgencia.value.trim().toLocaleLowerCase('es')))
    .sort((a, b) => diasIncumplidosAgencia(b) - diasIncumplidosAgencia(a)
        || a.terminal.terminal.localeCompare(b.terminal.terminal, 'es', { numeric: true })));
const totalPaginas = computed(() => Math.max(1, Math.ceil(filasAgencias.value.length / filasPorPagina)));
const agenciasPagina = computed(() => filasAgencias.value.slice((pagina.value - 1) * filasPorPagina, pagina.value * filasPorPagina));
const cantidadAgenciasIncumplidas = computed(() => new Set(filasAgencias.value.filter((fila) => diasIncumplidosAgencia(fila) > 0)
    .map((fila) => `${fila.encargado.id}:${fila.terminal.terminal}`)).size);
const montoMeta = (valor) => valor === null ? 'Sin definir' : moneda(valor);
const dias = (valor) => valor === null ? 'Sin evaluar' : valor;
watch(filasAgencias, () => { pagina.value = Math.min(pagina.value, totalPaginas.value); });
watch([buscarAgencia, productoDetalle, soloIncumplidas], () => { pagina.value = 1; });

async function cargar({ silenciosa = false } = {}) {
    if (silenciosa && consulta) return;
    if (!silenciosa) detalleSeleccionado.value = null;
    clearTimeout(reintento);
    clearTimeout(refresco);
    consulta?.abort();
    const actual = new AbortController();
    consulta = actual;
    cargando.value = true;
    if (!silenciosa) {
        error.value = '';
        resultado.value = null;
    }
    try {
        const parametros = new URLSearchParams({ desde: props.desde, hasta: props.hasta, incluir_hoy: '1' });
        if (props.empresa) parametros.set('empresa', props.empresa);
        if (props.ruta) parametros.set('ruta', props.ruta);
        if (props.encargado) parametros.set('encargado_id', props.encargado);
        const respuesta = await fetch(`${props.url}?${parametros}`, {
            headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: actual.signal,
        });
        if (!respuesta.ok) {
            const datos = await respuesta.json().catch(() => ({}));
            throw new Error(Object.values(datos.errors ?? {}).flat().join(' ') || 'No se pudo consultar el rendimiento de encargados.');
        }
        const datos = await respuesta.json();
        if (consulta === actual) {
            if (!minimosEditados.value && datos.minimos) {
                categorias.forEach(({ key }) => { minimos.value[key] = datos.minimos[key] ?? ''; });
            }
            if (!minimosEditados.value && datos.porcentajePago != null) porcentajePago.value = datos.porcentajePago;
            if (!minimosEditados.value && datos.distribucion) distribucion.value = { ...datos.distribucion };
            preparando.value = datos.estado === 'preparando';
            if (datos.estado === 'pendiente_manual') throw new Error(datos.mensaje);
            if (preparando.value) {
                reintento = setTimeout(() => cargar({ silenciosa: true }), 5000);
            } else {
                if (!resultado.value && datos.parcial) soloIncumplidas.value = false;
                resultado.value = datos;
                error.value = '';
            }
        }
    } catch (fallo) {
        if (fallo.name !== 'AbortError' && consulta === actual) {
            preparando.value = false;
            if (!silenciosa || !resultado.value) error.value = fallo.message;
        }
    } finally {
        if (consulta === actual) {
            cargando.value = false;
            consulta = null;
            if (!preparando.value && typeof window !== 'undefined') {
                refresco = window.setTimeout(() => cargar({ silenciosa: true }), 60000);
            }
        }
    }
}
function abrirDetalle(fila) {
    detalleSeleccionado.value = { ...fila.terminal, encargadoId: fila.encargado.id, encargadoNombre: fila.encargado.nombre,
        productoKey: '' };
}
async function guardarMinimos() {
    if (!distribucionValida.value) {
        error.value = 'Tradicional y No tradicional deben sumar exactamente 100%.';
        return;
    }
    guardando.value = true;
    error.value = '';
    mensajeGuardado.value = '';
    try {
        const body = { porcentaje_pago: Number(porcentajePago.value), porcentaje_tradicional: Number(distribucion.value.tradicional), porcentaje_no_tradicional: Number(distribucion.value.no_tradicional) };
        const respuesta = await fetch(props.guardarUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
            body: JSON.stringify(body),
        });
        const datos = await respuesta.json();
        if (!respuesta.ok) throw new Error(Object.values(datos.errors ?? {}).flat().join(' ') || 'No se pudo guardar la meta.');
        minimosEditados.value = false;
        porcentajePago.value = datos.porcentajePago ?? porcentajePago.value;
        if (datos.distribucion) distribucion.value = { ...datos.distribucion };
        categorias.forEach(({ key }) => { minimos.value[key] = datos.minimos[key] ?? ''; });
        mensajeGuardado.value = datos.mensaje;
        modalMeta.value?.close();
        await cargar();
    } catch (fallo) {
        error.value = fallo.message;
    } finally {
        guardando.value = false;
    }
}
watch(() => props.metaAbierta, (abierta) => {
    if (abierta) modalMeta.value?.showModal();
    else if (modalMeta.value?.open) modalMeta.value.close();
}, { flush: 'post' });
watch(() => [props.empresa, props.ruta, props.encargado, props.desde, props.hasta, props.revision], () => cargar(), { immediate: true });
onUnmounted(() => { consulta?.abort(); consulta = null; clearTimeout(reintento); clearTimeout(refresco); });
</script>

<template>
    <div class="bi-encargados">
        <dialog ref="modalMeta" class="encargados-meta-modal" aria-labelledby="encargados-meta-titulo" @close="$emit('cerrar-meta')" @click="(evento) => { if (evento.target === evento.currentTarget) modalMeta.close(); }">
            <div class="bi-title"><h2 id="encargados-meta-titulo">META · GASTOS FIJOS Y PAGO</h2><button class="encargados-meta-cerrar" type="button" aria-label="Cerrar metas" @click="modalMeta.close()">×</button></div>
            <form class="bi-entry-filters" @submit.prevent="guardarMinimos">
                <label>Porcentaje de pago<select v-model="porcentajePago" @change="minimosEditados = true"><option :value="60">60%</option><option :value="70">70%</option><option :value="80">80%</option></select></label>
                <label>Tradicional (%)<select v-model="distribucion.tradicional" @change="actualizarDistribucion('tradicional')"><option v-for="valor in opcionesDistribucion" :key="valor" :value="valor">{{ valor }}%</option></select></label>
                <label>No tradicional (%)<select v-model="distribucion.no_tradicional" @change="actualizarDistribucion('no_tradicional')"><option v-for="valor in opcionesDistribucion" :key="valor" :value="valor">{{ valor }}%</option></select></label>
                <button class="bi-primary" type="submit" :disabled="guardando || cargando || !distribucionValida">{{ guardando ? 'Guardando…' : 'Guardar meta y evaluar' }}</button>
            </form>
            <p :class="distribucionValida ? 'green' : 'bi-period-error'" role="status">Reparto: {{ totalDistribucion }}% · Debe sumar 100%.</p>
            <p class="bi-caption">Se utiliza la última base publicada en Cierre contable, incluido su R20 guardado. Meta mensual = gastos fijos del cierre ÷ (1 − pago / 100). Meta diaria = meta mensual ÷ días del mes evaluado.</p>
            <p class="bi-caption">La meta se reparte según estos porcentajes: con 90% y 10%, una meta diaria de RD$10,000 exige RD$9,000 en Tradicional y RD$1,000 en No tradicional. Cada producto debe alcanzar su cuota; un excedente no compensa el faltante del otro. Una cuota de 0% no exige venta.</p>
            <p class="bi-caption">El pago y el reparto quedan guardados para todos los usuarios. Para rangos parciales se prorratea la meta por los días seleccionados.</p>
            <p v-if="minimosEditados" class="bi-caption">Tienes cambios en el pago pendientes de guardar.</p>
            <p v-if="mensajeGuardado" class="green" role="status">{{ mensajeGuardado }}</p>
            <p v-if="error" class="bi-period-error" role="alert">{{ error }}</p>
        </dialog>
        <p v-if="mensajeGuardado" class="green" role="status">{{ mensajeGuardado }}</p>
        <p v-if="cargando && !resultado" class="bi-notice" role="status">Cargando el rendimiento de encargados…</p>
        <p v-if="error" class="bi-period-error" role="alert">{{ error }}</p>
        <p v-if="preparando && !error" class="bi-notice" role="status">Este período se está preparando en segundo plano. Los datos aparecerán automáticamente al terminar.</p>
        <template v-if="resultado">
            <p v-if="resultado.parcial" class="bi-notice" role="status">Hoy está en curso. Las ventas del período incluyen el último acumulado disponible de hoy{{ resultado.lecturaHoyEn ? ` (${resultado.lecturaHoyEn})` : ', esperando captura' }} y se actualizan automáticamente. Hoy no cuenta todavía como cumplido ni incumplido.</p>
            <p v-if="resultado.calculadoEn" class="bi-caption">Última actualización del informe: {{ resultado.calculadoEn }}</p>
            <p class="bi-caption">{{ resultado.desde }} — {{ resultado.hasta || 'Sin días cerrados' }} · {{ resultado.diasEsperados }} días en la meta · {{ resultado.diasConDatos }} días cerrados evaluados · {{ resultado.diasParciales || 0 }} en curso · {{ resultado.diasSinDatos ?? resultado.diasEsperados - resultado.diasConDatos }} sin datos.</p>
            <p v-if="(resultado.diasSinDatos ?? resultado.diasEsperados - resultado.diasConDatos) > 0" class="bi-period-error" role="status">La meta incluye todos los días del período. Los días sin datos no se cuentan como cumplidos ni incumplidos; la venta y el avance están pendientes de completar.</p>
            <RentabilidadEncargados v-if="resultado.evaluacion === 'rentabilidad'" :resultado="resultado" @ver="detalleSeleccionado = $event" />
            <template v-else>
            <div class="bi-kpi-grid encargados-categorias">
                <div v-for="categoria in resumen" :key="categoria.key" class="bi-panel bi-stat encargado-meta-card">
                    <span>{{ categoria.nombre.toUpperCase() }}</span>
                    <strong :class="categoria.color">{{ resultado.diasConDatos ? moneda(categoria.total) : 'Sin datos' }}</strong>
                    <dl>
                        <div><dt>Meta diaria</dt><dd>{{ montoMeta(categoria.metaDiaria) }}</dd></div>
                        <div><dt>Meta del período</dt><dd>{{ montoMeta(categoria.metaPeriodo) }}</dd></div>
                        <div><dt>Avance de ventas</dt><dd>{{ porcentaje(categoria.avance) }}</dd></div>
                        <div><dt>Faltante para la meta</dt><dd>{{ montoMeta(categoria.faltante) }}</dd></div>
                    </dl>
                </div>
            </div>
            <section class="bi-panel bi-table-panel">
                <div class="bi-title"><h2>RENDIMIENTO POR ENCARGADO</h2><input v-model="buscar" type="search" placeholder="Buscar encargado" aria-label="Buscar encargado"></div>
                <div class="bi-table-scroll"><table class="encargados-resumen">
                    <thead><tr><th>Encargado</th><th>Agencias</th><th>Producto</th><th>Mínimo / agencia / día</th><th>Meta diaria</th><th>Meta período ({{ resultado.diasEsperados }} días)</th><th>Venta del período</th><th>Avance de ventas</th><th>Faltante</th><th>Días meta cumplida</th><th>Días meta no cumplida</th><th>Días sin datos</th><th>Agencias con incumplimiento</th></tr></thead>
                    <tbody>
                        <tr v-for="fila in filasResumen" :key="fila.encargado.id + ':' + fila.categoria.key">
                            <td><b>{{ fila.encargado.nombre }}</b></td>
                            <td>{{ fila.encargado.terminales.length }}</td><td>{{ fila.categoria.nombre }}</td>
                            <td>{{ montoMeta(fila.indicador.minimo) }}</td><td>{{ montoMeta(fila.indicador.metaDiaria) }}</td>
                            <td>{{ montoMeta(fila.indicador.metaPeriodo) }}</td>
                            <td>{{ resultado.diasConDatos ? moneda(fila.encargado.ventas[fila.categoria.key]) : 'Sin datos' }}</td>
                            <td>{{ porcentaje(fila.indicador.avanceMeta) }}</td><td>{{ montoMeta(fila.indicador.faltante) }}</td>
                            <td class="green">{{ dias(fila.indicador.diasCumplidos) }}</td>
                            <td :class="{ red: fila.indicador.diasIncumplidos > 0 }">{{ dias(fila.indicador.diasIncumplidos) }}</td>
                            <td>{{ fila.indicador.diasSinDatos }}</td>
                            <td :class="{ red: fila.indicador.agenciasIncumplidas > 0 }">{{ dias(fila.indicador.agenciasIncumplidas) }}</td>
                        </tr>
                        <tr v-if="!filasResumen.length"><td colspan="13" class="bi-empty">No hay encargados con agencias activas para los filtros seleccionados.</td></tr>
                    </tbody>
                </table></div>
                <p class="bi-caption">Cada fila corresponde a un encargado y un producto. Un día cumple la meta del encargado cuando su venta total alcanza la meta diaria. “Agencias con incumplimiento” cuenta agencias distintas con al menos un día por debajo de su mínimo; su detalle se muestra abajo.</p>
            </section>

            <section class="bi-panel bi-table-panel">
                <div class="bi-title"><h2>AGENCIAS QUE NO ALCANZAN SU MÍNIMO DIARIO</h2><span>{{ cantidadAgenciasIncumplidas }} agencias con incumplimiento</span></div>
                <div class="bi-entry-filters">
                    <label>Agencia o terminal<input v-model="buscarAgencia" type="search" placeholder="Buscar agencia o terminal"></label>
                    <label>Producto a evaluar<select v-model="productoDetalle"><option value="">Todos</option><option v-for="categoria in categorias" :key="categoria.key" :value="categoria.key">{{ categoria.nombre }}</option></select></label>
                    <label class="encargados-checkbox"><input v-model="soloIncumplidas" type="checkbox">Solo agencias con días incumplidos</label>
                </div>
                <div class="bi-table-scroll"><table class="encargados-detalle">
                    <thead><tr><th>Encargado</th><th>Terminal</th><th>Agencia</th><th>Producto</th><th>Meta diaria</th><th>Meta período</th><th>Venta del período</th><th>Avance de ventas</th><th>Faltante</th><th>Días cumplidos</th><th>Días incumplidos</th><th>Días sin datos</th><th>Ver</th></tr></thead>
                    <tbody>
                        <tr v-for="fila in agenciasPagina" :key="fila.encargado.id + ':' + fila.terminal.terminal">
                            <td class="agencia-identidad">{{ fila.encargado.nombre }}</td><td><b>{{ fila.terminal.terminal }}</b></td><td class="agencia-identidad">{{ fila.terminal.nombre }}</td>
                            <td class="agencia-productos"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ producto.categoria.nombre }}</div></td>
                            <td class="agencia-productos"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ montoMeta(producto.indicador.metaDiaria) }}</div></td>
                            <td class="agencia-productos"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ montoMeta(producto.indicador.metaPeriodo) }}</div></td>
                            <td class="agencia-productos"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ resultado.diasConDatos ? moneda(fila.terminal.ventas[producto.categoria.key]) : 'Sin datos' }}</div></td>
                            <td class="agencia-productos"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ porcentaje(producto.indicador.avanceMeta) }}</div></td>
                            <td class="agencia-productos"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ montoMeta(producto.indicador.faltante) }}</div></td>
                            <td class="agencia-productos green"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ dias(producto.indicador.diasCumplidos) }}</div></td>
                            <td class="agencia-productos red"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ dias(producto.indicador.diasIncumplidos) }}</div></td>
                            <td class="agencia-productos"><div v-for="producto in fila.productos" :key="producto.categoria.key">{{ producto.indicador.diasSinDatos }}</div></td>
                            <td><button class="encargados-ver" type="button" :aria-label="`Ver Tradicional y No tradicional de la terminal ${fila.terminal.terminal}`" @click="abrirDetalle(fila)">Ver</button></td>
                        </tr>
                        <tr v-if="!agenciasPagina.length"><td colspan="13" class="bi-empty">{{ minimosDefinidos ? 'No hay agencias que coincidan con los filtros de incumplimiento.' : 'Define y guarda los mínimos diarios para identificar las agencias que no cumplen.' }}</td></tr>
                    </tbody>
                </table></div>
                <div class="encargados-paginacion">
                    <span>{{ filasAgencias.length }} agencias · Página {{ pagina }} de {{ totalPaginas }}</span>
                    <button class="bi-primary" type="button" :disabled="pagina <= 1" @click="pagina--">Anterior</button>
                    <button class="bi-primary" type="button" :disabled="pagina >= totalPaginas" @click="pagina++">Siguiente</button>
                </div>
                <p class="bi-caption">Cumplir la meta acumulada del período no elimina los días en que una agencia quedó por debajo del mínimo diario.</p>
                <p class="bi-caption">Cada agencia reúne Tradicional y No tradicional con sus indicadores separados. El filtro selecciona las agencias con incumplimientos en ese producto; siempre se muestran ambos. Ver abre el informe completo de la agencia.</p>
            </section>

            </template>
            <section class="bi-panel bi-table-panel">
                <div class="bi-title"><h2>RENDIMIENTO DE HORARIOS</h2></div>
                <div class="bi-table-scroll"><table>
                    <thead><tr><th>Encargado / fecha</th><th>Terminales evaluadas</th><th>Cumplen hasta 7:15 a. m.</th><th>Cumplimiento</th><th>Después de 7:15 a. m.</th><th>Sin ponche</th><th>Detalle de terminales</th></tr></thead>
                    <tbody><tr v-for="fila in filas" :key="fila.id">
                        <td>{{ fila.nombre }}<small class="bi-caption" style="display:block">{{ fila.horarios.fecha }}{{ fila.horarios.parcial ? ' · En curso' : '' }}</small></td>
                        <td>{{ fila.horarios.evaluados }}</td><td>{{ fila.horarios.disponible ? fila.horarios.cumplen : 'Sin datos' }}</td><td>{{ porcentaje(fila.horarios.porcentaje) }}</td>
                        <td class="horario-tarde">{{ fila.horarios.disponible ? fila.horarios.tardanzas : 'Sin datos' }}</td><td class="horario-sin-ponche">{{ fila.horarios.disponible ? fila.horarios.sinPonche : 'Sin datos' }}</td>
                        <td><details><summary>Ver terminales</summary><ul class="horario-detalle"><li v-for="terminal in fila.horarios.detalle" :key="terminal.terminal" :class="{'horario-tarde': terminal.estado === 'tarde', 'horario-sin-ponche': terminal.estado === 'sin_ponche'}">
                            <strong>{{ terminal.terminal }}</strong> · {{ terminal.nombre }} · {{ terminal.entrada ? terminal.entrada.slice(11) : (terminal.estado === 'sin_datos' ? 'Sin datos de asistencias' : 'Sin ponche') }}{{ terminal.estado === 'tarde' ? ' · Tardanza' : terminal.estado === 'cumple' ? ' · Cumple' : '' }}
                        </li></ul></details></td>
                    </tr></tbody>
                </table></div>
                <p class="bi-caption">Se evalúa una vez cada terminal activa asignada, en la fecha final del filtro. Cumple si su primer ponche registrado es hasta las 7:15 a. m., inclusive; no requiere salida ni horario configurado. Naranja: entrada tardía. Rojo: sin ponche registrado. Hoy es provisional. Se utilizan las asignaciones actuales.</p>
            </section>
        </template>
        <DetalleAgenciaEncargado v-if="detalleSeleccionado" :url="detalleUrl" :agencia="detalleSeleccionado" :desde="desde" :hasta="hasta" :empresa="empresa" :ruta="ruta" @cerrar="detalleSeleccionado = null" />
    </div>
</template>

<style scoped>
.horario-tarde { color: #b45309; font-weight: 700; }
.horario-sin-ponche { color: #dc2626; font-weight: 700; }
.horario-detalle { min-width: 270px; max-height: 240px; overflow-y: auto; padding-left: 18px; }
.bi-encargados { display: grid; gap: 20px; }
.encargados-meta-modal { width: min(760px, calc(100vw - 40px)); max-height: 85vh; box-sizing: border-box; overflow: auto; border: 1px solid #d9e6ef; border-radius: 16px; padding: 24px; color: inherit; box-shadow: 0 24px 70px #142b4a30; }
.encargados-meta-modal::backdrop { background: #142b4a80; }
.encargados-meta-cerrar { border: 0; background: transparent; color: #63788e; font-size: 26px; cursor: pointer; }
.encargados-categorias { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.encargado-meta-card dl { display: grid; gap: 8px; margin: 16px 0 0; }
.encargado-meta-card dl > div { display: flex; justify-content: space-between; gap: 12px; font-size: 12px; }
.encargado-meta-card dt { font-weight: normal; }
.encargado-meta-card dd { margin: 0; font-weight: 700; text-align: right; }
.encargados-resumen { min-width: 1850px; }
.encargados-detalle { min-width: 1650px; margin-top: 18px; }
.encargados-resumen td, .encargados-detalle td { vertical-align: middle; white-space: nowrap; }
.encargados-detalle .agencia-identidad { min-width: 170px; max-width: 230px; white-space: normal; line-height: 1.5; }
.encargados-detalle .agencia-productos { padding-top: 8px; padding-bottom: 8px; }
.agencia-productos > div { display: flex; align-items: center; height: 36px; }
.agencia-productos > div + div { border-top: 1px solid #e9edf3; }
.encargados-checkbox { display: flex !important; align-items: center; align-self: center; }
.encargados-checkbox input { min-height: auto; }
.encargados-paginacion { display: flex; align-items: center; justify-content: flex-end; gap: 12px; margin-top: 16px; flex-wrap: wrap; }
.encargados-ver { color: #405189; background: #eef1ff; border: 1px solid #d8dff5; border-radius: 6px; padding: 7px 13px; font-weight: 600; }
input[type="search"] { max-width: 240px; }
@media (max-width: 760px) { .encargados-categorias { grid-template-columns: 1fr; } }
</style>
