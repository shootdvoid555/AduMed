<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Program;
use App\Models\Student;
use App\Notifications\PatientAccountSecurityNotification;
use App\Services\Audit\Audit;
use App\Services\Rbac\PermissionResolver;
use App\Support\ActivationInvite;
use App\Support\CollegeField;
use App\Support\EmailHash;
use App\Support\MailDeliveryFailure;
use App\Support\PatientProfileSetup;
use App\Support\ProgramField;
use App\Support\Rbac\Permission;
use App\Support\StudentRoleFields;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PatientManagementController extends Controller
{
    public const PER_PAGE = 12;

    /**
     * Sort option => ORDER BY columns. `type, id` is appended as a tiebreak so
     * a page boundary never shuffles rows that compare equal.
     *
     * @var array<string, list<array{0: string, 1: 'asc'|'desc'}>>
     */
    private const SORTS = [
        'name_asc' => [['LOWER(last_name)', 'asc'], ['LOWER(first_name)', 'asc']],
        'name_desc' => [['LOWER(last_name)', 'desc'], ['LOWER(first_name)', 'desc']],
        'registered_desc' => [['created_at', 'desc']],
        'registered_asc' => [['created_at', 'asc']],
        'updated_desc' => [['updated_at', 'desc']],
        'updated_asc' => [['updated_at', 'asc']],
    ];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(['student', 'employee'])],
            'department' => ['nullable', 'string', 'max:255'],
            'college_id' => ['nullable', 'integer'],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
        ]);
        $filters['sort'] ??= 'name_asc';

        $query = DB::query()->fromSub($this->rosterQuery(), 'patients');

        if (filled($filters['search'] ?? null)) {
            $term = trim($filters['search']);
            $like = '%'.addcslashes(Str::lower($term), '%_\\').'%';

            $query->where(function (Builder $q) use ($like, $term) {
                $q->whereRaw("LOWER(first_name || ' ' || last_name) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("CAST(id AS VARCHAR(20)) LIKE ? ESCAPE '\\'", [$like]);

                // email is encrypted at rest, so it can no longer support a
                // partial/substring match (LOWER(email) LIKE '%...%') — only
                // an exact match against email_hash is possible. A complete
                // email still finds its patient; a partial one no longer does.
                if (str_contains($term, '@')) {
                    $q->orWhere('email_hash', EmailHash::hash($term));
                }
            });
        }

        foreach (['type', 'department', 'college_id'] as $column) {
            if (filled($filters[$column] ?? null)) {
                $query->where($column, $filters[$column]);
            }
        }

        foreach (self::SORTS[$filters['sort']] as [$expression, $direction]) {
            $query->orderByRaw("$expression $direction");
        }
        $query->orderBy('type')->orderBy('id');

        $page = $query->paginate(self::PER_PAGE)->withQueryString();

        // Only this page's patients are hydrated, to build the Manage modal data.
        $students = Student::whereIn('student_number', $page->getCollection()->where('type', 'student')->pluck('id'))
            ->get()->keyBy('student_number');
        $employees = Employee::whereIn('employee_number', $page->getCollection()->where('type', 'employee')->pluck('id'))
            ->get()->keyBy('employee_number');

        // The roster row and its hydrated Student/Employee come from two
        // separate queries, so a row can in principle be deleted in between
        // (see patients:detect-orphaned for the equivalent FK-orphan check
        // on dependent tables). Skip and log rather than let a missing
        // model 500 the whole page; this can leave fewer rows on a page
        // than PER_PAGE, but total/last_page still reflect the roster count.
        $page->setCollection($page->getCollection()->map(function (object $row) use ($students, $employees) {
            $patient = $row->type === 'student' ? ($students[$row->id] ?? null) : ($employees[$row->id] ?? null);

            if (! $patient) {
                Log::warning('Patient management: roster row has no matching account record.', [
                    'type' => $row->type,
                    'id' => $row->id,
                ]);

                return null;
            }

            // email is decrypted once here, via a cast whose read can
            // throw if the ciphertext is invalid (legacy data, a key
            // rotation, corruption) — reused below instead of decrypting
            // $patient->email a second time, so a bad field is logged once.
            $profile = PatientProfileSetup::props($patient)['profile'];

            return [
                'type' => $row->type,
                'id' => $row->id,
                'name' => $patient->name,
                'email' => $profile['email'],
                'college' => $row->college,
                'department' => $row->department,
                'is_active' => (bool) $row->is_active,
                // Never activated: the Manage modal offers an activation link
                // instead of a staff-set password for these.
                'pending_activation' => (bool) $patient->must_change_password,
                'profile' => [
                    ...$profile,
                    'is_active' => (bool) $patient->is_active,
                    ...($patient instanceof Student ? [
                        'college_id' => $patient->college_id,
                        'department' => $patient->department,
                        'program' => $patient->program,
                        'program_id' => $patient->program_id,
                    ] : []),
                ],
            ];
        })->filter()->values());

        return Inertia::render('ClinicStaff/PatientManagement/Index', [
            'patients' => $page,
            'canAdministerAccounts' => app(PermissionResolver::class)->has($request->user()?->clinicStaff, Permission::PATIENT_ACCOUNT_ADMIN),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'department' => $filters['department'] ?? '',
                'college_id' => filled($filters['college_id'] ?? null) ? (int) $filters['college_id'] : '',
                'sort' => $filters['sort'],
            ],
            // Active departments to assign, plus any retired one an employee
            // still holds so the Manage modal can show it selected.
            'departments' => Department::query()
                ->where('is_active', true)
                ->orWhereIn('id', DB::table('employees')->whereNotNull('department_id')->select('department_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
            'offices' => Department::active()->orderBy('name')->get(['id', 'name']),
            // Active programs to assign, plus any retired one a student still
            // holds so the Manage modal can show it selected.
            'programs' => Program::query()
                ->where('is_active', true)
                ->orWhereIn('id', DB::table('students')->whereNotNull('program_id')->select('program_id'))
                ->orderBy('name')
                ->get(['id', 'college_id', 'name']),
            'filterOptions' => [
                // Active colleges to assign, plus any retired one a student still
                // holds so it stays filterable.
                'colleges' => College::query()
                    ->where('is_active', true)
                    ->orWhereIn('id', DB::table('students')->whereNotNull('college_id')->select('college_id'))
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'departments' => $this->distinct(
                    DB::table('students')->select('department')->union(
                        DB::table('employees')
                            ->join('departments', 'departments.id', '=', 'employees.department_id')
                            ->select('departments.name as department'),
                    ),
                    'department',
                ),
            ],
        ]);
    }

    public function update(Request $request, string $type, string $id): RedirectResponse
    {
        $patient = $this->resolvePatient($type, $id);

        $rules = PatientProfileSetup::profileRules($patient);
        // Registration never collects a birthdate, so requiring it here would
        // block an unrelated correction on any staff-registered patient.
        $rules['birthdate'] = ['nullable', 'date', 'before:today'];
        $rules['is_active'] = ['required', 'boolean'];

        if ($patient instanceof Student) {
            // Same affiliation rules as StorePatientRegistrationRequest.
            $rules += [
                ...CollegeField::rules($patient->college_id),
                'department' => ['nullable', 'string', 'max:255'],
                ...ProgramField::rules($patient->program_id),
            ];
        }

        $data = $request->validate($rules);

        if ($patient instanceof Student) {
            ProgramField::assertMatchesCollege($data);
        }

        // email is encrypted with a fresh IV on every write, so whether it
        // really changed is judged by email_hash, which is deterministic.
        $emailChanged = EmailHash::hash(Str::lower($data['email'])) !== $patient->email_hash;
        $activeChanged = (bool) $data['is_active'] !== ($patient->is_active !== false);

        if ($emailChanged || $activeChanged) {
            $this->authorizeAccountAdmin($request);
        }

        $previousEmail = $emailChanged ? PatientProfileSetup::safeField($patient, 'email') : null;

        $patient->update([
            ...($patient instanceof Student
                ? [
                    ...StudentRoleFields::attributes($data),
                    'college_id' => $data['college_id'] ?? null,
                    'department' => $data['department'] ?? null,
                    ...ProgramField::attributes($data, $patient),
                ]
                : ['department_id' => $data['department_id'] ?? null]),
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'middle_initial' => $data['middle_initial'] ?? null,
            'suffix' => $data['suffix'] ?? null,
            'birthdate' => $data['birthdate'] ?? null,
            'email' => Str::lower($data['email']),
            'is_active' => $data['is_active'],
        ]);

        // The keyed hash is a lookup index, not audit information.
        $diff = Arr::except(Audit::diff($patient), ['email_hash']);

        // EmailCast re-encrypts on every assignment, so `email` is always
        // among the changes; only report it when the address itself changed.
        if (! $patient->wasChanged('email_hash')) {
            unset($diff['email']);
        }

        Audit::record(AuditLog::PATIENT_UPDATED, $patient, $diff);

        // To the old address only: the point is to reach the patient if
        // someone else moved their recovery email away from them.
        if ($emailChanged && filled($previousEmail)) {
            $this->sendSecurityNotice(
                Notification::route('mail', $previousEmail),
                $patient,
                PatientAccountSecurityNotification::EMAIL_CHANGED,
            );
        }

        return redirect()->back();
    }

    /**
     * Fallback for a patient who cannot complete the emailed verification
     * reset: staff set a new password directly. It is hashed here and never
     * echoed back or flashed.
     *
     * Only for activated accounts. A pending one must be activated by the
     * patient themselves, so a staff-chosen password is refused before
     * anything is written; sendActivationLink() is the way in for them.
     */
    public function resetPassword(Request $request, string $type, string $id): RedirectResponse
    {
        $this->authorizeAccountAdmin($request);

        $patient = $this->resolvePatient($type, $id);

        if ($patient->must_change_password) {
            throw ValidationException::withMessages([
                'password' => "This patient hasn't activated their portal account yet. Send them an activation link instead.",
            ]);
        }

        $data = $request->validate([
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        // A password someone else chose is only good for signing in once:
        // password_change_required sends the patient through profile setup
        // (EnsureProfileIsComplete, both patient guards) to set their own
        // before any other portal page. Not must_change_password: that flag
        // is what makes an activation link single-use, so setting it here
        // would make an already-used link valid again.
        $patient->forceFill([
            'password' => Hash::make($data['password']),
            'password_change_required' => true,
        ])->save();

        Audit::record(AuditLog::PATIENT_PASSWORD_RESET, $patient);

        if (filled(PatientProfileSetup::safeField($patient, 'email'))) {
            $this->sendSecurityNotice($patient, $patient, PatientAccountSecurityNotification::PASSWORD_RESET);
        }

        return redirect()->back()->with('status', 'password-reset');
    }

    /**
     * (Re)send the activation email to a pending patient: the same signed,
     * expiring, single-use link registration sends (see
     * ActivateAccountController). Activation state is left alone — only the
     * patient activating changes it. Staff must have confirmed the patient's
     * identity before recording the email this goes to.
     */
    public function sendActivationLink(Request $request, string $type, string $id): RedirectResponse
    {
        $this->authorizeAccountAdmin($request);

        $patient = $this->resolvePatient($type, $id);

        if (! $patient->must_change_password) {
            throw ValidationException::withMessages([
                'activation' => 'This patient has already activated their portal account.',
            ]);
        }

        if (blank(PatientProfileSetup::safeField($patient, 'email'))) {
            throw ValidationException::withMessages([
                'activation' => 'Add and save an email address for this patient before sending an activation link.',
            ]);
        }

        // Sent during this request, straight to the mail provider (see
        // ActivationInvite); the failure itself is logged there, sanitized.
        if (ActivationInvite::sendNow($patient) !== ActivationInvite::SENT) {
            throw ValidationException::withMessages([
                'activation' => "The activation email couldn't be sent right now. Please try again in a few minutes.",
            ]);
        }

        // Who sent a link to whom — never the link itself.
        Log::info('Patient activation link issued.', [
            'staff_id' => $request->user()?->clinicStaff?->id,
            'patient_type' => $type,
            'patient_id' => $patient->getKey(),
        ]);

        return redirect()->back()->with('status', 'activation-link-sent');
    }

    /**
     * Setting a password, sending an activation link, or changing the email
     * or active status is enough to take over or lock out a patient's
     * account, so it needs more than the patient_management route gate.
     */
    private function authorizeAccountAdmin(Request $request): void
    {
        abort_unless(
            app(PermissionResolver::class)->has($request->user()?->clinicStaff, Permission::PATIENT_ACCOUNT_ADMIN),
            403,
        );
    }

    /**
     * Sent during the request, like the activation invite. A failure is
     * logged (sanitized) and otherwise ignored: the account change has
     * already been saved, and the notice is informational.
     */
    private function sendSecurityNotice(object $notifiable, Student|Employee $patient, string $change): void
    {
        try {
            $notifiable->notifyNow(new PatientAccountSecurityNotification($change, $patient->first_name));
        } catch (Throwable $e) {
            MailDeliveryFailure::log('account-security-notice', $patient, $e);
        }
    }

    private function resolvePatient(string $type, string $id): Student|Employee
    {
        return match ($type) {
            'student' => Student::findOrFail($id),
            'employee' => Employee::findOrFail($id),
            default => abort(404),
        };
    }

    /**
     * Students and employees as one roster, with `college` / `college_id` only
     * students have. `department` is a student's free-text academic department
     * or an employee's canonical department name.
     */
    private function rosterQuery(): Builder
    {
        // `colleges` / `departments` are joined on their side of the union and
        // share is_active and the timestamps with it, so those columns are
        // table-qualified.
        $shared = ['first_name', 'last_name', 'email', 'email_hash', 'department', 'is_active', 'created_at', 'updated_at'];

        return DB::table('students')
            ->leftJoin('colleges', 'colleges.id', '=', 'students.college_id')
            ->select([DB::raw("'student' as type"), 'student_number as id', 'college_id', 'colleges.name as college', ...array_map(fn ($column) => "students.$column", $shared)])
            ->unionAll(
                DB::table('employees')
                    ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
                    ->select([
                        DB::raw("'employee' as type"),
                        'employee_number as id',
                        DB::raw('CAST(NULL AS BIGINT) as college_id'),
                        DB::raw('CAST(NULL AS VARCHAR(255)) as college'),
                        'employees.first_name',
                        'employees.last_name',
                        'employees.email',
                        'employees.email_hash',
                        'departments.name as department',
                        'employees.is_active',
                        'employees.created_at',
                        'employees.updated_at',
                    ])
            );
    }

    /** @return list<string> */
    private function distinct(Builder $query, string $column): array
    {
        return DB::query()->fromSub($query, 'options')
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();
    }
}
