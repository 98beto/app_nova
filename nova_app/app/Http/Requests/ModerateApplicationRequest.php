<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModerateApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approve', 'reject', 'unpublish'])],
            'reason' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn (): bool => in_array($this->input('decision'), ['reject', 'unpublish'], true))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'decision.required' => 'Selecciona una decisión.',
            'decision.in' => 'Selecciona una decisión válida.',
            'reason.required' => 'El motivo es obligatorio al rechazar o despublicar.',
            'reason.max' => 'El motivo no puede superar los 2000 caracteres.',
        ];
    }
}
