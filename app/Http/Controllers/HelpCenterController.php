<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesPatient;
use App\Support\Help\HelpCenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Help Center: a FAQ and a User Manual, filtered to what the viewer may
 * use. Staff and patients share the page but not the content; see
 * HelpCenter for how visibility is decided.
 */
class HelpCenterController extends Controller
{
    use ResolvesPatient;

    public function __construct(private readonly HelpCenter $helpCenter) {}

    public function staff(Request $request): Response
    {
        return Inertia::render('Help/Index', [
            'audience' => HelpCenter::AUDIENCE_STAFF,
            ...$this->helpCenter->forStaff($request->user('web')?->clinicStaff),
        ]);
    }

    public function patient(Request $request): Response
    {
        $patient = $this->resolvePatient($request);
        $props = $this->patientProps($patient);

        return Inertia::render('Help/Index', [
            ...$props,
            'audience' => HelpCenter::AUDIENCE_PATIENT,
            ...$this->helpCenter->forPatient($props['apeEligible']),
        ]);
    }
}
