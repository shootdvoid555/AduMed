<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * One-time data fix so existing inventory fits the catalog model:
     * items with no branch go to the main clinic (ST), then every item gets
     * a catalog product so it can be transferred and shows in the Add Item
     * catalog. Both commands are idempotent, verify counts/quantities and
     * roll back on mismatch, and never merge duplicate rows. Safe on an
     * empty database (no ST clinic or no items = nothing to do).
     */
    public function up(): void
    {
        try {
            if (\App\Models\Clinic::idForBranch('ST') !== null) {
                Artisan::call('inventory:assign-unassigned', ['--clinic' => 'ST', '--apply' => true]);
                Log::info('assign-unassigned: '.trim(Artisan::output()));
            }

            Artisan::call('inventory:backfill-catalog', ['--apply' => true]);
            Log::info('backfill-catalog: '.trim(Artisan::output()));
        } catch (\Throwable $e) {
            // Never fail a deploy over this; the commands can be re-run by hand.
            Log::warning('Inventory catalog data migration skipped: '.$e->getMessage());
        }
    }

    public function down(): void
    {
        // Data fix only; nothing to revert.
    }
};
