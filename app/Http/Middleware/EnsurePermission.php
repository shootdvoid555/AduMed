<?php

namespace App\Http\Middleware;

use App\Services\Rbac\PermissionResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates a route behind one or more RBAC permission keys. Any of the given
 * keys being present in the staff member's effective permission set is
 * enough to pass — used where one route serves more than one role
 * (e.g. the shared Clinical Triage page).
 */
class EnsurePermission
{
    public function __construct(private readonly PermissionResolver $resolver)
    {
    }

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $staff = $request->user()?->clinicStaff;

        $allowed = collect($permissions)->contains(
            fn (string $permission) => $this->resolver->has($staff, $permission)
        );

        abort_unless($allowed, 403);

        return $next($request);
    }
}
