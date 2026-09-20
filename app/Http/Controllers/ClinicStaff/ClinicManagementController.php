<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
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

        Clinic::create([
            'name' => $data['name'],
            'is_active' => true,
            'services' => Clinic::SERVICES,
        ]);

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

        return redirect()->route('system.settings.edit');
    }

    public function destroy(Clinic $clinic): RedirectResponse
    {
        $clinic->delete();

        return redirect()->route('system.settings.edit');
    }
}
