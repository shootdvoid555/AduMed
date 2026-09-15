<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Models\User;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StaffManagementController extends Controller
{
    public function index(): Response
    {
        $staff = ClinicStaff::query()
            ->with('user:id,name,email')
            ->orderBy('employee_id')
            ->get()
            ->map(fn (ClinicStaff $staff) => [
                'id' => $staff->id,
                'name' => $staff->user->name,
                'email' => $staff->user->email,
                'employee_id' => $staff->employee_id,
                'position' => $staff->position,
                'role' => $staff->role,
                'is_active' => $staff->is_active,
                'clinic_branch' => $staff->clinic_branch,
            ]);

        return Inertia::render('ClinicStaff/StaffManagement/Index', [
            'staff' => $staff,
            'roles' => Role::ALL,
            'roleLabels' => Role::LABELS,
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
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'position' => ['required', 'string', 'max:255'],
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
            'position' => $data['position'],
            'role' => $data['role'],
            'is_active' => true,
        ]);

        return redirect()->route('staff.management.index');
    }

    public function edit(ClinicStaff $clinicStaff): Response
    {
        $clinicStaff->load('user:id,name,email', 'permissionOverrides');

        $overrides = $clinicStaff->permissionOverrides
            ->mapWithKeys(fn (ClinicStaffPermission $override) => [
                $override->permission_key => $override->granted,
            ]);

        return Inertia::render('ClinicStaff/StaffManagement/Edit', [
            'staff' => [
                'id' => $clinicStaff->id,
                'name' => $clinicStaff->user->name,
                'email' => $clinicStaff->user->email,
                'employee_id' => $clinicStaff->employee_id,
                'position' => $clinicStaff->position,
                'role' => $clinicStaff->role,
                'is_active' => $clinicStaff->is_active,
            ],
            'roles' => Role::ALL,
            'roleLabels' => Role::LABELS,
            'permissions' => Permission::ALL,
            'permissionLabels' => Permission::LABELS,
            'roleDefaults' => Role::DEFAULT_PERMISSIONS[$clinicStaff->role] ?? [],
            'overrides' => $overrides,
        ]);
    }

    public function update(Request $request, ClinicStaff $clinicStaff): RedirectResponse
    {
        // Each control on the Index table (role select, active toggle, branch
        // select) PATCHes only its own field, so every field here must be
        // "sometimes" — otherwise, e.g., changing just the branch would fail
        // validation for the missing position/role/is_active fields, or worse,
        // a "required" field silently missing from $data would leave that
        // column untouched anyway, masking the bug.
        $data = $request->validate([
            'position' => ['sometimes', 'required', 'string', 'max:255'],
            'role' => ['sometimes', 'required', Rule::in(Role::ALL)],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'clinic_branch' => ['sometimes', 'nullable', 'string', Rule::in(
                Clinic::query()->where('is_active', true)->pluck('name')
            )],
        ]);

        $clinicStaff->update($data);

        return redirect()->route('staff.management.index');
    }

    public function updatePermissions(Request $request, ClinicStaff $clinicStaff): RedirectResponse
    {
        $data = $request->validate([
            'overrides' => ['required', 'array'],
            'overrides.*' => ['nullable', Rule::in(['grant', 'revoke', 'default'])],
        ]);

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

        return redirect()->route('staff.management.edit', $clinicStaff);
    }
}
