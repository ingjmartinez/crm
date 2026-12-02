<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BuscarEmpleadoUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') ?? false;
    }

    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'min:2', 'max:100'], 'usuario' => ['nullable', 'integer', 'exists:users,id']];
    }

    public function messages(): array
    {
        return ['q.min' => 'Escriba al menos dos caracteres.', 'q.max' => 'Use hasta 100 caracteres.', 'usuario.exists' => 'La cuenta no existe.'];
    }
}
