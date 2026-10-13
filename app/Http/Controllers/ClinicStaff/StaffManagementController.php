<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Models\User;
use App\Support\EmailHash;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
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

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make('password'),
        ]);

        ClinicStaff::create([
            'user_id' => $user->id,
            'employee_id' => $data['employee_id'],
            'role' => $data['role'],
            'is_active' => true,
        ]);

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

        $clinicStaff->update($data);

        return redirect()->route('staff.management.index');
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
            $clinicStaff->update(Arr::only($data, ['role', 'clinic_branch']));

            foreach ($data['overrides'] as $permissionKey => $state) {
                if (! in_array($permissionKey, Permission::ALL, true)) {
                    continue;
                }

                if ($state === 'default' || $state === null) {
                    ClinicStaffPermission::where('clinic_staff_id', $clinicStaff->id)
                        ->where('permission_key', $permissionKey)
                        ->delete();

                    continue;
                }

                ClinicStaffPermission::updateOrCreate(
                    ['clinic_staff_id' => $clinicStaff->id, 'permission_key' => $permissionKey],
                    ['granted' => $state === 'grant']
                );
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

        $clinicStaff->user->forceFill(['password' => Hash::make($data['password'])])->save();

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

    private function canResetPasswordOf(ClinicStaff $target): bool
    {
        $actorRole = auth()->user()?->clinicStaff?->role;

        if ($actorRole === Role::SUPER_ADMIN) {
            return true;
        }

        // A Director may not reset a Super Admin's password (privilege escalation).
        return $actorRole === Role::DIRECTOR && $target->role !== Role::SUPER_ADMIN;
    }
}
