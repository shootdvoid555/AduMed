<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Scopes\ClinicScope;
use App\Services\Audit\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AssignUnassignedInventoryCommand extends Command
{
    protected $signature = 'inventory:assign-unassigned {--clinic= : Clinic id or short code (e.g. ST) to assign unassigned items to} {--apply : Actually write the change; without this flag the command only reports what it would do}';

    protected $description = 'Assign a clinic to inventory_items rows whose clinic_id is still null. Dry run by default.';

    public function handle(): int
    {
        $clinic = $this->resolveClinic();

        if ($clinic === null) {
            $this->error('Could not resolve --clinic to an existing clinic. Pass a clinic id or a short code such as ST, SV or CS.');

            return self::FAILURE;
        }

        $this->info("Target clinic: #{$clinic->id} {$clinic->name}");

        $unassigned = InventoryItem::withoutGlobalScope(ClinicScope::class)
            ->whereNull('clinic_id')
            ->orderBy('id')
            ->get(['id', 'name']);

        $this->info("inventory_items with a null clinic_id: {$unassigned->count()}");

        foreach ($unassigned->take(50) as $item) {
            $this->line("  #{$item->id} {$item->name}");
        }

        if ($unassigned->count() > 50) {
            $this->line('  ...and '.($unassigned->count() - 50).' more');
        }

        $itemIds = $unassigned->pluck('id');

        $batchCount = InventoryBatch::whereIn('inventory_item_id', $itemIds)->count();
        $transactionCount = DB::table('inventory_transactions')->whereIn('inventory_item_id', $itemIds)->count();

        $this->info("Batches attached to those items: {$batchCount}");
        $this->info("Transactions attached to those items: {$transactionCount}");

        $validItemIds = InventoryItem::withoutGlobalScope(ClinicScope::class)->withTrashed()->pluck('id');
        $orphanBatches = InventoryBatch::whereNotIn('inventory_item_id', $validItemIds)->count();

        if ($orphanBatches > 0) {
            $this->warn("Found {$orphanBatches} batch(es) whose inventory_item_id does not match any item (including trashed). This is unexpected and not touched by this command.");
        }

        if ($unassigned->isEmpty()) {
            $this->info('Nothing to do: no inventory_items rows have a null clinic_id.');

            return self::SUCCESS;
        }

        if (! $this->option('apply')) {
            $this->comment('Dry run only. Re-run with --apply to write this change.');

            return self::SUCCESS;
        }

        return $this->apply($clinic, $itemIds);
    }

    private function resolveClinic(): ?Clinic
    {
        $value = $this->option('clinic');

        if ($value === null || $value === '') {
            return null;
        }

        if (ctype_digit((string) $value)) {
            return Clinic::find((int) $value);
        }

        $id = Clinic::idForBranch((string) $value);

        return $id === null ? null : Clinic::find($id);
    }

    private function apply(Clinic $clinic, Collection $itemIds): int
    {
        $beforeItemTotal = InventoryItem::withoutGlobalScope(ClinicScope::class)->count();
        $beforeBatchTotal = InventoryBatch::count();
        $beforeQuantitySum = (int) InventoryBatch::sum('quantity_remaining');
        $count = $itemIds->count();

        try {
            DB::transaction(function () use ($clinic, $count, $beforeItemTotal, $beforeBatchTotal, $beforeQuantitySum) {
                InventoryItem::withoutGlobalScope(ClinicScope::class)
                    ->whereNull('clinic_id')
                    ->update(['clinic_id' => $clinic->id]);

                $remainingNull = InventoryItem::withoutGlobalScope(ClinicScope::class)->whereNull('clinic_id')->count();
                $afterItemTotal = InventoryItem::withoutGlobalScope(ClinicScope::class)->count();
                $afterBatchTotal = InventoryBatch::count();
                $afterQuantitySum = (int) InventoryBatch::sum('quantity_remaining');

                if ($remainingNull !== 0
                    || $afterItemTotal !== $beforeItemTotal
                    || $afterBatchTotal !== $beforeBatchTotal
                    || $afterQuantitySum !== $beforeQuantitySum
                ) {
                    throw new \RuntimeException('Post-update verification failed: counts or quantity sums changed unexpectedly. Rolling back.');
                }

                Audit::record(AuditLog::INVENTORY_CLINIC_BACKFILL, null, [
                    'count' => $count,
                    'clinic_id' => $clinic->id,
                ], $clinic->id);
            });
        } catch (\Throwable $e) {
            $this->error('Apply failed and was rolled back: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Assigned clinic #{$clinic->id} ({$clinic->name}) to {$count} item(s).");

        return self::SUCCESS;
    }
}
