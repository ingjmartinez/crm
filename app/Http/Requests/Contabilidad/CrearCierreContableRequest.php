<?php

namespace App\Http\Requests\Contabilidad;

use Illuminate\Foundation\Http\FormRequest;

class CrearCierreContableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') ?? false;
    }

    public function rules(): array
    {
        return ['empresa' => ['required', 'string', 'in:168,169'],
            'mes' => ['required', 'date_format:Y-m', 'before:'.now()->startOfMonth()->format('Y-m-d')],
            'confirmado' => ['required', 'accepted'], 'motivo' => ['required', 'string', 'min:5', 'max:1000']];
    }

    public function messages(): array
    {
        return ['empresa.required' => 'Seleccione una empresa.', 'empresa.in' => 'Seleccione Grupo Joselito o Negosur.',
            'mes.required' => 'Seleccione el mes cerrado.', 'mes.date_format' => 'Use año y mes.',
            'mes.before' => 'Solo se pueden cerrar meses que ya terminaron.',
            'confirmado.required' => 'Confirme que la información del mes está completa.',
            'confirmado.accepted' => 'Confirme que la información del mes está completa.',
            'motivo.required' => 'Indique el motivo del cierre o de la revisión.', 'motivo.min' => 'Escriba al menos cinco caracteres.',
            'motivo.max' => 'El motivo no puede superar 1000 caracteres.'];
    }
}
