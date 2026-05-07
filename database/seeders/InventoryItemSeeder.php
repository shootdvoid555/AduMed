<?php

namespace Database\Seeders;

use App\Models\InventoryItem;
use Illuminate\Database\Seeder;

class InventoryItemSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            // Medicines
            ['name' => 'Paracetamol 500mg', 'category' => 'medicine', 'unit' => 'tablet', 'quantity' => 312, 'description' => 'Analgesic and antipyretic'],
            ['name' => 'Ibuprofen 200mg', 'category' => 'medicine', 'unit' => 'tablet', 'quantity' => 250, 'description' => 'Anti-inflammatory and analgesic'],
            ['name' => 'Amoxicillin 500mg', 'category' => 'medicine', 'unit' => 'capsule', 'quantity' => 180, 'description' => 'Broad-spectrum antibiotic'],
            ['name' => 'Cetirizine 10mg', 'category' => 'medicine', 'unit' => 'tablet', 'quantity' => 200, 'description' => 'Antihistamine for allergies'],
            ['name' => 'Mefenamic Acid 500mg', 'category' => 'medicine', 'unit' => 'capsule', 'quantity' => 150, 'description' => 'NSAID for pain relief'],
            ['name' => 'Antacid Tablet', 'category' => 'medicine', 'unit' => 'tablet', 'quantity' => 300, 'description' => 'For heartburn and indigestion'],
            ['name' => 'Oral Rehydration Salt', 'category' => 'medicine', 'unit' => 'pack', 'quantity' => 100, 'description' => 'For dehydration and diarrhea'],
            ['name' => 'Vitamin C 500mg', 'category' => 'medicine', 'unit' => 'tablet', 'quantity' => 400, 'description' => 'Immune system support'],
            ['name' => 'Betadine Solution 10%', 'category' => 'medicine', 'unit' => 'bottle', 'quantity' => 45, 'description' => 'Antiseptic for wound care'],
            ['name' => 'Alcohol 70% Isopropyl', 'category' => 'medicine', 'unit' => 'bottle', 'quantity' => 60, 'description' => 'Disinfectant and antiseptic'],
            // Supplies
            ['name' => 'Gauze Pad 4x4', 'category' => 'supply', 'unit' => 'piece', 'quantity' => 500, 'description' => 'Sterile wound dressing'],
            ['name' => 'Adhesive Bandage', 'category' => 'supply', 'unit' => 'piece', 'quantity' => 350, 'description' => 'For minor cuts and wounds'],
            ['name' => 'Cotton Balls', 'category' => 'supply', 'unit' => 'pack', 'quantity' => 80, 'description' => 'For cleaning and applying medication'],
            ['name' => 'Surgical Gloves (Medium)', 'category' => 'supply', 'unit' => 'pair', 'quantity' => 120, 'description' => 'Disposable latex gloves'],
            ['name' => 'Disposable Syringe 5mL', 'category' => 'supply', 'unit' => 'piece', 'quantity' => 90, 'description' => 'For injections and fluid withdrawal'],
        ];

        foreach ($items as $item) {
            InventoryItem::create($item);
        }
    }
}
