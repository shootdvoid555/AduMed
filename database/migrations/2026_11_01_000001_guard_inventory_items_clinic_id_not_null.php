<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Only tightens clinic_id to NOT NULL once every row already has one.
     * Run `php artisan inventory:assign-unassigned --apply` first; if any
     * row is still null when this runs, it skips the constraint and logs a
     * warning instead of failing the deploy. Re-run migrate after the
     * assign command has filled the remaining rows.
     */
    public function up(): void
    {
        $nullCount = (int) DB::table('inventory_items')->whereNull('clinic_id')->count();

        if ($nullCount > 0) {
            Log::warning("Skipped inventory_items.clinic_id NOT NULL constraint: {$nullCount} row(s) still have a null clinic_id. Run php artisan inventory:assign-unassigned --apply, then re-run migrate.");

            return;
        }

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->unsignedBigInteger('clinic_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        $nullCount = (int) DB::table('inventory_items')->whereNull('clinic_id')->count();

        if ($nullCount > 0) {
            // The constraint was never actually applied (see up()); nothing to revert.
            return;
        }

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->unsignedBigInteger('clinic_id')->nullable()->change();
        });
    }
};
