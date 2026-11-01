<?php

namespace Database\Seeders;

use App\Models\Clinic;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InventoryItemSeeder extends Seeder
{
    public function run(): void
    {
        DB::statement('TRUNCATE TABLE inventory_items CASCADE');

        $items = [
            [
                'name' => 'Paracetamol 500mg',
                'category' => 'medicine',
                'unit' => 'box',
                'item_code' => 'PARA-001',
                'baseQty' => 150,
                'baseBalance' => 100,
                'baseThreshold' => 20,
                'description' => 'Pain reliever and fever reducer',
            ],
            [
                'name' => 'Elastic Bandages 5cm',
                'category' => 'supply',
                'unit' => 'box',
                'item_code' => 'BAN-005',
                'baseQty' => 80,
                'baseBalance' => 50,
                'baseThreshold' => 10,
                'description' => 'Elastic compression bandage for sprains',
            ],
            [
                'name' => 'Cotton Swabs (Box of 100)',
                'category' => 'supply',
                'unit' => 'box',
                'item_code' => 'SWAB-001',
                'baseQty' => 45,
                'baseBalance' => 30,
                'baseThreshold' => 5,
                'description' => 'Sterile cotton swabs for wound care',
            ],
            [
                'name' => 'Ibuprofen 200mg',
                'category' => 'medicine',
                'unit' => 'bottle',
                'item_code' => 'IBU-200',
                'baseQty' => 120,
                'baseBalance' => 80,
                'baseThreshold' => 15,
                'description' => 'Anti-inflammatory pain relief',
            ],
            [
                'name' => 'Amoxicillin 500mg',
                'category' => 'medicine',
                'unit' => 'box',
                'item_code' => 'AMOX-500',
                'baseQty' => 200,
                'baseBalance' => 150,
                'baseThreshold' => 30,
                'description' => 'Broad-spectrum antibiotic',
            ],
            [
                'name' => 'Sterile Syringes 5ml',
                'category' => 'supply',
                'unit' => 'box',
                'item_code' => 'SYR-5ML',
                'baseQty' => 250,
                'baseBalance' => 200,
                'baseThreshold' => 40,
                'description' => 'Sterile disposable syringes',
            ],
            [
                'name' => 'Medical Gloves (Box of 100)',
                'category' => 'supply',
                'unit' => 'box',
                'item_code' => 'GLOVE-M',
                'baseQty' => 320,
                'baseBalance' => 250,
                'baseThreshold' => 50,
                'description' => 'Latex-free medical examination gloves',
            ],
            [
                'name' => 'Cephalexin 250mg',
                'category' => 'medicine',
                'unit' => 'box',
                'item_code' => 'CEPH-250',
                'baseQty' => 100,
                'baseBalance' => 75,
                'baseThreshold' => 15,
                'description' => 'Cephalosporin antibiotic',
            ],
            [
                'name' => 'Alcohol Prep Pads (100 ct)',
                'category' => 'supply',
                'unit' => 'box',
                'item_code' => 'ALC-PAD',
                'baseQty' => 180,
                'baseBalance' => 120,
                'baseThreshold' => 25,
                'description' => 'Sterile alcohol pads for skin preparation',
            ],
            [
                'name' => 'Dental Floss (50m)',
                'category' => 'supply',
                'unit' => 'pcs',
                'item_code' => 'FLOSS-50M',
                'baseQty' => 60,
                'baseBalance' => 40,
                'baseThreshold' => 8,
                'description' => 'Dental floss for preventive care',
            ],
            [
                'name' => 'Lidocaine 2% Cartridge',
                'category' => 'medicine',
                'unit' => 'box',
                'item_code' => 'LIDO-2',
                'baseQty' => 75,
                'baseBalance' => 50,
                'baseThreshold' => 10,
                'description' => 'Local anesthetic for dental procedures',
            ],
            [
                'name' => 'Dental Burs Set (10pcs)',
                'category' => 'supply',
                'unit' => 'box',
                'item_code' => 'BURS-10',
                'baseQty' => 25,
                'baseBalance' => 20,
                'baseThreshold' => 4,
                'description' => 'Rotary cutting tools for dental work',
            ],
            [
                'name' => 'Fluoride Gel 1.1%',
                'category' => 'medicine',
                'unit' => 'tube',
                'item_code' => 'FLUOR-1.1',
                'baseQty' => 90,
                'baseBalance' => 70,
                'baseThreshold' => 15,
                'description' => 'Topical fluoride for cavity prevention',
            ],
            [
                'name' => 'Gauze Pads 2x2 (Non-sterile)',
                'category' => 'supply',
                'unit' => 'box',
                'item_code' => 'GAUZE-2x2',
                'baseQty' => 130,
                'baseBalance' => 100,
                'baseThreshold' => 20,
                'description' => 'Non-sterile gauze pads for general use',
            ],
        ];

        $clinicIds = Clinic::query()->pluck('id', 'name');

        foreach (['ST Clinic', 'SV Clinic', 'CS Clinic'] as $clinicBranch) {
            $clinicId = $clinicIds[$clinicBranch];

            foreach ($items as $item) {
                $quantity = $item['baseQty'] + random_int(-20, 30);
                $beginningBalance = max(0, $quantity - random_int(5, 40));
                $expiryMonths = random_int(8, 24);
                $threshold = max(1, intval($item['baseThreshold'] * random_int(80, 120) / 100));

                $itemId = DB::table('inventory_items')->insertGetId([
                    'clinic_id' => $clinicId,
                    'clinic_branch' => $clinicBranch,
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'unit' => $item['unit'],
                    'quantity' => $quantity,
                    'item_code' => $item['item_code'].'-C'.$clinicId,
                    'beginning_balance' => $beginningBalance,
                    'critical_threshold' => $threshold,
                    'description' => $item['description'],
                    'expiry_date' => now()->addMonths($expiryMonths)->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->seedBatch($itemId, $quantity, now()->addMonths($expiryMonths)->toDateString());
            }
        }

        $mainBranchId = $clinicIds['ST Clinic'];

        $globalItems = [
            [
                'clinic_id' => $mainBranchId,
                'clinic_branch' => 'ST Clinic',
                'name' => 'First Aid Kit (Standard)',
                'category' => 'supply',
                'unit' => 'pcs',
                'quantity' => 20,
                'item_code' => 'FAK-STD',
                'beginning_balance' => 15,
                'critical_threshold' => 3,
                'description' => 'Complete first aid kit for emergency response',
                'expiry_date' => now()->addMonths(24)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'clinic_id' => $mainBranchId,
                'clinic_branch' => 'ST Clinic',
                'name' => 'Emergency Oxygen Tank',
                'category' => 'supply',
                'unit' => 'pcs',
                'quantity' => 8,
                'item_code' => 'OXY-EMG',
                'beginning_balance' => 8,
                'critical_threshold' => 1,
                'description' => 'Portable oxygen for emergency medical use',
                'expiry_date' => now()->addMonths(12)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        foreach ($globalItems as $globalItem) {
            $itemId = DB::table('inventory_items')->insertGetId($globalItem);

            $this->seedBatch($itemId, $globalItem['quantity'], $globalItem['expiry_date']);
        }
    }

    /**
     * Stock is tracked per batch, so each seeded item gets one batch holding its full quantity.
     */
    private function seedBatch(int $itemId, int $quantity, string $expiryDate): void
    {
        DB::table('inventory_batches')->insert([
            'inventory_item_id' => $itemId,
            'batch_number' => null,
            'expiry_date' => $expiryDate,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'supplier_name' => null,
            'received_on' => now()->toDateString(),
            'inventory_transaction_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
