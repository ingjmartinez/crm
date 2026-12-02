<?php

namespace App\Http\Requests\Bi;

use App\Models\IncidenciaTerminal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConsultarIncidenciasTerminalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('bi.incidencias.view') ?? false;
    }

    public function rules(): array
    {
        return ['reportar' => ['sometimes', 'boolean'], 'semana' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'encargado_id' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(['abiertas', 'todas', ...array_keys(IncidenciaTerminal::ESTADOS)])],
            'terminal' => ['nullable', 'string', 'max:40'], 'caso' => ['nullable', 'integer']];
    }

    public function messages(): array
    {
        return ['semana.date_format' => 'Seleccione una fecha válida de la semana.', 'semana.before_or_equal' => 'No seleccione una semana futura.',
            'encargado_id.integer' => 'Seleccione un encargado válido.', 'estado.in' => 'Seleccione un estado válido.',
            'terminal.max' => 'Use hasta 40 caracteres.', 'caso.integer' => 'Seleccione un caso válido.'];
    }
}
