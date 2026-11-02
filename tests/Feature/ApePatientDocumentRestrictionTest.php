<?php

/**
 * Patient-side APE document rules:
 *
 *   record / document          delete    replace
 *   pending, unreviewed        allowed   allowed
 *   pending, reviewed          blocked   allowed (resets the review)
 *   cleared                    blocked   blocked
 *
 * Any academic year. Staff-side deletion has its own rules
 * (ApeStaffDocumentDeletionTest). A successful patient
 * deletion is audit-logged. All fixtures are synthetic on a faked disk.
 */

use App\Models\ApeDocument;
use App\Models\ApeRecord;
use App\Models\ApeRequiredTest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Ape\ApeDocumentUploader;
use App\Support\AcademicYear;
use App\Support\Rbac\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('ape.documents_disk'));
});

function apdPatient(string $type, int $offset = 0): Student|Employee
{
    $base = [
        'first_name' => 'Apd',
        'last_name' => 'Patient',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ];

    return $type === 'employee'
        ? Employee::create(['employee_number' => 2026070001 + $offset, 'email' => "apd-e{$offset}@example.com", ...$base])
        // Regular students have no APE; student assistants do.
        : Student::create(['student_number' => 202607001 + $offset, 'email' => "apd-s{$offset}@example.com", 'is_student_assistant' => true, ...$base]);
}

/** A stored document on a record owned by $patient, in the given state. */
function apdDocument(Student|Employee $patient, string $status = ApeRecord::STATUS_PENDING, bool $reviewed = false, ?string $year = null): ApeDocument
{
    $record = ApeRecord::create([
        ($patient instanceof Employee ? 'employee_number' : 'student_number') => $patient->getKey(),
        'academic_year' => $year ?? AcademicYear::current(),
        'status' => $status,
    ]);

    $test = $record->requiredTests()->create(['test_type' => ApeRequiredTest::COMPLETE_BLOOD_COUNT, 'is_default' => true]);

    $path = "ape/{$record->id}/original.pdf";
    Storage::disk(config('ape.documents_disk'))->put($path, 'original-contents');

    return ApeDocument::create([
        'ape_required_test_id' => $test->id,
        'file_path' => $path,
        'original_filename' => 'private-lab-result.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 17,
        'uploaded_by_type' => $patient instanceof Employee ? 'employee' : 'student',
        'uploaded_by_id' => $patient->getKey(),
        'uploaded_at' => now(),
        'reviewed_at' => $reviewed ? now() : null,
    ]);
}

function apdType(Student|Employee $patient): string
{
    return $patient instanceof Employee ? 'employee' : 'student';
}

function apdDelete($test, Student|Employee $patient, ApeDocument $document)
{
    return $test->actingAs($patient, apdType($patient))
        ->deleteJson(route(apdType($patient).'.ape.compliance.document.destroy', $document));
}

function apdReplace($test, Student|Employee $patient, ApeDocument $document)
{
    return $test->actingAs($patient, apdType($patient))
        ->postJson(route(apdType($patient).'.ape.compliance.document.store', $document->ape_required_test_id), [
            'file' => UploadedFile::fake()->create('new.pdf', 50, 'application/pdf'),
        ]);
}

/** The document is exactly as it was: same row, same file, same review. */
function apdAssertUntouched(ApeDocument $document): void
{
    $fresh = ApeDocument::find($document->id);

    expect($fresh)->not->toBeNull()
        ->and($fresh->file_path)->toBe($document->file_path)
        ->and($fresh->reviewed_at?->toIso8601String())->toBe($document->reviewed_at?->toIso8601String());
    Storage::disk(config('ape.documents_disk'))->assertExists($document->file_path);
    expect(Storage::disk(config('ape.documents_disk'))->allFiles("ape/{$fresh->requiredTest->ape_record_id}"))->toHaveCount(1);
}

function apdDeletionEvents()
{
    return AuditLog::where('action', AuditLog::APE_DOCUMENT_DELETED)->get();
}

dataset('patient types', ['student', 'employee']);

// --- Allowed -----------------------------------------------------------------

it('lets a patient delete a pending, unreviewed document, and audits it', function (string $type) {
    $patient = apdPatient($type);
    $document = apdDocument($patient);

    apdDelete($this, $patient, $document)->assertOk();

    expect(ApeDocument::find($document->id))->toBeNull();
    Storage::disk(config('ape.documents_disk'))->assertMissing($document->file_path);

    $event = apdDeletionEvents()->sole();
    expect($event->subject_type)->toBe('ApeDocument')
        ->and($event->subject_id)->toBe((string) $document->id)
        ->and($event->created_at)->not->toBeNull()
        ->and($event->changes)->toBe([
            'by' => 'patient',
            'patient_type' => $type,
            'ape_record_id' => $document->requiredTest->ape_record_id,
        ])
        // Same rule as the privacy-consent event: never the patient number.
        ->and($event->changes)->not->toHaveKey('patient_id')
        ->and(json_encode($event->changes))->not->toContain((string) $patient->getKey());

    // Nothing identifying beyond the ids: no filename, path, or email.
    $json = json_encode($event->toArray());
    expect($json)->not->toContain('private-lab-result')
        ->and($json)->not->toContain($document->file_path)
        ->and($json)->not->toContain($patient->email);
})->with('patient types');

it('lets a patient replace a pending, unreviewed document', function (string $type) {
    $patient = apdPatient($type);
    $document = apdDocument($patient);

    apdReplace($this, $patient, $document)->assertCreated();

    $fresh = $document->fresh();
    expect($fresh->file_path)->not->toBe($document->file_path)
        ->and($fresh->original_filename)->toBe('new.pdf');
    Storage::disk(config('ape.documents_disk'))->assertMissing($document->file_path);
})->with('patient types');

it('lets a patient replace a reviewed document on an uncleared record, resetting the review', function (string $type) {
    $patient = apdPatient($type);
    $document = apdDocument($patient, reviewed: true);

    apdReplace($this, $patient, $document)->assertCreated();

    $fresh = $document->fresh();
    expect($fresh->original_filename)->toBe('new.pdf')
        ->and($fresh->reviewed_at)->toBeNull()
        ->and($fresh->reviewed_by)->toBeNull();
})->with('patient types');

// --- Blocked -----------------------------------------------------------------

it('refuses to delete a reviewed document on an uncleared record', function (string $type) {
    $patient = apdPatient($type);
    $document = apdDocument($patient, reviewed: true);

    apdDelete($this, $patient, $document)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The clinic has already reviewed this document, so it can no longer be deleted. You can replace it with a new file instead.');

    apdAssertUntouched($document);
    expect(apdDeletionEvents())->toBeEmpty();
})->with('patient types');

it('refuses to delete or replace any document on a cleared record', function (string $type, bool $reviewed) {
    $patient = apdPatient($type);
    $document = apdDocument($patient, ApeRecord::STATUS_CLEARED, $reviewed);
    $message = 'This Annual Physical Exam has already been cleared, so its documents can no longer be changed. Please contact the clinic if something needs correcting.';

    apdDelete($this, $patient, $document)->assertUnprocessable()->assertJsonPath('message', $message);
    apdReplace($this, $patient, $document)->assertUnprocessable()->assertJsonPath('message', $message);

    apdAssertUntouched($document);
    expect(apdDeletionEvents())->toBeEmpty();
})->with('patient types')->with(['reviewed' => true, 'unreviewed (inconsistent data)' => false]);

it('applies the same rules to past academic years', function () {
    $patient = apdPatient('employee');
    $pastYear = '2020-2021';

    $cleared = apdDocument($patient, ApeRecord::STATUS_CLEARED, true, $pastYear);
    apdDelete($this, $patient, $cleared)->assertUnprocessable();
    apdReplace($this, $patient, $cleared)->assertUnprocessable();
    apdAssertUntouched($cleared);

    $reviewed = apdDocument(apdPatient('employee', 1), reviewed: true, year: '2021-2022');
    $owner = Employee::find($reviewed->uploaded_by_id);
    apdDelete($this, $owner, $reviewed)->assertUnprocessable();
    apdAssertUntouched($reviewed);

    $open = apdDocument(apdPatient('employee', 2), year: '2022-2023');
    apdDelete($this, Employee::find($open->uploaded_by_id), $open)->assertOk();
    expect(ApeDocument::find($open->id))->toBeNull();
});

it('still refuses another patient\'s documents with 403, before any state rule', function () {
    $owner = apdPatient('employee');
    $other = apdPatient('employee', 1);
    $document = apdDocument($owner);

    apdDelete($this, $other, $document)->assertForbidden();
    apdReplace($this, $other, $document)->assertForbidden();

    apdAssertUntouched($document);
    expect(apdDeletionEvents())->toBeEmpty();
});

it('records no deletion event when the database delete fails', function () {
    $patient = apdPatient('employee');
    $document = apdDocument($patient);

    ApeDocument::deleting(fn () => false); // e.g. a listener vetoing the delete

    apdDelete($this, $patient, $document);

    expect(ApeDocument::find($document->id))->not->toBeNull()
        ->and(apdDeletionEvents())->toBeEmpty();
});

it('shows a patient deletion on the existing audit log page', function () {
    $patient = apdPatient('student');
    $document = apdDocument($patient);
    apdDelete($this, $patient, $document)->assertOk();

    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->get(route('audit.index', ['action' => 'ape.']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('logs.data.0.action', AuditLog::APE_DOCUMENT_DELETED)
            ->where('logs.data.0.subject_type', 'ApeDocument')
            ->where('logs.data.0.subject_id', (string) $document->id)
            ->where('logs.data.0.changes.patient_type', 'student'));
});

// --- Staff side unchanged ------------------------------------------------------

// Staff replacement is unchanged; staff deletion follows its own rules (see
// ApeStaffDocumentDeletionTest), so a reviewed document is refused there too.
it('leaves staff free to replace documents on cleared records, but not to delete reviewed ones', function () {
    $staff = staffUser(Role::DIRECTOR);
    $cleared = apdDocument(apdPatient('employee'), ApeRecord::STATUS_CLEARED, true);
    $reviewed = apdDocument(apdPatient('employee', 1), reviewed: true);

    $this->actingAs($staff)
        ->postJson(route('ape.compliance.required-tests.document.store', $cleared->ape_required_test_id), [
            'file' => UploadedFile::fake()->create('staff.pdf', 50, 'application/pdf'),
        ])->assertCreated();
    expect($cleared->fresh()->original_filename)->toBe('staff.pdf')
        ->and($cleared->fresh()->requiredTest->record->status)->toBe(ApeRecord::STATUS_CLEARED);

    $this->actingAs($staff)->deleteJson(route('ape.compliance.documents.destroy', $reviewed))->assertStatus(422);
    apdAssertUntouched($reviewed);
    expect(apdDeletionEvents())->toBeEmpty();
});

// --- Decision made on locked, freshly read rows --------------------------------
//
// SQLite (the test database) has no row locks and runs one connection, so a
// true concurrent transaction cannot be exercised here. These tests instead
// change the rows *after* route model binding has loaded the document — the
// window a concurrent staff review or clearance would land in — and prove the
// decision uses the re-read rows, inside the delete's transaction, with the
// audit event written only after commit.

/** Run $change once, right after route model binding first loads the document. */
function apdAfterBinding(callable $change): void
{
    $fired = false;
    ApeDocument::retrieved(function () use (&$fired, $change) {
        if (! $fired) {
            $fired = true;
            $change();
        }
    });
}

it('blocks the delete when a staff review lands after the document was loaded', function () {
    $patient = apdPatient('employee');
    $document = apdDocument($patient);

    apdAfterBinding(fn () => DB::table('ape_documents')->where('id', $document->id)->update(['reviewed_at' => now()]));

    apdDelete($this, $patient, $document)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The clinic has already reviewed this document, so it can no longer be deleted. You can replace it with a new file instead.');

    expect(ApeDocument::find($document->id))->not->toBeNull()
        ->and(apdDeletionEvents())->toBeEmpty();
    Storage::disk(config('ape.documents_disk'))->assertExists($document->file_path);
});

it('blocks the delete when a staff clearance lands after the document was loaded', function () {
    $patient = apdPatient('student');
    $document = apdDocument($patient);

    apdAfterBinding(fn () => DB::table('ape_records')->where('id', $document->requiredTest->ape_record_id)->update(['status' => ApeRecord::STATUS_CLEARED]));

    apdDelete($this, $patient, $document)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This Annual Physical Exam has already been cleared, so its documents can no longer be changed. Please contact the clinic if something needs correcting.');

    expect(ApeDocument::find($document->id))->not->toBeNull()
        ->and(apdDeletionEvents())->toBeEmpty();
    Storage::disk(config('ape.documents_disk'))->assertExists($document->file_path);
});

it('deletes inside a transaction and audits only after it commits', function () {
    $patient = apdPatient('employee');
    $document = apdDocument($patient);
    $seen = null;

    ApeDocument::deleting(function () use (&$seen) {
        $seen = ['level' => DB::transactionLevel(), 'events' => apdDeletionEvents()->count()];
    });

    apdDelete($this, $patient, $document)->assertOk();

    expect($seen['level'])->toBeGreaterThan(DB::transactionLevel())
        ->and($seen['events'])->toBe(0)
        ->and(apdDeletionEvents())->toHaveCount(1);
});

it('rolls back and audits nothing when the delete is refused for ownership', function () {
    $document = apdDocument(apdPatient('employee'));

    apdDelete($this, apdPatient('employee', 1), $document)->assertForbidden();

    expect(ApeDocument::find($document->id))->not->toBeNull()
        ->and(apdDeletionEvents())->toBeEmpty();
});

// --- Replacement under the parent-record lock ----------------------------------
//
// As above, SQLite cannot show two connections blocking each other. These
// prove the replacement decides on the re-read record, runs its writes inside
// the transaction that holds the lock, that clearance takes the same lock
// before reading review state, and that a rollback leaves nothing half-done.

it('blocks a replacement when a clearance lands after the required test was loaded', function () {
    $patient = apdPatient('employee');
    $document = apdDocument($patient, reviewed: true);

    $fired = false;
    ApeRequiredTest::retrieved(function (ApeRequiredTest $test) use (&$fired) {
        if (! $fired) {
            $fired = true;
            DB::table('ape_records')->where('id', $test->ape_record_id)->update(['status' => ApeRecord::STATUS_CLEARED]);
        }
    });

    apdReplace($this, $patient, $document)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This Annual Physical Exam has already been cleared, so its documents can no longer be changed. Please contact the clinic if something needs correcting.');

    apdAssertUntouched($document);
});

it('writes the replacement row inside the transaction that holds the record lock', function () {
    $patient = apdPatient('student');
    $document = apdDocument($patient, reviewed: true);
    $level = null;

    ApeDocument::saving(function () use (&$level) {
        $level = DB::transactionLevel();
    });

    apdReplace($this, $patient, $document)->assertCreated();

    expect($level)->toBeGreaterThan(DB::transactionLevel())
        ->and($document->fresh()->reviewed_at)->toBeNull();
    Storage::disk(config('ape.documents_disk'))->assertMissing($document->file_path);
});

it('leaves the original document and file intact when the replacement fails', function () {
    $patient = apdPatient('employee');
    $document = apdDocument($patient, reviewed: true);

    ApeDocument::saved(fn () => throw new RuntimeException('database write failed'));

    apdReplace($this, $patient, $document)->assertServerError();

    // Same row, same file, review untouched, and the new file cleaned up.
    apdAssertUntouched($document);
});

it('keeps the previous file until the surrounding transaction commits', function () {
    $patient = apdPatient('employee');
    $document = apdDocument($patient);
    $disk = Storage::disk(config('ape.documents_disk'));

    try {
        DB::transaction(function () use ($document) {
            app(ApeDocumentUploader::class)->upload(
                $document->requiredTest,
                UploadedFile::fake()->create('new.pdf', 50, 'application/pdf'),
                'employee',
                1,
            );

            throw new RuntimeException('rolled back after the upload');
        });
    } catch (RuntimeException) {
    }

    // The row rolled back to the old path, and that file still exists.
    expect($document->fresh()->file_path)->toBe($document->file_path);
    $disk->assertExists($document->file_path);
});

it('clears inside a transaction, re-reading the record under the same lock', function () {
    $document = apdDocument(apdPatient('employee'), reviewed: true);
    $record = $document->requiredTest->record;
    $level = null;

    ApeRecord::updating(function () use (&$level) {
        $level = DB::transactionLevel();
    });

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->postJson(route('ape.compliance.clear', $record))
        ->assertOk()
        ->assertJsonPath('status', ApeRecord::STATUS_CLEARED);

    expect($level)->toBeGreaterThan(DB::transactionLevel())
        ->and(AuditLog::where('action', AuditLog::APE_CLEARED)->count())->toBe(1);
});

it('refuses clearance decided on review state reset after the record was loaded', function () {
    $document = apdDocument(apdPatient('employee'), reviewed: true);
    $record = $document->requiredTest->record;

    // A replacement committing just after the route loaded the record.
    $fired = false;
    ApeRecord::retrieved(function () use (&$fired, $document) {
        if (! $fired) {
            $fired = true;
            DB::table('ape_documents')->where('id', $document->id)->update(['reviewed_at' => null]);
        }
    });

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->postJson(route('ape.compliance.clear', $record))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Every required test must be uploaded and reviewed before clearance.');

    expect($record->fresh()->status)->toBe(ApeRecord::STATUS_PENDING)
        ->and(AuditLog::where('action', AuditLog::APE_CLEARED)->count())->toBe(0);
});

// --- Staff review under the same lock order --------------------------------------
//
// SQLite cannot show row locks. These check the order of the locked re-reads
// (record, then document) via the query log, that the update runs inside the
// transaction, and the decision against rows changed after route binding.

function apdReview($test, ApeDocument $document, bool $reviewed)
{
    return $test->actingAs(staffUser(Role::DIRECTOR))
        ->patchJson(route('ape.compliance.required-tests.review', $document->ape_required_test_id), ['reviewed' => $reviewed]);
}

it('reviews and unreviews a document with the same metadata as before', function () {
    $document = apdDocument(apdPatient('employee'));
    $staff = staffUser(Role::DIRECTOR);

    $response = $this->actingAs($staff)
        ->patchJson(route('ape.compliance.required-tests.review', $document->ape_required_test_id), ['reviewed' => true])
        ->assertOk();

    $fresh = $document->fresh();
    expect($fresh->reviewed_at)->not->toBeNull()
        ->and($fresh->reviewed_by)->toBe($staff->clinicStaff->id)
        ->and($response->json())->toBe(['reviewed_at' => $fresh->reviewed_at->toIso8601String()]);

    $this->actingAs($staff)
        ->patchJson(route('ape.compliance.required-tests.review', $document->ape_required_test_id), ['reviewed' => false])
        ->assertOk()
        ->assertExactJson(['reviewed_at' => null]);

    expect($document->fresh()->reviewed_at)->toBeNull()
        ->and($document->fresh()->reviewed_by)->toBeNull();
});

it('re-reads the record before the document, and updates inside the transaction', function () {
    $document = apdDocument(apdPatient('employee'));
    $level = null;
    ApeDocument::updating(function () use (&$level) {
        $level = DB::transactionLevel();
    });

    $base = DB::transactionLevel();
    DB::enableQueryLog();
    apdReview($this, $document, true)->assertOk();

    $tables = collect(DB::getQueryLog())
        ->pluck('query')
        ->map(fn (string $sql) => preg_match('/^select .* from "(ape_records|ape_documents)"/i', $sql, $m) ? $m[1] : null)
        ->filter()
        ->values();

    // The last two reads before the update are the locked re-reads, in order.
    expect($tables->slice(-2)->values()->all())->toBe(['ape_records', 'ape_documents'])
        ->and($level)->toBeGreaterThan($base);
});

it('refuses to review a document deleted after the request loaded the test, as "no document"', function () {
    $document = apdDocument(apdPatient('employee'));

    $fired = false;
    ApeRequiredTest::retrieved(function () use (&$fired, $document) {
        if (! $fired) {
            $fired = true;
            DB::table('ape_documents')->where('id', $document->id)->delete();
        }
    });

    apdReview($this, $document, true)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'No document has been uploaded for this test yet.');

    expect(ApeDocument::find($document->id))->toBeNull();
});

it('only ever reviews the document belonging to the requested test', function () {
    $mine = apdDocument(apdPatient('employee'));
    $otherRecord = apdDocument(apdPatient('employee', 1))->requiredTest->record;
    $emptyTest = $otherRecord->requiredTests()->create(['test_type' => ApeRequiredTest::URINALYSIS, 'is_default' => false]);

    // The document is moved to another record's test mid-request. The locked
    // lookup is by the requested test, so it finds nothing to review.
    $fired = false;
    ApeRequiredTest::retrieved(function () use (&$fired, $mine, $emptyTest) {
        if (! $fired) {
            $fired = true;
            DB::table('ape_documents')->where('id', $mine->id)->update(['ape_required_test_id' => $emptyTest->id]);
        }
    });

    apdReview($this, $mine, true)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'No document has been uploaded for this test yet.');

    expect($mine->fresh()->reviewed_at)->toBeNull();
});

it('reviews the replacement, not a stale copy, when a replacement lands mid-request', function () {
    $patient = apdPatient('employee');
    $document = apdDocument($patient, reviewed: true);

    // A patient replacement committing after binding: new file, review reset.
    $fired = false;
    ApeRequiredTest::retrieved(function () use (&$fired, $document) {
        if (! $fired) {
            $fired = true;
            DB::table('ape_documents')->where('id', $document->id)
                ->update(['file_path' => 'ape/replaced.pdf', 'original_filename' => 'replaced.pdf', 'reviewed_at' => null, 'reviewed_by' => null]);
        }
    });

    // An unreview acts on the current row; the replacement's path survives.
    apdReview($this, $document, false)->assertOk()->assertExactJson(['reviewed_at' => null]);

    expect($document->fresh()->file_path)->toBe('ape/replaced.pdf');
});

it('keeps clearance working after a review', function () {
    $document = apdDocument(apdPatient('employee'));
    $record = $document->requiredTest->record;

    $this->actingAs(staffUser(Role::DIRECTOR))->postJson(route('ape.compliance.clear', $record))->assertUnprocessable();
    apdReview($this, $document, true)->assertOk();
    $this->actingAs(staffUser(Role::DIRECTOR))->postJson(route('ape.compliance.clear', $record))
        ->assertOk()->assertJsonPath('status', ApeRecord::STATUS_CLEARED);
});
