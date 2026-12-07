<?php

namespace App\Http\Requests;

use App\Enums\PromotionAudience;
use App\Enums\PromotionDiscountType;
use App\Enums\UserRole;
use App\Services\AdminStatsQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['all_applications' => $this->boolean('all_applications')]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $percentage = $this->input('discount_type') === PromotionDiscountType::Percentage->value;

        return [
            'name' => ['required', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', Rule::enum(PromotionDiscountType::class)],
            'discount_value' => ['required', 'numeric', 'decimal:0,2', 'gt:0', $percentage ? 'max:100' : 'max:9999.99'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at', 'after:now'],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'all_applications' => ['boolean'],
            'application_ids' => ['exclude_if:all_applications,true', 'required', 'array', 'min:1', 'max:100'],
            'application_ids.*' => ['integer', 'distinct'],
            'audience' => ['required', Rule::enum(PromotionAudience::class)],
            'percentage' => ['exclude_unless:audience,random', 'required', 'integer', 'min:1', 'max:100'],
            'user_ids' => ['exclude_unless:audience,selected', 'required', 'array', 'min:1', 'max:500'],
            'user_ids.*' => ['integer', 'distinct'],
            'gender' => ['exclude_unless:audience,segment', 'nullable', Rule::in(array_keys(AdminStatsQuery::GENDERS))],
            'age_min' => ['exclude_unless:audience,segment', 'nullable', 'integer', 'min:0', 'max:120'],
            'age_max' => ['exclude_unless:audience,segment', 'nullable', 'integer', 'min:0', 'max:120', 'gte:age_min'],
            'category_id' => ['exclude_unless:audience,segment', 'nullable', 'integer', Rule::exists('categories', 'id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre de la promoción.',
            'name.max' => 'El nombre no puede superar los 120 caracteres.',
            'message.max' => 'El mensaje no puede superar los 255 caracteres.',
            'discount_type.required' => 'Elige el tipo de descuento.',
            'discount_value.required' => 'Indica el valor del descuento.',
            'discount_value.numeric' => 'El descuento debe ser un número.',
            'discount_value.decimal' => 'El descuento admite como máximo dos decimales.',
            'discount_value.gt' => 'El descuento debe ser mayor que cero.',
            'discount_value.max' => $this->input('discount_type') === PromotionDiscountType::Percentage->value
                ? 'El porcentaje no puede superar el 100%.'
                : 'El monto fijo no puede superar $9,999.99.',
            'starts_at.required' => 'Indica la fecha de inicio.',
            'ends_at.required' => 'Indica la fecha de fin.',
            'ends_at.after' => 'La fecha de fin debe ser posterior al inicio y a hoy.',
            'max_redemptions.min' => 'El límite de usos debe ser al menos 1.',
            'application_ids.required' => 'Elige al menos una aplicación o aplica la promoción a todas.',
            'audience.required' => 'Elige la audiencia.',
            'percentage.required' => 'Indica el porcentaje de usuarios.',
            'percentage.min' => 'El porcentaje de usuarios debe estar entre 1 y 100.',
            'percentage.max' => 'El porcentaje de usuarios debe estar entre 1 y 100.',
            'user_ids.required' => 'Elige al menos un usuario.',
            'user_ids.max' => 'Puedes elegir como máximo 500 usuarios.',
            'age_max.gte' => 'La edad máxima debe ser mayor o igual a la mínima.',
            'category_id.exists' => 'Elige una categoría válida.',
        ];
    }
}
