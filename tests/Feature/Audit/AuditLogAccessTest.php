<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\User;
use App\Support\Rbac\Role;

it('lets Director and Super Admin open the audit log', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))->get(route('audit.index'))->assertOk();
    $this->actingAs(staffUser(Role::SUPER_ADMIN))->get(route('audit.index'))->assertOk();
});

it('forbids nurse, physician and dentist from the audit log', function (string $role) {
    $this->actingAs(staffUser($role))->get(route('audit.index'))->assertForbidden();
})->with([Role::NURSE, Role::PHYSICIAN, Role::DENTIST]);

it('only shows a branch director rows for their own clinic', function () {
    $ownClinic = Clinic::firstOrCreate(['name' => 'Audit Access Own Clinic']);
    $otherClinic = Clinic::firstOrCreate(['name' => 'Audit Access Other Clinic']);

    $director = staffUser(Role::DIRECTOR);
    $director->clinicStaff->update(['clinic_branch' => 'Audit Access Own Clinic']);

    AuditLog::create(['action' => 'test.own_clinic', 'clinic_id' => $ownClinic->id]);
    AuditLog::create(['action' => 'test.other_clinic', 'clinic_id' => $otherClinic->id]);

    $response = $this->actingAs($director)->get(route('audit.index'));
    $response->assertOk();

    $actions = collect($response->viewData('page')['props']['logs']['data'])->pluck('action');

    expect($actions)->toContain('test.own_clinic');
    expect($actions)->not->toContain('test.other_clinic');
});
