<?php

use App\Models\Clinic;
use App\Models\Setting;
use App\Support\Rbac\Role;

it('keeps today\'s behavior when main_clinic_id is unset: ST nurse can receive, SV nurse cannot', function () {
    expect(Setting::get('main_clinic_id'))->toBeNull();

    $stNurse = staffUser(Role::NURSE);
    $stNurse->clinicStaff->update(['clinic_branch' => 'ST Clinic']);

    $this->actingAs($stNurse)->get(route('inventory.receive.index'))->assertOk();

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);

    $this->actingAs($svNurse)->get(route('inventory.receive.index'))->assertForbidden();
});

it('moves receive access to the configured main branch once a super admin sets it', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $superAdmin = staffUser(Role::SUPER_ADMIN);

    $this->actingAs($superAdmin)->patch(route('system.settings.update'), [
        'outbreak_attack_rate_threshold' => 5.0,
        'main_clinic_id' => $sv->id,
    ])->assertRedirect();

    expect((int) Setting::get('main_clinic_id'))->toBe($sv->id);

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);
    $this->actingAs($svNurse)->get(route('inventory.receive.index'))->assertOk();

    $stNurse = staffUser(Role::NURSE);
    $stNurse->clinicStaff->update(['clinic_branch' => 'ST Clinic']);
    $this->actingAs($stNurse)->get(route('inventory.receive.index'))->assertForbidden();
});

it('ignores a director\'s attempt to change the main branch setting', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->patch(route('system.settings.update'), [
        'outbreak_attack_rate_threshold' => 5.0,
        'main_clinic_id' => $sv->id,
    ])->assertRedirect();

    expect(Setting::get('main_clinic_id'))->toBeNull();
});

it('does not restrict distribution for any branch, before or after the setting is configured', function () {
    $sv = Clinic::where('name', 'SV Clinic')->first();

    $svNurse = staffUser(Role::NURSE);
    $svNurse->clinicStaff->update(['clinic_branch' => 'SV Clinic']);
    $this->actingAs($svNurse)->get(route('inventory.distribute.index'))->assertOk();

    $superAdmin = staffUser(Role::SUPER_ADMIN);
    $this->actingAs($superAdmin)->patch(route('system.settings.update'), [
        'outbreak_attack_rate_threshold' => 5.0,
        'main_clinic_id' => $sv->id,
    ])->assertRedirect();

    $stNurse = staffUser(Role::NURSE);
    $stNurse->clinicStaff->update(['clinic_branch' => 'ST Clinic']);
    $this->actingAs($stNurse)->get(route('inventory.distribute.index'))->assertOk();
});
