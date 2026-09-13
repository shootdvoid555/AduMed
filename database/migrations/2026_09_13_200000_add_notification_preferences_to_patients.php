<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-patient delivery opt-outs, surfaced on the patient account page.
 *
 * sms_opt_out is the column RoutesSmsNotifications was already written
 * against, so adding it here silences SMS for every notification type at
 * once. email_opt_out is checked in each notification's via().
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['students', 'employees'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('sms_opt_out')->default(false)->after('phone');
                $table->boolean('email_opt_out')->default(false)->after('sms_opt_out');
            });
        }
    }

    public function down(): void
    {
        foreach (['students', 'employees'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['sms_opt_out', 'email_opt_out']);
            });
        }
    }
};
