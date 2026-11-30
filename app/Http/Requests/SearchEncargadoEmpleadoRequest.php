<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchEncargadoEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'empresa' => ['required', 'string', Rule::in(['Consorcio Joselito', 'Negosur'])],
            'departamento' => ['required', 'string', 'max:100'],
            'buscar' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'empresa.required' => 'Debe seleccionar una empresa.',
            'empresa.in' => 'Seleccione una empresa válida.',
            'departamento.required' => 'Debe seleccionar un departamento.',
            'buscar.max' => 'La búsqueda no puede superar los 100 caracteres.',
        ];
    }
}
