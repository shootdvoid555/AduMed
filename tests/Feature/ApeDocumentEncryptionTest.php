<?php

/**
 * Application-level encryption of APE document files (ApeDocumentStorage).
 * Synthetic bytes and faked disks only.
 */

use App\Models\ApeDocument;
use App\Models\ApeRecord;
use App\Models\ApeRequiredTest;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Ape\ApeDocumentStorage;
use App\Support\AcademicYear;
use App\Support\Rbac\Role;
use Illuminate\Encryption\Encrypter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;

const ENC_PDF = "%PDF-1.4\n%synthetic-ape-body\n%%EOF\n";

beforeEach(function () {
    Storage::fake(config('ape.documents_disk'));
});

function encEmployee(int $number): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Enc',
        'last_name' => 'Employee'.$number,
        'email' => "enc-employee{$number}@example.com",
        'phone' => '09171234568',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);
}

function encRequiredTestFor(Employee|Student $patient): ApeRequiredTest
{
    $record = ApeRecord::create([
        ($patient instanceof Employee ? 'employee_number' : 'student_number') => $patient->getKey(),
        'academic_year' => AcademicYear::current(),
        'status' => ApeRecord::STATUS_PENDING,
    ]);

    return $record->requiredTests()->create([
        'test_type' => ApeRequiredTest::COMPLETE_BLOOD_COUNT,
        'is_default' => true,
    ]);
}

/** A document row whose file holds exactly $stored on the configured disk. */
function encDocumentWithStored(string $stored, ?Employee $patient = null): ApeDocument
{
    $test = encRequiredTestFor($patient ?? encEmployee(random_int(2026100000, 2026199999)));
    $path = 'ape/'.$test->ape_record_id.'/stored.bin';
    Storage::disk(config('ape.documents_disk'))->put($path, $stored);

    return ApeDocument::create([
        'ape_required_test_id' => $test->id,
        'file_path' => $path,
        'original_filename' => 'result.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => strlen($stored),
        'uploaded_by_type' => 'clinic_staff',
        'uploaded_by_id' => 0,
        'uploaded_at' => now(),
    ]);
}

function encStoredBytes(ApeDocument $document): string
{
    return Storage::disk(config('ape.documents_disk'))->get($document->file_path);
}

// --- upload encrypts, download round-trips -----------------------------------------

it('stores uploads encrypted and downloads the original bytes', function (string $name, string $contents, string $mime) {
    $test = encRequiredTestFor(encEmployee(2026100001));

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('ape.compliance.required-tests.document.store', $test), [
            'file' => UploadedFile::fake()->createWithContent($name, $contents),
        ])
        ->assertCreated();

    $document = $test->fresh()->document;
    $stored = encStoredBytes($document);

    expect($stored)->toStartWith(ApeDocumentStorage::MAGIC)
        ->and(str_contains($stored, substr($contents, 0, 8)))->toBeFalse()
        ->and($document->original_filename)->toBe($name);

    $response = test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertOk()
        ->assertHeader('Content-Type', $mime);

    expect($response->getContent())->toBe($contents);
})->with([
    'pdf' => ['result.pdf', ENC_PDF, 'application/pdf'],
    'png' => ['scan.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='), 'image/png'],
    'jpeg' => ['scan.jpg', base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='), 'image/jpeg'],
]);

it('encrypts patient uploads too and lets the owner download them', function () {
    $employee = encEmployee(2026100002);
    $test = encRequiredTestFor($employee);

    test()->actingAs($employee, 'employee')
        ->post(route('employee.ape.compliance.document.store', $test), [
            'file' => UploadedFile::fake()->createWithContent('result.pdf', ENC_PDF),
        ])
        ->assertCreated();

    $document = $test->fresh()->document;
    expect(encStoredBytes($document))->toStartWith(ApeDocumentStorage::MAGIC);

    $response = test()->actingAs($employee, 'employee')
        ->get(route('employee.ape.compliance.document.download', $document))
        ->assertOk();

    expect($response->getContent())->toBe(ENC_PDF);
});

it('replaces a document with a freshly encrypted file on re-upload', function () {
    $test = encRequiredTestFor(encEmployee(2026100003));
    $staff = staffUser(Role::DIRECTOR);
    $second = ENC_PDF."%second\n";

    foreach ([ENC_PDF, $second] as $contents) {
        test()->actingAs($staff)
            ->post(route('ape.compliance.required-tests.document.store', $test), [
                'file' => UploadedFile::fake()->createWithContent('result.pdf', $contents),
            ])
            ->assertCreated();
    }

    $document = $test->fresh()->document;
    expect(encStoredBytes($document))->toStartWith(ApeDocumentStorage::MAGIC)
        ->and(Storage::disk(config('ape.documents_disk'))->allFiles())->toHaveCount(1);

    expect(test()->actingAs($staff)->get(route('ape.compliance.documents.download', $document))->getContent())
        ->toBe($second);
});

it('works on an S3-style disk, since only the Storage abstraction is used', function () {
    config(['ape.documents_disk' => 's3']);
    Storage::fake('s3');
    $test = encRequiredTestFor(encEmployee(2026100004));
    $staff = staffUser(Role::SUPER_ADMIN);

    test()->actingAs($staff)
        ->post(route('ape.compliance.required-tests.document.store', $test), [
            'file' => UploadedFile::fake()->createWithContent('result.pdf', ENC_PDF),
        ])
        ->assertCreated();

    $document = $test->fresh()->document;
    expect(Storage::disk('s3')->get($document->file_path))->toStartWith(ApeDocumentStorage::MAGIC);

    expect(test()->actingAs($staff)->get(route('ape.compliance.documents.download', $document))->getContent())
        ->toBe(ENC_PDF);
});

// --- legacy plaintext --------------------------------------------------------------

it('serves legacy plaintext while it is allowed and refuses it once disallowed', function () {
    $document = encDocumentWithStored(ENC_PDF);
    $staff = staffUser(Role::DIRECTOR);

    expect(test()->actingAs($staff)->get(route('ape.compliance.documents.download', $document))->getContent())
        ->toBe(ENC_PDF);

    config(['ape.allow_plaintext_documents' => false]);

    $response = test()->actingAs($staff)
        ->get(route('ape.compliance.documents.download', $document))
        ->assertStatus(500);
    expect($response->getContent())->not->toContain('synthetic-ape-body');
});

// --- failure handling --------------------------------------------------------------

it('returns 404 when the stored file is missing', function () {
    $document = encDocumentWithStored(ENC_PDF);
    Storage::disk(config('ape.documents_disk'))->delete($document->file_path);

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertNotFound();
});

it('fails safely, without serving the payload, for corrupted or invalid ciphertext', function (callable $makeStored) {
    $document = encDocumentWithStored($makeStored());
    $stored = encStoredBytes($document);

    $response = test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertStatus(500);

    $payload = substr($stored, strlen(ApeDocumentStorage::MAGIC), 24);
    if ($payload !== '') {
        expect($response->getContent())->not->toContain($payload);
    }
    expect($response->getContent())->not->toContain('synthetic-ape-body');
})->with([
    'garbage after marker' => [fn () => ApeDocumentStorage::MAGIC.'not-a-valid-payload'],
    'marker only' => [fn () => ApeDocumentStorage::MAGIC],
    'tampered ciphertext' => [function () {
        $payload = Crypt::encryptString(ENC_PDF);
        $decoded = json_decode(base64_decode($payload), true);
        $decoded['value'] = strrev($decoded['value']);

        return ApeDocumentStorage::MAGIC.base64_encode(json_encode($decoded));
    }],
    'ciphertext from another key' => [function () {
        $other = new Encrypter(random_bytes(32), 'AES-256-CBC');

        return ApeDocumentStorage::MAGIC.$other->encryptString(ENC_PDF);
    }],
]);

it('keeps authorization in front of decryption', function () {
    $owner = encEmployee(2026100005);
    $stranger = encEmployee(2026100006);
    $document = encDocumentWithStored(ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF), $owner);

    test()->actingAs(staffUser(Role::NURSE))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertForbidden();

    test()->actingAs($stranger, 'employee')
        ->get(route('employee.ape.compliance.document.download', $document))
        ->assertForbidden();

    test()->actingAs($owner, 'employee')
        ->get(route('employee.ape.compliance.document.download', $document))
        ->assertOk();
});

it('lets global staff of any branch download encrypted documents', function () {
    $document = encDocumentWithStored(ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF));

    foreach ([null, 'ST', 'SV'] as $branch) {
        $user = staffUser(Role::DIRECTOR);
        $user->clinicStaff->update(['clinic_branch' => $branch]);

        expect(test()->actingAs($user)->get(route('ape.compliance.documents.download', $document))->getContent())
            ->toBe(ENC_PDF);
    }
});

// --- migration command -------------------------------------------------------------

it('only reports on a dry run and leaves plaintext untouched', function () {
    $document = encDocumentWithStored(ENC_PDF);

    $this->artisan('ape:encrypt-documents')->assertSuccessful();

    expect(encStoredBytes($document))->toBe(ENC_PDF);
});

it('encrypts plaintext files with --apply, verifies them, and is idempotent', function () {
    $plain = encDocumentWithStored(ENC_PDF);
    $encrypted = encDocumentWithStored(ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF));
    $before = encStoredBytes($encrypted);

    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();

    expect(encStoredBytes($plain))->toStartWith(ApeDocumentStorage::MAGIC)
        ->and(encStoredBytes($encrypted))->toBe($before);

    $afterFirst = encStoredBytes($plain);
    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();
    expect(encStoredBytes($plain))->toBe($afterFirst);

    expect(test()->actingAs(staffUser(Role::DIRECTOR))->get(route('ape.compliance.documents.download', $plain))->getContent())
        ->toBe(ENC_PDF);
});

it('fails the command, without rewriting anything, for a marked file that does not decrypt', function () {
    $broken = encDocumentWithStored(ApeDocumentStorage::MAGIC.'garbage');
    $plain = encDocumentWithStored(ENC_PDF);

    $this->artisan('ape:encrypt-documents --apply')->assertFailed();

    expect(encStoredBytes($broken))->toBe(ApeDocumentStorage::MAGIC.'garbage')
        ->and(encStoredBytes($plain))->toStartWith(ApeDocumentStorage::MAGIC);
});

it('does not treat rows whose file is missing as a successful migration', function () {
    $document = encDocumentWithStored(ENC_PDF);
    Storage::disk(config('ape.documents_disk'))->delete($document->file_path);

    $this->artisan('ape:encrypt-documents --apply')->assertFailed();
});

// --- migration recovery ------------------------------------------------------------

function encDecryptStored(ApeDocument $document): string
{
    return Crypt::decryptString(substr(encStoredBytes($document), strlen(ApeDocumentStorage::MAGIC)));
}

it('resumes an interrupted run: a verified temporary copy repairs an original truncated mid-overwrite', function () {
    $document = encDocumentWithStored(ENC_PDF);
    $disk = Storage::disk(config('ape.documents_disk'));
    $full = ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF);

    $disk->put($document->file_path.'.enc-tmp', $full);
    $disk->put($document->file_path, substr($full, 0, 20));

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertStatus(500);

    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();

    expect(encDecryptStored($document))->toBe(ENC_PDF)
        ->and($disk->exists($document->file_path.'.enc-tmp'))->toBeFalse();
    expect(test()->actingAs(staffUser(Role::DIRECTOR))->get(route('ape.compliance.documents.download', $document))->getContent())
        ->toBe(ENC_PDF);
});

it('also repairs an original emptied mid-overwrite', function () {
    $document = encDocumentWithStored(ENC_PDF);
    $disk = Storage::disk(config('ape.documents_disk'));

    $disk->put($document->file_path.'.enc-tmp', ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF));
    $disk->put($document->file_path, '');

    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();

    expect(encDecryptStored($document))->toBe(ENC_PDF);
});

it('resumes when only the temporary copy was written and the plaintext is still intact', function () {
    $document = encDocumentWithStored(ENC_PDF);
    $disk = Storage::disk(config('ape.documents_disk'));
    $disk->put($document->file_path.'.enc-tmp', ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF));

    // Still downloadable as legacy plaintext mid-migration.
    expect(test()->actingAs(staffUser(Role::DIRECTOR))->get(route('ape.compliance.documents.download', $document))->getContent())
        ->toBe(ENC_PDF);

    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();

    expect(encDecryptStored($document))->toBe(ENC_PDF)
        ->and($disk->exists($document->file_path.'.enc-tmp'))->toBeFalse();
});

it('never overwrites genuine plaintext with an unrelated leftover temporary copy', function () {
    $document = encDocumentWithStored(ENC_PDF);
    Storage::disk(config('ape.documents_disk'))
        ->put($document->file_path.'.enc-tmp', ApeDocumentStorage::MAGIC.Crypt::encryptString('some other document'));

    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();

    expect(encDecryptStored($document))->toBe(ENC_PDF);
});

it('leaves no temporary copies behind on a clean run', function () {
    encDocumentWithStored(ENC_PDF);
    encDocumentWithStored(ENC_PDF."%two\n");

    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();

    $leftovers = collect(Storage::disk(config('ape.documents_disk'))->allFiles())
        ->filter(fn ($file) => str_ends_with($file, '.enc-tmp'));
    expect($leftovers)->toBeEmpty();
});

it('does not count a failed storage write as migrated, leaves the plaintext intact and exits nonzero', function () {
    $document = encDocumentWithStored(ENC_PDF);
    $dir = Storage::disk(config('ape.documents_disk'))->path(dirname($document->file_path));
    $file = Storage::disk(config('ape.documents_disk'))->path($document->file_path);

    chmod($file, 0444);
    chmod($dir, 0555);

    try {
        $this->artisan('ape:encrypt-documents --apply')
            ->expectsOutputToContain('Do not treat the migration as complete')
            ->assertFailed();
    } finally {
        chmod($dir, 0755);
        chmod($file, 0644);
    }

    expect(encStoredBytes($document))->toBe(ENC_PDF);
})->skip(fn () => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root ignores file permissions');

it('refuses to treat a silent write failure as saved', function () {
    $storage = app(ApeDocumentStorage::class);
    $dir = Storage::disk(config('ape.documents_disk'))->path('');
    chmod($dir, 0555);

    try {
        expect(fn () => $storage->put('ape/1/x.pdf', ENC_PDF))->toThrow(RuntimeException::class);
    } finally {
        chmod($dir, 0755);
    }
})->skip(fn () => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root ignores file permissions');

// --- keys and logging --------------------------------------------------------------

it('decrypts files written under a previous key only while that key is in APP_PREVIOUS_KEYS', function () {
    $document = encDocumentWithStored(ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF));
    $staff = staffUser(Role::DIRECTOR);

    $rotate = function (array $previous) {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => $previous]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    };

    $oldKey = config('app.key');

    $rotate([$oldKey]);
    expect(test()->actingAs($staff)->get(route('ape.compliance.documents.download', $document))->getContent())->toBe(ENC_PDF);

    $rotate([]);
    test()->actingAs($staff)->get(route('ape.compliance.documents.download', $document))->assertStatus(500);
});

it('logs only the document id when decryption fails', function () {
    $document = encDocumentWithStored(ApeDocumentStorage::MAGIC.'secret-looking-garbage');

    Log::spy();

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertStatus(500);

    Log::shouldHaveReceived('error')
        ->once()
        ->with('APE document could not be decrypted.', ['ape_document_id' => $document->id]);
});

// --- storage errors vs missing files -----------------------------------------------

/** A real local adapter whose reads can be made to fail like a provider error would. */
class EncFlakyAdapter extends LocalFilesystemAdapter
{
    /** @var string[] Paths whose reads always throw. */
    public array $failRead = [];

    /** @var array<string,int> Path => reads throw once it has been written this many times. */
    public array $failReadAfterWrites = [];

    /** @var array<string,int> */
    public array $writes = [];

    /** Every write throws, like a provider outage. */
    public bool $failWrites = false;

    /** @var string[] Paths whose deletion throws. */
    public array $failDelete = [];

    public static array $roots = [];

    public function write(string $path, string $contents, Config $config): void
    {
        if ($this->failWrites) {
            throw UnableToWriteFile::atLocation($path, 'simulated provider error');
        }

        $this->writes[$path] = ($this->writes[$path] ?? 0) + 1;
        parent::write($path, $contents, $config);
    }

    public function delete(string $path): void
    {
        if (in_array($path, $this->failDelete, true)) {
            throw UnableToDeleteFile::atLocation($path, 'simulated provider error');
        }

        parent::delete($path);
    }

    public function read(string $path): string
    {
        if (in_array($path, $this->failRead, true)
            || (isset($this->failReadAfterWrites[$path]) && ($this->writes[$path] ?? 0) >= $this->failReadAfterWrites[$path])) {
            throw UnableToReadFile::fromLocation($path, 'simulated provider error');
        }

        return parent::read($path);
    }
}

function encFlakyDisk(): EncFlakyAdapter
{
    $root = sys_get_temp_dir().'/ape-flaky-'.bin2hex(random_bytes(6));
    mkdir($root);
    EncFlakyAdapter::$roots[] = $root;

    $adapter = new EncFlakyAdapter($root);
    Storage::set('flaky', new FilesystemAdapter(
        new Filesystem($adapter), $adapter, ['root' => $root, 'throw' => false],
    ));
    config(['ape.documents_disk' => 'flaky']);

    return $adapter;
}

afterEach(function () {
    foreach (EncFlakyAdapter::$roots as $root) {
        File::deleteDirectory($root);
    }
    EncFlakyAdapter::$roots = [];
});

it('reports missing files separately, tells the operator to check the disk, and exits nonzero', function () {
    encFlakyDisk();
    $document = encDocumentWithStored(ENC_PDF);
    Storage::disk('flaky')->delete($document->file_path);

    $this->artisan('ape:encrypt-documents --apply')
        ->expectsOutputToContain('does not exist on the disk')
        ->expectsOutputToContain('1 database row(s) reference a file that does not exist on disk [flaky]')
        ->expectsOutputToContain('Verify APE_DOCUMENTS_DISK')
        ->expectsOutputToContain('missing files: 1. Do not treat the migration as complete')
        ->doesntExpectOutputToContain('No plaintext remains')
        ->assertFailed();
});

it('exits nonzero on a dry run too when rows have no file, and never prints the completion message', function () {
    $document = encDocumentWithStored(ENC_PDF);
    Storage::disk(config('ape.documents_disk'))->delete($document->file_path);

    $this->artisan('ape:encrypt-documents')
        ->doesntExpectOutputToContain('No plaintext remains')
        ->assertFailed();
});

it('still migrates the other documents when one row has no file, but does not report completion', function () {
    $missing = encDocumentWithStored(ENC_PDF);
    $present = encDocumentWithStored(ENC_PDF."%present\n");
    Storage::disk(config('ape.documents_disk'))->delete($missing->file_path);

    $this->artisan('ape:encrypt-documents --apply')
        ->doesntExpectOutputToContain('No plaintext remains')
        ->assertFailed();

    expect(encDecryptStored($present))->toBe(ENC_PDF."%present\n");
});

it('prints the scoped completion message only when every referenced file is accounted for', function () {
    encDocumentWithStored(ENC_PDF);
    encDocumentWithStored(ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF));

    $this->artisan('ape:encrypt-documents --apply')
        ->expectsOutputToContain('No plaintext remains among the 2 database-referenced document file(s) inspected.')
        ->expectsOutputToContain('no ape_documents row references were not scanned')
        ->assertSuccessful();
});

it('exits zero with the completion message for an empty document table', function () {
    $this->artisan('ape:encrypt-documents --apply')
        ->expectsOutputToContain('No plaintext remains among the 0 database-referenced')
        ->assertSuccessful();
});

it('treats a failed storage read as an error, not a missing file, and exits nonzero', function () {
    $adapter = encFlakyDisk();
    $document = encDocumentWithStored(ENC_PDF);
    $adapter->failRead = [$document->file_path];

    $this->artisan('ape:encrypt-documents --apply')
        ->expectsOutputToContain('storage read failed (not a missing file)')
        ->expectsOutputToContain('Do not treat the migration as complete')
        ->assertFailed();

    $adapter->failRead = [];
    expect(encStoredBytes($document))->toBe(ENC_PDF);
});

it('reports a failed read on the dry run too', function () {
    $adapter = encFlakyDisk();
    $document = encDocumentWithStored(ENC_PDF);
    $adapter->failRead = [$document->file_path];

    $this->artisan('ape:encrypt-documents')->assertFailed();
});

it('fails, leaves the plaintext untouched, and does not claim success when the temporary copy cannot be verified', function () {
    $adapter = encFlakyDisk();
    $document = encDocumentWithStored(ENC_PDF);
    $adapter->failRead = [$document->file_path.'.enc-tmp'];

    $this->artisan('ape:encrypt-documents --apply')
        ->expectsOutputToContain('temporary encrypted copy failed verification')
        ->expectsOutputToContain('Do not treat the migration as complete')
        ->assertFailed();

    $adapter->failRead = [];
    expect(encStoredBytes($document))->toBe(ENC_PDF)
        ->and(Storage::disk('flaky')->exists($document->file_path.'.enc-tmp'))->toBeFalse();
});

it('keeps the verified temporary copy when the overwrite cannot be verified, then completes on re-run', function () {
    $adapter = encFlakyDisk();
    $document = encDocumentWithStored(ENC_PDF);
    // The fixture write was the first; the migration's overwrite is the second.
    $adapter->failReadAfterWrites = [$document->file_path => 2];

    $this->artisan('ape:encrypt-documents --apply')
        ->expectsOutputToContain('kept the verified temporary copy')
        ->assertFailed();

    expect(Storage::disk('flaky')->exists($document->file_path.'.enc-tmp'))->toBeTrue();

    $adapter->failReadAfterWrites = [];
    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();

    expect(encDecryptStored($document))->toBe(ENC_PDF)
        ->and(Storage::disk('flaky')->exists($document->file_path.'.enc-tmp'))->toBeFalse();
});

it('does not report completion when one document is inconclusive among good ones', function () {
    $adapter = encFlakyDisk();
    $good = encDocumentWithStored(ENC_PDF);
    $bad = encDocumentWithStored(ENC_PDF."%bad\n");
    $adapter->failRead = [$bad->file_path];

    $this->artisan('ape:encrypt-documents --apply')
        ->expectsOutputToContain('Do not treat the migration as complete')
        ->assertFailed();

    expect(encDecryptStored($good))->toBe(ENC_PDF);
});

it('answers a download with a generic 500, not a 404, when storage fails rather than the file being absent', function () {
    $adapter = encFlakyDisk();
    $document = encDocumentWithStored(ApeDocumentStorage::MAGIC.Crypt::encryptString(ENC_PDF));
    $adapter->failRead = [$document->file_path];

    test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertStatus(500);
});

it('still migrates and reruns idempotently on a healthy disk', function () {
    encFlakyDisk();
    $document = encDocumentWithStored(ENC_PDF);

    $this->artisan('ape:encrypt-documents --apply')
        ->expectsOutputToContain('No plaintext remains among the 1 database-referenced')
        ->assertSuccessful();
    $first = encStoredBytes($document);

    $this->artisan('ape:encrypt-documents --apply')->assertSuccessful();
    expect(encStoredBytes($document))->toBe($first);
});

// --- APE_ALLOW_PLAINTEXT_DOCUMENTS parsing -----------------------------------------

it('parses APE_ALLOW_PLAINTEXT_DOCUMENTS strictly and fails closed on malformed values', function (?string $value, bool $expected) {
    $previous = getenv('APE_ALLOW_PLAINTEXT_DOCUMENTS');

    try {
        $value === null ? putenv('APE_ALLOW_PLAINTEXT_DOCUMENTS') : putenv("APE_ALLOW_PLAINTEXT_DOCUMENTS={$value}");

        expect((require config_path('ape.php'))['allow_plaintext_documents'])->toBe($expected);
    } finally {
        $previous === false ? putenv('APE_ALLOW_PLAINTEXT_DOCUMENTS') : putenv("APE_ALLOW_PLAINTEXT_DOCUMENTS={$previous}");
    }
})->with([
    'unset keeps the transition default' => [null, true],
    'true' => ['true', true],
    '1' => ['1', true],
    'false' => ['false', false],
    'FALSE' => ['FALSE', false],
    '0' => ['0', false],
    'off' => ['off', false],
    'no' => ['no', false],
    'padded false' => [' false ', false],
    'padded off' => ["\toff", false],
    'empty' => ['', false],
    'typo' => ['flase', false],
    'garbage' => ['maybe', false],
]);

// --- upload failure safety: replacement must not destroy the previous document -----

/** Pass $staff when Crypt is mocked: creating a user encrypts its email. */
function encUpload(ApeRequiredTest $test, string $name, string $body, $staff = null)
{
    return test()->actingAs($staff ?? staffUser(Role::DIRECTOR))
        ->post(route('ape.compliance.required-tests.document.store', $test), [
            'file' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$body}\n%%EOF\n"),
        ]);
}

function encDownloadBody(ApeDocument $document): string
{
    return test()->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('ape.compliance.documents.download', $document))
        ->assertOk()
        ->getContent();
}

/** Re-resolves the real encrypter after a test replaced it with a Crypt::shouldReceive mock. */
function encRestoreCrypt(): void
{
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
}

it('leaves nothing behind when the first upload fails during encryption', function () {
    $test = encRequiredTestFor(encEmployee(2026100101));
    $staff = staffUser(Role::DIRECTOR);
    Crypt::shouldReceive('encryptString')->andThrow(new RuntimeException('boom'));

    encUpload($test, 'r.pdf', '%FIRST', $staff)->assertStatus(500);

    expect(ApeDocument::count())->toBe(0)
        ->and(Storage::disk(config('ape.documents_disk'))->allFiles())->toBeEmpty();
});

it('leaves nothing behind when the first upload fails during the storage write', function () {
    $adapter = encFlakyDisk();
    $test = encRequiredTestFor(encEmployee(2026100102));
    $adapter->failWrites = true;

    encUpload($test, 'r.pdf', '%FIRST')->assertStatus(500);

    expect(ApeDocument::count())->toBe(0)
        ->and(Storage::disk('flaky')->allFiles())->toBeEmpty();
});

it('keeps the previous document and reference when a replacement fails during encryption', function () {
    $test = encRequiredTestFor(encEmployee(2026100103));
    $staff = staffUser(Role::DIRECTOR);
    encUpload($test, 'r.pdf', '%ORIGINAL', $staff)->assertCreated();
    $before = $test->fresh()->document;
    $storedBefore = encStoredBytes($before);

    Crypt::shouldReceive('encryptString')->andThrow(new RuntimeException('boom'));
    encUpload($test, 'r2.pdf', '%REPLACEMENT', $staff)->assertStatus(500);
    encRestoreCrypt();

    $after = $test->fresh()->document;
    expect($after->file_path)->toBe($before->file_path)
        ->and($after->original_filename)->toBe('r.pdf')
        ->and(encStoredBytes($after))->toBe($storedBefore)
        ->and(Storage::disk(config('ape.documents_disk'))->allFiles())->toHaveCount(1)
        ->and(encDownloadBody($after))->toContain('%ORIGINAL');
});

it('keeps the previous document and reference when a replacement fails during the storage write', function () {
    $adapter = encFlakyDisk();
    $test = encRequiredTestFor(encEmployee(2026100104));
    encUpload($test, 'r.pdf', '%ORIGINAL')->assertCreated();
    $before = $test->fresh()->document;

    $adapter->failWrites = true;
    encUpload($test, 'r2.pdf', '%REPLACEMENT')->assertStatus(500);
    $adapter->failWrites = false;

    $after = $test->fresh()->document;
    expect($after->file_path)->toBe($before->file_path)
        ->and(Storage::disk('flaky')->allFiles())->toHaveCount(1)
        ->and(encDownloadBody($after))->toContain('%ORIGINAL');
});

it('keeps the previous document and removes the new file when the database update fails', function () {
    $test = encRequiredTestFor(encEmployee(2026100105));
    encUpload($test, 'r.pdf', '%ORIGINAL')->assertCreated();
    $before = $test->fresh()->document;

    Event::listen('eloquent.updating: '.ApeDocument::class, function () {
        throw new RuntimeException('database down');
    });

    try {
        encUpload($test, 'r2.pdf', '%REPLACEMENT')->assertStatus(500);
    } finally {
        Event::forget('eloquent.updating: '.ApeDocument::class);
    }

    $after = $test->fresh()->document;
    expect($after->file_path)->toBe($before->file_path)
        ->and(Storage::disk(config('ape.documents_disk'))->allFiles())->toBe([$before->file_path])
        ->and(encDownloadBody($after))->toContain('%ORIGINAL');
});

it('downloads the new bytes after a successful replacement and leaves no obsolete file', function () {
    $test = encRequiredTestFor(encEmployee(2026100106));
    encUpload($test, 'r.pdf', '%ORIGINAL')->assertCreated();
    $before = $test->fresh()->document;

    encUpload($test, 'r2.pdf', '%REPLACEMENT')->assertCreated();

    $after = $test->fresh()->document;
    $files = Storage::disk(config('ape.documents_disk'))->allFiles();

    expect($after->file_path)->not->toBe($before->file_path)
        ->and($files)->toBe([$after->file_path])
        ->and(encStoredBytes($after))->toStartWith(ApeDocumentStorage::MAGIC)
        ->and(encDownloadBody($after))->toContain('%REPLACEMENT')->not->toContain('%ORIGINAL')
        ->and($after->original_filename)->toBe('r2.pdf')
        ->and($after->reviewed_at)->toBeNull();
});

it('keeps the new document live and logs only the id when the old file cannot be deleted', function () {
    $adapter = encFlakyDisk();
    $test = encRequiredTestFor(encEmployee(2026100107));
    encUpload($test, 'r.pdf', '%ORIGINAL')->assertCreated();
    $before = $test->fresh()->document;

    $adapter->failDelete = [$before->file_path];
    Log::spy();

    encUpload($test, 'r2.pdf', '%REPLACEMENT')->assertCreated();

    $after = $test->fresh()->document;
    expect($after->file_path)->not->toBe($before->file_path)
        ->and(encDownloadBody($after))->toContain('%REPLACEMENT');

    Log::shouldHaveReceived('warning')
        ->once()
        ->with('APE: replaced document file could not be deleted from storage.', ['ape_document_id' => $after->id]);
});
