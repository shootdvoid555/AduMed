<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REGIONS = [
        'head' => 'Head',
        'neck' => 'Neck',
        'chest' => 'Chest',
        'back' => 'Back',
        'left_arm' => 'Left Arm',
        'right_arm' => 'Right Arm',
        'left_hand' => 'Left Hand',
        'right_hand' => 'Right Hand',
        'abdomen' => 'Abdomen',
        'left_leg' => 'Left Leg',
        'right_leg' => 'Right Leg',
        'left_foot' => 'Left Foot',
        'right_foot' => 'Right Foot',
        'other' => 'Other',
    ];

    public function up(): void
    {
        Schema::create('body_regions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        $rows = [];
        $order = 0;
        foreach (self::REGIONS as $key => $name) {
            $rows[] = [
                'key' => $key,
                'name' => $name,
                'sort_order' => $order++,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('body_regions')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('body_regions');
    }
};
