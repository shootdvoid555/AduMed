<?php

namespace App\Services\Reports\Definitions;

use App\Models\InventoryBatch;
use App\Models\Scopes\ClinicScope;
use App\Services\Reports\Definitions\Concerns\NoCompare;
use App\Services\Reports\ReportDefinition;
use App\Support\Reports\ReportRange;
use Carbon\CarbonImmutable;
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

    /**
     * The Branch column only appears when rows can span more than one
     * clinic ("All Branches", $filters['clinic_id'] === null). A single
     * selected clinic already names itself in the report subtitle.
     */
    public function columns(array $filters = []): array
    {
        $columns = [
            ['key' => 'item_name', 'label' => 'Item Name'],
        ];

        if (($filters['clinic_id'] ?? null) === null) {
            $columns[] = ['key' => 'branch', 'label' => 'Branch'];
        }

        return [
            ...$columns,
            ['key' => 'batch_number', 'label' => 'Batch Number'],
            ['key' => 'current_stock', 'label' => 'Current Stock', 'align' => 'right'],
            ['key' => 'expiry_date', 'label' => 'Expiry Date'],
            ['key' => 'status', 'label' => 'Status', 'align' => 'center'],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        $query = InventoryBatch::query()
            ->with(['item' => fn ($q) => $q->withoutGlobalScope(ClinicScope::class)->with('clinic')])
            ->where('quantity_remaining', '>', 0)
            // A batch of a deleted (trashed) item has no item to name, and a
            // batch with no expiry date is not "expiring"; either one used
            // to crash the report with a 500.
            ->whereNotNull('expiry_date')
            ->whereHas('item', fn ($q) => $q->withoutGlobalScope(ClinicScope::class));

        // No lower bound: already-expired batches are always included,
        // labeled 'expired' below. Only the forward (upper) bound comes from
        // the resolved expiry window.
        if (! empty($filters['expiry_to'])) {
            // The column stores a full "Y-m-d H:i:s" value at midnight, so a
            // bare "Y-m-d" bound would lexicographically exclude that exact
            // day (it sorts after its own midnight timestamp).
            $query->where('expiry_date', '<=', CarbonImmutable::parse($filters['expiry_to'])->endOfDay());
        }

        if ($clinicId) {
            $query->whereHas('item', fn ($q) => $q->withoutGlobalScope(ClinicScope::class)->where('clinic_id', $clinicId));
        }

        return $query->orderBy('expiry_date')->get()->map(fn (InventoryBatch $batch) => [
            'item_name' => $batch->item->name,
            'branch' => $batch->item->clinic?->name ?? 'Shared',
            'batch_number' => $batch->batch_number ?? 'N/A',
            'current_stock' => $batch->quantity_remaining,
            'expiry_date' => $batch->expiry_date->toDateString(),
            'status' => $batch->expiry_date->isPast() ? 'expired' : 'expiring',
        ])->values();
    }
}
