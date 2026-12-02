<?php

namespace App\Http\Requests\Bi;

use App\Models\IncidenciaTerminal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarIncidenciaTerminalRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->exists('inicio_en')) {
            $this->merge(['inicio_en' => now()->toDateTimeString()]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('bi.incidencias.report') ?? false;
    }

    public function rules(): array
    {
        return ['evidencia' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'agencia_id' => ['required', 'integer', 'exists:agencias,id'], 'motivo' => ['required', Rule::in(array_keys(IncidenciaTerminal::MOTIVOS))],
            'inicio_en' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.now()->subDays(30)->toDateTimeString()],
            'observacion' => [Rule::requiredIf($this->input('motivo') === 'otro'), 'nullable', 'string',
                Rule::when($this->input('motivo') === 'otro', ['min:10']), 'max:2000']];
    }

    public function messages(): array
    {
        return ['evidencia.mimes' => 'Adjunte una imagen JPG, PNG o un PDF.', 'evidencia.max' => 'La evidencia puede pesar hasta 5 MB.',
            'agencia_id.required' => 'Seleccione la terminal.', 'agencia_id.exists' => 'La terminal no existe.',
            'motivo.required' => 'Seleccione el motivo.', 'motivo.in' => 'Seleccione un motivo válido.',
            'inicio_en.required' => 'Indique cuándo comenzó.', 'inicio_en.date' => 'Indique una fecha válida.',
            'inicio_en.before_or_equal' => 'El inicio no puede ser futuro.', 'inicio_en.after_or_equal' => 'El inicio debe estar dentro de los últimos 30 días.',
            'observacion.required' => 'Describa lo ocurrido.', 'observacion.min' => 'Escriba al menos 10 caracteres.', 'observacion.max' => 'Use hasta 2000 caracteres.'];
    }
}
