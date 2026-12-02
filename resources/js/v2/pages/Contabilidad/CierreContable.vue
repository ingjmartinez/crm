<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({ disponible: Boolean, cierres: Object, seleccionado: Object, detalles: Object,
    anterior: Object, retiradas: Array, crearUrl: String, indiceUrl: String, contabilidadUrl: String, mesMaximo: String, mensaje: String });
const form = useForm({ empresa: '168', mes: props.mesMaximo, motivo: '', confirmado: false });
const publicacion = useForm({ confirmado: false });
const buscar = ref('');
const dinero = valor => new Intl.NumberFormat('es-DO', { style: 'currency', currency: 'DOP' }).format(Number(valor ?? 0));
const empresa = codigo => codigo === '168' ? 'Grupo Joselito' : 'Negosur';
const etiquetas = { pendiente: 'Calculando', preparado: 'Listo para revisar', publicado: 'Publicado en BI', fallido: 'Requiere atención' };
const variantes = { pendiente: 'info', preparado: 'warning', publicado: 'success', fallido: 'danger' };
const filas = computed(() => (props.detalles?.data ?? []).filter(fila => `${fila.terminal} ${fila.nombre}`.toLocaleLowerCase('es').includes(buscar.value.toLocaleLowerCase('es'))));
const pendientes = computed(() => props.seleccionado?.estado === 'pendiente' || props.cierres?.data?.some(cierre => cierre.estado === 'pendiente'));
const fecha = valor => valor ? new Date(valor).toLocaleString('es-DO') : '—';
function preparar() { form.post(props.crearUrl, { preserveScroll: true, onSuccess: () => { form.reset('confirmado', 'motivo'); } }); }
function publicar() { publicacion.post(props.seleccionado.publicarUrl, { preserveScroll: true, onSuccess: () => publicacion.reset() }); }
watch(() => props.seleccionado?.id, () => { publicacion.reset(); buscar.value = ''; });
let temporizador;
let actualizando = false;
onMounted(() => { temporizador = window.setInterval(() => {
    if (!pendientes.value || actualizando || document.hidden || form.processing || publicacion.processing) return;
    actualizando = true;
    router.reload({ only: ['cierres', 'seleccionado', 'detalles', 'anterior', 'retiradas', 'mensaje'], onFinish: () => { actualizando = false; } });
}, 5000); });
onUnmounted(() => window.clearInterval(temporizador));
</script>

<template>
    <Head title="Cierre contable" />
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div><span class="text-primary text-uppercase small fw-semibold">Contabilidad · Base de gastos para BI</span><h1 class="mt-2 mb-2">Cierre contable</h1><p class="text-muted mb-0">Confirma el mes completo, revisa los gastos por terminal y publica una base estable para Encargados.</p></div>
        <a :href="contabilidadUrl" class="btn btn-outline-secondary">Volver a Contabilidad</a>
    </div>
    <div v-if="!disponible" class="alert alert-warning" role="alert">Falta instalar las tablas de cierre contable. Solicita ejecutar las migraciones antes de preparar un cierre.</div>
    <div v-if="mensaje" class="alert alert-success" role="status">{{ mensaje }}</div>
    <div class="row g-4">
        <div class="col-xl-4">
            <section class="card"><div class="card-header"><h2 class="h5 mb-1">Preparar cierre o revisión</h2><p class="text-muted small mb-0">Cada cálculo conserva la versión anterior.</p></div>
                <form class="card-body" @submit.prevent="preparar">
                    <label for="cierre-empresa" class="form-label">Empresa</label>
                    <select id="cierre-empresa" v-model="form.empresa" class="form-select mb-1"><option value="168">168 · Grupo Joselito</option><option value="169">169 · Negosur</option></select>
                    <p v-if="form.errors.empresa" class="text-danger small" role="alert">{{ form.errors.empresa }}</p>
                    <label for="cierre-mes" class="form-label mt-3">Mes cerrado</label>
                    <input id="cierre-mes" v-model="form.mes" type="month" :max="mesMaximo" required class="form-control">
                    <p v-if="form.errors.mes" class="text-danger small" role="alert">{{ form.errors.mes }}</p>
                    <label for="cierre-motivo" class="form-label mt-3">Motivo del cierre o de la revisión</label>
                    <textarea id="cierre-motivo" v-model="form.motivo" required minlength="5" maxlength="1000" rows="3" class="form-control" placeholder="Cierre del mes / actualización de clasificaciones"></textarea>
                    <p v-if="form.errors.motivo" class="text-danger small" role="alert">{{ form.errors.motivo }}</p>
                    <div class="form-check mt-4"><input id="cierre-confirmar" v-model="form.confirmado" type="checkbox" class="form-check-input" required><label for="cierre-confirmar" class="form-check-label">Confirmo que se sincronizó el mes completo de esta empresa y que sus movimientos y clasificaciones están revisados.</label></div>
                    <p v-if="form.errors.confirmado" class="text-danger small" role="alert">{{ form.errors.confirmado }}</p>
                    <UiButton type="submit" variant="primary" class="w-100 mt-4" :disabled="form.processing || !disponible">{{ form.processing ? 'Preparando…' : 'Confirmar mes y calcular' }}</UiButton>
                    <p class="small text-muted mt-3 mb-0">Se parte de las terminales activas de la empresa y se cruzan con el id_viejo de sus centros de costo. Se excluyen los gastos de centros sin ese cruce. Si una terminal activa no tiene centro asociado, se mostrará un aviso para corregirla. El gasto fijo se calcula con débito menos crédito e incluye el R20 guardado al calcular.</p>
                </form>
            </section>
        </div>
        <div class="col-xl-8">
            <section class="card"><div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Historial de cierres</h2><Link :href="indiceUrl" class="btn btn-sm btn-soft-primary">Ver historial</Link></div>
                <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Mes</th><th>Empresa</th><th>Revisión</th><th>Estado</th><th>Total base</th><th></th></tr></thead>
                    <tbody><tr v-for="cierre in cierres?.data ?? []" :key="cierre.id" :class="{'table-active': seleccionado?.id === cierre.id}"><td class="fw-semibold">{{ cierre.mes.slice(0, 7) }}</td><td>{{ empresa(cierre.company_id) }}</td><td>{{ cierre.revision }}</td><td><UiBadge :variant="variantes[cierre.estado]">{{ etiquetas[cierre.estado] }}</UiBadge></td><td>{{ cierre.calculado_en ? dinero(cierre.total) : 'Pendiente' }}</td><td><Link :href="cierre.url" class="btn btn-sm btn-outline-primary">Revisar</Link></td></tr>
                    <tr v-if="!cierres?.data?.length"><td colspan="6" class="text-center text-muted py-5">Aún no hay cierres. Confirma un mes completo para preparar la primera base de gastos.</td></tr></tbody></table></div>
                <nav v-if="cierres?.last_page > 1" aria-label="Páginas de cierres" class="d-flex justify-content-between p-3"><Link v-if="cierres.prev_page_url" :href="cierres.prev_page_url">Anterior</Link><span>Página {{ cierres.current_page }} de {{ cierres.last_page }}</span><Link v-if="cierres.next_page_url" :href="cierres.next_page_url">Siguiente</Link></nav>
            </section>
            <div class="alert alert-info"><strong>Qué base utiliza BI</strong><p class="mb-0 mt-1">La última revisión publicada del mes cerrado más reciente. Al consultar ambas empresas, deben tener un mes publicado en común. Un cálculo en curso o fallido nunca reemplaza una base publicada.</p></div>
        </div>
    </div>
    <section v-if="seleccionado" class="card mt-2" aria-labelledby="cierre-detalle-titulo">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2"><div><h2 id="cierre-detalle-titulo" class="h5 mb-1">{{ empresa(seleccionado.company_id) }} · {{ seleccionado.mes.slice(0, 7) }} · Revisión {{ seleccionado.revision }}</h2><p class="text-muted mb-0">{{ seleccionado.motivo }}</p></div><UiBadge :variant="variantes[seleccionado.estado]">{{ etiquetas[seleccionado.estado] }}</UiBadge></div>
        <div class="card-body">
            <div v-if="seleccionado.estado === 'pendiente'" class="alert alert-info" role="status">Calculando en segundo plano. Esta pantalla se actualiza automáticamente; puedes salir y regresar. Si el cálculo no avanza, solicita revisar el proceso de cálculos del servidor.</div>
            <div v-if="seleccionado.error" class="alert alert-danger" role="alert">{{ seleccionado.error }}<p class="mb-0 mt-2">Corrige la información y prepara una nueva revisión.</p></div>
            <template v-if="seleccionado.calculado_en">
                <div class="row g-3 mb-4"><div class="col-md-3"><div class="border rounded p-3"><span class="text-muted">Total base mensual</span><strong class="d-block fs-4 mt-1">{{ dinero(seleccionado.total) }}</strong></div></div><div class="col-md-3"><div class="border rounded p-3"><span class="text-muted">Terminales</span><strong class="d-block fs-4 mt-1">{{ seleccionado.terminales }}</strong></div></div><div class="col-md-3"><div class="border rounded p-3"><span class="text-muted">R20 por terminal</span><strong class="d-block fs-4 mt-1">{{ dinero(seleccionado.r20) }}</strong></div></div><div class="col-md-3"><div class="border rounded p-3"><span class="text-muted">Movimientos del mes</span><strong class="d-block fs-4 mt-1">{{ seleccionado.movimientos }}</strong></div></div></div>
                <p v-if="anterior" class="alert alert-warning">Comparado con la revisión publicada {{ anterior.revision }}: {{ anterior.terminales }} → {{ seleccionado.terminales }} terminales. Diferencia total: <strong>{{ dinero(Number(seleccionado.total) - Number(anterior.total)) }}</strong>.</p>
                <details v-if="retiradas?.length" class="alert alert-warning"><summary>{{ retiradas.length }} terminales de la revisión anterior ya no forman parte de esta base</summary><ul class="mt-2 mb-0"><li v-for="fila in retiradas" :key="fila.terminal">{{ fila.terminal }} · {{ fila.nombre }} · Base anterior: {{ dinero(fila.total) }}</li></ul></details>
                <label for="cierre-buscar" class="form-label">Buscar en esta página de terminales</label><input id="cierre-buscar" v-model="buscar" class="form-control mb-3" type="search" placeholder="Terminal o nombre">
                <div class="table-responsive"><table class="table align-middle"><thead class="table-light"><tr><th>Terminal</th><th>Centro de costo</th><th>Nombre</th><th>Gasto fijo</th><th>R20</th><th>Total base</th><th v-if="anterior">Anterior</th><th v-if="anterior">Diferencia</th></tr></thead><tbody><tr v-for="fila in filas" :key="fila.id"><td class="fw-semibold">{{ fila.terminal }}</td><td>{{ fila.centros.join(', ') }}</td><td>{{ fila.nombre }}</td><td>{{ dinero(fila.gasto_fijo) }}</td><td>{{ dinero(fila.r20) }}</td><td class="text-primary fw-semibold">{{ dinero(fila.total) }}</td><td v-if="anterior">{{ fila.anterior === null ? 'Nueva terminal' : dinero(fila.anterior) }}</td><td v-if="anterior">{{ dinero(fila.diferencia) }}</td></tr><tr v-if="!filas.length"><td colspan="8" class="text-center text-muted py-4">No hay terminales que coincidan.</td></tr></tbody></table></div>
                <nav v-if="detalles?.last_page > 1" aria-label="Páginas de terminales" class="d-flex justify-content-between"><Link v-if="detalles.prev_page_url" :href="detalles.prev_page_url" preserve-scroll>Anterior</Link><span>Página {{ detalles.current_page }} de {{ detalles.last_page }}</span><Link v-if="detalles.next_page_url" :href="detalles.next_page_url" preserve-scroll>Siguiente</Link></nav>
                <p class="text-muted small mt-3">Calculado: {{ fecha(seleccionado.calculado_en) }} · Publicado: {{ fecha(seleccionado.publicado_en) }} · Responsable del cierre: {{ seleccionado.creador?.name || 'Usuario no disponible' }}<template v-if="seleccionado.publicador"> · Publicado por: {{ seleccionado.publicador.name }}</template></p>
                <form v-if="seleccionado.estado === 'preparado'" class="border-top pt-4 mt-4" @submit.prevent="publicar"><div class="form-check"><input id="cierre-publicar" v-model="publicacion.confirmado" type="checkbox" class="form-check-input" required><label for="cierre-publicar" class="form-check-label">Revisé los importes y confirmo publicar esta revisión como base disponible para BI.</label></div><p v-if="publicacion.errors.confirmado" class="text-danger" role="alert">{{ publicacion.errors.confirmado }}</p><UiButton variant="success" type="submit" class="mt-3" :disabled="publicacion.processing">{{ publicacion.processing ? 'Publicando…' : 'Publicar cierre para BI' }}</UiButton></form>
            </template>
        </div>
    </section>
</template>
