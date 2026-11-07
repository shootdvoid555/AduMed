<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\BodyRegion;
use App\Models\Clinic;
use App\Models\College;
use App\Models\Department;
use App\Models\Setting;
use App\Services\Audit\Audit;
use App\Services\OutbreakAnalyticsService;
use App\Services\OutbreakDetectionService;
use App\Services\Rbac\PermissionResolver;
use App\Support\Rbac\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    public function edit(Request $request, PermissionResolver $resolver): Response
    {
        // The branch section is Super Admin only (clinic_management), even
        // though Directors can open this page for the other settings.
        $canManageClinics = $resolver->has($request->user()?->clinicStaff, Permission::CLINIC_MANAGEMENT);

        return Inertia::render('ClinicStaff/SystemSettings/Edit', [
            'outbreakAttackRateThreshold' => (float) Setting::get('outbreak_attack_rate_threshold', OutbreakAnalyticsService::ATTACK_RATE_THRESHOLD),
            'outbreakMinCases' => OutbreakDetectionService::MIN_ABSOLUTE_CASES,            'academicTerms' => AcademicTerm::with('periods')
                ->orderByDesc('start_date')
                ->get(),
            'mainClinicId' => $canManageClinics ? (Setting::get('main_clinic_id') !== null ? (int) Setting::get('main_clinic_id') : null) : null,
            'canManageClinics' => $canManageClinics,
            'clinics' => $canManageClinics
                ? Clinic::query()->orderBy('name')->get(['id', 'name', 'is_active', 'accepts_appointments', 'services'])
                : null,
            'clinicServices' => Clinic::SERVICES,
            'bodyRegions' => BodyRegion::query()->orderBy('sort_order')->get(['id', 'key', 'name']),
            'masterlistDepartments' => Department::query()->orderBy('name')
                ->get(['id', 'name', 'population', 'population_source', 'population_term']),
            'masterlistColleges' => College::query()->orderBy('name')
                ->get(['id', 'name', 'population', 'population_source', 'population_term']),
            'masterlistPreview' => session('masterlistPreview'),
            'masterlistImportResult' => session('masterlistImportResult'),
        ]);
    }

    public function update(Request $request, PermissionResolver $resolver): RedirectResponse
    {
        $data = $request->validate([
            'outbreak_attack_rate_threshold' => ['required', 'numeric', 'min:0', 'max:100'],
            'main_clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
        ]);

        $old = (float) Setting::get('outbreak_attack_rate_threshold', OutbreakAnalyticsService::ATTACK_RATE_THRESHOLD);
        Setting::set('outbreak_attack_rate_threshold', $data['outbreak_attack_rate_threshold']);

        Audit::record(AuditLog::SETTINGS_CHANGED, null, [
            'key' => 'outbreak_attack_rate_threshold',
            'value' => [$old, $data['outbreak_attack_rate_threshold']],
        ]);

        // Only the same super-admin-only gate as the Clinic Branches section
        // may change the main branch; a director's request simply has no
        // effect on this field, not an error.
        $canManageClinics = $resolver->has($request->user()?->clinicStaff, Permission::CLINIC_MANAGEMENT);

        if ($canManageClinics && $request->has('main_clinic_id')) {
            $oldMainClinicId = Setting::get('main_clinic_id');
            $newMainClinicId = $data['main_clinic_id'];

            if ((string) $oldMainClinicId !== (string) $newMainClinicId) {
                if ($newMainClinicId === null) {
                    Setting::forget('main_clinic_id');
                } else {
                    Setting::set('main_clinic_id', $newMainClinicId);
                }

                Audit::record(AuditLog::SETTINGS_CHANGED, null, [
                    'key' => 'main_clinic_id',
                    'value' => [$oldMainClinicId, $newMainClinicId],
                ]);
            }
        }

        return redirect()->route('system.settings.edit');
    }

    public function storeAcademicTerm(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_year' => ['required', 'string', 'max:255'],
            'semester' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $term = AcademicTerm::create($data);

        Audit::record(AuditLog::SETTINGS_CHANGED, $term, ['event' => 'academic_term_created', 'school_year' => $data['school_year'], 'semester' => $data['semester']]);

        return redirect()->route('system.settings.edit');
    }

    public function updateAcademicTerm(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($academicTerm, $data) {
            if ($data['is_active']) {
                AcademicTerm::query()->where('id', '!=', $academicTerm->id)->update(['is_active' => false]);
            }

            $academicTerm->update($data);

            Audit::record(AuditLog::SETTINGS_CHANGED, $academicTerm, ['event' => 'academic_term_updated', 'is_active' => $data['is_active']]);
        });

        return redirect()->route('system.settings.edit');
    }

    public function storeAcademicPeriod(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $period = $academicTerm->periods()->create($data);

        Audit::record(AuditLog::SETTINGS_CHANGED, $period, ['event' => 'academic_period_created', 'name' => $data['name']]);

        return redirect()->route('system.settings.edit');
    }

    public function destroyAcademicPeriod(AcademicPeriod $academicPeriod): RedirectResponse
    {
        Audit::record(AuditLog::SETTINGS_CHANGED, $academicPeriod, ['event' => 'academic_period_deleted', 'name' => $academicPeriod->name]);

        $academicPeriod->delete();

        return redirect()->route('system.settings.edit');
    }
}
