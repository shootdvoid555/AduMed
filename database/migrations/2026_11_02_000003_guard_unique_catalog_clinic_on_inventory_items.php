<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * One branch should only ever have one stock row per catalog product.
     * Only adds the constraint once the back-fill (and any manual cleanup it
     * flagged) has actually left no duplicate (catalog_id, clinic_id) pair;
     * otherwise it skips and logs the duplicates for the owner to resolve by
     * hand. Never merges or deletes a duplicate itself.
     */
    public function up(): void
    {
        $duplicates = DB::table('inventory_items')
            ->select('catalog_id', 'clinic_id', DB::raw('count(*) as total'))
            ->whereNotNull('catalog_id')
            ->whereNull('deleted_at')
            ->groupBy('catalog_id', 'clinic_id')
            ->havingRaw('count(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $pairs = $duplicates->map(fn ($row) => "catalog_id={$row->catalog_id} clinic_id={$row->clinic_id} ({$row->total} rows)")->implode(', ');
            Log::warning("Skipped inventory_items_catalog_clinic_unique: duplicate (catalog_id, clinic_id) pairs found: {$pairs}. Resolve by hand, then re-run migrate.");

            return;
        }

        // Excludes soft-deleted rows: a trashed item must not block a new
        // row from being created for the same (catalog_id, clinic_id).
        DB::statement('CREATE UNIQUE INDEX inventory_items_catalog_clinic_unique ON inventory_items (catalog_id, clinic_id) WHERE catalog_id IS NOT NULL AND deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS inventory_items_catalog_clinic_unique');
    }
};
