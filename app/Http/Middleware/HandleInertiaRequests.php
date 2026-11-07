<?php

namespace App\Http\Middleware;

use App\Models\Clinic;
use App\Models\StudentAppointment;
use App\Services\Rbac\PermissionResolver;
use App\Support\Rbac\Role;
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

    public function __construct(private readonly PermissionResolver $permissionResolver)
    {
    }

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
                : $user->load('clinicStaff.permissionOverrides')->clinicStaff;

            if ($staff && ! $staff->relationLoaded('permissionOverrides')) {
                $staff->load('permissionOverrides');
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'staff' => $staff ? [
                    'name' => $user?->name,
                    'role_label' => Role::LABELS[$staff->role] ?? null,
                    'role' => $staff->role,
                    'employee_id' => $staff->employee_id,
                    'clinic_branch' => $staff->clinic_branch,
                    'can_receive_stock' => $staff->clinic_branch === null || $staff->clinic_id === Clinic::mainBranchId(),
                ] : null,
                'permissions' => $this->permissionResolver->resolve($staff),
                // Not every role has the "overview" permission /dashboard
                // requires (physicians and dentists don't) — the navbar logo
                // and post-login redirect both use this instead of a
                // hardcoded route so they never send a role to a page it
                // can't see. See PermissionResolver::landingRouteName().
                'landingRoute' => $user ? $this->permissionResolver->landingRouteName($staff) : null,
            ],
            // The header's Help Center link. Guards are named explicitly for
            // the same reason as below, and a patient page wins over a staff
            // session so each portal links to its own Help Center.
            'helpRoute' => $this->helpRoute($request),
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

    private function helpRoute(Request $request): ?string
    {
        foreach (['student', 'employee'] as $guard) {
            if ($request->routeIs("{$guard}.*") && $request->user($guard)) {
                return "{$guard}.help";
            }
        }

        return match (true) {
            (bool) $request->user('web') => 'help.index',
            (bool) $request->user('student') => 'student.help',
            (bool) $request->user('employee') => 'employee.help',
            default => null,
        };
    }
}
