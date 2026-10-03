<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fill clinic_id from the stored branch label ("ST" or "ST Clinic"), then move
     * inventory transfers from branch text to clinic ids.
     */
    public function up(): void
    {
        $idByBranch = DB::table('clinics')->pluck('id', 'name');

        foreach (['clinic_staff', 'inventory_items', 'inventory_transactions'] as $table) {
            DB::table($table)->whereNotNull('clinic_branch')->orderBy('id')->each(function ($row) use ($table, $idByBranch) {
                $name = str_ends_with($row->clinic_branch, ' Clinic') ? $row->clinic_branch : $row->clinic_branch.' Clinic';
                $clinicId = $idByBranch[$name] ?? null;

                if ($clinicId !== null && (int) $row->clinic_id !== (int) $clinicId) {
                    DB::table($table)->where('id', $row->id)->update(['clinic_id' => $clinicId]);
                }
            });
        }

        Schema::table('inventory_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('source_clinic_id')->nullable();
            $table->unsignedBigInteger('destination_clinic_id')->nullable();
        });

        DB::table('inventory_transfers')->orderBy('id')->each(function ($transfer) use ($idByBranch) {
            $resolve = fn (?string $branch) => $branch === null ? null : ($idByBranch[str_ends_with($branch, ' Clinic') ? $branch : $branch.' Clinic'] ?? null);

            DB::table('inventory_transfers')->where('id', $transfer->id)->update([
                'source_clinic_id' => $resolve($transfer->source_branch),
                'destination_clinic_id' => $resolve($transfer->destination_branch),
            ]);
        });

        Schema::table('inventory_transfers', function (Blueprint $table) {
            $table->dropIndex(['destination_branch', 'status']);
            $table->dropColumn(['source_branch', 'destination_branch']);
            $table->index(['destination_clinic_id', 'status']);
        });
    }

    public function down(): void
    {
        //
    }
};
