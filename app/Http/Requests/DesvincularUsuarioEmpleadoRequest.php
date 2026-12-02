<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DesvincularUsuarioEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') ?? false;
    }

    public function rules(): array
    {
        return ['user_id' => ['required', 'integer', 'exists:users,id'], 'empleado_id' => ['required', 'integer'],
            'confirmado' => ['required', 'accepted'], 'motivo' => ['required', 'string', 'min:10', 'max:1000']];
    }

    public function messages(): array
    {
        return ['user_id.required' => 'Seleccione una cuenta.', 'user_id.exists' => 'La cuenta no existe.',
            'empleado_id.required' => 'Seleccione la vinculación a retirar.',
            'confirmado.required' => 'Confirme la desvinculación.', 'confirmado.accepted' => 'Confirme la desvinculación.',
            'motivo.required' => 'Indique por qué se retira la vinculación.', 'motivo.min' => 'Escriba al menos 10 caracteres.', 'motivo.max' => 'Use hasta 1000 caracteres.'];
    }
}
