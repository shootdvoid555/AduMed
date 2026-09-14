<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('ClinicStaff/SystemSettings/Edit', [
            'outbreakAttackRateThreshold' => (float) Setting::get('outbreak_attack_rate_threshold', 5.0),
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
}
