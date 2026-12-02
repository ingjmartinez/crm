<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({ resultado: { type: Object, required: true } });
const buscar = ref('');
const buscarAgencia = ref('');
const soloIncumplidas = ref(!props.resultado.parcial);
const pagina = ref(1);
const moneda = (valor) => valor == null ? 'Sin base de gastos' : new Intl.NumberFormat('es-DO', { style: 'currency', currency: 'DOP' }).format(valor);
const porcentaje = (valor) => valor == null ? 'Sin evaluar' : `${valor.toFixed(1)}%`;
const encargados = computed(() => props.resultado.encargados.filter(fila => fila.nombre.toLocaleLowerCase('es').includes(buscar.value.trim().toLocaleLowerCase('es'))));
const agencias = computed(() => encargados.value.flatMap(encargado => encargado.terminales.map(terminal => ({ encargado, terminal, meta: terminal.rentabilidad })))
    .filter(fila => (!soloIncumplidas.value || fila.meta.diasIncumplidos > 0 || !fila.meta.baseCompleta)
        && `${fila.terminal.terminal} ${fila.terminal.nombre || ''}`.toLocaleLowerCase('es').includes(buscarAgencia.value.trim().toLocaleLowerCase('es')))
    .sort((a, b) => b.meta.diasIncumplidos - a.meta.diasIncumplidos || a.terminal.terminal.localeCompare(b.terminal.terminal, 'es', { numeric: true })));
const paginas = computed(() => Math.max(1, Math.ceil(agencias.value.length / 30)));
const visibles = computed(() => agencias.value.slice((pagina.value - 1) * 30, pagina.value * 30));
const sinGastos = computed(() => props.resultado.encargados.reduce((suma, encargado) => suma + encargado.rentabilidad.agenciasSinGastos, 0));
watch(agencias, () => { pagina.value = Math.min(pagina.value, paginas.value); });
watch([buscar, buscarAgencia, soloIncumplidas], () => { pagina.value = 1; });
</script>

<template>
    <div class="rentabilidad-encargados">
        <section class="bi-panel bi-table-panel">
            <div class="bi-title"><h2>EVALUACIÓN POR GASTOS FIJOS · PAGO {{ resultado.porcentajePago }}%</h2></div>
            <p class="bi-caption">{{ resultado.formula }}</p>
            <p class="bi-caption">Con pago de {{ resultado.porcentajePago }}%, la meta mensual es Gastos fijos ÷ {{ (1 - resultado.porcentajePago / 100).toFixed(2) }}.</p>
            <p v-if="resultado.distribucion" class="bi-caption">Reparto de la meta: Tradicional {{ resultado.distribucion.tradicional }}% · No tradicional {{ resultado.distribucion.no_tradicional }}%. Para cumplir un día, ambos productos deben alcanzar su cuota. El avance considera las cuotas cubiertas; el excedente de un producto no compensa al otro.</p>
            <p v-if="resultado.baseGastos" class="bi-caption">Base de gastos: {{ resultado.baseGastos.mes }} · {{ resultado.baseGastos.cierres.map(cierre => `${cierre.empresa} · revisión ${cierre.revision}`).join(' / ') }} · Cierre publicado.</p>
            <p v-else class="bi-period-error" role="status">No hay un cierre publicado común para las empresas consultadas. Publique la base de gastos en Cierre contable para evaluar las metas.</p>
            <p class="bi-caption">Se utiliza el último cierre publicado, incluido su R20 guardado. La base mensual se divide entre los días calendario del mes evaluado y se prorratea al período seleccionado.</p>
            <p v-if="sinGastos" class="bi-period-error" role="status">{{ sinGastos }} agencias sin una base publicada de gastos. Sus metas incompletas quedan sin evaluar.</p>
        </section>
        <section class="bi-panel bi-table-panel">
            <div class="bi-title"><h2>RENDIMIENTO POR ENCARGADO</h2><input v-model="buscar" type="search" placeholder="Buscar encargado" aria-label="Buscar encargado"></div>
            <div class="bi-table-scroll"><table>
                <thead><tr><th>Encargado</th><th>Agencias</th><th>Gastos fijos del cierre</th><th>Pago</th><th>Meta diaria</th><th>Meta del período</th><th>Tradicional</th><th>No tradicional</th><th>Venta conjunta</th><th>Avance</th><th>Faltante</th><th>Días cumplidos</th><th>Días incumplidos</th><th>Días sin datos</th><th>Días sin base de gastos</th></tr></thead>
                <tbody><tr v-for="encargado in encargados" :key="encargado.id">
                    <td>{{ encargado.nombre }}</td><td>{{ encargado.terminales.length }}</td><td>{{ moneda(encargado.rentabilidad.gastosFijos) }}</td><td>{{ resultado.porcentajePago }}%</td>
                    <td>{{ moneda(encargado.rentabilidad.metaDiaria) }}</td><td>{{ moneda(encargado.rentabilidad.metaPeriodo) }}</td>
                    <td v-for="producto in ['tradicional', 'no_tradicional']" :key="producto"><div class="producto-meta"><b>{{ moneda(encargado.ventas[producto]) }}</b><template v-if="encargado.rentabilidad.productos?.[producto]"><small>Cuota {{ encargado.rentabilidad.productos[producto].porcentaje }}%</small><small>Meta diaria: {{ moneda(encargado.rentabilidad.productos[producto].metaDiaria) }}</small><small>Meta período: {{ moneda(encargado.rentabilidad.productos[producto].metaPeriodo) }}</small><small>Faltante: {{ moneda(encargado.rentabilidad.productos[producto].faltante) }}</small><small v-if="encargado.rentabilidad.productos[producto].exigible">{{ encargado.rentabilidad.productos[producto].diasCumplidos }} días cumplidos · {{ encargado.rentabilidad.productos[producto].diasIncumplidos }} incumplidos</small><small v-else>Sin exigencia de venta</small></template></div></td><td>{{ moneda(encargado.total) }}</td>
                    <td>{{ porcentaje(encargado.rentabilidad.avanceMeta) }}</td><td>{{ moneda(encargado.rentabilidad.faltante) }}</td>
                    <td class="green">{{ encargado.rentabilidad.diasCumplidos }}</td><td class="red">{{ encargado.rentabilidad.diasIncumplidos }}</td><td>{{ encargado.rentabilidad.diasSinDatos }}</td><td>{{ encargado.rentabilidad.diasSinGastos }}</td>
                </tr><tr v-if="!encargados.length"><td colspan="15">No hay encargados para los filtros seleccionados.</td></tr></tbody>
            </table></div>
        </section>
        <section class="bi-panel bi-table-panel">
            <div class="bi-title"><h2>AGENCIAS QUE NO ALCANZAN SU META DIARIA</h2><span>{{ agencias.length }} agencias</span></div>
            <div class="bi-entry-filters"><label>Agencia o terminal<input v-model="buscarAgencia" type="search" placeholder="Buscar agencia o terminal"></label><label class="filtro-incumplidas"><input v-model="soloIncumplidas" type="checkbox">Solo agencias con incumplimientos o sin base de gastos</label></div>
            <div class="bi-table-scroll"><table>
                <thead><tr><th>Encargado</th><th>Terminal</th><th>Agencia</th><th>Gastos fijos del cierre</th><th>Pago</th><th>Meta diaria</th><th>Meta del período</th><th>Tradicional</th><th>No tradicional</th><th>Venta conjunta</th><th>Avance</th><th>Faltante</th><th>Días cumplidos</th><th>Días incumplidos</th><th>Días sin datos</th><th>Días sin base de gastos</th><th>Ver</th></tr></thead>
                <tbody><tr v-for="fila in visibles" :key="fila.encargado.id + ':' + fila.terminal.terminal">
                    <td>{{ fila.encargado.nombre }}</td><td><b>{{ fila.terminal.terminal }}</b></td><td>{{ fila.terminal.nombre }}</td>
                    <td>{{ moneda(fila.meta.gastosFijos) }}</td><td>{{ resultado.porcentajePago }}%</td><td>{{ moneda(fila.meta.metaDiaria) }}</td><td>{{ moneda(fila.meta.metaPeriodo) }}</td>
                    <td v-for="producto in ['tradicional', 'no_tradicional']" :key="producto"><div class="producto-meta"><b>{{ moneda(fila.terminal.ventas[producto]) }}</b><template v-if="fila.meta.productos?.[producto]"><small>Cuota {{ fila.meta.productos[producto].porcentaje }}%</small><small>Meta diaria: {{ moneda(fila.meta.productos[producto].metaDiaria) }}</small><small>Meta período: {{ moneda(fila.meta.productos[producto].metaPeriodo) }}</small><small>Faltante: {{ moneda(fila.meta.productos[producto].faltante) }}</small><small v-if="fila.meta.productos[producto].exigible">{{ fila.meta.productos[producto].diasCumplidos }} días cumplidos · {{ fila.meta.productos[producto].diasIncumplidos }} incumplidos</small><small v-else>Sin exigencia de venta</small></template></div></td><td>{{ moneda(fila.terminal.total) }}</td>
                    <td>{{ porcentaje(fila.meta.avanceMeta) }}</td><td>{{ moneda(fila.meta.faltante) }}</td><td class="green">{{ fila.meta.diasCumplidos }}</td><td class="red">{{ fila.meta.diasIncumplidos }}</td><td>{{ fila.meta.diasSinDatos }}</td><td>{{ fila.meta.diasSinGastos }}</td>
                    <td><button class="bi-primary" type="button" @click="$emit('ver', { ...fila.terminal, encargadoId: fila.encargado.id, encargadoNombre: fila.encargado.nombre, productoKey: '' })">Ver</button></td>
                </tr><tr v-if="!visibles.length"><td colspan="17">No hay agencias que coincidan con los filtros.</td></tr></tbody>
            </table></div>
            <div class="paginacion"><span>Página {{ pagina }} de {{ paginas }}</span><button class="bi-primary" type="button" :disabled="pagina <= 1" @click="pagina--">Anterior</button><button class="bi-primary" type="button" :disabled="pagina >= paginas" @click="pagina++">Siguiente</button></div>
            <p class="bi-caption">Gastos fijos muestra el total de los meses consultados, incluyendo R20. La meta del período toma únicamente los días seleccionados. Un día sin datos de ventas queda pendiente.</p>
        </section>
    </div>
</template>

<style scoped>
.rentabilidad-encargados { display: grid; gap: 20px; }
table { min-width: 1900px; }
td { white-space: nowrap; vertical-align: middle; }
.producto-meta { display: grid; gap: 4px; min-width: 220px; padding: 8px 0; line-height: 1.4; }
.producto-meta small { color: #63788e; }
.filtro-incumplidas { display: flex !important; align-items: center; align-self: center; gap: 8px; }
.filtro-incumplidas input { min-height: auto; }
.paginacion { display: flex; justify-content: flex-end; align-items: center; gap: 12px; margin-top: 16px; }
</style>
