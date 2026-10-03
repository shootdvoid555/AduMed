<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropUnique('inventory_items_item_code_unique');
            $table->unique(['item_code', 'clinic_branch'], 'inventory_items_code_branch_unique');
        });

        Schema::create('inventory_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignId('destination_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('source_branch', 32)->nullable();
            $table->string('destination_branch', 32);
            $table->unsignedInteger('quantity');
            $table->json('batch_breakdown');
            $table->string('authorized_by');
            $table->date('occurred_on');
            $table->string('status', 16)->default('pending');
            $table->string('received_by')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['destination_branch', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfers');

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropUnique('inventory_items_code_branch_unique');
            $table->unique('item_code');
        });
    }
};
