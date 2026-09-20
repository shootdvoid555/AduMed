<?php

use App\Support\Rbac\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `position` was a free-text job title that duplicated `role`. Carry it over
     * to `role` for rows that never got one, then drop it.
     */
    public function up(): void
    {
        // "Administrator" was the legacy title for a Super Admin.
        $titleToRole = [
            'administrator' => Role::SUPER_ADMIN,
            'super admin' => Role::SUPER_ADMIN,
            'super_admin' => Role::SUPER_ADMIN,
            'director' => Role::DIRECTOR,
            'nurse' => Role::NURSE,
            'physician' => Role::PHYSICIAN,
            'dentist' => Role::DENTIST,
        ];

        foreach ($titleToRole as $title => $role) {
            DB::table('clinic_staff')
                ->whereNull('role')
                ->whereRaw('LOWER(TRIM(position)) = ?', [$title])
                ->update(['role' => $role]);
        }

        Schema::table('clinic_staff', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }

    public function down(): void
    {
        Schema::table('clinic_staff', function (Blueprint $table) {
            $table->string('position')->nullable();
        });
    }
};
