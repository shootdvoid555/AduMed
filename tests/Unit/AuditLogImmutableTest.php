<?php

use App\Models\AuditLog;

uses(Tests\TestCase::class, Illuminate\Foundation\Testing\RefreshDatabase::class);

it('refuses to update an audit log row', function () {
    $row = AuditLog::create(['action' => 'test.immutable']);

    expect(fn () => $row->update(['action' => 'test.changed']))->toThrow(LogicException::class);
});

it('refuses to delete an audit log row', function () {
    $row = AuditLog::create(['action' => 'test.immutable']);

    expect(fn () => $row->delete())->toThrow(LogicException::class);
});
