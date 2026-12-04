export async function guardarUsuarioEncargado(select) {
    if (select.disabled) return;
    const anterior = select.dataset.usuarioActual || '';
    const elegido = select.value;
    if (anterior === elegido) return;
    const estado = select.closest('td').querySelector('.encargado-usuario-estado');
    select.disabled = true;
    estado.className = 'encargado-usuario-estado small d-block mt-1 text-muted';
    estado.textContent = 'Guardando…';
    try {
        const respuesta = await fetch(select.dataset.url, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({
                user_id: elegido ? Number(elegido) : null,
                empleado_id: Number(select.dataset.empleadoId),
                usuario_anterior_id: anterior ? Number(anterior) : null,
            }),
        });
        const datos = await respuesta.json().catch(() => ({}));
        if (!respuesta.ok) {
            const mensajes = {
                401: 'La sesión venció. Recargue la pantalla.',
                403: 'No tiene permiso para vincular cuentas.',
                404: 'No se encontró el encargado o la ruta de guardado. Recargue la pantalla.',
                405: 'La ruta de guardado no está actualizada en el servidor.',
                419: 'La sesión venció. Recargue la pantalla.',
            };
            throw new Error(Object.values(datos.errors || {}).flat().join(' ')
                || mensajes[respuesta.status] || 'No se pudo guardar la cuenta (HTTP ' + respuesta.status + '). Revise el registro del servidor.');
        }
        if (!Object.prototype.hasOwnProperty.call(datos, 'user_id')) {
            throw new Error('No se recibió confirmación del guardado. Recargue la pantalla y verifique la cuenta.');
        }
        const guardado = datos.user_id == null ? '' : String(datos.user_id);
        select.value = guardado;
        select.dataset.usuarioActual = guardado;
        document.querySelectorAll('.encargado-usuario-select').forEach(otro => {
            Array.from(otro.options).forEach(opcion => {
                if (opcion.value === anterior && opcion.dataset.empleadoVinculado === select.dataset.empleadoId) {
                    opcion.dataset.empleadoVinculado = '';
                }
                if (guardado && opcion.value === guardado) opcion.dataset.empleadoVinculado = select.dataset.empleadoId;
                const ajeno = opcion.dataset.empleadoVinculado && opcion.dataset.empleadoVinculado !== otro.dataset.empleadoId;
                if (opcion.dataset.usuarioLabel) opcion.textContent = opcion.dataset.usuarioLabel + (ajeno ? ' · Ya vinculado' : '');
                opcion.disabled = Boolean(opcion.value && (ajeno || otro.dataset.empleadoActivo === '0') && opcion.value !== otro.value);
            });
        });
        estado.className = 'encargado-usuario-estado small d-block mt-1 text-success';
        estado.textContent = datos.mensaje || 'Guardado';
    } catch (fallo) {
        select.value = anterior;
        estado.className = 'encargado-usuario-estado small d-block mt-1 text-danger';
        estado.textContent = fallo instanceof TypeError ? 'No se pudo conectar. Intente nuevamente.' : fallo.message;
    } finally {
        select.disabled = select.dataset.empleadoActivo === '0' && !select.dataset.usuarioActual;
    }
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.encargado-usuario-select').forEach(select => {
            select.addEventListener('change', () => guardarUsuarioEncargado(select));
        });
    });
}
