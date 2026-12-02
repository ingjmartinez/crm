<?php

namespace App\Http\Requests\Bi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VincularEncargadoUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') && $this->user()->can('bi.incidencias.link');
    }

    public function rules(): array
    {
        return ['user_id' => ['required', 'integer', 'exists:users,id'],
            'confirmado' => ['required', 'accepted'],
            'encargado_id' => ['required', 'integer', Rule::exists('zona_encargado', 'id')->where('puesto', 'encargado')->whereNotNull('empleado_id')]];
    }

    public function messages(): array
    {
        return ['user_id.required' => 'Seleccione la cuenta.', 'user_id.exists' => 'La cuenta no existe.',
            'confirmado.required' => 'Confirme que la cuenta pertenece al empleado.', 'confirmado.accepted' => 'Confirme que la cuenta pertenece al empleado.',
            'user_id.unique' => 'Esta cuenta ya está vinculada a otro encargado.', 'encargado_id.required' => 'Seleccione el encargado.',
            'encargado_id.exists' => 'Seleccione un encargado con empleado asignado.'];
    }
}
