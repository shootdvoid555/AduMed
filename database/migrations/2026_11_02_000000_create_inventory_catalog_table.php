<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per product, shared across branches. inventory_items keeps its
     * own branch-level rows and gains a nullable catalog_id pointing here
     * (added in a later migration). match_key is a lookup aid, not unique:
     * the back-fill command never auto-merges ambiguous groups.
     */
    public function up(): void
    {
        Schema::create('inventory_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category');
            $table->string('unit')->nullable();
            $table->string('description')->nullable();
            $table->string('match_key');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('match_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_catalog');
    }
};
