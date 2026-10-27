<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Models\User;
use App\Services\Audit\Audit;
use App\Services\Rbac\PermissionResolver;
use App\Support\EmailHash;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffManagementController extends Controller
{
    public function index(): Response
    {
        $staff = ClinicStaff::query()
            ->with('user:id,name,email', 'permissionOverrides')
            ->orderBy('employee_id')
            ->get()
            ->map(fn (ClinicStaff $staff) => [
                'id' => $staff->id,
                'name' => $staff->user->name,
                'email' => $staff->user->email,
                'employee_id' => $staff->employee_id,
                'role' => $staff->role,
                'is_active' => $staff->is_active,
                'clinic_branch' => $staff->clinic_branch,
                'overrides' => $staff->permissionOverrides
                    ->mapWithKeys(fn (ClinicStaffPermission $override) => [
                        $override->permission_key => $override->granted,
                    ]),
                'canResetPassword' => $this->canResetPasswordOf($staff),
            ]);

        return Inertia::render('ClinicStaff/StaffManagement/Index', [
            'staff' => $staff,
            'roles' => Role::ALL,
            'roleLabels' => Role::LABELS,
            'permissions' => Permission::ALL,
            'permissionLabels' => Permission::LABELS,
            'roleDefaults' => Role::DEFAULT_PERMISSIONS,
            'branches' => Clinic::query()->where('is_active', true)->orderBy('name')->pluck('name'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('ClinicStaff/StaffManagement/Create', [
            'roles' => Role::ALL,
            'roleLabels' => Role::LABELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', function ($attribute, $value, $fail) {
                if (User::where('email_hash', EmailHash::hash($value))->exists()) {
                    $fail('The email has already been taken.');
                }
            }],
            'employee_id' => ['required', 'string', 'max:255', Rule::unique('clinic_staff', 'employee_id')],
            'role' => ['required', Rule::in(Role::ALL)],
        ]);

        abort_unless($this->actorIsSuperAdmin() || $this->sensitiveAccess($data['role'], [], true) === [], 403);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            // Random and never disclosed, so the account cannot sign in
            // until a Super Admin or Director sets its first password from
            // the Manage modal (resetPassword) — no shared default exists.
            'password' => Hash::make(Str::random(40)),
        ]);

        $clinicStaff = ClinicStaff::create([
            'user_id' => $user->id,
            'employee_id' => $data['employee_id'],
            'role' => $data['role'],
            'is_active' => true,
        ]);

        Audit::record(AuditLog::STAFF_CREATED, $clinicStaff, ['role' => $data['role'], 'employee_id' => $data['employee_id']]);

        return redirect()->route('staff.management.index');
    }

    public function update(Request $request, ClinicStaff $clinicStaff): RedirectResponse
    {
        // Each control PATCHes only its own field (the Index active toggle,
        // or a branch change), so every field here must be "sometimes" —
        // otherwise, e.g., changing just the branch would fail validation for
        // the missing role/is_active fields, or worse, a "required" field
        // silently missing from $data would leave that column untouched anyway,
        // masking the bug.
        $data = $request->validate([
            'role' => ['sometimes', 'required', Rule::in(Role::ALL)],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'clinic_branch' => $this->clinicBranchRules(),
        ]);

        DB::transaction(function () use ($clinicStaff, $data) {
            $target = $this->lockForChange($clinicStaff);

            $roleAfter = $data['role'] ?? $target->role;
            // `boolean` validation passes 0/"0"/false through as-is, so cast.
            $activeAfter = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $target->is_active;

            $this->authorizeStaffChange(
                $target,
                $roleAfter,
                $activeAfter,
                $this->currentOverrides($target),
                array_key_exists('clinic_branch', $data) && $data['clinic_branch'] !== $target->clinic_branch,
            );
            $this->ensureAnotherActiveSuperAdminRemains($target, $roleAfter, $activeAfter, $this->currentOverrides($target));

            $deactivating = $target->is_active && ! $activeAfter;

            $target->update($data);

            Audit::record(AuditLog::STAFF_UPDATED, $target, Audit::diff($target));

            if ($deactivating) {
                $this->deleteSessionsOf($target);
            }
        });

        return redirect()->route('staff.management.index');
    }

    /**
     * Drop a deactivated staff member's stored sessions so they're signed out
     * everywhere. Only the database driver keeps sessions addressable by user;
     * EnsureStaffIsActive covers every other driver on the next request.
     *
     * sessions.user_id is a string shared by all guards (patients' rows hold
     * their 9/10-digit student/employee number), so the match is on the staff
     * member's users.id exactly.
     */
    private function deleteSessionsOf(ClinicStaff $clinicStaff): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', (string) $clinicStaff->user_id)
            ->delete();
    }

    public function updatePermissions(Request $request, ClinicStaff $clinicStaff): RedirectResponse
    {
        // The Manage modal saves the role and assigned branch together with the
        // overrides, so both are optional here and applied in the same
        // transaction. A null clinic_branch means All Branches (Global).
        $data = $request->validate([
            'role' => ['sometimes', 'required', Rule::in(Role::ALL)],
            'clinic_branch' => $this->clinicBranchRules(),
            'overrides' => ['required', 'array'],
            'overrides.*' => ['nullable', Rule::in(['grant', 'revoke', 'default'])],
        ]);

        DB::transaction(function () use ($data, $clinicStaff) {
            $target = $this->lockForChange($clinicStaff);
            $roleAfter = $data['role'] ?? $target->role;
            $overridesBefore = $this->currentOverrides($target);

            // Overrides as they'd stand after this save, so authorization judges
            // the result rather than the raw payload — the Manage modal re-sends
            // every key, unchanged ones included.
            $overridesAfter = $this->currentOverrides($target);

            foreach ($data['overrides'] as $permissionKey => $state) {
                if (! in_array($permissionKey, Permission::ALL, true)) {
                    continue;
                }

                if ($state === 'default' || $state === null) {
                    unset($overridesAfter[$permissionKey]);
                } else {
                    $overridesAfter[$permissionKey] = $state === 'grant';
                }
            }

            $this->authorizeStaffChange(
                $target,
                $roleAfter,
                (bool) $target->is_active,
                $overridesAfter,
                array_key_exists('clinic_branch', $data) && $data['clinic_branch'] !== $target->clinic_branch,
            );
            $this->ensureAnotherActiveSuperAdminRemains($target, $roleAfter, (bool) $target->is_active, $overridesAfter);

            $target->update(Arr::only($data, ['role', 'clinic_branch']));

            foreach ($data['overrides'] as $permissionKey => $state) {
                if (! in_array($permissionKey, Permission::ALL, true)) {
                    continue;
                }

                if ($state === 'default' || $state === null) {
                    ClinicStaffPermission::where('clinic_staff_id', $target->id)
                        ->where('permission_key', $permissionKey)
                        ->delete();

                    continue;
                }

                ClinicStaffPermission::updateOrCreate(
                    ['clinic_staff_id' => $target->id, 'permission_key' => $permissionKey],
                    ['granted' => $state === 'grant']
                );
            }

            $granted = [];
            $revoked = [];

            foreach ($overridesAfter as $key => $value) {
                if ($value === true && ($overridesBefore[$key] ?? null) !== true) {
                    $granted[] = $key;
                }
            }
            foreach ($overridesBefore as $key => $value) {
                if ($value === true && ($overridesAfter[$key] ?? null) !== true) {
                    $revoked[] = $key;
                }
            }

            if ($granted !== [] || $revoked !== []) {
                Audit::record(AuditLog::STAFF_PERMISSIONS_CHANGED, $target, ['granted' => $granted, 'revoked' => $revoked]);
            }
        });

        return redirect()->route('staff.management.index');
    }

    /**
     * Clinic staff have no self-service "forgot password" — a Super Admin or
     * Director sets a new one from the Manage modal. Gated on the actor's *role*,
     * not the staff_management permission, since that permission can be
     * granted to any role through an override.
     */
    public function resetPassword(Request $request, ClinicStaff $clinicStaff): RedirectResponse
    {
        abort_unless($this->canResetPasswordOf($clinicStaff), 403);

        $data = $request->validate([
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        // Re-checked against the locked row: a concurrent promotion to
        // Director or Super Admin must not slip past the check above.
        DB::transaction(function () use ($clinicStaff, $data) {
            $target = $this->lockForChange($clinicStaff);

            abort_unless($this->canResetPasswordOf($target), 403);

            $target->user->forceFill(['password' => Hash::make($data['password'])])->save();

            Audit::record(AuditLog::STAFF_PASSWORD_RESET, $target);
        });

        return redirect()->route('staff.management.index')
            ->with('status', 'password-reset');
    }

    /** @return array<int, mixed> */
    private function clinicBranchRules(): array
    {
        return ['sometimes', 'nullable', 'string', Rule::in(
            Clinic::query()->where('is_active', true)->pluck('name')
        )];
    }

    /**
     * Permissions that let a holder hand out access — only a Super Admin may
     * grant or revoke them, whether directly by override or indirectly
     * through a role's defaults (e.g. making someone a Director grants
     * staff_management).
     */
    private const SENSITIVE_PERMISSIONS = [
        Permission::STAFF_MANAGEMENT,
    ];

    /**
     * Re-reads the target under a row lock so authorization and the write see
     * the same, current state rather than what route model binding loaded
     * before the transaction began. Must run inside the caller's transaction.
     *
     * Lock order is fixed — every active Super Admin row by id, then the
     * target — matching ensureAnotherActiveSuperAdminRemains(), so two
     * staff-management writes can never hold locks in opposite orders.
     */
    private function lockForChange(ClinicStaff $clinicStaff): ClinicStaff
    {
        $this->lockActiveSuperAdmins();

        return ClinicStaff::query()->lockForUpdate()->findOrFail($clinicStaff->id);
    }

    /** @return \Illuminate\Support\Collection<int, int> */
    private function lockActiveSuperAdmins(): \Illuminate\Support\Collection
    {
        return ClinicStaff::query()
            ->where('role', Role::SUPER_ADMIN)
            ->where('is_active', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn ($id) => (int) $id);
    }

    /**
     * Rejects, with 403, a change to a staff member's role, active status,
     * overrides, or branch that the acting user may not make. Only fields
     * that actually change are judged, so re-saving the Manage modal with
     * unchanged values is never refused. $target must be the freshly locked
     * row from lockForChange().
     *
     * @param  array<string, bool>  $overridesAfter
     */
    private function authorizeStaffChange(
        ClinicStaff $target,
        ?string $roleAfter,
        bool $activeAfter,
        array $overridesAfter,
        bool $branchChanged,
    ): void {
        $overridesBefore = $this->currentOverrides($target);
        ksort($overridesBefore);
        ksort($overridesAfter);

        $roleChanged = $roleAfter !== $target->role;
        $activeChanged = $activeAfter !== (bool) $target->is_active;
        $overridesChanged = $overridesAfter !== $overridesBefore;

        if (! $roleChanged && ! $activeChanged && ! $overridesChanged && ! $branchChanged) {
            return;
        }

        $actor = auth()->user()?->clinicStaff;

        // Nobody changes their own access — branch included, since moving to
        // All Branches (null) lifts ClinicScope and every branch default.
        abort_if($actor?->id === $target->id, 403);

        if ($this->actorIsSuperAdmin()) {
            return;
        }

        // A Super Admin account is managed by Super Admins only.
        abort_if($target->role === Role::SUPER_ADMIN, 403);

        // Nor may one Director change another's role, status, or overrides —
        // revoking everything by override would be deactivation by another name.
        abort_if(
            $target->role === Role::DIRECTOR && ($roleChanged || $activeChanged || $overridesChanged),
            403,
        );

        $sensitiveOverrideTouched = collect(self::SENSITIVE_PERMISSIONS)->contains(
            fn (string $key) => ($overridesBefore[$key] ?? null) !== ($overridesAfter[$key] ?? null)
        );

        abort_if(
            $sensitiveOverrideTouched
                || $this->sensitiveAccess($target->role, $overridesBefore, (bool) $target->is_active)
                    !== $this->sensitiveAccess($roleAfter, $overridesAfter, $activeAfter),
            403,
        );
    }

    /**
     * Refuses (422) any change that would leave no active Super Admin who can
     * still reach Staff Management — demotion, deactivation, or revoking
     * staff_management by override all count. Runs inside the caller's
     * transaction after lockForChange(), so the Super Admin rows it counts
     * are already locked in id order: two concurrent changes to different
     * Super Admins queue behind each other instead of both seeing the other
     * as the one that remains. Their overrides are only ever written under
     * that same lock, so reading them here is consistent.
     *
     * @param  array<string, bool>  $overridesAfter
     */
    private function ensureAnotherActiveSuperAdminRemains(
        ClinicStaff $target,
        ?string $roleAfter,
        bool $activeAfter,
        array $overridesAfter,
    ): void {
        $qualifiesNow = $this->canManageStaffAsSuperAdmin(
            $target->role,
            (bool) $target->is_active,
            $this->currentOverrides($target),
        );

        if (! $qualifiesNow || $this->canManageStaffAsSuperAdmin($roleAfter, $activeAfter, $overridesAfter)) {
            return;
        }

        $othersQualify = ClinicStaff::query()
            ->whereIn('id', $this->lockActiveSuperAdmins()->reject(fn (int $id) => $id === (int) $target->id))
            ->with('permissionOverrides')
            ->get()
            ->contains(fn (ClinicStaff $staff) => $this->canManageStaffAsSuperAdmin(
                $staff->role,
                (bool) $staff->is_active,
                $this->currentOverrides($staff),
            ));

        if (! $othersQualify) {
            throw ValidationException::withMessages([
                'role' => 'At least one active Super Admin with Staff Management access must remain.',
            ]);
        }
    }

    /** @param  array<string, bool>  $overrides */
    private function canManageStaffAsSuperAdmin(?string $role, bool $active, array $overrides): bool
    {
        return $role === Role::SUPER_ADMIN
            && $active
            && in_array(Permission::STAFF_MANAGEMENT, app(PermissionResolver::class)->resolveFor($role, $overrides), true);
    }

    /** @return array<string, bool> */
    private function currentOverrides(ClinicStaff $staff): array
    {
        return $staff->permissionOverrides()->pluck('granted', 'permission_key')
            ->map(fn ($granted) => (bool) $granted)
            ->all();
    }

    /**
     * Sensitive access the account would effectively hold — role defaults,
     * overrides, and active status together, matching PermissionResolver
     * (an inactive account resolves to nothing).
     *
     * @param  array<string, bool>  $overrides
     * @return string[]
     */
    private function sensitiveAccess(?string $role, array $overrides, bool $active): array
    {
        if (! $active) {
            return [];
        }

        $granted = array_values(array_intersect(
            self::SENSITIVE_PERMISSIONS,
            app(PermissionResolver::class)->resolveFor($role, $overrides),
        ));

        return $role === Role::SUPER_ADMIN ? [...$granted, Role::SUPER_ADMIN] : $granted;
    }

    private function actorIsSuperAdmin(): bool
    {
        return auth()->user()?->clinicStaff?->role === Role::SUPER_ADMIN;
    }

    private function canResetPasswordOf(ClinicStaff $target): bool
    {
        $actorRole = auth()->user()?->clinicStaff?->role;

        if ($actorRole === Role::SUPER_ADMIN) {
            return true;
        }

        // A Director may not reset a Super Admin's or another Director's
        // password — setting it is signing in as them (privilege escalation).
        return $actorRole === Role::DIRECTOR
            && ! in_array($target->role, [Role::SUPER_ADMIN, Role::DIRECTOR], true);
    }
}
