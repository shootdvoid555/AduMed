<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Employee departments become a controlled list.
 *
 * `employees.department` was free text. Existing values are matched to the
 * canonical names case-insensitively (ignoring surrounding whitespace);
 * nothing is guessed beyond that, so a near miss such as an abbreviation
 * suffix or a different apostrophe stays unmapped. The old text moves to
 * `legacy_department` rather than being dropped, so a value that matches no
 * department is preserved for staff to reassign — its `department_id` is
 * simply left null, which is what "no department" already meant.
 *
 * Student `department` (their academic department) is a different field and
 * is not touched.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const DEPARTMENTS = [
        'Adamson Center for Executive Studies (ACES)',
        'Adamson University Faculty & Employees Association (AUFEA)',
        'AdU Technology and Research Development Center (AUTRDC)',
        'Admissions Office',
        'Alumni Office (AUAAI)',
        'Archives and Museum',
        'Architecture Dean’s Office',
        'Architecture Faculty Room',
        'Athletics Office',
        'Basic Education Department (BED)',
        'Biology Department',
        'Biology Laboratory',
        'Budget Office',
        'Business Affairs Office (BAO)',
        'Campus Ministry Office (CMO)',
        'Campus Security & Safety',
        'Cash Management Office',
        'Cashier’s Office',
        'Center for Health Services',
        'Center for Research and Development (CRD)',
        'Center for Technology Innovation & Research (CTIR)',
        'Chemical Engineering (ChE) Department',
        'Chemical Engineering (ChE) Laboratory',
        'Chemistry Department',
        'Chemistry Laboratory',
        'Civil Engineering (CE) Department',
        'Civil Engineering (CE) Laboratory',
        'Communications Department',
        'Computer Engineering (CompE) Department',
        'Computer Science Department',
        'Cultural Affairs Office (CAO)',
        'Education Department',
        'Electrical Engineering (EE) Department',
        'Electronics Communication Engineering (ECE) Department',
        'Engineering Dean’s Office',
        'Engineering Laboratory',
        'Finance & Economics Department',
        'Facilities and Construction Management Office (FCMO)',
        'General Accounting Office',
        'Graduate School (CELA)',
        'Guidance Office',
        'Human Resource Management & Development Office (HRMDO)',
        'Information Technology Center (ITC)',
        'Information Technology Department (IT&IS)',
        'Innovation and Technology Support Office (ITSO)',
        'Institutional Planning and Policy Development Office (IPPDO)',
        'Internal Audit',
        'IRED Office',
        'Languages Department',
        'Law Dean’s Office',
        'Law Library',
        'Legal Affairs Office',
        'Library Main Office',
        'LM Main Library',
        'Logistics / Purchasing',
        'Marketing Office',
        'Mathematics Department',
        'Mechanical Engineering (ME) Department',
        'Mechanical Engineering (ME) IPC Room',
        'Mechanical Engineering Laboratory',
        'Mining Engineering and Geology (MEG) Department',
        'Motor Pool / AdU Drivers',
        'NSTP Office',
        'Office for Campus Sustainability (OCS)',
        'Office for Institutional Advancement (OIA)',
        'Office for Student Affairs (OSA)',
        'Office for Student Assistance & Scholarships (OSAS)',
        'Office for University Relations (OUR)',
        'Office of the President',
        'Office of the Vice President for Academic Affairs (VPAA)',
        'Office of the Vice President for Administrative Affairs (VPA)',
        'Office of the Vice President for Financial Affairs (VPFA)',
        'Office of the Vice President for Student Affairs (VPSA)',
        'Office for Vincentian Identity and Mission (OVIM)',
        'Physics Department',
        'Physics Laboratory',
        'Purchasing Office',
        'Registrar’s Office',
        'ROTC Office',
        'Science Dean’s Office',
        'Security & Safety Office',
        'Senior High Principal’s Office',
        'Senior High School Office',
        'Senior High Records & Admission',
        'Social Science Department',
        'Space Technologies & Applications Research Laboratories (STAR Lab)',
        'ST Main Clinic',
        'St. Vincent de Paul Parish Office',
        'Students’ Account Section',
        'SV Building Clinic',
        'Treasurer’s Office',
        'Warehouse and Inventory Control Office (WICO)',
    ];

    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (self::DEPARTMENTS as $name) {
            DB::table('departments')->insert([
                'name' => $name,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->renameColumn('department', 'legacy_department');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('legacy_department')->constrained('departments');
        });

        foreach (DB::table('departments')->get(['id', 'name']) as $department) {
            DB::table('employees')
                ->whereRaw('LOWER(TRIM(legacy_department)) = ?', [mb_strtolower($department->name)])
                ->update(['department_id' => $department->id]);
        }

        $unmapped = DB::table('employees')
            ->whereNull('department_id')
            ->whereNotNull('legacy_department')
            ->where('legacy_department', '!=', '')
            ->select('legacy_department', DB::raw('COUNT(*) as employees'))
            ->groupBy('legacy_department')
            ->pluck('employees', 'legacy_department');

        if ($unmapped->isNotEmpty()) {
            Log::warning('Employee department values with no matching department; department_id left null.', $unmapped->all());
        }
    }

    public function down(): void
    {
        // Employees assigned a department since the migration have no legacy text.
        DB::table('employees')
            ->whereNotNull('department_id')
            ->update(['legacy_department' => DB::raw('(SELECT name FROM departments WHERE departments.id = employees.department_id)')]);

        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->renameColumn('legacy_department', 'department');
        });

        Schema::dropIfExists('departments');
    }
};
