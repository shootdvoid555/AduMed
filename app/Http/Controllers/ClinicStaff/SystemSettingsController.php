<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\AcademicTerm;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('ClinicStaff/SystemSettings/Edit', [
            'outbreakAttackRateThreshold' => (float) Setting::get('outbreak_attack_rate_threshold', 5.0),
            'academicTerms' => AcademicTerm::with('periods')
                ->orderByDesc('start_date')
                ->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'outbreak_attack_rate_threshold' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        Setting::set('outbreak_attack_rate_threshold', $data['outbreak_attack_rate_threshold']);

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

        AcademicTerm::create($data);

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

        $academicTerm->periods()->create($data);

        return redirect()->route('system.settings.edit');
    }

    public function destroyAcademicPeriod(AcademicPeriod $academicPeriod): RedirectResponse
    {
        $academicPeriod->delete();

        return redirect()->route('system.settings.edit');
    }
}
