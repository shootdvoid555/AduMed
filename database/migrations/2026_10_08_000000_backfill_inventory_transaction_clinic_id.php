<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $idByName = DB::table('clinics')->pluck('id', 'name');

        DB::table('inventory_transactions')
            ->whereNull('clinic_id')
            ->whereNotNull('clinic_branch')
            ->orderBy('id')
            ->each(function ($row) use ($idByName) {
                $name = str_ends_with($row->clinic_branch, ' Clinic') ? $row->clinic_branch : $row->clinic_branch.' Clinic';

                if (isset($idByName[$name])) {
                    DB::table('inventory_transactions')->where('id', $row->id)->update(['clinic_id' => $idByName[$name]]);
                }
            });
    }

    public function down(): void
    {
        //
    }
};
