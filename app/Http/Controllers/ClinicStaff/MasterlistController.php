<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Department;
use App\Models\MasterlistAlias;
use App\Services\Masterlist\MasterlistImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Population masterlist import, inside System Settings (not a new module).
 * Preview and commit are two separate requests: preview() parses and matches
 * the file without writing anything; commit() applies the cached result from
 * the token preview() returned. Every response flashes to the session and is
 * re-read as an Inertia prop by SystemSettingsController::edit(), the same
 * convention the Inventory CSV import already uses.
 */
class MasterlistController extends Controller
{
    public function __construct(private MasterlistImportService $imports) {}

    public function preview(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'unit_type' => ['required', 'string', Rule::in([MasterlistAlias::TYPE_OFFICE, MasterlistAlias::TYPE_COLLEGE])],
        ]);

        $result = $this->imports->preview($request->file('file'), $data['unit_type']);

        return back()->with('masterlistPreview', $result);
    }

    public function commit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'term' => ['required', 'string', 'max:255'],
        ]);

        $result = $this->imports->commit($data['token'], $data['term']);

        return back()->with('masterlistImportResult', $result);
    }

    public function updateUnit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_type' => ['required', 'string', Rule::in([MasterlistAlias::TYPE_OFFICE, MasterlistAlias::TYPE_COLLEGE])],
            'unit_id' => ['required', 'integer'],
            'population' => ['required', 'integer', 'min:0'],
            'term' => ['required', 'string', 'max:255'],
        ]);

        $model = $data['unit_type'] === MasterlistAlias::TYPE_COLLEGE
            ? College::findOrFail($data['unit_id'])
            : Department::findOrFail($data['unit_id']);

        $this->imports->updateOne(
            $data['unit_type'],
            $model->id,
            $data['population'],
            $data['term'],
            'Manual entry ('.$data['term'].')',
        );

        return back()->with('status', 'population-updated');
    }

    public function storeAlias(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'alias_name' => ['required', 'string', 'max:255'],
            'unit_type' => ['required', 'string', Rule::in([MasterlistAlias::TYPE_OFFICE, MasterlistAlias::TYPE_COLLEGE])],
            'unit_id' => ['required', 'integer'],
        ]);

        if ($data['unit_type'] === MasterlistAlias::TYPE_COLLEGE) {
            College::findOrFail($data['unit_id']);
        } else {
            Department::findOrFail($data['unit_id']);
        }

        $this->imports->createAlias($data['alias_name'], $data['unit_type'], $data['unit_id']);

        return back()->with('status', 'alias-created');
    }
}
