<?php

namespace App\Http\Requests\Bi;

class ExportarIncidenciasEncargadoRequest extends ConsultarIncidenciasTerminalRequest
{
    public function rules(): array
    {
        return ['semana' => parent::rules()['semana'], 'encargado_id' => ['required', 'integer', 'min:1'],
            'contenido' => ['sometimes', \Illuminate\Validation\Rule::in(['completo', 'ceros', 'ceros_con_incidencia', 'ceros_sin_incidencia'])]];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'encargado_id.required' => 'Seleccione un encargado para descargar el reporte.',
            'contenido.in' => 'Seleccione un contenido válido para el PDF.'];
    }
}
