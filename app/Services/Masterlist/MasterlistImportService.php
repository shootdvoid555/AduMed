<?php

namespace App\Services\Masterlist;

use App\Models\College;
use App\Models\Department;
use App\Models\MasterlistAlias;
use App\Services\Analytics\AnalyticsRefreshService;
use App\Services\CsvImportService;
use App\Support\Masterlist\MasterlistNameNormalizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Two-phase masterlist import: preview() parses and matches a CSV without
 * writing anything, caching the resolved per-unit totals under a short-lived
 * token; commit() applies that cached result. A CsvImportPanel-style
 * one-shot upload does not fit here, since the spec requires showing matched
 * totals and unmatched rows before anything is saved.
 */
class MasterlistImportService
{
    private const CACHE_TTL_MINUTES = 15;

    public function __construct(private CsvImportService $csvImport) {}

    /**
     * @return array{
     *     token: string,
     *     unitType: string,
     *     matched: array<int, array{id: int, name: string, population: int}>,
     *     unmatchedRows: array<int, array{row: int, name: string, population: int}>,
     *     grandTotal: int,
     * }
     */
    public function preview(UploadedFile $file, string $unitType): array
    {
        $nameColumn = $unitType === MasterlistAlias::TYPE_COLLEGE ? 'college_name' : 'office_name';
        $canonical = $this->canonicalByNormalizedName($unitType);
        $aliases = $this->aliasesByNormalizedName($unitType);

        /** @var array<int, array{id: int, name: string, population: int}> $totals */
        $totals = [];
        $unmatched = [];

        $this->csvImport->import(
            $file,
            [
                $nameColumn => ['required', 'string'],
                'population' => ['required', 'integer', 'min:0'],
                'term' => ['nullable', 'string'],
            ],
            function (array $row, int $lineNumber) use ($nameColumn, $canonical, $aliases, &$totals, &$unmatched) {
                $rawName = $row[$nameColumn];
                $normalized = MasterlistNameNormalizer::normalize($rawName);
                $target = $canonical[$normalized] ?? $aliases[$normalized] ?? null;

                if ($target === null) {
                    $unmatched[] = ['row' => $lineNumber, 'name' => $rawName, 'population' => (int) $row['population']];

                    return 'No matching office or college found for "'.$rawName.'"';
                }

                $totals[$target['id']] ??= ['id' => $target['id'], 'name' => $target['name'], 'population' => 0];
                $totals[$target['id']]['population'] += (int) $row['population'];

                return null;
            },
        );

        $unmatchedRows = array_values($unmatched);

        $token = (string) Str::uuid();
        Cache::put($this->cacheKey($token), [
            'unit_type' => $unitType,
            'totals' => array_values($totals),
        ], now()->addMinutes(self::CACHE_TTL_MINUTES));

        return [
            'token' => $token,
            'unitType' => $unitType,
            'matched' => array_values($totals),
            'unmatchedRows' => $unmatchedRows,
            'grandTotal' => array_sum(array_column($totals, 'population')),
        ];
    }

    /** @return array{updated: int, unitType: string} */
    public function commit(string $token, string $term): array
    {
        $cached = Cache::get($this->cacheKey($token));
        abort_if($cached === null, 422, 'This preview has expired. Upload the file again.');

        $unitType = $cached['unit_type'];
        $source = 'Masterlist import ('.$term.')';

        foreach ($cached['totals'] as $row) {
            $this->applyPopulation($unitType, $row['id'], $row['population'], $source, $term);
        }

        Cache::forget($this->cacheKey($token));
        app(AnalyticsRefreshService::class)->syncAffiliations();

        return ['updated' => count($cached['totals']), 'unitType' => $unitType];
    }

    /** Manual add/edit of one unit's population, outside the CSV flow. */
    public function updateOne(string $unitType, int $unitId, int $population, string $term, string $source): void
    {
        $this->applyPopulation($unitType, $unitId, $population, $source, $term);
        app(AnalyticsRefreshService::class)->syncAffiliations();
    }

    public function createAlias(string $aliasName, string $unitType, int $unitId): MasterlistAlias
    {
        return MasterlistAlias::create([
            'alias_name' => $aliasName,
            'unit_type' => $unitType,
            'department_id' => $unitType === MasterlistAlias::TYPE_OFFICE ? $unitId : null,
            'college_id' => $unitType === MasterlistAlias::TYPE_COLLEGE ? $unitId : null,
        ]);
    }

    private function applyPopulation(string $unitType, int $unitId, int $population, string $source, string $term): void
    {
        $attributes = [
            'population' => $population,
            'population_source' => $source,
            'population_term' => $term,
            'population_updated_at' => now(),
        ];

        if ($unitType === MasterlistAlias::TYPE_COLLEGE) {
            College::whereKey($unitId)->update($attributes);
        } else {
            Department::whereKey($unitId)->update($attributes);
        }
    }

    /** @return array<string, array{id: int, name: string}> */
    private function canonicalByNormalizedName(string $unitType): array
    {
        $rows = $unitType === MasterlistAlias::TYPE_COLLEGE
            ? College::query()->get(['id', 'name'])
            : Department::query()->get(['id', 'name']);

        $byName = [];
        foreach ($rows as $row) {
            $byName[MasterlistNameNormalizer::normalize($row->name)] = ['id' => $row->id, 'name' => $row->name];
        }

        return $byName;
    }

    /** @return array<string, array{id: int, name: string}> */
    private function aliasesByNormalizedName(string $unitType): array
    {
        $aliases = MasterlistAlias::query()
            ->where('unit_type', $unitType)
            ->with(['department:id,name', 'college:id,name'])
            ->get();

        $byName = [];
        foreach ($aliases as $alias) {
            $target = $unitType === MasterlistAlias::TYPE_COLLEGE ? $alias->college : $alias->department;
            if ($target === null) {
                continue;
            }
            $byName[MasterlistNameNormalizer::normalize($alias->alias_name)] = ['id' => $target->id, 'name' => $target->name];
        }

        return $byName;
    }

    private function cacheKey(string $token): string
    {
        return "masterlist-import-preview:{$token}";
    }
}
