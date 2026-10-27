<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Services\Audit\Audit;
use App\Support\Rbac\Role;

it('writes one row with the right user, role, clinic, ip and action', function () {
    $clinic = Clinic::firstOrCreate(['name' => 'Audit Recorder Clinic']);
    $user = staffUser(Role::NURSE);
    // ClinicStaff recalculates clinic_id from clinic_branch on every save
    // (see ClinicStaff::booted()), so the branch name is what must be set.
    $user->clinicStaff->update(['clinic_branch' => 'Audit Recorder Clinic']);

    $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->get(route('profile.edit'));

    Audit::record('test.action', $clinic, ['field' => ['old', 'new']]);

    $row = AuditLog::where('action', 'test.action')->first();

    expect($row)->not->toBeNull();
    expect($row->user_id)->toBe($user->id);
    expect($row->role)->toBe(Role::NURSE);
    expect($row->clinic_id)->toBe($clinic->id);
    expect($row->ip_address)->toBe('203.0.113.9');
    expect($row->changes)->toBe(['field' => ['old', 'new']]);
});

it('reduces a sensitive field to "changed" instead of logging its value', function () {
    $user = staffUser(Role::DIRECTOR);

    $this->actingAs($user);

    Audit::record('test.sensitive', null, ['consultation_symptoms' => ['Fever', 'Cough'], 'quantity' => [1, 2]]);

    $row = AuditLog::where('action', 'test.sensitive')->first();

    expect($row->changes['consultation_symptoms'])->toBe('changed');
    expect($row->changes['quantity'])->toBe([1, 2]);
});

it('never lets a failed audit write reach the caller', function () {
    $user = staffUser(Role::DIRECTOR);
    $this->actingAs($user);

    // Invalid UTF-8 inside the JSON-cast `changes` column makes json_encode()
    // fail, which Eloquent turns into a JsonEncodingException on save; this
    // forces a real write failure without touching the schema (a DDL
    // statement like dropping the table would implicitly commit the
    // surrounding test transaction in SQLite and leak state into later tests).
    $thrown = null;
    try {
        Audit::record('test.failure', null, ['bad' => "\xB1\x31"]);
    } catch (Throwable $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeNull();
    expect(AuditLog::where('action', 'test.failure')->exists())->toBeFalse();
});
