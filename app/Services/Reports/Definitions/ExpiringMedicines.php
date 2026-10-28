<?php

namespace App\Services\Reports\Definitions;

use App\Models\InventoryBatch;
use App\Models\Scopes\ClinicScope;
use App\Services\Reports\Definitions\Concerns\NoCompare;
use App\Services\Reports\ReportDefinition;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;

final class ExpiringMedicines implements ReportDefinition
{
    use NoCompare;

    public function key(): string
    {
        return 'expiring-medicines';
    }

    public function title(): string
    {
        return 'Expiring Medicines List (Batches)';
    }

    public function usesDateRange(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            ['key' => 'item_name', 'label' => 'Item Name'],
            ['key' => 'batch_number', 'label' => 'Batch Number'],
            ['key' => 'current_stock', 'label' => 'Current Stock', 'align' => 'right'],
            ['key' => 'expiry_date', 'label' => 'Expiry Date'],
            ['key' => 'status', 'label' => 'Status', 'align' => 'center'],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        $monthsWindow = (int) ($filters['months_window'] ?? 3);

        $query = InventoryBatch::query()
            ->with(['item' => fn ($q) => $q->withoutGlobalScope(ClinicScope::class)])
            ->where('expiry_date', '<=', now()->addMonths($monthsWindow))
            ->where('quantity_remaining', '>', 0);

        if ($clinicId) {
            $query->whereHas('item', fn ($q) => $q->withoutGlobalScope(ClinicScope::class)->where('clinic_id', $clinicId));
        }

        return $query->orderBy('expiry_date')->get()->map(fn (InventoryBatch $batch) => [
            'item_name' => $batch->item->name,
            'batch_number' => $batch->batch_number ?? 'N/A',
            'current_stock' => $batch->quantity_remaining,
            'expiry_date' => $batch->expiry_date->toDateString(),
            'status' => $batch->expiry_date->isPast() ? 'expired' : 'expiring',
        ])->values();
    }
}
