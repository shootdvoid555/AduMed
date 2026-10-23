<?php

namespace App\Services;

use App\Models\BodyRegion;
use App\Models\Symptom;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SymptomCatalogService
{
    /**
     * Region applicability is filtered in SQL (via an EXISTS subquery, not a
     * join, so a symptom linked to several regions never duplicates a row)
     * before the result limit is applied — filtering after a LIMIT would
     * silently drop or empty out valid matches once the catalog exceeds the
     * limit.
     *
     * @return \Illuminate\Support\Collection<int, Symptom>
     */
    public function search(?int $bodyRegionId, ?string $query, bool $includeInactive = false): \Illuminate\Support\Collection
    {
        return Symptom::query()
            ->with('bodyRegions')
            ->when(!$includeInactive, fn ($q) => $q->active())
            ->when($query, fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($query) . '%']))
            ->when($bodyRegionId !== null, fn ($q) => $q->where(
                fn ($q2) => $q2->where('is_systemic', true)
                    ->orWhereHas('bodyRegions', fn ($q3) => $q3->where('body_regions.id', $bodyRegionId))
            ))
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->values();
    }

    /**
     * @param array{name: string, is_systemic?: bool, body_region_ids?: array<int, int>} $data
     */
    public function create(array $data): Symptom
    {
        $this->assertAssignable($data);

        $normalized = Symptom::normalizeName($data['name']);

        try {
            return DB::transaction(function () use ($data, $normalized) {
                $symptom = Symptom::create([
                    'name' => trim($data['name']),
                    'normalized_name' => $normalized,
                    'is_systemic' => $data['is_systemic'] ?? false,
                    'is_active' => true,
                ]);

                $symptom->bodyRegions()->sync($data['body_region_ids'] ?? []);

                return $symptom->load('bodyRegions');
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                throw ValidationException::withMessages([
                    'name' => 'A symptom with this name already exists.',
                ]);
            }

            throw $e;
        }
    }

    /**
     * @param array{name: string, is_systemic?: bool, body_region_ids?: array<int, int>} $data
     */
    public function update(Symptom $symptom, array $data): Symptom
    {
        $this->assertAssignable($data);

        $normalized = Symptom::normalizeName($data['name']);

        try {
            return DB::transaction(function () use ($symptom, $data, $normalized) {
                $symptom->update([
                    'name' => trim($data['name']),
                    'normalized_name' => $normalized,
                    'is_systemic' => $data['is_systemic'] ?? false,
                ]);

                $symptom->bodyRegions()->sync($data['body_region_ids'] ?? []);

                return $symptom->load('bodyRegions');
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                throw ValidationException::withMessages([
                    'name' => 'A symptom with this name already exists.',
                ]);
            }

            throw $e;
        }
    }

    public function setActive(Symptom $symptom, bool $active): Symptom
    {
        $symptom->update(['is_active' => $active]);

        return $symptom;
    }

    /**
     * A symptom must be reachable by something: either flagged systemic, or
     * linked to at least one region — otherwise it could never be selected.
     */
    private function assertAssignable(array $data): void
    {
        $isSystemic = $data['is_systemic'] ?? false;
        $regionIds = $data['body_region_ids'] ?? [];

        if (!$isSystemic && count($regionIds) === 0) {
            throw ValidationException::withMessages([
                'body_region_ids' => 'Select at least one body region, or mark this symptom as Systemic / General.',
            ]);
        }
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // SQLSTATE 23000 (MySQL/MariaDB) / 23505 (Postgres) both signal a
        // unique-constraint violation across the drivers this app supports.
        return in_array($e->getCode(), ['23000', '23505'], true);
    }
}
