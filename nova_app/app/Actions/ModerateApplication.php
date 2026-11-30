<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Administrator decisions. Only the latest reason is kept, there is no moderation history.
 */
class ModerateApplication
{
    public function __invoke(Application $application, string $decision, ?string $reason = null): Application
    {
        return DB::transaction(function () use ($application, $decision, $reason): Application {
            $application = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $status = $application->status;

            if ($decision === 'approve') {
                if (! in_array($status, [ApplicationStatus::PendingReview->value, ApplicationStatus::Unpublished->value], true)) {
                    throw ValidationException::withMessages(['decision' => 'Solo se pueden aprobar aplicaciones en revisión o despublicadas.']);
                }
                if ($application->icon_path === null || $application->screenshots()->count() !== 4) {
                    throw ValidationException::withMessages(['decision' => 'La aplicación necesita icono y cuatro capturas para aprobarse.']);
                }
                $application->update(['status' => ApplicationStatus::Approved->value, 'published_at' => now(), 'rejection_reason' => null, 'reviewed_at' => now()]);

                return $application;
            }

            $allowed = $decision === 'reject' ? [ApplicationStatus::PendingReview->value] : [ApplicationStatus::Approved->value];
            if (! in_array($status, $allowed, true)) {
                throw ValidationException::withMessages(['decision' => $decision === 'reject'
                    ? 'Solo se pueden rechazar aplicaciones en revisión.'
                    : 'Solo se pueden despublicar aplicaciones publicadas.']);
            }
            $application->update([
                'status' => $decision === 'reject' ? ApplicationStatus::Rejected->value : ApplicationStatus::Unpublished->value,
                'published_at' => null,
                'rejection_reason' => $reason,
                'reviewed_at' => now(),
            ]);

            return $application;
        });
    }
}
