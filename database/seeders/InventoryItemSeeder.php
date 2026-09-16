<?php

namespace Database\Seeders;

use App\Models\InventoryItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InventoryItemSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['item_code' => 'MED-001', 'name' => 'Paracetamol 500mg', 'category' => 'Medicine', 'unit' => 'tablet', 'beginning_balance' => 312, 'quantity' => 312, 'critical_threshold' => 60, 'expiry_date' => '2026-11-30', 'description' => 'Analgesic and antipyretic'],
            ['item_code' => 'MED-002', 'name' => 'Amoxicillin 500mg', 'category' => 'Medicine', 'unit' => 'capsule', 'beginning_balance' => 300, 'quantity' => 54, 'critical_threshold' => 60, 'expiry_date' => '2026-09-15', 'description' => 'Broad-spectrum antibiotic'],
            ['item_code' => 'MED-003', 'name' => 'Ibuprofen 200mg', 'category' => 'Medicine', 'unit' => 'tablet', 'beginning_balance' => 250, 'quantity' => 250, 'critical_threshold' => 50, 'expiry_date' => '2026-12-31', 'description' => 'Anti-inflammatory and analgesic'],
            ['item_code' => 'MED-004', 'name' => 'Cetirizine 10mg', 'category' => 'Medicine', 'unit' => 'tablets', 'beginning_balance' => 200, 'quantity' => 28, 'critical_threshold' => 40, 'expiry_date' => '2026-08-20', 'description' => 'Antihistamine for allergies'],
            ['item_code' => 'MED-005', 'name' => 'Mefenamic Acid 500mg', 'category' => 'Medicine', 'unit' => 'capsule', 'beginning_balance' => 150, 'quantity' => 150, 'critical_threshold' => 30, 'expiry_date' => null, 'description' => 'NSAID for pain relief'],
            ['item_code' => 'MED-006', 'name' => 'Antacid (Maalox) Tablet', 'category' => 'Medicine', 'unit' => 'tablets', 'beginning_balance' => 200, 'quantity' => 5, 'critical_threshold' => 40, 'expiry_date' => '2026-07-01', 'description' => 'For heartburn and indigestion'],
            ['item_code' => 'MED-007', 'name' => 'Vitamin C 500mg', 'category' => 'Medicine', 'unit' => 'tablet', 'beginning_balance' => 400, 'quantity' => 400, 'critical_threshold' => 80, 'expiry_date' => null, 'description' => 'Immune system support'],
            ['item_code' => 'MED-008', 'name' => 'Oral Rehydration Salts', 'category' => 'Medicine', 'unit' => 'sachets', 'beginning_balance' => 100, 'quantity' => 12, 'critical_threshold' => 20, 'expiry_date' => '2026-06-30', 'description' => 'For dehydration and diarrhea'],

            ['item_code' => 'DS-001', 'name' => 'Temporary Filling Material', 'category' => 'Dental Supply', 'unit' => 'pcs', 'beginning_balance' => 100, 'quantity' => 68, 'critical_threshold' => 20, 'expiry_date' => '2026-12-01', 'description' => 'For temporary dental fillings'],
            ['item_code' => 'DS-002', 'name' => 'Dental Impression Material', 'category' => 'Dental Supply', 'unit' => 'packs', 'beginning_balance' => 40, 'quantity' => 40, 'critical_threshold' => 8, 'expiry_date' => null, 'description' => 'For taking dental impressions'],
            ['item_code' => 'DS-003', 'name' => 'Prophylaxis Paste', 'category' => 'Dental Supply', 'unit' => 'jars', 'beginning_balance' => 20, 'quantity' => 5, 'critical_threshold' => 4, 'expiry_date' => '2026-09-01', 'description' => 'For teeth cleaning and polishing'],
            ['item_code' => 'DS-004', 'name' => 'Dental Anesthetic (Lidocaine)', 'category' => 'Dental Supply', 'unit' => 'carpules', 'beginning_balance' => 50, 'quantity' => 14, 'critical_threshold' => 10, 'expiry_date' => '2026-11-15', 'description' => 'Local anesthetic for dental procedures'],

            ['item_code' => 'FA-001', 'name' => 'Gauze Pad 4x4', 'category' => 'First Aid', 'unit' => 'pieces', 'beginning_balance' => 500, 'quantity' => 500, 'critical_threshold' => 100, 'expiry_date' => null, 'description' => 'Sterile wound dressing'],
            ['item_code' => 'FA-002', 'name' => 'Isopropyl Alcohol 70%', 'category' => 'First Aid', 'unit' => 'bottles', 'beginning_balance' => 60, 'quantity' => 18, 'critical_threshold' => 12, 'expiry_date' => '2027-06-30', 'description' => 'Disinfectant and antiseptic'],
            ['item_code' => 'FA-003', 'name' => 'Povidone Iodine (Betadine)', 'category' => 'First Aid', 'unit' => 'bottles', 'beginning_balance' => 30, 'quantity' => 8, 'critical_threshold' => 6, 'expiry_date' => '2026-10-15', 'description' => 'Antiseptic for wound care'],
            ['item_code' => 'FA-004', 'name' => 'Adhesive Bandage', 'category' => 'First Aid', 'unit' => 'pieces', 'beginning_balance' => 350, 'quantity' => 350, 'critical_threshold' => 70, 'expiry_date' => null, 'description' => 'For minor cuts and wounds'],
            ['item_code' => 'FA-005', 'name' => 'Medical Tape (1-inch)', 'category' => 'First Aid', 'unit' => 'rolls', 'beginning_balance' => 50, 'quantity' => 32, 'critical_threshold' => 10, 'expiry_date' => null, 'description' => 'Adhesive tape for dressings'],
            ['item_code' => 'FA-006', 'name' => 'Cotton Balls', 'category' => 'First Aid', 'unit' => 'bags', 'beginning_balance' => 80, 'quantity' => 61, 'critical_threshold' => 16, 'expiry_date' => null, 'description' => 'For cleaning and applying medication'],
            ['item_code' => 'FA-007', 'name' => 'Elastic Bandage (3-inch)', 'category' => 'First Aid', 'unit' => 'rolls', 'beginning_balance' => 40, 'quantity' => 0, 'critical_threshold' => 8, 'expiry_date' => null, 'description' => 'For sprains and support wraps'],

            ['item_code' => 'PPE-001', 'name' => 'Surgical Mask (3-ply)', 'category' => 'PPE', 'unit' => 'pieces', 'beginning_balance' => 1000, 'quantity' => 1000, 'critical_threshold' => 200, 'expiry_date' => null, 'description' => 'Disposable protective mask'],
            ['item_code' => 'PPE-002', 'name' => 'Nitrile Examination Gloves (M)', 'category' => 'PPE', 'unit' => 'pairs', 'beginning_balance' => 500, 'quantity' => 82, 'critical_threshold' => 100, 'expiry_date' => '2027-01-31', 'description' => 'Disposable examination gloves'],
        ];

        foreach ($items as $item) {
            $created = InventoryItem::create($item);

            // Stock is only ever dispensable from batches (see InventoryStockService),
            // so seeding `quantity` alone leaves the item permanently undispensable.
            if ($created->quantity > 0) {
                DB::table('inventory_batches')->insert([
                    'inventory_item_id' => $created->id,
                    'batch_number' => null,
                    'expiry_date' => $created->expiry_date,
                    'quantity_received' => $created->quantity,
                    'quantity_remaining' => $created->quantity,
                    'supplier_name' => null,
                    'received_on' => now()->toDateString(),
                    'inventory_transaction_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
