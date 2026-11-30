<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Enums\DeveloperPaymentStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\Category;
use App\Models\DeveloperProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Developers submit applications for review; administrators publish directly with the official profile.
 */
class PublishApplication
{
    public const string OFFICIAL_COMPANY = 'AppNova Oficial';

    /** @param array{name: string, description: string, category_id: int, minimum_age: int, price: numeric-string, icon: UploadedFile, screenshots: array<UploadedFile>} $data */
    public function __invoke(User $user, array $data): Application
    {
        $profile = $this->publisherProfile($user);
        $paths = [];
        try {
            $paths[] = $icon = $data['icon']->store('applications/icons', 'public');
            foreach ($data['screenshots'] as $image) {
                $paths[] = $image->store('applications/screenshots', 'public');
            }
            abort_if(in_array(false, $paths, true), 500, 'No se pudieron guardar las imágenes.');

            return DB::transaction(function () use ($user, $profile, $data, $paths, $icon): Application {
                DB::afterRollBack(fn () => Storage::disk('public')->delete($paths));
                Category::query()->whereKey($data['category_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
                $isAdmin = $user->role === UserRole::Admin;
                $application = Application::query()->create([
                    'developer_id' => $profile->id,
                    'category_id' => $data['category_id'],
                    'name' => $data['name'],
                    'slug' => Str::slug(Str::limit($data['name'], 180, '')).'-'.Str::uuid(),
                    'description' => $data['description'],
                    'minimum_age' => $data['minimum_age'],
                    'price' => $data['price'],
                    'icon_path' => $icon,
                    'status' => $isAdmin ? ApplicationStatus::Approved->value : ApplicationStatus::PendingReview->value,
                    'published_at' => $isAdmin ? now() : null,
                    'submitted_at' => now(),
                    'reviewed_at' => $isAdmin ? now() : null,
                ]);
                foreach (array_slice($paths, 1) as $index => $path) {
                    $application->screenshots()->create(['image_path' => $path, 'position' => $index + 1]);
                }

                return $application;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete(array_values(array_filter($paths)));
            throw $exception;
        }
    }

    /** Developers must have paid the one-time activation; admins publish as "AppNova Oficial". */
    public function publisherProfile(User $user): DeveloperProfile
    {
        if ($user->role === UserRole::Admin) {
            return DeveloperProfile::query()->firstOrCreate(['user_id' => $user->id], [
                'company_name' => self::OFFICIAL_COMPANY,
                'payment_status' => DeveloperPaymentStatus::Paid,
                'activated_at' => now(),
            ]);
        }
        abort_unless($user->role === UserRole::Developer && $user->developerProfile !== null, 403);
        if (! $user->developerProfile->isActivated()) {
            throw ValidationException::withMessages(['activation' => 'Activa tu cuenta de desarrollador con el pago único antes de publicar aplicaciones.']);
        }

        return $user->developerProfile;
    }
}
