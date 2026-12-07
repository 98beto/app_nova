<?php

namespace App\Actions;

use App\Enums\PromotionAudience;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates a promotion and assigns it, once, to the users chosen by its audience.
 */
class CreatePromotion
{
    /** @param array<string, mixed> $data Validated StorePromotionRequest data. */
    public function __invoke(User $admin, array $data): Promotion
    {
        return DB::transaction(function () use ($admin, $data): Promotion {
            $applicationIds = $data['all_applications'] ? [] : $this->applications($data['application_ids']);
            $audience = PromotionAudience::from($data['audience']);
            [$userIds, $rules] = $this->audience($audience, $data);
            if ($userIds === []) {
                throw ValidationException::withMessages(['audience' => 'Ningún usuario activo cumple con la audiencia elegida.']);
            }

            $promotion = Promotion::query()->create([
                'created_by' => $admin->id,
                'name' => $data['name'],
                'message' => $data['message'] ?? null,
                'code' => $this->code($data['name']),
                'discount_type' => $data['discount_type'],
                'discount_value' => $data['discount_value'],
                'all_applications' => $data['all_applications'],
                'audience' => $audience,
                'audience_rules' => $rules,
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'max_redemptions' => $data['max_redemptions'] ?? null,
                'is_active' => true,
            ]);
            $promotion->applications()->attach($applicationIds);
            $assignedAt = now();
            foreach (array_chunk($userIds, 500) as $chunk) {
                $promotion->users()->attach(array_fill_keys($chunk, ['assigned_at' => $assignedAt]));
            }

            return $promotion;
        });
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function applications(array $ids): array
    {
        $valid = Application::query()->visible()->where('price', '>', 0)->whereIn('id', $ids)->pluck('id')->all();
        if (count($valid) !== count($ids)) {
            throw ValidationException::withMessages(['application_ids' => 'Solo puedes elegir aplicaciones de pago publicadas.']);
        }

        return array_values(array_map('intval', $valid));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: list<int>, 1: array<string, mixed>}
     */
    private function audience(PromotionAudience $audience, array $data): array
    {
        $eligible = fn (): Builder => User::query()->where('status', UserStatus::Active->value)
            ->whereIn('role', [UserRole::User->value, UserRole::Developer->value]);

        switch ($audience) {
            case PromotionAudience::Random:
                $total = $eligible()->count();
                $count = $total === 0 ? 0 : max(1, (int) round($total * (int) $data['percentage'] / 100));
                $ids = $eligible()->inRandomOrder()->limit($count)->pluck('id')->all();

                return [$this->ids($ids), ['percentage' => (int) $data['percentage'], 'eligible' => $total]];
            case PromotionAudience::Selected:
                $ids = $eligible()->whereIn('id', $data['user_ids'])->pluck('id')->all();
                if (count($ids) !== count($data['user_ids'])) {
                    throw ValidationException::withMessages(['user_ids' => 'Algunos usuarios no existen, están suspendidos o son administradores.']);
                }

                return [$this->ids($ids), ['count' => count($ids)]];
            default:
                $query = $eligible();
                if (($data['gender'] ?? null) !== null) {
                    $query->where('gender', $data['gender']);
                }
                if (($data['age_min'] ?? null) !== null) {
                    $query->where('birth_date', '<=', today()->subYears((int) $data['age_min'])->toDateString());
                }
                if (($data['age_max'] ?? null) !== null) {
                    $query->where('birth_date', '>', today()->subYears((int) $data['age_max'] + 1)->toDateString());
                }
                if (($data['category_id'] ?? null) !== null) {
                    $query->whereHas('downloads.application', fn (Builder $application) => $application->where('category_id', $data['category_id']));
                }

                return [$this->ids($query->pluck('id')->all()), [
                    'gender' => $data['gender'] ?? null,
                    'age_min' => isset($data['age_min']) ? (int) $data['age_min'] : null,
                    'age_max' => isset($data['age_max']) ? (int) $data['age_max'] : null,
                    'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
                ]];
        }
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function ids(array $ids): array
    {
        return array_values(array_map('intval', $ids));
    }

    private function code(string $name): string
    {
        $prefix = Str::upper(Str::substr(Str::slug(Str::ascii($name), ''), 0, 12)) ?: 'PROMO';
        do {
            $code = $prefix.'-'.Str::upper(Str::random(6));
        } while (Promotion::query()->where('code', $code)->exists());

        return $code;
    }
}
