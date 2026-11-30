<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lets a developer correct a rejected, unpublished or pending application and send it back to review.
 */
class ResubmitApplication
{
    /** @var list<string> */
    public const array EDITABLE = ['draft', 'pending_review', 'rejected', 'unpublished'];

    public function __construct(private PublishApplication $publish) {}

    /** @param array{name: string, description: string, category_id: int, minimum_age: int, price: numeric-string, icon?: UploadedFile|null, screenshots?: array<UploadedFile>|null} $data */
    public function __invoke(User $user, Application $application, array $data): Application
    {
        $profile = $this->publish->publisherProfile($user);
        abort_unless($application->developer_id === $profile->id, 404);
        $newPaths = [];
        $replaced = [];
        try {
            if (($data['icon'] ?? null) instanceof UploadedFile) {
                $newPaths['icon'] = $data['icon']->store('applications/icons', 'public');
            }
            foreach ($data['screenshots'] ?? [] as $index => $image) {
                $newPaths['screen'.($index + 1)] = $image->store('applications/screenshots', 'public');
            }
            abort_if(in_array(false, $newPaths, true), 500, 'No se pudieron guardar las imágenes.');

            $application = DB::transaction(function () use ($application, $data, $newPaths, &$replaced): Application {
                DB::afterRollBack(fn () => Storage::disk('public')->delete(array_values($newPaths)));
                $application = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
                if (! in_array($application->status, self::EDITABLE, true)) {
                    throw ValidationException::withMessages(['application' => 'Solo puedes editar aplicaciones en revisión, rechazadas o despublicadas.']);
                }
                Category::query()->whereKey($data['category_id'])->where('is_active', true)->firstOrFail();
                if (isset($newPaths['icon'])) {
                    $replaced[] = $application->icon_path;
                }
                $application->update([
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'category_id' => $data['category_id'],
                    'minimum_age' => $data['minimum_age'],
                    'price' => $data['price'],
                    'icon_path' => $newPaths['icon'] ?? $application->icon_path,
                    'status' => ApplicationStatus::PendingReview->value,
                    'published_at' => null,
                    'rejection_reason' => null,
                    'submitted_at' => now(),
                    'reviewed_at' => null,
                ]);
                if (isset($newPaths['screen1'])) {
                    $replaced = [...$replaced, ...$application->screenshots()->pluck('image_path')->all()];
                    $application->screenshots()->delete();
                    foreach (range(1, 4) as $position) {
                        $application->screenshots()->create(['image_path' => $newPaths["screen{$position}"], 'position' => $position]);
                    }
                }

                return $application;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete(array_values(array_filter($newPaths)));
            throw $exception;
        }
        Storage::disk('public')->delete(array_values(array_filter($replaced)));

        return $application;
    }
}
