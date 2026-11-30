<?php

namespace App\Http\Requests;

use App\Models\Zona;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveZonaRequest extends FormRequest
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
        $zona = $this->route('zona');

        return [
            'zona_nombre' => ['required', 'string', 'max:100', Rule::unique('zonas', 'nombre')->ignore($zona instanceof Zona ? $zona : null)],
            'zona_encargado_id' => ['nullable', 'integer', Rule::exists('zona_encargado', 'id')->where('puesto', 'encargado')->whereNotNull('empleado_id')],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['zona_nombre' => is_string($this->zona_nombre) ? mb_strtoupper(trim($this->zona_nombre), 'UTF-8') : $this->zona_nombre]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'zona_nombre.required' => 'Escriba el nombre de la zona.',
            'zona_nombre.max' => 'El nombre de la zona no puede superar los 100 caracteres.',
            'zona_nombre.unique' => 'Ya existe una zona con ese nombre.',
            'zona_encargado_id.exists' => 'Seleccione un encargado registrado con empleado asignado.',
        ];
    }
}
