<?php

namespace App\Http\Requests\Bi;

use Illuminate\Contracts\Validation\ValidationRule;

class ConsultarDetalleEncargadoRequest extends ConsultarEncargadosRequest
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
            ...parent::rules(),
            'agencia_id' => ['required', 'integer', 'exists:agencias,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'agencia_id.required' => 'Seleccione una agencia.',
            'agencia_id.exists' => 'La agencia seleccionada no existe.'];
    }
}
