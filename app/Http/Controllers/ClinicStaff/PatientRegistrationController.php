<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicStaff\ImportCsvFileRequest;
use App\Http\Requests\ClinicStaff\QuickRegisterPatientRequest;
use App\Http\Requests\ClinicStaff\StorePatientRegistrationRequest;
use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Notifications\PatientAccountCreatedNotification;
use App\Rules\PhilippineMobileNumber;
use App\Services\CsvImportService;
use App\Support\EmailHash;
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
        ]);
    }

    public function importStudents(ImportCsvFileRequest $request): RedirectResponse
    {
        $seen = [];
        // The sheet carries the college's name; it must be one of the active
        // canonical colleges, so an import cannot introduce a new one.
        $collegeIds = College::active()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);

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
                'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
                'college' => ['nullable', 'string', 'max:255', fn ($attribute, $value, $fail) => $collegeIds->has(mb_strtolower($value)) || $fail('The college must be one of the existing colleges.')],
                'department' => ['nullable', 'string', 'max:255'],
                'program' => ['nullable', 'string', 'max:255'],
            ],
            function (array $row) use (&$seen, $collegeIds) {
                $number = $row['student_number'];
                $email = $row['email'];

                if (isset($seen[$number]) || Student::whereKey($number)->exists()) {
                    return "Student number {$number} already exists — skipped.";
                }

                $emailHash = EmailHash::hash($email);

                if (isset($seen[$email]) || Student::where('email_hash', $emailHash)->exists() || Employee::where('email_hash', $emailHash)->exists()) {
                    return "Email {$email} is already registered — skipped.";
                }

                $seen[$number] = true;
                $seen[$email] = true;

                $this->registerStudent([
                    ...$row,
                    'college_id' => isset($row['college']) ? $collegeIds->get(mb_strtolower($row['college'])) : null,
                ]);

                return null;
            },
            StorePatientRegistrationRequest::NUMBER_MESSAGES,
        );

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
                'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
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

                $this->registerEmployee([
                    ...$row,
                    'department_id' => isset($row['department']) ? $departmentIds->get($this->departmentKey($row['department'])) : null,
                ]);

                return null;
            },
            StorePatientRegistrationRequest::NUMBER_MESSAGES,
        );

        return back()->with('importResult', $result);
    }

    /**
     * The lookup key for a department name in a CSV. CsvImportService flattens
     * curly apostrophes to straight ones, so a canonical name like "Registrar’s
     * Office" reaches the row as "Registrar's Office"; the canonical side is
     * flattened the same way, while the stored name keeps its curly apostrophe.
     */
    private function departmentKey(string $name): string
    {
        return mb_strtolower(strtr($name, ['’' => "'", '‘' => "'"]));
    }

    public function store(StorePatientRegistrationRequest $request): RedirectResponse
    {
        $patient = $this->registerPatient($request->validated());

        // The password itself is deliberately not flashed. It is derived from
        // the patient's surname and ID number, so printing it on a shared clinic
        // screen adds an exposure the rule alone does not — staff can tell the
        // patient how to build it without it ever being displayed.
        return redirect()
            ->route('clinical.patients.register')
            ->with('registeredPatient', [
                'student_number' => $patient->getKey(),
                'name' => $patient->name,
                'patient_type' => $patient instanceof Employee ? 'employee' : 'student',
            ]);
    }

    /**
     * Quick inline registration used from the Clinical Triage "patient not found"
     * state, so staff can register a walk-in and continue straight into triage
     * without leaving the page.
     */
    public function quickRegister(QuickRegisterPatientRequest $request): JsonResponse
    {
        $patient = $this->registerPatient($request->validated());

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
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function registerPatient(array $validated): Student|Employee
    {
        return $validated['patient_type'] === 'employee'
            ? $this->registerEmployee($validated)
            : $this->registerStudent($validated);
    }

    /**
     * Invite the patient to activate their own account.
     *
     * Note what is *not* passed: $initialPassword. It is derived from the
     * patient's surname and ID number, so anyone holding a student directory
     * could guess it — the invite carries a signed, expiring link instead. The
     * password is never returned to the registering staff member either — see
     * store() — so no registration path displays it.
     */
    private function sendActivationInvite(Student|Employee $patient): void
    {
        $patient->notify(new PatientAccountCreatedNotification($patient));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function registerStudent(array $validated): Student
    {
        $initialPassword = preg_replace('/\s+/', '', Str::lower($validated['last_name'])).$validated['student_number'];

        $student = DB::transaction(function () use ($validated, $initialPassword) {
            $student = Student::create([
                'student_number' => $validated['student_number'],
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'middle_initial' => $validated['middle_initial'] ?? null,
                'suffix' => $validated['suffix'] ?? null,
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'birthdate' => $validated['birthdate'] ?? null,
                'password' => Hash::make($initialPassword),
                'must_change_password' => true,
                'college_id' => $validated['college_id'] ?? null,
                'department' => $validated['department'] ?? null,
                'program' => $validated['program'] ?? null,
                'is_enrolled' => true,
                ...StudentRoleFields::attributes($validated),
            ]);

            PatientMedicalInfo::create([
                'student_number' => $student->student_number,
                'college' => $student->college?->name,
                'department' => $validated['department'] ?? null,
                'program' => $validated['program'] ?? null,
            ]);

            return $student;
        });

        $this->sendActivationInvite($student);

        return $student;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function registerEmployee(array $validated): Employee
    {
        $initialPassword = preg_replace('/\s+/', '', Str::lower($validated['last_name'])).$validated['employee_number'];

        $employee = DB::transaction(function () use ($validated, $initialPassword) {
            $employee = Employee::create([
                'employee_number' => $validated['employee_number'],
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'middle_initial' => $validated['middle_initial'] ?? null,
                'suffix' => $validated['suffix'] ?? null,
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'birthdate' => $validated['birthdate'] ?? null,
                'password' => Hash::make($initialPassword),
                'must_change_password' => true,
                'department_id' => $validated['department_id'] ?? null,
            ]);

            PatientMedicalInfo::create([
                'employee_number' => $employee->employee_number,
                'department' => $employee->department?->name,
            ]);

            return $employee;
        });

        $this->sendActivationInvite($employee);

        return $employee;
    }
}
