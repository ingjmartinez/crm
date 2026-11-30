<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AsignarAgenciasEncargadoRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'agencias' => ['nullable', 'array'],
            'agencias.*' => ['integer', 'distinct', 'exists:agencias,id'],
            'confirmar_reasignacion' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'agencias.array' => 'Seleccione una lista válida de agencias.',
            'agencias.*.exists' => 'Una de las agencias seleccionadas ya no existe.',
            'agencias.*.distinct' => 'No repita agencias en la selección.',
            'confirmar_reasignacion.boolean' => 'La confirmación de reasignación no es válida.',
        ];
    }
}
