<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClinicManagementController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ClinicStaff/ClinicManagement/Index', [
            'clinics' => Clinic::query()->orderBy('name')->get(['id', 'name', 'is_active', 'accepts_appointments', 'services']),
        ]);
    }

    public function edit(Clinic $clinic): Response
    {
        return Inertia::render('ClinicStaff/ClinicManagement/Edit', [
            'clinic' => $clinic->only(['id', 'name', 'is_active', 'accepts_appointments', 'services']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('clinics', 'name')],
        ]);

        Clinic::create([
            'name' => $data['name'],
            'is_active' => true,
            'services' => ['Cleaning', 'Pasta', 'General'],
        ]);

        return redirect()->route('clinic.management.index');
    }

    public function update(Request $request, Clinic $clinic): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255', Rule::unique('clinics', 'name')->ignore($clinic->id)],
            'is_active' => ['sometimes', 'boolean'],
            'accepts_appointments' => ['sometimes', 'boolean'],
            'services' => ['sometimes', 'array'],
            'services.*' => ['string', 'in:Cleaning,Pasta,General'],
        ]);

        $clinic->update($data);

        return redirect()->route('clinic.management.index');
    }

    public function destroy(Clinic $clinic): RedirectResponse
    {
        $clinic->delete();

        return redirect()->route('clinic.management.index');
    }
}
