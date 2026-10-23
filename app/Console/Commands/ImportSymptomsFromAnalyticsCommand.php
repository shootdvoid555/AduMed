<?php

namespace App\Console\Commands;

use App\Services\SymptomCatalogService;
use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * One-time, explicitly-invoked import of the symptom catalog's initial
 * vocabulary from the analytics symptom dimension (the one place existing
 * symptom names are stored in plain text — the structured, per-visit
 * consultation_symptoms JSON this project also has is encrypted and, in at
 * least this environment, undecryptable, so it is not used as a source
 * here).
 *
 * Every imported symptom lands inactive, not systemic, and linked to no body
 * region: this command never guesses a clinical classification. An
 * administrator must review each one in System Settings > Symptom
 * Management, assign applicable regions or mark it Systemic/General, and
 * activate it before it becomes selectable in triage.
 *
 * Idempotent: matches on the catalog's existing normalized-name uniqueness
 * constraint, so rerunning never creates duplicates and never touches an
 * existing row's name, active state, classification, or region assignments
 * — including rows an administrator has already reviewed.
 *
 * Not wired into application boot, the analytics refresh job, deployment
 * hooks, or DatabaseSeeder — it only runs when invoked by name.
 */
class ImportSymptomsFromAnalyticsCommand extends Command
{
    protected $signature = 'symptoms:import-from-analytics';

    protected $description = 'Import distinct symptom names from the analytics symptom dimension into the catalog as inactive, unclassified entries for admin review.';

    public function handle(SymptomCatalogService $catalog): int
    {
        $table = T::table(T::DIM_SYMPTOM);

        if (!Schema::hasTable($table)) {
            $this->error("The analytics symptom dimension ({$table}) does not exist. Run the analytics schema migration before importing.");

            return self::FAILURE;
        }

        try {
            $rows = DB::table($table)->select('name', 'display_name')->get();
        } catch (Throwable $e) {
            $this->error('Failed to read the analytics symptom dimension: ' . $e->getMessage());

            return self::FAILURE;
        }

        $imported = [];
        $existing = [];
        $skipped = [];

        foreach ($rows as $row) {
            // display_name is preferred, but a null, empty-string, or
            // whitespace-only value all mean "no usable display name" and
            // must fall back to name the same way — `??` alone only catches
            // null, so an empty string previously skipped the row even when
            // name had a perfectly usable value.
            $trimmed = $this->blank($row->display_name) ?? $this->blank($row->name) ?? '';

            if ($trimmed === '') {
                $original = $row->display_name ?? $row->name;
                $skipped[] = (is_string($original) && $original !== '') ? $original : '(empty)';

                continue;
            }

            try {
                $result = $catalog->importUnclassified($trimmed);
            } catch (Throwable $e) {
                $this->error("Failed to import \"{$trimmed}\": " . $e->getMessage());

                return self::FAILURE;
            }

            if ($result['created']) {
                $imported[] = $result['symptom']->name;
            } else {
                $existing[] = $result['symptom']->name;
            }
        }

        $this->newLine();

        if (!empty($imported)) {
            $this->info(count($imported) . ' symptom(s) imported as inactive and unclassified:');
            $this->table(['name'], array_map(fn (string $name) => [$name], $imported));
        } else {
            $this->info('No new symptoms to import.');
        }

        if (!empty($existing)) {
            $this->comment(count($existing) . ' symptom(s) already in the catalog (left untouched): ' . implode(', ', $existing));
        }

        if (!empty($skipped)) {
            $this->warn(count($skipped) . ' source row(s) skipped (empty or invalid name): ' . implode(', ', $skipped));
        }

        $this->newLine();
        $this->line('Imported symptoms are inactive and have no body region or Systemic/General classification.');
        $this->line('Review them in System Settings > Symptom Management: assign applicable regions or mark Systemic/General, then activate.');

        return self::SUCCESS;
    }

    /** Trims a value and returns null unless something non-blank is left, so a blank value falls through a `??` chain. */
    private function blank(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
