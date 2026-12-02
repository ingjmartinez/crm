<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({cuentas:Array, usuarioInicial:[Number,String], vinculos:Object, historial:Array,
    buscarUrl:String, guardarUrl:String, desvincularUrl:String, usuariosUrl:String, incidenciasUrl:String, mensaje:String});
const buscar = ref('');
const resultados = ref([]);
const empleado = ref(null);
const cargando = ref(false);
const error = ref('');
const form = useForm({user_id:props.usuarioInicial || '',empleado_id:'',confirmado:false,habilitar_incidencias:false});
const retiro = useForm({user_id:'',empleado_id:'',confirmado:false,motivo:''});
const cuenta = computed(() => props.cuentas.find(fila => String(fila.id) === String(form.user_id)));
const conflicto = computed(() => Boolean(empleado.value && cuenta.value && (
    (empleado.value.cuentaActual && String(empleado.value.cuentaActual.id) !== String(cuenta.value.id))
    || (cuenta.value.vinculo_empleado && String(cuenta.value.vinculo_empleado.empleado_id) !== String(empleado.value.id)))));
const empresa = codigo => ({168:'Grupo Joselito',169:'Negosur'}[codigo] || codigo);
const fecha = valor => new Date(valor).toLocaleString('es-DO');
let temporizador, solicitud;
async function consultar() {
    solicitud?.abort();
    const actual = new AbortController();
    solicitud = actual;
    cargando.value = true;
    error.value = '';
    try {
        const params = new URLSearchParams({q:buscar.value.trim()});
        const respuesta = await fetch(`${props.buscarUrl}?${params}`,{headers:{Accept:'application/json'},credentials:'same-origin',signal:actual.signal});
        const datos = await respuesta.json();
        if (!respuesta.ok) throw new Error(Object.values(datos.errors || {}).flat().join(' ') || 'No se pudo consultar la maestra.');
        if (solicitud === actual) resultados.value = datos.empleados;
    } catch(fallo) {
        if (fallo.name !== 'AbortError' && solicitud === actual) error.value = fallo.message;
    } finally {
        if (solicitud === actual) { cargando.value = false; solicitud = null; }
    }
}
function seleccionar(fila) {
    empleado.value = fila;
    form.empleado_id = fila.id;
    form.confirmado = false;
    form.habilitar_incidencias = false;
    form.clearErrors();
}
function guardar() {
    if (form.processing || !empleado.value || !cuenta.value || conflicto.value) return;
    form.post(props.guardarUrl,{preserveScroll:true,onSuccess:()=>{
        form.reset('confirmado','habilitar_incidencias');
        empleado.value = null;
        resultados.value = [];
        buscar.value = '';
    }});
}
function prepararRetiro(fila) {
    retiro.reset();
    retiro.user_id = fila.user_id;
    retiro.empleado_id = fila.empleado_id;
}
function desvincular() {
    retiro.delete(props.desvincularUrl,{preserveScroll:true,onSuccess:()=>retiro.reset()});
}
watch(buscar, valor => {
    clearTimeout(temporizador);
    solicitud?.abort();
    solicitud = null;
    cargando.value = false;
    resultados.value = [];
    error.value = '';
    if (valor.trim().length >= 2) temporizador = setTimeout(consultar,300);
});
watch(() => form.user_id, () => { form.confirmado = false; form.clearErrors(); });
onUnmounted(() => { clearTimeout(temporizador); solicitud?.abort(); solicitud = null; });
</script>

<template>
    <Head title="Vincular usuarios con empleados" />
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4"><div><h1 class="h3 mb-1">Vincular usuarios con empleados</h1><p class="text-muted mb-0">Una cuenta existente por empleado de la maestra</p></div><a :href="usuariosUrl" class="btn btn-outline-secondary">Volver a Usuarios</a></div>
    <div v-if="mensaje" class="alert alert-success" role="status">{{ mensaje }}</div>
    <div class="row g-4">
        <div class="col-lg-6"><section class="card h-100"><div class="card-header"><h2 class="h5 mb-0">1. Buscar al empleado</h2></div><div class="card-body">
            <label for="empleado-buscar" class="form-label">Nombre, cédula o código de empleado</label><input id="empleado-buscar" v-model="buscar" class="form-control" type="search" autocomplete="off" placeholder="Escribe al menos dos caracteres">
            <p v-if="cargando" class="text-muted mt-3" role="status">Buscando en la maestra…</p><p v-if="error" class="text-danger mt-3" role="alert">{{ error }}</p>
            <p v-if="buscar.trim().length >= 2 && !cargando && !error && !resultados.length" class="text-muted mt-3">No se encontraron empleados activos.</p>
            <div class="empleados-resultados mt-3"><button v-for="fila in resultados" :key="fila.id" type="button" class="empleado-opcion" :class="{elegido:empleado?.id === fila.id}" :aria-pressed="empleado?.id === fila.id" @click="seleccionar(fila)">
                <strong>{{ fila.nombre }}</strong><span>{{ empresa(fila.empresa) }} · Código {{ fila.codigo }} · ID {{ fila.id }}</span>
                <small>{{ fila.cedula || 'Sin cédula registrada' }}</small>
                <small v-if="fila.encargado" class="text-primary">Encargado · {{ fila.encargado.terminales }} terminales activas</small><small v-else class="text-muted">Sin registro como encargado</small>
                <small v-if="fila.cuentaActual" class="text-warning">Cuenta vinculada: {{ fila.cuentaActual.email }}</small>
            </button></div><p v-if="resultados.length === 20" class="text-muted small mt-3">Se muestran las primeras 20 coincidencias. Afina la búsqueda para ver otras.</p>
        </div></section></div>
        <div class="col-lg-6"><section class="card h-100"><div class="card-header"><h2 class="h5 mb-0">2. Confirmar la cuenta existente</h2></div><form class="card-body" @submit.prevent="guardar">
            <div v-if="empleado" class="alert alert-info"><strong>{{ empleado.nombre }}</strong><p class="mb-0">{{ empresa(empleado.empresa) }} · Código {{ empleado.codigo }} · ID interno {{ empleado.id }}</p><p class="mb-0">{{ empleado.encargado ? empleado.encargado.terminales+' terminales activas detectadas para su encargado.' : 'Esta vinculación será general. Actualmente no tiene un registro como encargado.' }}</p></div>
            <p v-else class="text-muted">Selecciona un empleado para revisar la cuenta que le corresponde.</p>
            <label for="empleado-cuenta" class="form-label">Cuenta del sistema</label><select id="empleado-cuenta" v-model="form.user_id" class="form-select mb-3" required><option value="">Seleccione una cuenta ya creada</option><option v-for="usuario in cuentas" :key="usuario.id" :value="usuario.id">{{ usuario.name }} · {{ usuario.email }}{{ usuario.vinculo_empleado ? ' · Ya vinculada' : '' }}</option></select>
            <div v-if="empleado?.sugerencias?.length" class="mb-3"><p class="small text-muted mb-2">Coincidencias por correo para revisar:</p><button v-for="sugerencia in empleado.sugerencias" :key="sugerencia.id" type="button" class="btn btn-sm btn-outline-primary me-2 mb-2" @click="form.user_id = sugerencia.id">{{ sugerencia.email }}</button></div>
            <p v-if="cuenta?.vinculo_empleado" class="text-muted">Vinculación actual: {{ cuenta.vinculo_empleado.empleado?.nombres }} {{ cuenta.vinculo_empleado.empleado?.apellidos }} · {{ empresa(cuenta.vinculo_empleado.empleado?.companyid) }} · Código {{ cuenta.vinculo_empleado.empleado?.empleadoid }}</p>
            <p v-if="conflicto" class="alert alert-warning" role="alert">La cuenta o el empleado ya tienen otra vinculación. Revisa la tabla y desvincula primero si necesitas corregirla.</p>
            <label v-if="empleado?.encargado" class="vinculo-check"><input v-model="form.habilitar_incidencias" type="checkbox" class="form-check-input">Habilitar consulta y reporte de incidencias de sus terminales</label>
            <label class="vinculo-check"><input v-model="form.confirmado" type="checkbox" class="form-check-input" required>Confirmo que esta cuenta pertenece al empleado seleccionado</label>
            <div v-for="(fallo,campo) in form.errors" :key="campo" class="text-danger mb-2" role="alert">{{ fallo }}</div>
            <button class="btn btn-primary mt-3" :disabled="form.processing || !empleado || !cuenta || conflicto">{{ form.processing ? 'Guardando…' : 'Vincular cuenta con empleado' }}</button>
            <p class="text-muted small mt-3 mb-0">Se conservan la contraseña, los roles y el historial. La habilitación opcional añade consulta y reporte de incidencias. Monitoreo mantiene los permisos generales que ya tenga.</p>
        </form></section></div>
    </div>
    <section class="card mt-4"><div class="card-header d-flex justify-content-between flex-wrap gap-2"><h2 class="h5 mb-0">Vinculaciones actuales</h2><Link :href="incidenciasUrl">Ir a incidencias</Link></div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Cuenta</th><th>Empleado</th><th>Empresa / código</th><th></th></tr></thead><tbody><tr v-for="fila in vinculos.data" :key="fila.id"><td>{{ fila.usuario?.name }}<small class="d-block text-muted">{{ fila.usuario?.email }}</small></td><td>{{ fila.empleado?.nombres }} {{ fila.empleado?.apellidos }}</td><td>{{ empresa(fila.empleado?.companyid) }} · {{ fila.empleado?.empleadoid }}</td><td><button type="button" class="btn btn-sm btn-outline-danger" @click="prepararRetiro(fila)">Desvincular</button></td></tr><tr v-if="!vinculos.data.length"><td colspan="4" class="text-center text-muted py-4">Todavía no hay cuentas vinculadas.</td></tr></tbody></table></div>
        <nav v-if="vinculos.last_page > 1" class="card-body d-flex justify-content-between"><Link v-if="vinculos.prev_page_url" :href="vinculos.prev_page_url" preserve-scroll>Anterior</Link><span>{{ vinculos.current_page }} / {{ vinculos.last_page }}</span><Link v-if="vinculos.next_page_url" :href="vinculos.next_page_url" preserve-scroll>Siguiente</Link></nav>
    </section>
    <form v-if="retiro.user_id" class="card card-body border-danger" @submit.prevent="desvincular"><h2 class="h5">Confirmar desvinculación</h2><p>Cuenta: {{ cuentas.find(fila => fila.id === retiro.user_id)?.email }}. La cuenta y los casos registrados se conservarán; su acceso a terminales dependerá de sus permisos y de la vinculación vigente.</p><label for="retiro-motivo" class="form-label">Motivo</label><textarea id="retiro-motivo" v-model="retiro.motivo" class="form-control mb-3" rows="2" minlength="10" maxlength="1000" required></textarea><label class="vinculo-check"><input v-model="retiro.confirmado" type="checkbox" class="form-check-input" required>Confirmo que deseo retirar esta vinculación</label><p v-for="(fallo,campo) in retiro.errors" :key="campo" class="text-danger" role="alert">{{ fallo }}</p><div class="d-flex gap-2 mt-2"><button class="btn btn-danger" :disabled="retiro.processing">Desvincular</button><button class="btn btn-light" type="button" :disabled="retiro.processing" @click="retiro.reset()">Cancelar</button></div></form>
    <section class="card"><div class="card-header"><h2 class="h5 mb-0">Últimos cambios</h2></div><div class="card-body"><ul class="list-unstyled mb-0"><li v-for="evento in historial" :key="evento.id" class="border-bottom py-3"><strong>{{ evento.usuario_nombre }} ↔ {{ evento.empleado_nombre }}</strong><span class="d-block">{{ empresa(evento.empresa) }} · Código {{ evento.codigo_empleado }} · {{ evento.accion }}</span><small class="text-muted">{{ fecha(evento.created_at) }} · {{ evento.actor_nombre }}</small><p class="mb-0">{{ evento.motivo }}</p></li></ul><p v-if="!historial.length" class="text-muted mb-0">Sin cambios registrados.</p></div></section>
</template>

<style scoped>
.empleados-resultados{display:grid;gap:10px}
.empleado-opcion{display:flex;flex-direction:column;gap:4px;text-align:left;padding:12px;border:1px solid var(--vz-border-color,#e9ebec);border-radius:10px;background:transparent;color:inherit;overflow-wrap:anywhere}
.empleado-opcion.elegido{border:2px solid var(--vz-primary,#405189)}
.vinculo-check{display:flex;gap:10px;align-items:flex-start;min-height:48px;margin:10px 0}
.vinculo-check input{flex-shrink:0;margin-top:3px}
@media(max-width:767px){input,select,textarea{font-size:16px}.btn{min-height:48px}}
</style>
