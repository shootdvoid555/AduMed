<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicStaff\ImportCsvFileRequest;
use App\Http\Requests\ClinicStaff\QuickRegisterPatientRequest;
use App\Http\Requests\ClinicStaff\StorePatientRegistrationRequest;
use App\Models\AuditLog;
use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Program;
use App\Models\Student;
use App\Services\Audit\Audit;
use App\Services\CsvImportService;
use App\Support\ActivationInvite;
use App\Support\EmailHash;
use App\Support\ProgramField;
use App\Support\StudentRoleFields;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PatientRegistrationController extends Controller
{
    public function __construct(private readonly CsvImportService $csvImport)
    {
    }

    public function create(): Response
    {
        return Inertia::render('ClinicStaff/PatientRegistration', [
            'prefillStudentNumber' => request()->query('student_number'),
            'registeredPatient' => session('registeredPatient'),
            'importResult' => session('importResult'),
            'colleges' => College::active()->orderBy('name')->get(['id', 'name']),
            'departments' => Department::active()->orderBy('name')->get(['id', 'name']),
            'programs' => Program::active()->orderBy('name')->get(['id', 'college_id', 'name']),
        ]);
    }

    public function importStudents(ImportCsvFileRequest $request): RedirectResponse
    {
        $seen = [];
        // The sheet carries the college's name; it must be one of the active
        // canonical colleges, so an import cannot introduce a new one.
        $collegeIds = College::active()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);
        // Programs by name, each carrying its college so a row cannot pair a
        // program with a college it does not belong to.
        $programs = Program::active()->get(['id', 'college_id', 'name'])->keyBy(fn ($program) => $this->programKey($program->name));

        $result = $this->csvImport->import(
            $request->file('file'),
            [
                'student_number' => ['required', StorePatientRegistrationRequest::STUDENT_NUMBER_RULE],
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'middle_initial' => ['nullable', 'string', 'max:1'],
                'suffix' => ['nullable', 'string', 'max:20'],
                'birthdate' => ['nullable', 'date', 'before:today'],
                'email' => ['required', 'email', 'max:255'],
                'college' => ['nullable', 'string', 'max:255', fn ($attribute, $value, $fail) => $collegeIds->has(mb_strtolower($value)) || $fail('The college must be one of the existing colleges.')],
                'department' => ['nullable', 'string', 'max:255'],
                // Must be an official program of the row's college.
                'program' => ['nullable', 'string', 'max:255', fn ($attribute, $value, $fail) => blank($value) || $programs->has($this->programKey($value)) || $fail('The program must be one of the official programs.')],
            ],
            function (array $row) use (&$seen, $collegeIds, $programs) {
                $number = $row['student_number'];
                $email = $row['email'];

                if (isset($seen[$number]) || Student::whereKey($number)->exists()) {
                    return "Student number {$number} already exists — skipped.";
                }

                $emailHash = EmailHash::hash($email);

                if (isset($seen[$email]) || Student::where('email_hash', $emailHash)->exists() || Employee::where('email_hash', $emailHash)->exists()) {
                    return "Email {$email} is already registered — skipped.";
                }

                $collegeId = isset($row['college']) ? $collegeIds->get(mb_strtolower($row['college'])) : null;
                $program = filled($row['program'] ?? null) ? $programs->get($this->programKey($row['program'])) : null;

                if ($program !== null) {
                    if ($collegeId === null) {
                        return "A program needs a college — row for student {$number} skipped.";
                    }

                    if ((int) $program->college_id !== (int) $collegeId) {
                        return "Program '{$row['program']}' does not belong to the college '{$row['college']}' — student {$number} skipped.";
                    }
                }

                $seen[$number] = true;
                $seen[$email] = true;

                $student = $this->registerStudent([
                    ...$row,
                    'college_id' => $collegeId,
                    'program_id' => $program?->id,
                ]);

                // Queued, not sent during the import: one provider call per row
                // would hit its rate limit and the request's time limit.
                ActivationInvite::queue($student);

                return null;
            },
            StorePatientRegistrationRequest::NUMBER_MESSAGES,
        );

        if ($result['created'] > 0) {
            Audit::record(AuditLog::PATIENTS_IMPORTED, null, ['rows' => $result['created'], 'type' => 'students']);
        }

        return back()->with('importResult', $result);
    }

    public function importEmployees(ImportCsvFileRequest $request): RedirectResponse
    {
        $seen = [];
        // The sheet carries the department's name; it must be one of the active
        // canonical departments, so an import cannot introduce a new one.
        $departmentIds = Department::active()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [$this->departmentKey($name) => $id]);

        $result = $this->csvImport->import(
            $request->file('file'),
            [
                'employee_number' => ['required', StorePatientRegistrationRequest::EMPLOYEE_NUMBER_RULE],
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'middle_initial' => ['nullable', 'string', 'max:1'],
                'suffix' => ['nullable', 'string', 'max:20'],
                'birthdate' => ['nullable', 'date', 'before:today'],
                'email' => ['required', 'email', 'max:255'],
                'department' => ['nullable', 'string', 'max:255', fn ($attribute, $value, $fail) => $departmentIds->has($this->departmentKey($value)) || $fail('The department must be one of the existing departments.')],
            ],
            function (array $row) use (&$seen, $departmentIds) {
                $number = $row['employee_number'];
                $email = $row['email'];

                if (isset($seen[$number]) || Employee::whereKey($number)->exists()) {
                    return "Employee number {$number} already exists — skipped.";
                }

                $emailHash = EmailHash::hash($email);

                if (isset($seen[$email]) || Student::where('email_hash', $emailHash)->exists() || Employee::where('email_hash', $emailHash)->exists()) {
                    return "Email {$email} is already registered — skipped.";
                }

                $seen[$number] = true;
                $seen[$email] = true;

                $employee = $this->registerEmployee([
                    ...$row,
                    'department_id' => isset($row['department']) ? $departmentIds->get($this->departmentKey($row['department'])) : null,
                ]);

                // Queued, not sent during the import: one provider call per row
                // would hit its rate limit and the request's time limit.
                ActivationInvite::queue($employee);

                return null;
            },
            StorePatientRegistrationRequest::NUMBER_MESSAGES,
        );

        if ($result['created'] > 0) {
            Audit::record(AuditLog::PATIENTS_IMPORTED, null, ['rows' => $result['created'], 'type' => 'employees']);
        }

        return back()->with('importResult', $result);
    }

    /**
     * The lookup key for a department name in a CSV. CsvImportService flattens
     * curly apostrophes to straight ones, so a canonical name like "Registrar’s
     * Office" reaches the row as "Registrar's Office"; the canonical side is
     * flattened the same way, while the stored name keeps its curly apostrophe.
     */
    private function programKey(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }

    private function departmentKey(string $name): string
    {
        return mb_strtolower(strtr($name, ['’' => "'", '‘' => "'"]));
    }

    public function store(StorePatientRegistrationRequest $request): RedirectResponse
    {
        [$patient, $activationEmail] = $this->registerPatient($request->validated());

        // No password is flashed: there is none to give. The patient sets their
        // own through the activation link registerPatient() sends.
        return redirect()
            ->route('clinical.patients.register')
            ->with('registeredPatient', [
                'student_number' => $patient->getKey(),
                'name' => $patient->name,
                'patient_type' => $patient instanceof Employee ? 'employee' : 'student',
                'activation_email' => $activationEmail,
            ]);
    }

    /**
     * Quick inline registration used from the Clinical Triage "patient not found"
     * state, so staff can register a walk-in and continue straight into triage
     * without leaving the page.
     */
    public function quickRegister(QuickRegisterPatientRequest $request): JsonResponse
    {
        [$patient, $activationEmail] = $this->registerPatient($request->validated());

        $isEmployee = $patient instanceof Employee;

        return response()->json([
            'id' => $patient->getKey(),
            'user' => [
                'id' => $patient->getKey(),
                'name' => $patient->name,
                'email' => $patient->email,
                'avatar_url' => null,
                'student_id' => $patient->getKey(),
            ],
            'program' => ($isEmployee ? null : $patient->program) ?? 'General',
            'department' => $isEmployee ? $patient->department?->name : $patient->department,
            'role' => $isEmployee ? 'Employee' : 'Student',
            'year_level' => null,
            'college' => $isEmployee ? null : $patient->college?->name,
            'total_visits' => 0,
            'active_cases' => 0,
            'activation_email' => $activationEmail,
        ], 201);
    }

    /**
     * Registers one patient and sends their activation email during the
     * request (see ActivationInvite). Clinical care never waits on it: a
     * patient without an email, or whose email failed, simply stays pending
     * until staff send a link from Patient Management.
     *
     * @param  array<string, mixed>  $validated
     * @return array{0: Student|Employee, 1: string} the patient and the ActivationInvite status
     */
    private function registerPatient(array $validated): array
    {
        $patient = $validated['patient_type'] === 'employee'
            ? $this->registerEmployee($validated)
            : $this->registerStudent($validated);

        return [$patient, ActivationInvite::sendNow($patient)];
    }

    /**
     * A random secret nobody is ever told: the column is required, but the
     * account is only reachable once the patient sets a password of their
     * own through the activation link. Forgot-password refuses pending
     * accounts, so it is no way in.
     */
    private static function unusablePassword(): string
    {
        return Hash::make(Str::random(40));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function registerStudent(array $validated): Student
    {
        $student = DB::transaction(function () use ($validated) {
            $student = Student::create([
                'student_number' => $validated['student_number'],
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'middle_initial' => $validated['middle_initial'] ?? null,
                'suffix' => $validated['suffix'] ?? null,
                'email' => $validated['email'] ?? null,
                'birthdate' => $validated['birthdate'] ?? null,
                'password' => self::unusablePassword(),
                'must_change_password' => true,
                'college_id' => $validated['college_id'] ?? null,
                'department' => $validated['department'] ?? null,
                ...ProgramField::attributes($validated),
                'is_enrolled' => true,
                ...StudentRoleFields::attributes($validated),
            ]);

            PatientMedicalInfo::create([
                'student_number' => $student->student_number,
                'college' => $student->college?->name,
                'department' => $validated['department'] ?? null,
                'program' => $student->program,
            ]);

            return $student;
        });

        return $student;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function registerEmployee(array $validated): Employee
    {
        $employee = DB::transaction(function () use ($validated) {
            $employee = Employee::create([
                'employee_number' => $validated['employee_number'],
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'middle_initial' => $validated['middle_initial'] ?? null,
                'suffix' => $validated['suffix'] ?? null,
                'email' => $validated['email'] ?? null,
                'birthdate' => $validated['birthdate'] ?? null,
                'password' => self::unusablePassword(),
                'must_change_password' => true,
                'department_id' => $validated['department_id'] ?? null,
            ]);

            PatientMedicalInfo::create([
                'employee_number' => $employee->employee_number,
                'department' => $employee->department?->name,
            ]);

            return $employee;
        });

        return $employee;
    }
}
