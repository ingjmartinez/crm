<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IntercambiarEncargadoRequest extends FormRequest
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
            'destino_id' => ['required', 'integer', Rule::exists('zona_encargado', 'id')],
        ];
    }

    public function messages(): array
    {
        return [
            'destino_id.required' => 'Seleccione el bloque de destino.',
            'destino_id.exists' => 'El bloque de destino ya no existe.',
        ];
    }
}
