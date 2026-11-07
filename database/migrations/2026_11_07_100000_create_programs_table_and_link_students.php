<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Student programs become a controlled list, grouped by college.
 *
 * `students.program` was free text. This adds a `programs` masterlist and a
 * nullable `students.program_id`, and leaves the text column in place: it
 * stays the display copy that reports, triage, the portal and the medical-info
 * snapshot already read, and it keeps any value that cannot be matched.
 *
 * Backfill is conservative. A stored value is matched to a program only when
 * its normalised form (or a well-known abbreviation) is identical to exactly
 * one official program, and only when that program's college agrees with the
 * student's own college (a student with no college inherits the program's).
 * Anything else — unknown, ambiguous, or in conflict with the student's
 * college — is left untouched and written to a review file, never discarded.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const PROGRAMS = [
        'College of Architecture' => [
            'BS Architecture',
        ],
        'College of Business Administration' => [
            'BS Accountancy',
            'BS Business Administration Major in Financial Management',
            'BS Business Administration Major in Marketing Management',
            'BS Business Administration Major in Operations Management',
            'BS Customs Administration',
            'BS Supply Chain Management',
            'BS Hospitality Management',
        ],
        'College of Computing and Information Technology' => [
            'BS Computer Science',
            'BS Computer Science and Information Engineering',
            'BS Information Systems',
            'BS Information Technology',
            'Associate in Computer Technology (2-year course)',
        ],
        'College of Engineering' => [
            'BS Chemical Engineering',
            'BS Chemical Process Technology',
            'BS Civil Engineering',
            'BS Computer Engineering',
            'BS Electrical Engineering',
            'BS Electronics Engineering',
            'BS Industrial Engineering',
            'BS Mechanical Engineering',
            'BS Mining Engineering',
            'BS Geology',
            'BS Petroleum Engineering',
            'Dual Degree of BS Mechanical Engineering Major in Mechatronics',
        ],
        'College of Law' => [
            'Juris Doctor',
        ],
        'College of Education and Liberal Arts' => [
            'Bachelor of Elementary Education',
            'Bachelor of Secondary Education Major in English',
            'Bachelor of Physical Education',
            'Bachelor of Physical Education Major in Sports and Wellness Management',
            'BA Political Science',
            'BA Philosophy',
            'BA Communication',
        ],
        'College of Nursing' => [
            'BS Nursing',
        ],
        'College of Pharmacy' => [
            'BS Pharmacy',
            'Doctor of Pharmacy',
        ],
        'College of Science' => [
            'BS Biology',
            'BS Chemistry',
            'BS Psychology',
        ],
        'Graduate School' => [
            'Doctor of Philosophy in Education with Specialization in Educational Leadership',
            'Doctor of Philosophy in Education with Specialization in Physical Education and Sports',
            'Doctor of Philosophy in Management',
            'Master of Arts in Education with Specialization in School Administration and Supervision',
            'Master of Arts in Education with Specialization in Guidance and Counseling',
            'Master of Arts in Education with Specialization in Physical Education and Sports',
            'Master of Arts in Psychology with Specialization in Clinical Psychology',
            'Master of Arts in Psychology with Specialization in Industrial Psychology',
            'Master of Arts in Psychology with Specialization in Developmental/Educational Psychology',
            'Master of Arts in Communication',
            'Master in Information Technology',
            'Master of Science in Chemistry',
            'Master of Science in Biology',
            'Master of Science in Pharmacy',
            'Master in Business Administration',
            'Master of Engineering Major in Chemical Engineering',
            'Master of Engineering Major in Civil Engineering',
            'Master of Engineering Major in Computer Engineering',
            'Master of Engineering Major in Electrical Engineering',
            'Master of Engineering Major in Electronics Engineering',
            'Master of Engineering Major in Industrial Engineering',
            'Master of Engineering Major in Mechanical Engineering',
            'Master of Science in Management Engineering',
            'Master of Science in Civil Engineering Major in Geotechnical Engineering',
            'Master of Science in Construction Management',
        ],
        'St. Vincent School of Theology' => [
            'Doctor of Philosophy in Theology',
            'Master in Pastoral Ministry (Non-Thesis)',
            'Master of Arts in Theology Major in Biblical Studies',
            'Master of Arts in Theology Major in Liturgical Studies',
            'Master of Arts in Theology Major in Systematic Studies',
            'Master of Arts in Theology Major in Moral Studies',
            'Master of Arts in Theology Major in Vincentian Studies',
        ],
    ];

    /**
     * Common abbreviations staff typed for the official programs. Keys are
     * normalised (see normalise()).
     *
     * @var array<string, string>
     */
    private const ABBREVIATIONS = [
        'bsit' => 'BS Information Technology',
        'bscs' => 'BS Computer Science',
        'bsis' => 'BS Information Systems',
        'bsn' => 'BS Nursing',
        'bsarch' => 'BS Architecture',
        'bsa' => 'BS Accountancy',
        'bsacc' => 'BS Accountancy',
        'bshm' => 'BS Hospitality Management',
        'bspharm' => 'BS Pharmacy',
        'bspsych' => 'BS Psychology',
        'bspsy' => 'BS Psychology',
        'bsbio' => 'BS Biology',
        'bschem' => 'BS Chemistry',
        'bsche' => 'BS Chemical Engineering',
        'bsce' => 'BS Civil Engineering',
        'bscpe' => 'BS Computer Engineering',
        'bsee' => 'BS Electrical Engineering',
        'bsece' => 'BS Electronics Engineering',
        'bsie' => 'BS Industrial Engineering',
        'bsme' => 'BS Mechanical Engineering',
        'beed' => 'Bachelor of Elementary Education',
        'bped' => 'Bachelor of Physical Education',
        'jd' => 'Juris Doctor',
        'mit' => 'Master in Information Technology',
        'mba' => 'Master in Business Administration',
    ];

    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('college_id')->constrained('colleges');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['college_id', 'name']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->after('program')->constrained('programs');
        });

        $collegeIds = DB::table('colleges')->pluck('id', 'name');

        foreach (self::PROGRAMS as $college => $names) {
            // A deployment without the college (renamed or retired it by hand)
            // simply gets no programs for it; nothing here invents a college.
            if (! $collegeIds->has($college)) {
                Log::warning("Program masterlist skipped: college '{$college}' does not exist.");

                continue;
            }

            foreach ($names as $name) {
                DB::table('programs')->insert([
                    'college_id' => $collegeIds[$college],
                    'name' => $name,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->backfill();
    }

    private function backfill(): void
    {
        $programs = DB::table('programs')->get(['id', 'college_id', 'name']);

        $byKey = [];
        foreach ($programs as $program) {
            $byKey[$this->normalise($program->name)][] = $program;
        }
        foreach (self::ABBREVIATIONS as $abbreviation => $target) {
            $match = $programs->firstWhere('name', $target);
            if ($match) {
                $byKey[$abbreviation][] = $match;
            }
        }

        $inspected = DB::table('students')->count();
        $withValue = 0;
        $updated = 0;
        $matchedValues = [];
        $review = [];

        $students = DB::table('students')
            ->whereNotNull('program')
            ->whereRaw("TRIM(program) != ''")
            ->get(['student_number', 'program', 'college_id']);

        foreach ($students as $student) {
            $withValue++;
            $key = $this->normalise($student->program);
            $candidates = collect($byKey[$key] ?? [])->unique('id')->values();

            if ($candidates->count() !== 1) {
                $review[] = [$student->student_number, $student->program, $candidates->isEmpty() ? 'no matching program' : 'ambiguous'];

                continue;
            }

            $program = $candidates->first();

            if ($student->college_id !== null && (int) $student->college_id !== (int) $program->college_id) {
                $review[] = [$student->student_number, $student->program, 'program belongs to a different college than the student\'s'];

                continue;
            }

            DB::table('students')->where('student_number', $student->student_number)->update([
                'program_id' => $program->id,
                'program' => $program->name,
                // Only fills a missing college; an existing one is never changed.
                'college_id' => $student->college_id ?? $program->college_id,
            ]);

            // Keep the medical-info snapshot in step with the canonical text.
            DB::table('patient_medical_infos')->where('student_number', $student->student_number)->update([
                'program' => $program->name,
            ]);

            $matchedValues[$this->normalise($student->program)] = true;
            $updated++;
        }

        $unmatchedValues = collect($review)->pluck(1)->unique()->count();

        Log::info('Student program backfill complete.', [
            'students_inspected' => $inspected,
            'students_with_a_program_value' => $withValue,
            'distinct_values_matched' => count($matchedValues),
            'students_updated' => $updated,
            'students_needing_review' => count($review),
            'distinct_unmatched_or_ambiguous_values' => $unmatchedValues,
        ]);

        if ($review !== []) {
            $lines = array_map(
                fn (array $row) => implode(',', array_map(fn ($cell) => '"'.str_replace('"', '""', (string) $cell).'"', $row)),
                [['student_number', 'program', 'reason'], ...$review],
            );
            Storage::disk('local')->put('program-backfill-review.csv', implode("\n", $lines)."\n");
            Log::warning('Student program values left unchanged for manual review (see storage/app/private/program-backfill-review.csv).', [
                'rows' => count($review),
            ]);
        }
    }

    /**
     * Comparable form of a program name: lower case, the long degree prefixes
     * folded to BS / BA, and everything but letters and digits removed, so
     * spacing, punctuation and "Bachelor of Science in X" vs "BS X" agree.
     */
    private function normalise(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/^bachelor of science( in)?\s+/u', 'bs ', $name);
        $name = preg_replace('/^bachelor of arts( in)?\s+/u', 'ba ', $name);
        $name = preg_replace('/\bmajor(ing)? in\b/u', 'major in', $name);

        return preg_replace('/[^a-z0-9]+/u', '', $name);
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('program_id');
        });

        Schema::dropIfExists('programs');
    }
};
