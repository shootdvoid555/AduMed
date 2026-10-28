<?php

namespace App\Services\Reports\Definitions;

use App\Models\InventoryItem;
use App\Models\Scopes\ClinicScope;
use App\Services\Reports\Definitions\Concerns\NoCompare;
use App\Services\Reports\ReportDefinition;
use App\Support\Rbac\Role;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class InventoryStatus implements ReportDefinition
{
    use NoCompare;

    public function key(): string
    {
        return 'inventory-status';
    }

    public function title(): string
    {
        return 'Inventory Status Report';
    }

    public function usesDateRange(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            ['key' => 'item_name', 'label' => 'Item Name'],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'critical_threshold', 'label' => 'Critical Threshold', 'align' => 'right'],
            ['key' => 'quantity', 'label' => 'Current Quantity', 'align' => 'right'],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        $staff = auth()->user()?->clinicStaff;
        $isAdmin = ! $staff || $staff->role === Role::SUPER_ADMIN || $staff->isGlobal();

        $query = InventoryItem::query();

        // For admin users only, apply explicit clinic filter. Regular staff rely on ClinicScope.
        if ($isAdmin && $clinicId) {
            $query->withoutGlobalScopes([ClinicScope::class])->where(function ($q) use ($clinicId) {
                $q->where('clinic_id', $clinicId)->orWhereNull('clinic_id');
            });
        }

        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        $items = $query->orderBy('name')->get();

        return $items->map(fn (InventoryItem $item) => [
            'item_name' => $item->name,
            'category' => $item->category,
            'critical_threshold' => $item->critical_threshold,
            'quantity' => $item->quantity,
            '_status' => $item->statusLabel(),
        ])->filter(function ($row) use ($filters) {
            if (empty($filters['stock_status']) || $filters['stock_status'] === 'all') {
                return true;
            }
            if ($filters['stock_status'] === 'out_of_stock') {
                // Strictly zero/negative quantity — "critical" (low but > 0)
                // is a distinct status and should not appear in this bucket.
                return $row['_status'] === 'out_of_stock';
            }

            return in_array($row['_status'], ['in_stock', 'low_stock', 'critical'], true);
        })->map(fn ($row) => Arr::except($row, ['_status']))->values();
    }
}
