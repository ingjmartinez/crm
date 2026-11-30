<?php

namespace App\Http\Requests\Bi;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GuardarMinimosEncargadosRequest extends FormRequest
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
            'porcentaje_pago' => ['sometimes', 'required', 'integer', 'in:60,70,80'],
            'porcentaje_tradicional' => ['required_with:porcentaje_no_tradicional', 'integer', 'in:0,10,20,30,40,50,60,70,80,90,100'],
            'porcentaje_no_tradicional' => ['required_with:porcentaje_tradicional', 'integer', 'in:0,10,20,30,40,50,60,70,80,90,100'],
            'tradicional' => [$this->has('porcentaje_pago') ? 'sometimes' : 'present', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'no_tradicional' => [$this->has('porcentaje_pago') ? 'sometimes' : 'present', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'recargas' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->hasAny(['porcentaje_tradicional', 'porcentaje_no_tradicional'])) {
                return;
            }
            $suma = (int) round((float) $this->input('porcentaje_tradicional') * 100)
                + (int) round((float) $this->input('porcentaje_no_tradicional') * 100);
            if ($suma !== 10000) {
                $validator->errors()->add('porcentaje_tradicional', 'Tradicional y No tradicional deben sumar exactamente 100%.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'porcentaje_pago.in' => 'Seleccione un pago de 60%, 70% u 80%.',
            'porcentaje_pago.integer' => 'El porcentaje de pago debe ser un número entero.',
            'porcentaje_tradicional.required_with' => 'Indica el porcentaje de Tradicional.',
            'porcentaje_no_tradicional.required_with' => 'Indica el porcentaje de No tradicional.',
            'porcentaje_tradicional.integer' => 'Selecciona Tradicional en pasos de 10%.',
            'porcentaje_no_tradicional.integer' => 'Selecciona No tradicional en pasos de 10%.',
            'porcentaje_tradicional.in' => 'Selecciona Tradicional entre 0% y 100%, de 10 en 10.',
            'porcentaje_no_tradicional.in' => 'Selecciona No tradicional entre 0% y 100%, de 10 en 10.',
            '*.numeric' => 'Los mínimos deben ser montos numéricos.',
            '*.min' => 'Los mínimos no pueden ser negativos.',
            '*.max' => 'El mínimo supera el monto permitido.',
        ];
    }
}
