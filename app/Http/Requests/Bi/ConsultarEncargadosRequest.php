<?php

namespace App\Http\Requests\Bi;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConsultarEncargadosRequest extends FormRequest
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
            'incluir_hoy' => ['sometimes', 'boolean'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde', 'before_or_equal:today'],
            'empresa' => ['nullable', 'string', 'max:100'],
            'ruta' => ['nullable', 'string', 'max:100'],
            'encargado_id' => ['nullable', 'integer', Rule::exists('zona_encargado', 'id')->where('puesto', 'encargado')->whereNotNull('empleado_id')],
            'zona' => ['prohibited'],
            'minimo_tradicional' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'minimo_no_tradicional' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'minimo_recargas' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'incluir_hoy.boolean' => 'Indique si desea incluir las ventas del día en curso.',
            'desde.required' => 'Seleccione la fecha inicial.',
            'hasta.required' => 'Seleccione la fecha final.',
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'hasta.before_or_equal' => 'La fecha final no puede ser futura.',
            'zona.prohibited' => 'El filtro de zona aún no está habilitado para encargados.',
            'encargado_id.exists' => 'Seleccione un encargado registrado.',
            'minimo_*.min' => 'Los mínimos diarios no pueden ser negativos.',
        ];
    }
}
