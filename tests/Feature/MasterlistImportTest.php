<?php

use App\Models\College;
use App\Models\Department;
use App\Models\MasterlistAlias;
use App\Services\Masterlist\MasterlistImportService;
use Illuminate\Http\UploadedFile;

function masterlistCsv(array $rows, string $nameColumn): UploadedFile
{
    $lines = [$nameColumn.',population,term'];
    foreach ($rows as [$name, $population]) {
        $escaped = str_contains($name, ',') ? '"'.$name.'"' : $name;
        $lines[] = "{$escaped},{$population},t1";
    }

    return UploadedFile::fake()->createWithContent('masterlist.csv', implode("\n", $lines)."\n");
}

/** Registrar names mapped to the canonical college each one belongs to, aliased in-test (production has none yet). */
function aliasRegistrarCollegeNames(): void
{
    $map = [
        'ARCHITECTURE' => 'College of Architecture',
        'BUSINESS ADMINISTRATION' => 'College of Business Administration',
        'COLLEGE OF COMPUTING AND INFORMATION' => 'College of Computing and Information Technology',
        'EDUCATION' => 'College of Education and Liberal Arts',
        'ENGINEERING' => 'College of Engineering',
        'GRADUATE STUDIES' => 'Graduate School',
        'LAW' => 'College of Law',
        'LIBERAL ARTS' => 'College of Education and Liberal Arts',
        'NURSING' => 'College of Nursing',
        'PHARMACY' => 'College of Pharmacy',
        'SCIENCE' => 'College of Science',
        'SVST' => 'St. Vincent School of Theology',
    ];

    foreach ($map as $alias => $collegeName) {
        $college = College::where('name', $collegeName)->firstOrFail();
        MasterlistAlias::create([
            'alias_name' => $alias,
            'unit_type' => MasterlistAlias::TYPE_COLLEGE,
            'college_id' => $college->id,
        ]);
    }
}

it('sums the 12 Registrar college rows into 11 canonical colleges totalling 12,872, with Education and Liberal Arts summed into one', function () {
    aliasRegistrarCollegeNames();

    $rows = [
        ['ARCHITECTURE', 843],
        ['BUSINESS ADMINISTRATION', 2345],
        ['COLLEGE OF COMPUTING AND INFORMATION', 1738],
        ['EDUCATION', 339],
        ['ENGINEERING', 3152],
        ['GRADUATE STUDIES', 487],
        ['LAW', 202],
        ['LIBERAL ARTS', 743],
        ['NURSING', 1077],
        ['PHARMACY', 569],
        ['SCIENCE', 1189],
        ['SVST', 188],
    ];

    $service = app(MasterlistImportService::class);
    $preview = $service->preview(masterlistCsv($rows, 'college_name'), 'college');

    expect($preview['grandTotal'])->toBe(12872)
        ->and($preview['unmatchedRows'])->toBeEmpty()
        ->and(count($preview['matched']))->toBe(11);

    $educationAndLiberalArts = collect($preview['matched'])->firstWhere('name', 'College of Education and Liberal Arts');
    // Two Registrar rows (Education, Liberal Arts) summed into one canonical college: 339 + 743.
    expect($educationAndLiberalArts['population'])->toBe(1082);
});

it('applies the committed student import to the colleges table and survives analytics:rebuild', function () {
    aliasRegistrarCollegeNames();

    $service = app(MasterlistImportService::class);
    $preview = $service->preview(masterlistCsv([
        ['ARCHITECTURE', 843],
        ['LAW', 202],
    ], 'college_name'), 'college');

    $service->commit($preview['token'], '2026-2027 First Semester');

    $architecture = College::where('name', 'College of Architecture')->first();
    expect($architecture->population)->toBe(843)
        ->and($architecture->population_term)->toBe('2026-2027 First Semester');

    app(\App\Services\Analytics\AnalyticsRefreshService::class)->rebuild();

    $architecture->refresh();
    expect($architecture->population)->toBe(843);
    $affiliation = DB::table('analytics_dim_affiliation')->where('unit_name', 'College of Architecture')->first();
    expect((int) $affiliation->population)->toBe(843);
});

it('reports a Registrar name with no canonical college or alias as unmatched, without guessing', function () {
    $service = app(MasterlistImportService::class);
    $preview = $service->preview(masterlistCsv([
        ['SOME COLLEGE THAT DOES NOT EXIST', 12],
    ], 'college_name'), 'college');

    expect($preview['matched'])->toBeEmpty()
        ->and($preview['unmatchedRows'])->toHaveCount(1)
        ->and($preview['unmatchedRows'][0]['name'])->toBe('SOME COLLEGE THAT DOES NOT EXIST')
        ->and($preview['unmatchedRows'][0]['population'])->toBe(12);
});

it('ignores extra CSV columns beyond name, population and term', function () {
    $architecture = College::where('name', 'College of Architecture')->firstOrFail();
    $service = app(MasterlistImportService::class);

    $csv = UploadedFile::fake()->createWithContent(
        'masterlist.csv',
        "college_name,population,term,program,year_level\nCollege of Architecture,843,t1,BS Architecture,1\n",
    );

    $preview = $service->preview($csv, 'college');

    expect($preview['matched'])->toHaveCount(1)
        ->and($preview['matched'][0]['id'])->toBe($architecture->id)
        ->and($preview['matched'][0]['population'])->toBe(843);
});

it('sums employee masterlist rows into canonical departments, including an alias roll-up', function () {
    $hrmdo = Department::where('name', 'HRMDO')->firstOrFail();
    MasterlistAlias::create([
        'alias_name' => 'HRMDO Payroll Section',
        'unit_type' => MasterlistAlias::TYPE_OFFICE,
        'department_id' => $hrmdo->id,
    ]);

    $service = app(MasterlistImportService::class);
    $preview = $service->preview(masterlistCsv([
        ['HRMDO', 3],
        ['HRMDO Payroll Section', 5],
    ], 'office_name'), 'office');

    expect($preview['matched'])->toHaveCount(1)
        ->and($preview['matched'][0]['id'])->toBe($hrmdo->id)
        ->and($preview['matched'][0]['population'])->toBe(8);
});

it('re-importing for the same term replaces the value instead of stacking it', function () {
    $service = app(MasterlistImportService::class);

    aliasRegistrarCollegeNames();
    $first = $service->preview(masterlistCsv([['ARCHITECTURE', 800]], 'college_name'), 'college');
    $service->commit($first['token'], 'Term A');

    $second = $service->preview(masterlistCsv([['ARCHITECTURE', 843]], 'college_name'), 'college');
    $service->commit($second['token'], 'Term A');

    $architecture = College::where('name', 'College of Architecture')->first();
    expect($architecture->population)->toBe(843);
});

it('serves downloadable masterlist templates whose header matches the importer', function () {
    $director = staffUser(\App\Support\Rbac\Role::DIRECTOR);

    $offices = $this->actingAs($director)->get(route('system.settings.masterlist.template.offices'));
    $offices->assertOk();
    expect($offices->headers->get('content-type'))->toContain('text/csv');
    expect($offices->streamedContent())->toStartWith('office_name,population,term');

    $colleges = $this->actingAs($director)->get(route('system.settings.masterlist.template.colleges'));
    $colleges->assertOk();
    expect($colleges->streamedContent())->toStartWith('college_name,population,term');
});
