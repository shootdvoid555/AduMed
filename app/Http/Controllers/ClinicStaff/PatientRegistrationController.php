<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicStaff\ImportCsvFileRequest;
use App\Http\Requests\ClinicStaff\QuickRegisterPatientRequest;
use App\Http\Requests\ClinicStaff\StorePatientRegistrationRequest;
use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Notifications\PatientAccountCreatedNotification;
use App\Rules\PhilippineMobileNumber;
use App\Services\CsvImportService;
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
        ]);
    }

    public function importStudents(ImportCsvFileRequest $request): RedirectResponse
    {
        $seen = [];

        $result = $this->csvImport->import(
            $request->file('file'),
            [
                'student_number' => ['required', 'integer', 'digits:9'],
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'middle_initial' => ['nullable', 'string', 'max:1'],
                'suffix' => ['nullable', 'string', 'max:20'],
                'birthdate' => ['nullable', 'date', 'before:today'],
                'email' => ['required', 'email', 'max:255'],
                'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
                'college' => ['nullable', 'string', 'max:255'],
                'department' => ['nullable', 'string', 'max:255'],
                'program' => ['nullable', 'string', 'max:255'],
            ],
            function (array $row) use (&$seen) {
                $number = $row['student_number'];
                $email = $row['email'];

                if (isset($seen[$number]) || Student::whereKey($number)->exists()) {
                    return "Student number {$number} already exists — skipped.";
                }

                if (isset($seen[$email]) || Student::where('email', $email)->exists() || Employee::where('email', $email)->exists()) {
                    return "Email {$email} is already registered — skipped.";
                }

                $seen[$number] = true;
                $seen[$email] = true;

                $this->registerStudent($row);

                return null;
            },
        );

        return back()->with('importResult', $result);
    }

    public function importEmployees(ImportCsvFileRequest $request): RedirectResponse
    {
        $seen = [];

        $result = $this->csvImport->import(
            $request->file('file'),
            [
                'employee_number' => ['required', 'integer', 'digits:10'],
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'middle_initial' => ['nullable', 'string', 'max:1'],
                'suffix' => ['nullable', 'string', 'max:20'],
                'birthdate' => ['nullable', 'date', 'before:today'],
                'email' => ['required', 'email', 'max:255'],
                'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
                'department' => ['nullable', 'string', 'max:255'],
            ],
            function (array $row) use (&$seen) {
                $number = $row['employee_number'];
                $email = $row['email'];

                if (isset($seen[$number]) || Employee::whereKey($number)->exists()) {
                    return "Employee number {$number} already exists — skipped.";
                }

                if (isset($seen[$email]) || Student::where('email', $email)->exists() || Employee::where('email', $email)->exists()) {
                    return "Email {$email} is already registered — skipped.";
                }

                $seen[$number] = true;
                $seen[$email] = true;

                $this->registerEmployee($row);

                return null;
            },
        );

        return back()->with('importResult', $result);
    }

    public function store(StorePatientRegistrationRequest $request): RedirectResponse
    {
        ['patient' => $patient] = $this->registerPatient($request->validated());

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
        ['patient' => $patient, 'initial_password' => $initialPassword] = $this->registerPatient($request->validated());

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
            'department' => $patient->department,
            'role' => $isEmployee ? 'Employee' : 'Student',
            'year_level' => null,
            'college' => $isEmployee ? null : $patient->college,
            'total_visits' => 0,
            'active_cases' => 0,
            'initial_password' => $initialPassword,
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{patient: Student|Employee, initial_password: string}
     */
    private function registerPatient(array $validated): array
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
     * password is still returned to the registering staff member on screen,
     * which is the right channel for reading it to a walk-in.
     */
    private function sendActivationInvite(Student|Employee $patient): void
    {
        $patient->notify(new PatientAccountCreatedNotification($patient));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{patient: Student, initial_password: string}
     */
    private function registerStudent(array $validated): array
    {
        $initialPassword = preg_replace('/\s+/', '', Str::lower($validated['last_name'])).$validated['student_number'];

        $isAthlete = (bool) ($validated['is_athlete'] ?? false);
        $isStudentAssistant = (bool) ($validated['is_student_assistant'] ?? false);

        $student = DB::transaction(function () use ($validated, $initialPassword, $isAthlete, $isStudentAssistant) {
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
                'college' => $validated['college'] ?? null,
                'department' => $validated['department'] ?? null,
                'program' => $validated['program'] ?? null,
                'is_enrolled' => true,
                // The detail only means anything while its flag is set, so a
                // sport left over from an unticked box is not carried through.
                'is_athlete' => $isAthlete,
                'sport' => $isAthlete ? ($validated['sport'] ?? null) : null,
                'is_student_assistant' => $isStudentAssistant,
                'student_assistant_department' => $isStudentAssistant
                    ? ($validated['student_assistant_department'] ?? null)
                    : null,
            ]);

            PatientMedicalInfo::create([
                'student_number' => $student->student_number,
                'college' => $validated['college'] ?? null,
                'department' => $validated['department'] ?? null,
                'program' => $validated['program'] ?? null,
            ]);

            return $student;
        });

        $this->sendActivationInvite($student);

        return ['patient' => $student, 'initial_password' => $initialPassword];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{patient: Employee, initial_password: string}
     */
    private function registerEmployee(array $validated): array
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
                'department' => $validated['department'] ?? null,
            ]);

            PatientMedicalInfo::create([
                'employee_number' => $employee->employee_number,
                'department' => $validated['department'] ?? null,
            ]);

            return $employee;
        });

        $this->sendActivationInvite($employee);

        return ['patient' => $employee, 'initial_password' => $initialPassword];
    }
}
