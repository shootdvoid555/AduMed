<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->string('item_code')->nullable()->unique()->after('id');
            $table->integer('beginning_balance')->default(0)->after('quantity');
            $table->integer('critical_threshold')->default(0)->after('beginning_balance');
            $table->date('expiry_date')->nullable()->after('critical_threshold');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropColumn(['item_code', 'beginning_balance', 'critical_threshold', 'expiry_date']);
        });
    }
};
