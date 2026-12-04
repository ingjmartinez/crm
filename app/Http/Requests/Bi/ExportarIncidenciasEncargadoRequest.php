<?php

namespace App\Http\Requests\Bi;

class ExportarIncidenciasEncargadoRequest extends ConsultarIncidenciasTerminalRequest
{
    public function rules(): array
    {
        return ['semana' => parent::rules()['semana'], 'encargado_id' => ['required', 'integer', 'min:1']];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'encargado_id.required' => 'Seleccione un encargado para descargar el reporte.'];
    }
}
