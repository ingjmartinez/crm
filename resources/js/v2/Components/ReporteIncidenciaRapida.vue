<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ terminales: { type: Array, default: () => [] }, motivos: { type: Object, required: true },
    crearUrl: { type: String, required: true }, terminalInicial: { type: String, default: '' }, autoAbrir: Boolean });
const emit = defineEmits(['actividad']);
const normalizar = terminal => String(terminal ?? '').replace(/^0+/, '') || '0';
const inicial = props.terminales.find(terminal => props.terminalInicial && normalizar(terminal.terminal) === normalizar(props.terminalInicial));
const formulario = useForm({ agencia_id: inicial?.id || '', motivo: '', inicio_en: '', observacion: '', evidencia: null });
const dialogo = ref(null);
const titulo = ref(null);
const foto = ref(null);
const archivo = ref(null);
const abierto = ref(false);
const mensaje = ref('');
const busqueda = ref('');
const soloCero = ref(false);
const limite = ref(8);
const cambiarTerminal = ref(!inicial);
const otraHora = ref(false);
const errorArchivo = ref('');
const seleccionada = computed(() => props.terminales.find(terminal => String(terminal.id) === String(formulario.agencia_id)));
const candidatas = computed(() => props.terminales.filter(terminal => (!soloCero.value || terminal.venta === 0)
    && `${terminal.terminal} ${terminal.nombre} ${terminal.encargado}`.toLocaleLowerCase('es').includes(busqueda.value.trim().toLocaleLowerCase('es'))));
const visibles = computed(() => candidatas.value.slice(0, limite.value));
const iconos = { sin_internet: 'ri-wifi-off-line', sin_energia: 'ri-flashlight-line', equipo_averiado: 'ri-computer-line', local_cerrado: 'ri-store-2-line', otro: 'ri-more-line' };
const localAhora = () => {
    const fecha = new Date();
    return new Date(fecha.getTime() - fecha.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
};
const dinero = valor => valor === null ? 'Sin lectura' : new Intl.NumberFormat('es-DO', {style:'currency',currency:'DOP',maximumFractionDigits:0}).format(valor);
async function abrir() {
    mensaje.value = '';
    abierto.value = true;
    dialogo.value?.showModal();
    await nextTick();
    titulo.value?.focus();
}
function cerrar() {
    if (formulario.processing) return;
    dialogo.value?.close();
    abierto.value = false;
}
function elegir(terminal) {
    formulario.agencia_id = terminal.id;
    cambiarTerminal.value = false;
    formulario.clearErrors('agencia_id');
}
function adjuntar(evento) {
    const elegido = evento.target.files?.[0];
    if (!elegido) return;
    errorArchivo.value = '';
    if (elegido.size > 5 * 1024 * 1024) {
        errorArchivo.value = 'La foto o archivo supera 5 MB. Elija otro o envíe sin adjunto.';
        evento.target.value = '';
        return;
    }
    formulario.evidencia = elegido;
    formulario.clearErrors('evidencia');
}
function quitarArchivo() {
    formulario.evidencia = null;
    errorArchivo.value = '';
    if (foto.value) foto.value.value = '';
    if (archivo.value) archivo.value.value = '';
    formulario.clearErrors('evidencia');
}
function enviar() {
    if (formulario.processing || !seleccionada.value || !formulario.motivo || errorArchivo.value) return;
    formulario.transform(datos => {
        const envio = { ...datos };
        if (!otraHora.value) delete envio.inicio_en;
        return envio;
    }).post(props.crearUrl, { preserveScroll: true,
        onSuccess: () => {
            formulario.reset();
            cambiarTerminal.value = !formulario.agencia_id;
            otraHora.value = false;
            quitarArchivo();
            dialogo.value?.close();
            abierto.value = false;
            mensaje.value = 'Incidencia enviada. Monitoreo ya puede consultar el caso.';
        },
        onError: async () => { await nextTick(); dialogo.value?.querySelector('[role="alert"]')?.focus(); },
    });
}
watch([busqueda, soloCero], () => { limite.value = 8; });
watch(otraHora, valor => { if (valor && !formulario.inicio_en) formulario.inicio_en = localAhora(); });
watch(() => formulario.motivo, () => formulario.clearErrors('observacion', 'motivo'));
watch([abierto, () => formulario.isDirty, () => formulario.processing], () => emit('actividad', abierto.value || formulario.isDirty || formulario.processing));
onMounted(() => { if (props.autoAbrir && inicial) abrir(); });
</script>

<template>
    <section class="card reporte-acceso" aria-label="Reportar una incidencia">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div><h2 class="h5 mb-1">¿Hay un problema en una terminal?</h2><p class="text-muted mb-0">Selecciona la terminal, marca el motivo y envía a Monitoreo.</p></div>
            <button class="btn btn-primary reporte-abrir" type="button" :disabled="!terminales.length" aria-haspopup="dialog" @click="abrir"><i class="ri-add-circle-line" aria-hidden="true"></i> Reportar incidencia</button>
            <div v-if="mensaje" class="alert alert-success w-100 mb-0" role="status">{{ mensaje }}</div>
        </div>
    </section>
    <dialog ref="dialogo" class="reporte-dialogo" aria-labelledby="reporte-titulo" @cancel="formulario.processing ? $event.preventDefault() : (abierto = false)" @close="abierto = false">
        <form class="reporte-formulario" @submit.prevent="enviar">
            <header class="reporte-cabecera"><div><h2 id="reporte-titulo" ref="titulo" class="h5 mb-1" tabindex="-1">Reportar incidencia</h2><span class="text-muted small">Terminales disponibles para tu cuenta</span></div><button type="button" class="btn btn-light" :disabled="formulario.processing" @click="cerrar" aria-label="Cerrar reporte">Cerrar</button></header>
            <div class="reporte-cuerpo">
                <fieldset :disabled="formulario.processing" class="border-0 p-0 m-0">
                    <legend class="h6">1. Selecciona la terminal</legend>
                    <div v-if="seleccionada && !cambiarTerminal" class="reporte-seleccion">
                        <div><strong class="d-block">{{ seleccionada.terminal }} · {{ seleccionada.nombre }}</strong><small>{{ seleccionada.encargado }}</small></div>
                        <button type="button" class="btn btn-outline-primary" @click="cambiarTerminal = true">Cambiar</button>
                    </div>
                    <template v-else>
                        <label for="reporte-busqueda" class="form-label">Buscar por número o nombre</label><input id="reporte-busqueda" v-model="busqueda" class="form-control" type="search" inputmode="search" placeholder="Ej. 0012 o Centro" autocomplete="off">
                        <label class="reporte-check"><input v-model="soloCero" type="checkbox" class="form-check-input">Solo terminales con venta cero hoy</label>
                        <div class="reporte-terminales"><button v-for="terminal in visibles" :key="terminal.id" type="button" class="reporte-terminal" @click="elegir(terminal)"><span><strong>{{ terminal.terminal }}</strong><span class="d-block">{{ terminal.nombre }}</span></span><small :class="terminal.venta === 0 ? 'text-danger' : 'text-muted'">{{ dinero(terminal.venta) }}</small><i class="ri-arrow-right-s-line" aria-hidden="true"></i></button></div>
                        <p v-if="!candidatas.length" class="text-muted py-2">No hay terminales que coincidan.</p>
                        <button v-if="candidatas.length > limite" class="btn btn-outline-secondary w-100 mt-2" type="button" @click="limite += 8">Ver más terminales ({{ candidatas.length - limite }})</button>
                    </template>
                    <p v-if="formulario.errors.agencia_id" class="text-danger mt-2" role="alert" tabindex="-1">{{ formulario.errors.agencia_id }}</p>
                </fieldset>
                <fieldset v-if="seleccionada && !cambiarTerminal" :disabled="formulario.processing" class="border-0 p-0 mt-4">
                    <legend class="h6">2. ¿Qué ocurre?</legend>
                    <div class="reporte-motivos"><button v-for="(nombre,key) in motivos" :key="key" class="reporte-motivo" :class="{ elegido: formulario.motivo === key }" :aria-pressed="formulario.motivo === key" type="button" @click="formulario.motivo = key"><i :class="iconos[key]" aria-hidden="true"></i>{{ nombre }}</button></div>
                    <p v-if="formulario.errors.motivo" class="text-danger mt-2" role="alert" tabindex="-1">{{ formulario.errors.motivo }}</p>
                    <div class="reporte-inicio mt-3"><span class="text-muted">Se registrará con la hora de envío.</span><label class="reporte-check"><input v-model="otraHora" type="checkbox" class="form-check-input">Comenzó antes</label><template v-if="otraHora"><label for="reporte-inicio" class="form-label">Fecha y hora de inicio</label><input id="reporte-inicio" v-model="formulario.inicio_en" type="datetime-local" class="form-control" required></template><p v-if="formulario.errors.inicio_en" class="text-danger" role="alert" tabindex="-1">{{ formulario.errors.inicio_en }}</p></div>
                    <label for="reporte-nota" class="form-label mt-3">{{ formulario.motivo === 'otro' ? 'Describe el problema' : 'Añadir una nota (opcional)' }}</label><textarea id="reporte-nota" v-model="formulario.observacion" class="form-control" rows="2" maxlength="2000" :required="formulario.motivo === 'otro'" :minlength="formulario.motivo === 'otro' ? 10 : undefined" placeholder="Puedes escribir o usar el dictado de tu teclado"></textarea>
                    <p v-if="formulario.errors.observacion" class="text-danger" role="alert" tabindex="-1">{{ formulario.errors.observacion }}</p>
                    <p class="form-label mt-3 mb-2">Foto o archivo (opcional)</p>
                    <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-outline-primary" @click="foto.click()"><i class="ri-camera-line" aria-hidden="true"></i> Tomar foto</button><button type="button" class="btn btn-outline-secondary" @click="archivo.click()">Adjuntar archivo</button></div>
                    <input ref="foto" class="visually-hidden" tabindex="-1" aria-label="Tomar una foto de la incidencia" type="file" accept="image/jpeg,image/png" capture="environment" @change="adjuntar">
                    <input ref="archivo" class="visually-hidden" tabindex="-1" aria-label="Elegir foto o PDF" type="file" accept="image/jpeg,image/png,application/pdf" @change="adjuntar">
                    <small class="d-block text-muted mt-2">JPG, PNG o PDF, hasta 5 MB.</small>
                    <p v-if="formulario.evidencia" class="reporte-adjunto"><span>{{ formulario.evidencia.name }}</span><button type="button" class="btn btn-sm btn-light" @click="quitarArchivo">Quitar</button></p>
                    <p v-if="errorArchivo || formulario.errors.evidencia" class="text-danger mt-2" role="alert" tabindex="-1">{{ errorArchivo || formulario.errors.evidencia }} <button v-if="errorArchivo" type="button" class="btn btn-sm btn-light" @click="quitarArchivo">Enviar sin adjunto</button></p>
                </fieldset>
            </div>
            <footer class="reporte-pie">
                <progress v-if="formulario.progress" :value="formulario.progress.percentage" max="100" class="w-100" aria-label="Progreso de la carga">{{ formulario.progress.percentage }}%</progress>
                <button type="submit" class="btn btn-primary w-100" :disabled="formulario.processing || !seleccionada || cambiarTerminal || !formulario.motivo || Boolean(errorArchivo)">{{ formulario.processing ? (formulario.progress ? 'Subiendo… '+formulario.progress.percentage+'%' : 'Enviando…') : 'Enviar incidencia' }}</button>
            </footer>
        </form>
    </dialog>
</template>

<style scoped>
.reporte-abrir,.reporte-dialogo .btn,.reporte-check{min-height:48px}
.reporte-abrir{font-size:1rem;padding:12px 20px}
.reporte-dialogo{width:min(620px,calc(100% - 24px));max-width:100%;height:auto;max-height:90dvh;padding:0;border:0;border-radius:16px;color:var(--vz-body-color,#495057);background:var(--vz-body-bg,#fff);box-shadow:0 20px 70px #0003;overflow:hidden}
.reporte-dialogo::backdrop{background:#14213c99}
.reporte-dialogo[open]{display:flex}
.reporte-formulario{display:flex;flex-direction:column;min-width:0;width:100%;max-height:90dvh;margin:0}
.reporte-cabecera{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:16px 20px;border-bottom:1px solid var(--vz-border-color,#e9ebec);flex-shrink:0}
.reporte-cuerpo{padding:20px;overflow:auto;overscroll-behavior:contain;min-height:0}
.reporte-pie{padding:12px 20px max(12px,env(safe-area-inset-bottom));border-top:1px solid var(--vz-border-color,#e9ebec);flex-shrink:0;background:var(--vz-body-bg,#fff)}
.reporte-seleccion{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px;border:1px solid var(--vz-primary,#405189);border-radius:10px}
.reporte-check{display:flex;gap:10px;align-items:center;padding:10px 0;cursor:pointer;margin:0}
.reporte-check input{margin:0;flex-shrink:0}
.reporte-terminales{display:grid;gap:8px}
.reporte-terminal{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px;text-align:left;min-height:64px;background:transparent;color:inherit;border:1px solid var(--vz-border-color,#e9ebec);border-radius:10px}
.reporte-terminal>span{flex:1;min-width:0;overflow-wrap:anywhere}
.reporte-motivos{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.reporte-motivo{min-height:74px;border:1px solid var(--vz-border-color,#e9ebec);border-radius:10px;background:transparent;color:inherit;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;padding:10px;text-align:center}
.reporte-motivo i{font-size:22px}
.reporte-motivo.elegido{border:2px solid var(--vz-primary,#405189);background:var(--vz-primary-bg-subtle,#edf0fa);font-weight:700}
.reporte-dialogo input,.reporte-dialogo textarea{font-size:16px}
.reporte-adjunto{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:8px 0}
.reporte-adjunto>span{overflow-wrap:anywhere;min-width:0}
@media(max-width:575px){
.reporte-abrir{width:100%}
.reporte-dialogo{width:100%;height:100dvh;max-height:100dvh;margin:0;border-radius:0}
.reporte-formulario{height:100%;max-height:100dvh}
.reporte-cabecera,.reporte-cuerpo{padding:16px}
.reporte-pie{padding:12px 16px max(12px,env(safe-area-inset-bottom))}
}
</style>
