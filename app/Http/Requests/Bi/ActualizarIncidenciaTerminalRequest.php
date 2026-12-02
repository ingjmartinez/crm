<?php

namespace App\Http\Requests\Bi;

use App\Models\IncidenciaTerminal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActualizarIncidenciaTerminalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->can('bi.incidencias.manage') || $this->user()?->can('bi.incidencias.report')) ?? false;
    }

    public function rules(): array
    {
        return ['estado' => ['required', Rule::in([...array_keys(IncidenciaTerminal::ESTADOS), 'comentario'])],
            'nota' => ['required', 'string', 'min:5', 'max:2000']];
    }

    public function messages(): array
    {
        return ['estado.required' => 'Seleccione la acción.', 'estado.in' => 'Seleccione una acción válida.',
            'nota.required' => 'Escriba el seguimiento.', 'nota.min' => 'Escriba al menos cinco caracteres.', 'nota.max' => 'Use hasta 2000 caracteres.'];
    }
}
