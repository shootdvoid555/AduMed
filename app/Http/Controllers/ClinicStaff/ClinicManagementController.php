<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Services\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClinicManagementController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('clinics', 'name')],
        ]);

        $clinic = Clinic::create([
            'name' => $data['name'],
            'is_active' => true,
            'services' => Clinic::SERVICES,
        ]);

        Audit::record(AuditLog::CLINIC_CHANGED, $clinic, ['event' => 'created', 'name' => $data['name']]);

        return redirect()->route('system.settings.edit');
    }

    public function update(Request $request, Clinic $clinic): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255', Rule::unique('clinics', 'name')->ignore($clinic->id)],
            'is_active' => ['sometimes', 'boolean'],
            'accepts_appointments' => ['sometimes', 'boolean'],
            'services' => ['sometimes', 'array'],
            'services.*' => ['string', Rule::in(Clinic::SERVICES)],
        ]);

        $clinic->update($data);

        Audit::record(AuditLog::CLINIC_CHANGED, $clinic, array_merge(['event' => 'updated'], Audit::diff($clinic)));

        return redirect()->route('system.settings.edit');
    }

    public function destroy(Clinic $clinic): RedirectResponse
    {
        Audit::record(AuditLog::CLINIC_CHANGED, $clinic, ['event' => 'deleted', 'name' => $clinic->name]);

        $clinic->delete();

        return redirect()->route('system.settings.edit');
    }
}
