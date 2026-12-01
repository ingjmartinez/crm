<?php

namespace App\Http\Requests\Bi;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConsultarDiaEncargadosRequest extends FormRequest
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
            'parte' => ['sometimes', Rule::in(['ventas', 'meta'])],
            'empresa' => ['nullable', 'string', 'max:100'],
            'ruta' => ['nullable', 'string', 'max:100'],
            'encargado_id' => ['nullable', 'integer', Rule::exists('zona_encargado', 'id')->where('puesto', 'encargado')->whereNotNull('empleado_id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'parte.in' => 'Seleccione ventas o meta para consultar el panel.',
            'empresa.string' => 'La empresa debe ser texto.',
            'empresa.max' => 'La empresa no puede superar 100 caracteres.',
            'ruta.string' => 'La ruta debe ser texto.',
            'ruta.max' => 'La ruta no puede superar 100 caracteres.',
            'encargado_id.integer' => 'Seleccione un encargado válido.',
            'encargado_id.exists' => 'Seleccione un encargado registrado.',
        ];
    }
}
