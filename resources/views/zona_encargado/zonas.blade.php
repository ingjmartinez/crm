<div class="row" id="crear-zona">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0">{{ $zonaEdicion ? 'Editar zona' : 'Crear zona' }}</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ $zonaEdicion ? route('zona-encargados.zonas.update', $zonaEdicion) : route('zona-encargados.zonas.store') }}" class="row g-3">
                    @csrf
                    @if ($zonaEdicion)
                        @method('PUT')
                    @endif
                    <div class="col-md-5">
                        <label for="zona_nombre" class="form-label">Nombre de la zona</label>
                        <input id="zona_nombre" name="zona_nombre" class="form-control text-uppercase @error('zona_nombre') is-invalid @enderror"
                            value="{{ old('zona_nombre', $zonaEdicion?->nombre) }}" maxlength="100" required placeholder="EJ.: ZONA NORTE">
                        @error('zona_nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-5">
                        <label for="zona_encargado_id" class="form-label">Encargado de la zona</label>
                        <select id="zona_encargado_id" name="zona_encargado_id" class="form-select @error('zona_encargado_id') is-invalid @enderror">
                            <option value="" data-terminales="[]">Sin encargado</option>
                            @foreach ($encargadosZona as $encargadoZona)
                                <option value="{{ $encargadoZona->id }}"
                                    data-terminales="{{ $encargadoZona->agencias->map(fn ($agencia) => ['terminal' => $agencia->terminal, 'nombre' => $agencia->nombre_agencia ?: $agencia->agencia])->values()->toJson() }}"
                                    @selected((string) old('zona_encargado_id', $zonaEdicion?->zona_encargado_id) === (string) $encargadoZona->id)>
                                    {{ trim($encargadoZona->nombre.' '.$encargadoZona->apellido) }} — {{ $encargadoZona->agencias->count() }} terminales
                                </option>
                            @endforeach
                        </select>
                        @error('zona_encargado_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-2 d-flex align-items-end gap-2">
                        <button class="btn btn-primary" type="submit">{{ $zonaEdicion ? 'Actualizar' : 'Crear zona' }}</button>
                        @if ($zonaEdicion)
                            <a class="btn btn-light" href="{{ route('zona-encargados.index') }}#crear-zona">Cancelar</a>
                        @endif
                    </div>
                    <div class="col-12">
                        <div class="bg-light rounded p-3">
                            <div class="fw-semibold">Terminales de la zona: <span id="zona_terminales_total">0</span></div>
                            <div class="small text-muted mb-2">Se cargan todas las terminales del encargado seleccionado y se actualizan cuando cambian sus asignaciones.</div>
                            <div id="zona_terminales_preview" class="d-flex flex-wrap gap-2" aria-live="polite"></div>
                        </div>
                    </div>
                </form>

                <div class="table-responsive mt-4">
                    <table class="table table-bordered align-middle mb-0" id="tablaZonas">
                        <thead class="table-light"><tr><th>Zona</th><th>Encargado</th><th>Terminales</th><th>Acciones</th></tr></thead>
                        <tbody>
                            @forelse ($zonas as $zona)
                                <tr>
                                    <td>{{ $zona->nombre }}</td>
                                    <td>{{ $zona->encargado ? trim($zona->encargado->nombre.' '.$zona->encargado->apellido) : 'Sin encargado' }}</td>
                                    <td>
                                        @php($terminalesZona = $zona->encargado?->agencias ?? collect())
                                        <details>
                                            <summary>{{ $terminalesZona->count() }} terminales</summary>
                                            <ul class="mb-0 mt-2">
                                                @forelse ($terminalesZona->sortBy('terminal', SORT_NATURAL) as $terminalZona)
                                                    <li>{{ $terminalZona->terminal }} — {{ $terminalZona->nombre_agencia ?: $terminalZona->agencia }}</li>
                                                @empty
                                                    <li class="text-muted">Sin terminales asignadas.</li>
                                                @endforelse
                                            </ul>
                                        </details>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-2">
                                            <a class="btn btn-sm btn-outline-primary" href="{{ route('zona-encargados.index', ['editar_zona' => $zona->id]) }}#crear-zona">Editar</a>
                                            <form method="POST" action="{{ route('zona-encargados.zonas.destroy', $zona) }}" onsubmit="return confirm('¿Eliminar esta zona? El encargado y sus terminales se conservarán.')">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted">Todavía no hay zonas creadas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    (() => {
        const encargado = document.getElementById('zona_encargado_id');
        const preview = document.getElementById('zona_terminales_preview');
        const total = document.getElementById('zona_terminales_total');
        function cargarTerminalesZona() {
            const terminales = JSON.parse(encargado.selectedOptions[0]?.dataset.terminales || '[]');
            total.textContent = terminales.length;
            preview.replaceChildren();
            if (!terminales.length) {
                preview.textContent = encargado.value ? 'Este encargado no tiene terminales asignadas.' : 'Seleccione un encargado para cargar sus terminales.';
            }
            terminales.forEach(terminal => {
                const etiqueta = document.createElement('span');
                etiqueta.className = 'badge bg-white text-dark border';
                etiqueta.textContent = `${terminal.terminal || 'Sin terminal'} — ${terminal.nombre || 'Sin nombre'}`;
                preview.appendChild(etiqueta);
            });
        }
        encargado.addEventListener('change', cargarTerminalesZona);
        cargarTerminalesZona();
    })();
</script>
