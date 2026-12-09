<?php

namespace App\Modules\Platform\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\SubscriptionService;
use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\ApplicationApproved;
use App\Notifications\ApplicationReceived;
use App\Notifications\ApplicationRejected;
use App\Notifications\NewApplicationAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Registration workflow: submit → pending → approve (creates institution,
 * owner and 7-day trial) or reject. The trial never starts before approval.
 */
class ApplicationService
{
    public function __construct(
        private InstitutionProvisioner $provisioner,
        private SubscriptionService $subscriptions,
        private AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data validated form data */
    public function submit(array $data, ?string $ip, ?string $userAgent): InstitutionApplication
    {
        $application = new InstitutionApplication([
            'institution_name' => $data['institution_name'],
            'institution_type' => $data['institution_type'],
            'desired_slug' => $data['desired_slug'],
            'contact_person' => $data['contact_person'],
            'designation' => $data['designation'] ?? null,
            'phone' => PhoneNumber::normalize($data['phone']),
            'phone_raw' => $data['phone'],
            'whatsapp_phone' => PhoneNumber::normalize($data['whatsapp_phone'] ?? null),
            'email' => strtolower($data['email']),
            'city' => $data['city'],
            'address' => $data['address'] ?? null,
            'student_count_estimate' => $data['student_count_estimate'] ?? null,
            'staff_count_estimate' => $data['staff_count_estimate'] ?? null,
            'branch_count' => $data['branch_count'] ?? 1,
            'requested_plan_id' => $data['requested_plan_id'] ?? null,
            'message' => $data['message'] ?? null,
            'ip_address' => $ip,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 250) : null,
        ]);
        $application->status = InstitutionApplication::PENDING;
        $application->save();

        $this->notifySafely(function () use ($application) {
            Notification::route('mail', $application->email)->notify(new ApplicationReceived($application));
            Notification::send(User::query()->where('user_type', User::TYPE_SUPER_ADMIN)->whereNull('institution_id')->get(), new NewApplicationAlert($application));
        });

        return $application;
    }

    /** Is this address free (not reserved, not used, not requested by a pending application)? */
    public function slugAvailable(string $slug, ?int $ignoreApplicationId = null): bool
    {
        if (in_array($slug, config('taleem.reserved_slugs', []), true)) {
            return false;
        }

        if (Institution::withTrashed()->where('slug', $slug)->exists()) {
            return false;
        }

        return ! InstitutionApplication::query()
            ->where('desired_slug', $slug)
            ->where('status', InstitutionApplication::PENDING)
            ->when($ignoreApplicationId, fn ($q) => $q->whereKeyNot($ignoreApplicationId))
            ->exists();
    }

    /**
     * Approve: provision institution + owner + trial, then email a 7-day
     * set-password link. Returns the link so Super Admin can also share it
     * by WhatsApp when email is not configured yet.
     *
     * @param  array{slug: string, plan_id: int, trial_days: int, owner_name: string, owner_email: string, notes?: ?string}  $input
     * @return array{institution: Institution, owner: User, set_password_url: string}
     */
    public function approve(InstitutionApplication $application, array $input, User $by): array
    {
        if ($application->status !== InstitutionApplication::PENDING) {
            throw ValidationException::withMessages(['application' => 'This application has already been reviewed.']);
        }

        if (Institution::withTrashed()->where('slug', $input['slug'])->exists() || in_array($input['slug'], config('taleem.reserved_slugs', []), true)) {
            throw ValidationException::withMessages(['slug' => 'This address is already taken. Choose another.']);
        }

        if (User::query()->where('email', strtolower($input['owner_email']))->exists()) {
            throw ValidationException::withMessages(['owner_email' => 'An account with this email already exists. Use a different email for the owner.']);
        }

        $plan = Plan::query()->findOrFail($input['plan_id']);

        $result = DB::transaction(function () use ($application, $input, $plan, $by) {
            $result = $this->provisioner->provision(
                [
                    'name' => $application->institution_name,
                    'slug' => $input['slug'],
                    'type' => $application->institution_type,
                    'email' => $application->email,
                    'phone' => $application->phone,
                    'city' => $application->city,
                    'address' => $application->address,
                ],
                ['name' => $input['owner_name'], 'email' => $input['owner_email'], 'phone' => $application->phone],
                $plan,
                (int) $input['trial_days'],
                $by,
            );

            $result['institution']->forceFill(['application_id' => $application->id])->save();

            $application->forceFill([
                'status' => InstitutionApplication::APPROVED,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'review_notes' => $input['notes'] ?? null,
                'institution_id' => $result['institution']->id,
            ])->save();

            return $result;
        });

        /** @var User $owner */
        $owner = $result['owner'];
        // Owner chooses their own password through the welcome link.
        $owner->forceFill(['must_change_password' => false])->save();
        $token = Password::broker('invites')->createToken($owner);
        $url = route('welcome.show', ['token' => $token, 'email' => $owner->email]);

        $trialEnds = $this->subscriptions->stateFor($result['institution'])->endsAt?->timezone(config('taleem.timezone'))->format('d M Y');
        $this->notifySafely(fn () => $owner->notify(new ApplicationApproved($result['institution'], $url, $trialEnds)));

        $this->audit->log('application_approved', $application, "Approved {$application->institution_name}", institutionId: $result['institution']->id, userId: $by->id);

        return ['institution' => $result['institution'], 'owner' => $owner, 'set_password_url' => $url];
    }

    public function reject(InstitutionApplication $application, string $reason, User $by, bool $notify = true): void
    {
        if ($application->status !== InstitutionApplication::PENDING) {
            throw ValidationException::withMessages(['application' => 'This application has already been reviewed.']);
        }

        $application->forceFill([
            'status' => InstitutionApplication::REJECTED,
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ])->save();

        if ($notify) {
            $this->notifySafely(fn () => Notification::route('mail', $application->email)->notify(new ApplicationRejected($application)));
        }

        $this->audit->log('application_rejected', $application, "Rejected {$application->institution_name}: {$reason}", userId: $by->id);
    }

    /** A mail problem must never undo a registration or an approval. */
    private function notifySafely(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
