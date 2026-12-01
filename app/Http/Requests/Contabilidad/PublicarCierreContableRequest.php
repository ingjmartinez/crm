<?php

namespace App\Http\Requests\Contabilidad;

use Illuminate\Foundation\Http\FormRequest;

class PublicarCierreContableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('superadmin') ?? false;
    }

    public function rules(): array
    {
        return ['confirmado' => ['required', 'accepted']];
    }

    public function messages(): array
    {
        return ['confirmado.required' => 'Confirme los importes antes de publicar.', 'confirmado.accepted' => 'Confirme los importes antes de publicar.'];
    }
}
