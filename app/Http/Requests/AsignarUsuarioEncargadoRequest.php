<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AsignarUsuarioEncargadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') ?? false;
    }

    public function rules(): array
    {
        return ['user_id' => ['present', 'nullable', 'integer', 'exists:users,id'],
            'empleado_id' => ['required', 'integer'],
            'usuario_anterior_id' => ['present', 'nullable', 'integer']];
    }

    public function messages(): array
    {
        return ['user_id.present' => 'Seleccione la cuenta que desea vincular.', 'user_id.exists' => 'La cuenta seleccionada ya no existe.',
            'user_id.integer' => 'Seleccione una cuenta válida.', 'empleado_id.required' => 'El encargado debe tener un empleado de la maestra.',
            'empleado_id.integer' => 'El empleado no es válido.', 'usuario_anterior_id.present' => 'Actualice la pantalla antes de vincular la cuenta.'];
    }
}
