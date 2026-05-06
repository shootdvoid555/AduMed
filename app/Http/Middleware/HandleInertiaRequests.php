<?php

namespace App\Http\Middleware;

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
        ];
    }
}
