<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies the official OFFICE/SECTION masterlist (office_count_2026, as of
 * October 23, 2026) to the `departments` table.
 *
 * Nothing is deleted. For each official name:
 *  - an existing department whose normalised name is identical is renamed in
 *    place to the official spelling (same id, so employees, populations and
 *    analytics rows are untouched);
 *  - otherwise an old department that CURATED_MATCHES says is the same office
 *    is renamed in place to it, or — when that official row already exists —
 *    its employees move across and it is retired, its old name kept as a
 *    masterlist alias so imports using it still resolve;
 *  - otherwise the official name is inserted.
 * Old departments with no confident match are deactivated (employees keep
 * their reference and can still be edited) and listed in the log for manual
 * review. Student-assistant assigned offices stored as text are rewritten to
 * the official spelling where they match; other values are left as they are.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const OFFICES = [
        'ACCOUNTING OFFICE',
        'ADAMSON CENTER FOR EXECUTIVE STUDIES (ACES)',
        'ADMISSION OFFICE',
        'ADVANCEMENT AND ALUMNI RELATIONS OFFICE (AARO)',
        'BASIC EDUCATION DEPARTMENT',
        'BED-GRADE SCHOOL AND JHS (OFFICE)',
        'BED-GRADE SCHOOL AND JUNIOR HIGH SCHOOL',
        'BED-SENIOR HIGH SCHOOL',
        'BED-SENIOR HIGH SCHOOL (OFFICE)',
        'BIOLOGY LABORATORY',
        'BUDGET OFFICE',
        'CAMPUS MINISTRY',
        'CASH MANAGEMENT OFFICE',
        'CBA-GRADUATE SCHOOL',
        'CCIT-GRADUATE SCHOOL',
        'CELA-GRADUATE SCHOOL',
        'CENTER FOR HEALTH SERVICES',
        'CENTER FOR INNOVATIVE LEARNING',
        'CENTER FOR RESEARCH AND DEVELOPMENT (CRD)',
        'CHEMISTRY LABORATORY',
        'COE-GRADUATE SCHOOL',
        'COLLEGE OF ARCHITECTURE',
        'COLLEGE OF BUSINESS ADMINISTRATION',
        'COLLEGE OF COMPUTING AND INFORMATION TECHNOLOGY',
        'COLLEGE OF EDUCATION AND LIBERAL ARTS',
        'COLLEGE OF ENGINEERING',
        'COLLEGE OF LAW',
        'COLLEGE OF NURSING',
        'COLLEGE OF PHARMACY',
        'COLLEGE OF SCIENCE',
        "CONTROLLER'S OFFICE",
        'COP - GRADUATE SCHOOL',
        'COS-GRADUATE SCHOOL',
        'CSDO-CAMPUS SECURITY AND SAFETY',
        'CSDO-CAMPUS SUSTAINABILITY & DEVELOPMENT OFFICE',
        'CSDO-HOUSEKEEPING',
        'CULTURAL AFFAIRS OFFICE',
        "DEAN'S OFFICE - COLLEGE OF BUSINESS ADMINISTRATION",
        "DEAN'S OFFICE - COLLEGE OF EDUCATION & LIBERAL ART",
        "DEAN'S OFFICE - COLLEGE OF ENGINEERING",
        "DEAN'S OFFICE - COLLEGE OF NURSING",
        'DEPARTMENT OF ACCOUNTANCY',
        'DEPARTMENT OF BIOLOGY',
        'DEPARTMENT OF CHEMICAL ENGINEERING',
        'DEPARTMENT OF CHEMISTRY',
        'DEPARTMENT OF CIVIL ENGINEERING',
        'DEPARTMENT OF COMPUTER ENGINEERING',
        'DEPARTMENT OF COMPUTER SCIENCE',
        'DEPARTMENT OF CUSTOMS AND SUPPLY CHAIN MANAGEMENT',
        'DEPARTMENT OF EDUCATION',
        'DEPARTMENT OF ELECTRICAL ENGINEERING',
        'DEPARTMENT OF ELECTRONICS ENGINEERING',
        'DEPARTMENT OF FINANCE AND ECONOMICS',
        'DEPARTMENT OF HOSPITALITY AND TOURISM',
        'DEPARTMENT OF INDUSTRIAL AND SYSTEMS ENGINEERING',
        'DEPARTMENT OF INFO. TECHNOLOGY AND INFO. SYSTEM',
        'DEPARTMENT OF LANGUAGES',
        'DEPARTMENT OF MARKETING AND OPERATIONS MANAGEMENT',
        'DEPARTMENT OF MATHEMATICS AND PHYSICS',
        'DEPARTMENT OF MECHANICAL ENGINEERING',
        'DEPARTMENT OF MEDIA AND COMMUNICATION',
        'DEPARTMENT OF MINING ENGINEERING AND GEOLOGY',
        'DEPARTMENT OF PHYSICAL EDUCATION',
        'DEPARTMENT OF POLITICAL AND SOCIAL SCIENCE',
        'DEPARTMENT OF PSYCHOLOGY',
        'ENGINEERING LAB.',
        'FCMO-BLDG. MAINTENANCE & OPERATION (CIVIL WORKS)',
        'FCMO-BLDG. MAINTENANCE & OPERATION (ELECTRICAL)',
        'FCMO-BLDG. MAINTENANCE & OPERATION (MECH. WORKS)',
        'FCMO-FACILITIES & CONSTRUCTION MGT. OFFICE',
        'GENERAL ACCOUNTING',
        'GUIDANCE COUNSELING, TESTING & PLACEMENT SERVICES',
        'GUIDANCE-CAREER AND PLACEMENT',
        'HRMDO',
        'HRMDO-PEOPLE AND ORGANIZATIONAL DEVELOPMENT',
        'HRMDO-RECORDS AND INFORMATION MANAGEMENT',
        'HRMDO-RECRUITMENT AND PLACEMENT',
        'HRMDO-SALARIES AND BENEFITS',
        'INSTITUTE OF RELIGIOUS EDUCATION (IRED)',
        'INSTITUTIONAL DEVELOPMENT AND EXTERNAL AFFAIRS',
        'INSTITUTIONAL PLANNING AND POLICY DEVELOPMENT',
        'INTEGRATED COMMUNITY EXTENSION SERVICES (ICES)',
        'INTERNAL AUDIT',
        'INTERNATIONAL LINKAGES AND RANKING SUPPORT',
        'ITC-INFORMATION TECHNOLOGY CENTER',
        'ITC-NETWORK INFRASTRUCTURE',
        'ITC-SYSTEMS DEVELOPMENT',
        'ITC-SYSTEMS MAINTENANCE',
        'ITSO-ADUNEST INC',
        'ITSO-INNOVATION TECHNOLOGY SUPPORT OFFICE',
        'ITSO-IP MGT OFFICE AND TECHNOLOGY TRANSFER OFFICE',
        'LRC-LEARNING RESOURCE COMMONS',
        'LRC-READERS SERVICES',
        'MARKETING AND STUDENT RECRUITMENT OFFICE',
        'NATIONAL SERVICE TRAINING - CWTS AND NROTC',
        "OAD-ATHLETES' ELIGIBILITY AND INTERNAL OPERATIONS",
        'OAD-OFFICE FOR ATHLETIC DEVELOPMENT',
        'OAS-CANTEEN OPERATIONS AND LEASING',
        'OAS-UNIVERSITY STORE',
        'OFFICE FOR INTERNATIONAL RELATIONS',
        'OFFICE FOR PROGRAMS AND STANDARDS (OPS)',
        'OFFICE FOR STUDENT ASSISTANCE & SCHOLARSHIP (OSAS)',
        'OFFICE FOR VINCENTIAN IDENTITY & MISSION (OVIM)',
        'OFFICE OF THE PRESIDENT',
        'OFFICE OF THE UNIVERSITY LEGAL COUNSEL',
        'OSL-OFFICE FOR STUDENT LIFE',
        'OSL-STUDENT ENGAGEMENT AND DEVELOPMENT',
        'OSL-STUDENT FORMATION AND ACCOUNTABILITY',
        'PHYSICS LABORATORY',
        'PURCHASING',
        'REGISTRAR - SCHEDULING AND ENROLLMENT',
        'REGISTRAR - STUDENT RECORDS MGT. AND EVALUATION',
        "REGISTRAR'S OFFICE",
        // The source PDF cuts this name off at "LABOR"; completed here.
        'SPACE TECHNOLOGIES AND APPLICATIONS RESEARCH LABORATORY',
        "STUDENT'S ACCOUNTS",
        'SVST-PASTORAL SERVICES',
        'SVST-PHILOSOPHY PROGRAM',
        'SVST-ST. VINCENT SCHOOL OF THEOLOGY',
        'SVST-THEOLOGY PROGRAM',
        'SVST-TREASURY',
        "TREASURER'S OFFICE",
        'UNIVERSITY CUSTOMER SUPPORT OFFICE',
        'UNIVERSITY INFORMATION SECURITY OFFICE (UISO)',
        'VPA OFFICE',
        'VPAA OFFICE',
        'VPF OFFICE',
        'VPSA OFFICE',
        'WAREHOUSE INVENTORY AND CONTROL SECTION',
    ];

    /**
     * Old department name => official name, only where they are plainly the
     * same office. Everything else is left for manual review.
     *
     * @var array<string, string>
     */
    private const CURATED_MATCHES = [
        'Admissions Office' => 'ADMISSION OFFICE',
        'Basic Education Department (BED)' => 'BASIC EDUCATION DEPARTMENT',
        'Biology Department' => 'DEPARTMENT OF BIOLOGY',
        'Campus Ministry Office (CMO)' => 'CAMPUS MINISTRY',
        'Campus Security & Safety' => 'CSDO-CAMPUS SECURITY AND SAFETY',
        'Security & Safety Office' => 'CSDO-CAMPUS SECURITY AND SAFETY',
        'Chemical Engineering (ChE) Department' => 'DEPARTMENT OF CHEMICAL ENGINEERING',
        'Chemistry Department' => 'DEPARTMENT OF CHEMISTRY',
        'Civil Engineering (CE) Department' => 'DEPARTMENT OF CIVIL ENGINEERING',
        'Communications Department' => 'DEPARTMENT OF MEDIA AND COMMUNICATION',
        'Computer Engineering (CompE) Department' => 'DEPARTMENT OF COMPUTER ENGINEERING',
        'Computer Science Department' => 'DEPARTMENT OF COMPUTER SCIENCE',
        'Cultural Affairs Office (CAO)' => 'CULTURAL AFFAIRS OFFICE',
        'Education Department' => 'DEPARTMENT OF EDUCATION',
        'Electrical Engineering (EE) Department' => 'DEPARTMENT OF ELECTRICAL ENGINEERING',
        'Electronics Communication Engineering (ECE) Department' => 'DEPARTMENT OF ELECTRONICS ENGINEERING',
        'Engineering Dean’s Office' => "DEAN'S OFFICE - COLLEGE OF ENGINEERING",
        'Engineering Laboratory' => 'ENGINEERING LAB.',
        'Finance & Economics Department' => 'DEPARTMENT OF FINANCE AND ECONOMICS',
        'Facilities and Construction Management Office (FCMO)' => 'FCMO-FACILITIES & CONSTRUCTION MGT. OFFICE',
        'General Accounting Office' => 'GENERAL ACCOUNTING',
        'Graduate School (CELA)' => 'CELA-GRADUATE SCHOOL',
        'Guidance Office' => 'GUIDANCE COUNSELING, TESTING & PLACEMENT SERVICES',
        'Human Resource Management & Development Office (HRMDO)' => 'HRMDO',
        'Information Technology Center (ITC)' => 'ITC-INFORMATION TECHNOLOGY CENTER',
        'Information Technology Department (IT&IS)' => 'DEPARTMENT OF INFO. TECHNOLOGY AND INFO. SYSTEM',
        'Innovation and Technology Support Office (ITSO)' => 'ITSO-INNOVATION TECHNOLOGY SUPPORT OFFICE',
        'Institutional Planning and Policy Development Office (IPPDO)' => 'INSTITUTIONAL PLANNING AND POLICY DEVELOPMENT',
        'IRED Office' => 'INSTITUTE OF RELIGIOUS EDUCATION (IRED)',
        'Languages Department' => 'DEPARTMENT OF LANGUAGES',
        'Marketing Office' => 'MARKETING AND STUDENT RECRUITMENT OFFICE',
        'Mathematics Department' => 'DEPARTMENT OF MATHEMATICS AND PHYSICS',
        'Physics Department' => 'DEPARTMENT OF MATHEMATICS AND PHYSICS',
        'Mechanical Engineering (ME) Department' => 'DEPARTMENT OF MECHANICAL ENGINEERING',
        'Mining Engineering and Geology (MEG) Department' => 'DEPARTMENT OF MINING ENGINEERING AND GEOLOGY',
        'NSTP Office' => 'NATIONAL SERVICE TRAINING - CWTS AND NROTC',
        'ROTC Office' => 'NATIONAL SERVICE TRAINING - CWTS AND NROTC',
        'Office for Student Assistance & Scholarships (OSAS)' => 'OFFICE FOR STUDENT ASSISTANCE & SCHOLARSHIP (OSAS)',
        'Office of the Vice President for Academic Affairs (VPAA)' => 'VPAA OFFICE',
        'Office of the Vice President for Administrative Affairs (VPA)' => 'VPA OFFICE',
        'Office of the Vice President for Financial Affairs (VPFA)' => 'VPF OFFICE',
        'Office of the Vice President for Student Affairs (VPSA)' => 'VPSA OFFICE',
        'Office for Vincentian Identity and Mission (OVIM)' => 'OFFICE FOR VINCENTIAN IDENTITY & MISSION (OVIM)',
        'Purchasing Office' => 'PURCHASING',
        'Senior High School Office' => 'BED-SENIOR HIGH SCHOOL (OFFICE)',
        'Social Science Department' => 'DEPARTMENT OF POLITICAL AND SOCIAL SCIENCE',
        'Space Technologies & Applications Research Laboratories (STAR Lab)' => 'SPACE TECHNOLOGIES AND APPLICATIONS RESEARCH LABORATORY',
        'Students’ Account Section' => "STUDENT'S ACCOUNTS",
        'Warehouse and Inventory Control Office (WICO)' => 'WAREHOUSE INVENTORY AND CONTROL SECTION',
    ];

    public function up(): void
    {
        $now = now();
        $officeByKey = [];   // normalised official name => department id
        $oldToOfficial = []; // old (stored) name => official name, for student-assistant text

        // Pass 1: official names that an existing department already carries
        // (differing only by case, spacing or apostrophe style).
        $existing = DB::table('departments')->get(['id', 'name']);
        $existingByKey = [];
        foreach ($existing as $row) {
            $existingByKey[$this->key($row->name)][] = $row;
        }

        $claimed = []; // department ids already serving as an official row
        foreach (self::OFFICES as $official) {
            $match = $existingByKey[$this->key($official)][0] ?? null;

            if ($match) {
                DB::table('departments')->where('id', $match->id)->update([
                    'name' => $official,
                    'is_active' => true,
                    'updated_at' => $now,
                ]);
                $officeByKey[$this->key($official)] = $match->id;
                $claimed[$match->id] = true;
            }
        }

        // Pass 2: curated old => official matches.
        $byName = $existing->keyBy('name');
        foreach (self::CURATED_MATCHES as $oldName => $official) {
            $old = $byName->get($oldName);

            if (! $old || isset($claimed[$old->id])) {
                continue;
            }

            $oldToOfficial[$oldName] = $official;
            $officeKey = $this->key($official);

            if (isset($officeByKey[$officeKey])) {
                // The official row exists: move the employees onto it and retire
                // the old one, remembering its name as an alias.
                $targetId = $officeByKey[$officeKey];
                DB::table('employees')->where('department_id', $old->id)->update(['department_id' => $targetId]);
                $this->alias($oldName, $targetId, $now);
                DB::table('departments')->where('id', $old->id)->update(['is_active' => false, 'updated_at' => $now]);
            } else {
                // First old row to claim this official name takes it over in place.
                DB::table('departments')->where('id', $old->id)->update([
                    'name' => $official,
                    'is_active' => true,
                    'updated_at' => $now,
                ]);
                $this->alias($oldName, $old->id, $now);
                $officeByKey[$officeKey] = $old->id;
                $claimed[$old->id] = true;
            }
        }

        // Pass 3: insert official names nobody carries yet.
        foreach (self::OFFICES as $official) {
            if (isset($officeByKey[$this->key($official)])) {
                continue;
            }

            $officeByKey[$this->key($official)] = DB::table('departments')->insertGetId([
                'name' => $official,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Anything still not an official row has no confident match: retire it
        // (never delete) and report it.
        $leftovers = DB::table('departments')
            ->whereNotIn('id', array_values($officeByKey))
            ->where('is_active', true)
            ->get(['id', 'name']);

        if ($leftovers->isNotEmpty()) {
            DB::table('departments')->whereIn('id', $leftovers->pluck('id'))->update(['is_active' => false, 'updated_at' => $now]);
        }

        $retiredWithEmployees = DB::table('employees')
            ->join('departments', 'departments.id', '=', 'employees.department_id')
            ->where('departments.is_active', false)
            ->select('departments.name', DB::raw('COUNT(*) as employees'))
            ->groupBy('departments.name')
            ->pluck('employees', 'name');

        // Student-assistant assigned offices are stored as text. Rewrite those
        // that name an old or official office to the official spelling.
        $officialNames = [];
        foreach (self::OFFICES as $official) {
            $officialNames[$this->key($official)] = $official;
        }
        foreach ($oldToOfficial as $old => $official) {
            $officialNames[$this->key($old)] = $official;
        }

        $assistants = DB::table('students')
            ->whereNotNull('student_assistant_department')
            ->whereRaw("TRIM(student_assistant_department) != ''")
            ->get(['student_number', 'student_assistant_department']);

        $rewritten = 0;
        $unmatchedAssistants = [];
        foreach ($assistants as $student) {
            $official = $officialNames[$this->key($student->student_assistant_department)] ?? null;

            if ($official === null) {
                $unmatchedAssistants[$student->student_assistant_department] = ($unmatchedAssistants[$student->student_assistant_department] ?? 0) + 1;

                continue;
            }

            if ($official !== $student->student_assistant_department) {
                DB::table('students')->where('student_number', $student->student_number)
                    ->update(['student_assistant_department' => $official]);
                $rewritten++;
            }
        }

        Log::info('Office masterlist applied.', [
            'official_offices' => count(self::OFFICES),
            'old_departments_without_a_match_retired' => $leftovers->pluck('name')->all(),
            'retired_departments_still_assigned_to_employees' => $retiredWithEmployees->all(),
            'student_assistant_values_rewritten' => $rewritten,
        ]);

        if ($unmatchedAssistants !== []) {
            Log::warning('Student-assistant assigned offices with no matching office; left unchanged.', $unmatchedAssistants);
        }
    }

    private function alias(string $aliasName, int $departmentId, $now): void
    {
        $exists = DB::table('masterlist_aliases')
            ->where('alias_name', $aliasName)->where('unit_type', 'office')->exists();

        if (! $exists) {
            DB::table('masterlist_aliases')->insert([
                'alias_name' => $aliasName,
                'unit_type' => 'office',
                'department_id' => $departmentId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Comparison key: case, spacing and apostrophe style do not distinguish
     * two names.
     */
    private function key(string $name): string
    {
        $name = strtr($name, ['’' => "'", '‘' => "'"]);

        return preg_replace('/\s+/u', ' ', mb_strtolower(trim($name)));
    }

    public function down(): void
    {
        // Intentionally not reversible: renames and retirements are not
        // recorded one by one, and reversing them would risk employee links.
    }
};
