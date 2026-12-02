<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VincularUsuarioEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') ?? false;
    }

    public function rules(): array
    {
        return ['user_id' => ['required', 'integer', 'exists:users,id'], 'empleado_id' => ['required', 'integer', 'exists:empleados,id'],
            'confirmado' => ['required', 'accepted'], 'habilitar_incidencias' => ['sometimes', 'boolean']];
    }

    public function messages(): array
    {
        return ['user_id.required' => 'Seleccione una cuenta existente.', 'user_id.exists' => 'La cuenta seleccionada no existe.',
            'empleado_id.required' => 'Seleccione un empleado de la maestra.', 'empleado_id.exists' => 'El empleado seleccionado no existe.',
            'confirmado.required' => 'Confirme que la cuenta pertenece al empleado.', 'confirmado.accepted' => 'Confirme que la cuenta pertenece al empleado.',
            'habilitar_incidencias.boolean' => 'Indique si desea habilitar incidencias.'];
    }
}
