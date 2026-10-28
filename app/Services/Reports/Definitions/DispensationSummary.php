<?php

namespace App\Services\Reports\Definitions;

use App\Models\DispensingRecord;
use App\Models\InventoryItem;
use App\Models\Scopes\ClinicScope;
use App\Services\Reports\ReportDefinition;
use App\Support\Reports\ReportRange;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;

final class DispensationSummary implements ReportDefinition
{
    /** Set by rows(); read by the controller after calling it to build the warnings list. */
    public int $unreadableCount = 0;

    public function key(): string
    {
        return 'dispensation-summary';
    }

    public function title(): string
    {
        return 'Clinic Dispensation Summary';
    }

    public function usesDateRange(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['key' => 'item_name', 'label' => 'Item Name'],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'total_quantity', 'label' => 'Total Qty Dispensed', 'align' => 'right', 'total' => true],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        $this->unreadableCount = 0;

        if (! $range) {
            return collect();
        }

        $records = DispensingRecord::query()
            ->whereBetween('created_at', [$range->start, $range->end])
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->get(['id', 'dispensed_items']);

        // Look items up by id (names repeat across clinics). Include soft deleted items.
        $itemInfo = InventoryItem::withoutGlobalScope(ClinicScope::class)->withTrashed()
            ->get(['id', 'name', 'category'])->keyBy('id');

        $summary = [];

        foreach ($records as $record) {
            try {
                $items = $record->dispensed_items;
            } catch (DecryptException) {
                $this->unreadableCount++;

                continue;
            }

            foreach (is_array($items) ? $items : [] as $item) {
                $id = $item['id'] ?? null;
                $info = $id ? $itemInfo->get($id) : null;
                $name = $info?->name ?? ($item['name'] ?? 'Unknown');
                $category = $info?->category ?? 'Unknown';

                if (! empty($filters['category']) && $category !== $filters['category']) {
                    continue;
                }

                $key = $id ?: $name;
                $summary[$key] ??= ['item_name' => $name, 'category' => $category, 'total_quantity' => 0];
                $summary[$key]['total_quantity'] += (int) ($item['quantity'] ?? 0);
            }
        }

        return collect($summary)->sortByDesc('total_quantity')->values();
    }

    public function supportsCompare(): bool
    {
        return true;
    }

    public function compareKey(): string
    {
        return 'item_name';
    }

    public function compareValue(): string
    {
        return 'total_quantity';
    }

    public function comparesMainTable(): bool
    {
        return true;
    }

    public function compareRows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        return $this->rows($filters, $range, $clinicId);
    }
}
