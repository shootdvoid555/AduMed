<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Item code becomes a product-level field (shared by every branch, like
     * name/category/unit). inventory_items.item_code stays as a copy so every
     * existing query keeps working.
     *
     * Data: each catalog product takes the code of its main-branch (ST) row,
     * else its lowest-id row. Branch rows that have NO code get the product's
     * code unless the branch already uses it for another item. Rows that
     * already have a code are never changed.
     */
    public function up(): void
    {
        Schema::table('inventory_catalog', function (Blueprint $table) {
            $table->string('item_code')->nullable()->after('name');
        });

        $mainClinicId = DB::table('clinics')->where('name', 'ST Clinic')->value('id');

        foreach (DB::table('inventory_catalog')->orderBy('id')->get(['id']) as $catalog) {
            $rows = DB::table('inventory_items')
                ->where('catalog_id', $catalog->id)
                ->whereNull('deleted_at')
                ->whereNotNull('item_code')
                ->orderBy('id')
                ->get(['id', 'item_code', 'clinic_id']);

            if ($rows->isEmpty()) {
                continue;
            }

            $code = ($rows->firstWhere('clinic_id', $mainClinicId) ?? $rows->first())->item_code;

            DB::table('inventory_catalog')->where('id', $catalog->id)->update(['item_code' => $code]);

            $codeless = DB::table('inventory_items')
                ->where('catalog_id', $catalog->id)
                ->whereNull('deleted_at')
                ->whereNull('item_code')
                ->get(['id', 'clinic_id']);

            foreach ($codeless as $row) {
                $taken = DB::table('inventory_items')
                    ->where('clinic_id', $row->clinic_id)
                    ->where('item_code', $code)
                    ->exists();

                if ($taken) {
                    Log::warning("Item code {$code} already used in clinic {$row->clinic_id}; inventory_items #{$row->id} left without a code. Change the other item's code by hand.");

                    continue;
                }

                DB::table('inventory_items')->where('id', $row->id)->update(['item_code' => $code]);
            }

            $different = $rows->pluck('item_code')->unique()->count() > 1;
            if ($different) {
                Log::info("Catalog #{$catalog->id}: branches use different item codes; kept as-is, catalog code is {$code}.");
            }
        }
    }

    public function down(): void
    {
        Schema::table('inventory_catalog', function (Blueprint $table) {
            $table->dropColumn('item_code');
        });
    }
};
