<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive only. The existing `authorized_by` and `received_by` text
     * columns and every row's values are untouched; new transfers also fill
     * these id/name columns so "Distributed by" and "Received by" can be
     * system-set and auditable going forward.
     */
    public function up(): void
    {
        Schema::table('inventory_transfers', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_transfers', 'distributed_by_id')) {
                $table->unsignedBigInteger('distributed_by_id')->nullable()->after('authorized_by');
            }

            if (! Schema::hasColumn('inventory_transfers', 'distributed_by_name')) {
                $table->string('distributed_by_name')->nullable()->after('distributed_by_id');
            }

            if (! Schema::hasColumn('inventory_transfers', 'received_by_id')) {
                $table->unsignedBigInteger('received_by_id')->nullable()->after('received_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transfers', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_transfers', 'distributed_by_id')) {
                $table->dropColumn('distributed_by_id');
            }

            if (Schema::hasColumn('inventory_transfers', 'distributed_by_name')) {
                $table->dropColumn('distributed_by_name');
            }

            if (Schema::hasColumn('inventory_transfers', 'received_by_id')) {
                $table->dropColumn('received_by_id');
            }
        });
    }
};
