<?php

namespace App\Http\Middleware;

use App\Models\StudentAppointment;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $staff = null;
        if ($user && method_exists($user, 'clinicStaff')) {
            $staff = $user->relationLoaded('clinicStaff')
                ? $user->clinicStaff
                : $user->load('clinicStaff')->clinicStaff;
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'staff' => $staff ? [
                    'name' => $user?->name,
                    'position' => $staff->position,
                    'employee_id' => $staff->employee_id,
                ] : null,
            ],
            // Drives the unread dot on the staff sidebar. Shared rather than
            // returned per-page because the sidebar renders on every staff
            // screen, and a count fetched only by the dashboard would go stale
            // the moment a nurse navigated away from it.
            //
            // Guarded on the web guard by name, so the extra count() never
            // runs for patients and the queue depth never reaches them. Named
            // explicitly rather than via $request->user(): patients log in
            // through the student and employee guards, and whichever guard
            // authenticated last also becomes the default one, so a bare
            // user() call answers for the patient here too.
            //
            // Not guarded on $staff either: a User with no ClinicStaff row
            // still reaches the dashboard, and would see a dot that never lit.
            'staffPendingAppointments' => $request->user('web')
                ? StudentAppointment::query()->where('status', 'pending')->count()
                : 0,
        ];
    }
}
