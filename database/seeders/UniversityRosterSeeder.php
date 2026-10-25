<?php

namespace Database\Seeders;

use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\DispensingRecord;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds a realistic university roster (students + employees) in ID ranges
 * reserved for this drill (YYYY60001-69999 students, YYYY600001-699999
 * employees, years 2023-2026) so CampusOutbreakDrillSeeder has a real
 * population to draw consultations from.
 */
class UniversityRosterSeeder extends Seeder
{
    use WithoutModelEvents;

    public const YEARS = [2023, 2024, 2025, 2026];

    public const STUDENT_SEQ_START = 60001;

    public const STUDENT_SEQ_END = 69999;

    public const EMPLOYEE_SEQ_START = 600001;

    public const EMPLOYEE_SEQ_END = 699999;

    /**
     * college => [ [department, program, sizeHint], ... ]
     *
     * Deliberately small: this roster exists only to give the outbreak drill
     * seeder real patients to draw from, not to model the whole university.
     * Engineering/Business Administration/Pharmacy are sized up a bit since
     * scenarios A/B/F draw their cluster from those colleges; everything else
     * is just enough to give baseline walk-ins some variety.
     */
    private const STUDENT_DEPARTMENTS = [
        'College of Architecture' => [
            ['Architecture', 'BS Architecture', 6],
        ],
        'College of Business Administration' => [
            ['Accounting', 'BS Accountancy', 10],
            ['Management', 'BS Business Administration', 10],
            ['Marketing', 'BS Marketing Management', 8],
            ['Finance and Economics', 'BS Economics', 7],
        ],
        'College of Computing and Information Technology' => [
            ['Information Technology', 'BS Information Technology', 8],
            ['Computer Science', 'BS Computer Science', 7],
        ],
        'College of Education and Liberal Arts' => [
            ['Elementary Education', 'BEEd', 6],
            ['Secondary Education', 'BSEd', 6],
            ['Psychology', 'BS Psychology', 6],
            ['Communication', 'BA Communication', 6],
        ],
        'College of Engineering' => [
            ['Chemical Engineering', 'BS Chemical Engineering', 8],
            ['Civil Engineering', 'BS Civil Engineering', 16],
            ['Computer Engineering', 'BS Computer Engineering', 8],
            ['Electrical Engineering', 'BS Electrical Engineering', 8],
            ['Electronics Engineering', 'BS Electronics Engineering', 8],
            ['Mechanical Engineering', 'BS Mechanical Engineering', 14],
            ['Mining Engineering and Geology', 'BS Mining Engineering', 6],
        ],
        'College of Law' => [
            ['Law', 'Juris Doctor', 5],
        ],
        'College of Nursing' => [
            ['Nursing', 'BS Nursing', 8],
        ],
        'College of Pharmacy' => [
            ['Pharmacy', 'BS Pharmacy', 12],
        ],
        'College of Science' => [
            ['Biology', 'BS Biology', 6],
            ['Chemistry', 'BS Chemistry', 5],
            ['Mathematics', 'BS Mathematics', 5],
            ['Physics', 'BS Physics', 5],
        ],
        'Graduate School' => [
            ['Graduate Studies', 'MS/MA Programs', 5],
        ],
        'St. Vincent School of Theology' => [
            ['Theology', 'Bachelor of Sacred Theology', 5],
        ],
    ];

    /**
     * Only these offices get employees: Registrar/Cashier drive scenario D,
     * the rest give baseline walk-ins a little variety without looping all
     * 92 departments in the real table.
     */
    private const EMPLOYEE_OFFICE_HINTS = [
        'Registrar' => 10,
        'Cashier' => 10,
        'Human Resource' => 6,
        'Library' => 6,
        'Guidance' => 5,
        'Admissions' => 5,
    ];

    private const FIRST_NAMES_MALE = [
        'Juan', 'Jose', 'Carlos', 'Miguel', 'Antonio', 'Francisco', 'Ramon', 'Eduardo', 'Ricardo', 'Manuel',
        'Angelo', 'Dennis', 'Felipe', 'Henry', 'Jerome', 'Leo', 'Noel', 'Paolo', 'Rafael', 'Timothy',
        'Wilfredo', 'Arnel', 'Christian', 'Edgar', 'Rodrigo', 'Fernando', 'Hector', 'Julio', 'Leonardo', 'Nestor',
        'Pedro', 'Roberto', 'Tomas', 'Victor', 'Alfredo', 'Cesar', 'Ernesto', 'Gerardo', 'Ivan', 'Mario',
        'Oscar', 'Samuel', 'Ulysses', 'Wilson', 'Alberto', 'Crisostomo', 'John Paul', 'Jose Miguel', 'Mark Anthony', 'Paul',
    ];

    private const FIRST_NAMES_FEMALE = [
        'Maria', 'Ana', 'Rosa', 'Carmen', 'Isabel', 'Teresa', 'Luz', 'Corazon', 'Josefina', 'Remedios',
        'Bianca', 'Erika', 'Grace', 'Irene', 'Katrina', 'Marites', 'Olivia', 'Queenie', 'Susan', 'Vanessa',
        'Ximena', 'Yolanda', 'Beverly', 'Daisy', 'Fatima', 'Elena', 'Gloria', 'Imelda', 'Karen', 'Marilou',
        'Ofelia', 'Sylvia', 'Ursula', 'Wendy', 'Belinda', 'Dolores', 'Fely', 'Herminia', 'Julieta', 'Leticia',
        'Nenita', 'Perla', 'Rowena', 'Trinidad', 'Vilma', 'Bernadette', 'Delia', 'Mary Grace', 'Angel', 'Princess',
    ];

    private const LAST_NAMES = [
        'Santos', 'Reyes', 'Cruz', 'Bautista', 'Garcia', 'Mendoza', 'Dela Cruz', 'Villanueva', 'Aquino', 'Manalo',
        'Dizon', 'Pangilinan', 'Soriano', 'Lacson', 'Tolentino', 'Panganiban', 'Macaraeg', 'Evangelista', 'Sarmiento', 'Esguerra',
        'Fernandez', 'Martinez', 'Torres', 'Ramos', 'Flores', 'Castro', 'Gonzales', 'Domingo', 'Pascual', 'Salazar',
        'Navarro', 'Rivera', 'Aguilar', 'Mercado', 'Ocampo', 'Rosario', 'Diaz', 'Marquez', 'Ignacio', 'Guevarra',
        'Padilla', 'Lopez', 'Cabrera', 'Sison', 'Valdez', 'Zamora', 'Bernardo', 'Concepcion', 'Espiritu', 'Galvez',
        'Hernandez', 'Isip', 'Jimenez', 'Kalaw', 'Del Rosario', 'Castillo', 'Enriquez', 'Fabian', 'Gatdula', 'Herrera',
        'Ilagan', 'Katigbak', 'Lazaro', 'Nepomuceno', 'Olivar', 'Pineda', 'Quiambao', 'Robles', 'Serrano', 'Umali',
        'Vergara', 'Alvarado', 'Buenaventura', 'Camacho', 'Duque', 'Franco', 'Gomez', 'Hidalgo', 'Inocencio', 'Javier',
        'Leyva', 'Montano', 'Nazario', 'Ortega', 'Quimpo', 'Rosales', 'Suarez', 'Villamor',
    ];

    private const MOBILE_PREFIXES = [917, 927, 905, 936, 945, 955, 963, 975, 995];

    /** @var array<string, true> */
    private array $usedNames = [];

    /** @var array<string, true> */
    private array $usedEmails = [];

    public function run(): void
    {
        mt_srand(2026);

        $this->cleanup();

        $collegeIds = College::pluck('id', 'name');
        $departments = Department::where('is_active', true)->get(['id', 'name']);

        $studentCounts = $this->seedStudents($collegeIds);
        $employeeCounts = $this->seedEmployees($departments);

        $this->command?->info('University roster seeded.');
        $this->command?->table(['College/Department', 'Students'], collect($studentCounts)->map(fn ($c, $k) => [$k, $c])->values()->all());
        $this->command?->info('Total students: '.array_sum($studentCounts));
        $this->command?->info('Total employees: '.array_sum($employeeCounts));
    }

    private function cleanup(): void
    {
        $studentNumbers = Student::query()
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'student_number', self::STUDENT_SEQ_START, self::STUDENT_SEQ_END))
            ->pluck('student_number');
        $employeeNumbers = Employee::query()
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'employee_number', self::EMPLOYEE_SEQ_START, self::EMPLOYEE_SEQ_END))
            ->pluck('employee_number');

        DispensingRecord::query()->whereIn('student_number', $studentNumbers)->orWhereIn('employee_number', $employeeNumbers)->delete();
        StudentAppointment::query()->whereIn('student_number', $studentNumbers)->orWhereIn('employee_number', $employeeNumbers)->delete();

        Student::query()->whereIn('student_number', $studentNumbers)->delete();
        Employee::query()->whereIn('employee_number', $employeeNumbers)->delete();
    }

    /** Matches YYYY+seq for each reserved year separately, since the four per-year ranges are not contiguous across years. */
    private function whereInReservedRanges($query, string $column, int $seqStart, int $seqEnd)
    {
        foreach (self::YEARS as $year) {
            $min = (int) ($year.$seqStart);
            $max = (int) ($year.$seqEnd);
            $query->orWhereBetween($column, [$min, $max]);
        }

        return $query;
    }

    private function seedStudents($collegeIds): array
    {
        $yearWeights = [2023 => 20, 2024 => 25, 2025 => 27, 2026 => 28];
        $sequenceByYear = array_fill_keys(self::YEARS, self::STUDENT_SEQ_START);
        $counts = [];
        $password = Hash::make('password');

        foreach (self::STUDENT_DEPARTMENTS as $college => $departments) {
            $collegeId = $collegeIds[$college] ?? null;

            foreach ($departments as [$department, $program, $sizeHint]) {
                $isLateSkew = in_array($college, ['College of Law', 'Graduate School', 'St. Vincent School of Theology'], true);
                $ageRange = match (true) {
                    $college === 'College of Law' => [22, 35],
                    $college === 'Graduate School' => [24, 40],
                    $college === 'St. Vincent School of Theology' => [22, 38],
                    default => [17, 24],
                };

                for ($i = 0; $i < $sizeHint; $i++) {
                    $year = $isLateSkew
                        ? self::weightedPick([2024 => 15, 2025 => 35, 2026 => 50])
                        : self::weightedPick($yearWeights);

                    $sequence = $sequenceByYear[$year]++;
                    if ($sequence > self::STUDENT_SEQ_END) {
                        continue;
                    }

                    $studentNumber = (int) ($year.$sequence);
                    $isFemale = self::chance(50);
                    $firstName = $this->pickName($isFemale ? self::FIRST_NAMES_FEMALE : self::FIRST_NAMES_MALE, self::LAST_NAMES);
                    [$first, $last, $middleInitial] = $firstName;
                    $email = $this->uniqueEmail($first, $last);

                    Student::create([
                        'student_number' => $studentNumber,
                        'first_name' => $first,
                        'last_name' => $last,
                        'middle_initial' => $middleInitial,
                        'suffix' => self::chance(3) ? self::pickOne(['Jr.', 'III']) : null,
                        'email' => $email,
                        'phone' => $this->mobileNumber(),
                        'password' => $password,
                        'college_id' => $collegeId,
                        'department' => $department,
                        'program' => $program,
                        'is_enrolled' => true,
                        'is_active' => true,
                        'must_change_password' => false,
                        'sms_opt_out' => self::chance(5),
                        'email_opt_out' => self::chance(5),
                        'birthdate' => now()->subYears(random_int($ageRange[0], $ageRange[1]))->subDays(random_int(0, 365))->toDateString(),
                    ]);

                    $counts[$department] = ($counts[$department] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }

    private function seedEmployees($allDepartments): array
    {
        $sequenceByYear = array_fill_keys(self::YEARS, self::EMPLOYEE_SEQ_START);
        $counts = [];
        $password = Hash::make('password');

        foreach (self::EMPLOYEE_OFFICE_HINTS as $nameHint => $headcount) {
            $department = $allDepartments->first(fn ($d) => str_contains($d->name, $nameHint));
            if ($department === null) {
                continue;
            }

            for ($i = 0; $i < $headcount; $i++) {
                $year = self::pickOne(self::YEARS);
                $sequence = $sequenceByYear[$year]++;
                if ($sequence > self::EMPLOYEE_SEQ_END) {
                    continue;
                }

                $employeeNumber = (int) ($year.$sequence);
                $isFemale = self::chance(55);
                [$first, $last, $middleInitial] = $this->pickName($isFemale ? self::FIRST_NAMES_FEMALE : self::FIRST_NAMES_MALE, self::LAST_NAMES);
                $email = $this->uniqueEmail($first, $last);

                Employee::create([
                    'employee_number' => $employeeNumber,
                    'first_name' => $first,
                    'last_name' => $last,
                    'middle_initial' => $middleInitial,
                    'suffix' => self::chance(2) ? self::pickOne(['Jr.', 'III']) : null,
                    'email' => $email,
                    'phone' => $this->mobileNumber(),
                    'password' => $password,
                    'department_id' => $department->id,
                    'birthdate' => now()->subYears(random_int(22, 62))->subDays(random_int(0, 365))->toDateString(),
                    'must_change_password' => false,
                    'sms_opt_out' => self::chance(5),
                    'email_opt_out' => self::chance(5),
                    'is_active' => true,
                ]);

                $counts[$department->name] = ($counts[$department->name] ?? 0) + 1;
            }
        }

        return $counts;
    }

    private function pickName(array $firstNames, array $lastNames): array
    {
        do {
            $first = self::pickOne($firstNames);
            $last = self::pickOne($lastNames);
            $full = "$first $last";
        } while (isset($this->usedNames[$full]));

        $this->usedNames[$full] = true;
        $middleInitial = chr(random_int(65, 90));

        return [$first, $last, $middleInitial];
    }

    private function uniqueEmail(string $first, string $last): string
    {
        $slug = fn (string $s) => strtolower(preg_replace('/[^a-z]/i', '', iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s));
        $base = $slug($first).'.'.$slug($last);
        $email = "{$base}@adamson.edu.ph";
        $n = 1;

        while (isset($this->usedEmails[$email])) {
            $email = "{$base}{$n}@adamson.edu.ph";
            $n++;
        }

        $this->usedEmails[$email] = true;

        return $email;
    }

    private function mobileNumber(): string
    {
        $prefix = self::pickOne(self::MOBILE_PREFIXES);

        return '09'.$prefix.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
    }

    private static function pickOne(array $items)
    {
        return $items[array_rand($items)];
    }

    private static function chance(int $percent): bool
    {
        return random_int(1, 100) <= $percent;
    }

    private static function weightedPick(array $weights): int|string
    {
        $total = array_sum($weights);
        $roll = random_int(1, $total);
        $cumulative = 0;

        foreach ($weights as $key => $weight) {
            $cumulative += $weight;
            if ($roll <= $cumulative) {
                return $key;
            }
        }

        return array_key_first($weights);
    }
}
