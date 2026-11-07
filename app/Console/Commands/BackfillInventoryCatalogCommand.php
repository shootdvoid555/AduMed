<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\InventoryBatch;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\Scopes\ClinicScope;
use App\Services\Audit\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillInventoryCatalogCommand extends Command
{
    protected $signature = 'inventory:backfill-catalog {--apply : Actually write the change; without this flag the command only reports what it would do}';

    protected $description = 'Create one inventory_catalog row per distinct product and set catalog_id on matching inventory_items rows. Dry run by default.';

    public function handle(): int
    {
        $candidates = InventoryItem::withoutGlobalScope(ClinicScope::class)
            ->whereNull('catalog_id')
            ->orderBy('id')
            ->get(['id', 'name', 'item_code', 'category', 'unit', 'description', 'clinic_id', 'clinic_branch', 'quantity']);

        if ($candidates->isEmpty()) {
            $this->info('Nothing to do: every item already has a catalog_id.');

            return self::SUCCESS;
        }

        $groups = $candidates->groupBy(fn (InventoryItem $item) => InventoryCatalog::matchKey($item->name, $item->category, $item->unit));

        $this->info("inventory_items with no catalog_id: {$candidates->count()}");
        $this->info("Distinct products (match_key groups) found: {$groups->count()}");

        foreach ($groups as $matchKey => $items) {
            $branches = $items->pluck('clinic_branch')->map(fn ($b) => $b ?? 'Shared')->unique()->implode(', ');
            $total = $items->sum('quantity');
            $this->line("  [{$matchKey}] {$items->first()->name} - branches: {$branches} - total stock: {$total}");
        }

        $this->reportAmbiguousGroups($groups);

        if (! $this->option('apply')) {
            $this->comment('Dry run only. Re-run with --apply to write this change.');

            return self::SUCCESS;
        }

        return $this->apply($groups);
    }

    /**
     * Informational only, never blocks the apply and never merges anything:
     * (a) the same normalized name split across more than one match_key
     * (unit/category disagree), and (b) the same match_key appearing more
     * than once within a single branch (will later collide with the
     * guarded partial unique index until the owner resolves it by hand).
     */
    private function reportAmbiguousGroups($groups): void
    {
        $byName = $groups->flatMap(fn ($items, $matchKey) => $items->map(fn ($item) => ['item' => $item, 'match_key' => $matchKey]))
            ->groupBy(fn ($row) => strtolower(trim($row['item']->name)));

        foreach ($byName as $name => $rows) {
            $distinctMatchKeys = $rows->pluck('match_key')->unique();
            if ($distinctMatchKeys->count() > 1) {
                $this->warn("Ambiguous: \"{$name}\" appears with different unit/category combinations ({$distinctMatchKeys->count()} variants). Each becomes its own catalog row; review on Render.");
            }
        }

        foreach ($groups as $matchKey => $items) {
            $duplicateBranches = $items->groupBy('clinic_id')->filter(fn ($rows) => $rows->count() > 1);
            foreach ($duplicateBranches as $clinicId => $rows) {
                $this->warn("Ambiguous: match_key [{$matchKey}] has {$rows->count()} separate item rows in the same branch (clinic_id={$clinicId}). All still get this catalog_id, but this will block the later unique index until resolved by hand.");
            }
        }
    }

    private function apply($groups): int
    {
        $beforeItemTotal = InventoryItem::withoutGlobalScope(ClinicScope::class)->count();
        $beforeBatchTotal = InventoryBatch::count();
        $beforeTransactionTotal = InventoryTransaction::withoutGlobalScope(ClinicScope::class)->count();
        $beforeTransferTotal = InventoryTransfer::count();
        $beforeDispensingTotal = DB::table('dispensing_records')->count();
        $beforeQuantitySum = (int) InventoryBatch::sum('quantity_remaining');
        $itemCount = $groups->flatten(1)->count();
        $createdCount = 0;

        try {
            DB::transaction(function () use ($groups, $beforeItemTotal, $beforeBatchTotal, $beforeTransactionTotal, $beforeTransferTotal, $beforeDispensingTotal, $beforeQuantitySum, $itemCount, &$createdCount) {
                foreach ($groups as $matchKey => $items) {
                    $first = $items->first();

                    // Reuse a catalog row an earlier run already created for
                    // this exact match_key, so a second run never creates a
                    // duplicate product for items left over from the first.
                    $catalog = InventoryCatalog::where('match_key', $matchKey)->first();

                    if ($catalog === null) {
                        $catalog = InventoryCatalog::create([
                            'name' => $first->name,
                            'item_code' => $first->item_code,
                            'category' => $first->category,
                            'unit' => $first->unit,
                            'description' => $first->description,
                            'match_key' => $matchKey,
                        ]);
                        $createdCount++;
                    }

                    InventoryItem::withoutGlobalScope(ClinicScope::class)
                        ->whereIn('id', $items->pluck('id'))
                        ->update(['catalog_id' => $catalog->id]);
                }

                $remainingNull = InventoryItem::withoutGlobalScope(ClinicScope::class)->whereNull('catalog_id')->count();
                $afterItemTotal = InventoryItem::withoutGlobalScope(ClinicScope::class)->count();
                $afterBatchTotal = InventoryBatch::count();
                $afterTransactionTotal = InventoryTransaction::withoutGlobalScope(ClinicScope::class)->count();
                $afterTransferTotal = InventoryTransfer::count();
                $afterDispensingTotal = DB::table('dispensing_records')->count();
                $afterQuantitySum = (int) InventoryBatch::sum('quantity_remaining');

                if ($remainingNull !== 0
                    || $afterItemTotal !== $beforeItemTotal
                    || $afterBatchTotal !== $beforeBatchTotal
                    || $afterTransactionTotal !== $beforeTransactionTotal
                    || $afterTransferTotal !== $beforeTransferTotal
                    || $afterDispensingTotal !== $beforeDispensingTotal
                    || $afterQuantitySum !== $beforeQuantitySum
                ) {
                    throw new \RuntimeException('Post-update verification failed: counts or quantity sums changed unexpectedly. Rolling back.');
                }

                Audit::record(AuditLog::INVENTORY_CATALOG_BACKFILL, null, [
                    'groups_created' => $createdCount,
                    'items_assigned' => $itemCount,
                ]);
            });
        } catch (\Throwable $e) {
            $this->error('Apply failed and was rolled back: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Created {$createdCount} catalog row(s) and assigned catalog_id to {$itemCount} item(s).");

        return self::SUCCESS;
    }
}
