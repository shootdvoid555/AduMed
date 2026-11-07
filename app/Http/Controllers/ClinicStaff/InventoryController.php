<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Enums\InventoryTransactionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicStaff\ImportCsvFileRequest;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryCatalog;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\Scopes\ClinicScope;
use App\Services\Audit\Audit;
use App\Services\CsvImportService;
use App\Services\InventoryStockService;
use App\Support\Reports\ReportScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryStockService $stock,
        private readonly CsvImportService $csvImport,
    ) {}

    /**
     * The branch this request should act on. Null for global-access staff
     * (SuperAdmin, Director) — they see/manage the shared, all-branch pool.
     */
    private function currentClinicBranch(): ?string
    {
        return auth()->user()?->clinicStaff?->clinic_branch;
    }

    private function currentClinicId(): ?int
    {
        $staff = auth()->user()?->clinicStaff;

        if ($staff === null || $staff->clinic_branch === null) {
            return null;
        }

        return $staff->clinic_id ?? 0;
    }

    public function dashboard(): Response
    {
        $clinicId = $this->currentClinicId();
        $items = InventoryItem::forBranch($clinicId)->get();

        $criticalItems = $items->filter(
            fn (InventoryItem $item) => in_array($item->statusLabel(), ['critical', 'out_of_stock'], true),
        )->values();

        $since = now()->subDays(30);

        $receivedThisMonth = (int) InventoryTransaction::where('type', 'receive')
            ->when($clinicId !== null, fn ($query) => $query->where('clinic_id', $clinicId))
            ->whereMonth('occurred_on', now()->month)
            ->whereYear('occurred_on', now()->year)
            ->sum('quantity');

        $distributedThisMonth = (int) InventoryTransaction::where('type', 'distribute')
            ->when($clinicId !== null, fn ($query) => $query->where('clinic_id', $clinicId))
            ->whereMonth('occurred_on', now()->month)
            ->whereYear('occurred_on', now()->year)
            ->sum('quantity');

        $usedSuppliesTrend = InventoryTransaction::query()
            ->select('inventory_item_id', DB::raw('SUM(quantity) as total'))
            ->where('type', 'distribute')
            ->when($clinicId !== null, fn ($query) => $query->where('clinic_id', $clinicId))
            ->where('occurred_on', '>=', $since)
            ->groupBy('inventory_item_id')
            ->orderByDesc('total')
            ->limit(5)
            ->with('item')
            ->get()
            ->map(fn (InventoryTransaction $row) => [
                'name' => $row->item->name ?? 'Unknown item',
                'category' => $row->item->category ?? 'medicine',
                'total' => (int) $row->total,
            ])
            ->values();

        $recentTransactions = InventoryTransaction::with('item')
            ->when($clinicId !== null, fn ($query) => $query->where('clinic_id', $clinicId))
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (InventoryTransaction $transaction) => [
                'id' => $transaction->id,
                'date' => $transaction->occurred_on?->toDateString(),
                'type' => $transaction->type->value,
                'item_name' => $transaction->item->name ?? 'Unknown item',
                'quantity' => $transaction->quantity,
                'source' => $transaction->type === InventoryTransactionType::Receive
                    ? $transaction->supplier_name
                    : $transaction->destination_clinic,
                'reference' => $transaction->type === InventoryTransactionType::Receive
                    ? $transaction->batch_number
                    : $transaction->authorized_by,
            ]);

        return Inertia::render('ClinicStaff/Inventory/Dashboard', [
            'summary' => [
                'totalItemsInStock' => $items->count(),
                'healthyItemsCount' => $items->count() - $criticalItems->count(),
                'criticalItemsCount' => $criticalItems->count(),
                'criticalItemNames' => $criticalItems->pluck('name')->take(3)->all(),
                'lowStockItemsCount' => $items->filter(
                    fn (InventoryItem $item) => $item->statusLabel() === 'low_stock',
                )->count(),
                'receivedThisMonth' => $receivedThisMonth,
                'distributedThisMonth' => $distributedThisMonth,
            ],
            'usedSuppliesTrend' => $usedSuppliesTrend,
            'criticalAlerts' => $criticalItems->map(fn (InventoryItem $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'quantity' => $item->quantity,
                'beginning_balance' => $item->beginning_balance,
                'status' => $item->statusLabel(),
            ])->values(),
            'recentTransactions' => $recentTransactions,
        ]);
    }

    public function itemsIndex(): Response
    {
        // Which branches already stock each product, so the Add modal can
        // hide products the chosen branch already has (one row per branch per
        // product). Soft-deleted rows are excluded by the model, matching the
        // partial unique index.
        $stockedClinics = InventoryItem::withoutGlobalScope(ClinicScope::class)
            ->whereNotNull('catalog_id')
            ->whereNotNull('clinic_id')
            ->get(['catalog_id', 'clinic_id'])
            ->groupBy('catalog_id')
            ->map(fn ($rows) => $rows->pluck('clinic_id')->unique()->values()->all());

        $catalog = InventoryCatalog::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'item_code', 'category', 'unit', 'description'])
            ->map(fn (InventoryCatalog $entry) => [
                ...$entry->only(['id', 'name', 'item_code', 'category', 'unit', 'description']),
                'stocked_clinic_ids' => $stockedClinics->get($entry->id, []),
            ]);

        return Inertia::render('ClinicStaff/Inventory/ItemsRecord', [
            'items' => $this->serializedItems(),
            'catalog' => $catalog,
            'currentClinicId' => $this->currentClinicId(),
            'branches' => ReportScope::lockedOptions(),
            'clinicOptions' => Clinic::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'importResult' => session('importResult'),
        ]);
    }

    public function itemsStore(Request $request): RedirectResponse
    {
        $target = $this->resolveTargetClinic($request);
        // The item code belongs to the product: picking a catalog product
        // that already has one uses it (the posted value is ignored).
        $picked = $request->input('catalog_id') ? InventoryCatalog::find($request->input('catalog_id')) : null;
        if ($picked?->item_code) {
            $request->merge(['item_code' => $picked->item_code]);
        }

        $validated = $this->validateItem($request, $target);

        $item = DB::transaction(function () use ($request, $validated, $target) {
            $catalog = $this->resolveCatalogForCreate($request, $validated);

            // A catalog product without a code adopts the one typed here.
            if ($catalog->item_code === null) {
                $catalog->update(['item_code' => $validated['item_code']]);
            }

            // One stock row per branch per product. Fail with a readable
            // message instead of a unique-index error.
            $alreadyStocked = InventoryItem::withoutGlobalScope(ClinicScope::class)
                ->where('catalog_id', $catalog->id)
                ->where('clinic_id', $target['clinic_id'])
                ->exists();

            if ($alreadyStocked) {
                throw ValidationException::withMessages([
                    'catalog_id' => 'This product is already in that branch\'s inventory. Receive a transfer or add a batch instead.',
                ]);
            }

            return InventoryItem::create([
                ...collect($validated)->except(['clinic_id', 'name', 'category', 'unit', 'description'])->all(),
                'catalog_id' => $catalog->id,
                'name' => $catalog->name,
                'category' => $catalog->category,
                'unit' => $catalog->unit ?? 'tablet',
                'description' => $catalog->description,
                'clinic_branch' => $target['clinic_branch'],
                'quantity' => 0,
            ]);
        });

        Audit::record(AuditLog::INVENTORY_ITEM_CREATED, $item, [
            'name' => $item->name,
            'category' => $item->category,
            'clinic_id' => $item->clinic_id,
            'catalog_id' => $item->catalog_id,
        ]);

        return back()->with('success', 'Item added to the masterlist.');
    }

    /**
     * Picking an existing catalog product (catalog_id posted) just reuses it.
     * Otherwise a brand new catalog row is created from the posted
     * product-level fields, in the same transaction as the item row, so the
     * two are never created half-done.
     */
    private function resolveCatalogForCreate(Request $request, array $validated): InventoryCatalog
    {
        $catalogId = $request->input('catalog_id');

        if ($catalogId) {
            return InventoryCatalog::findOrFail($catalogId);
        }

        return InventoryCatalog::create([
            'name' => $validated['name'],
            'item_code' => $validated['item_code'],
            'category' => $validated['category'],
            'unit' => $validated['unit'] ?? null,
            'description' => $validated['description'] ?? null,
            'match_key' => InventoryCatalog::matchKey($validated['name'], $validated['category'], $validated['unit'] ?? null),
        ]);
    }

    public function itemsUpdate(Request $request, InventoryItem $item): RedirectResponse
    {
        $target = $this->resolveTargetClinic($request);
        $validated = $this->validateItem($request, $target, $item->id);

        $oldBeginningBalance = $item->beginning_balance;
        $isGlobalStaff = $this->currentClinicId() === null;

        DB::transaction(function () use ($validated, $target, $item, $isGlobalStaff) {
            // item_code is product-level on a catalogued item (shared by
            // every branch); only an item with no catalog edits its own.
            $productFields = ['clinic_id', 'name', 'category', 'unit', 'description'];
            if ($item->catalog_id !== null) {
                $productFields[] = 'item_code';
            }

            $item->update([
                ...collect($validated)->except($productFields)->all(),
                'clinic_branch' => $target['clinic_branch'],
            ]);

            if (! $isGlobalStaff || $item->catalog_id === null) {
                // Branch staff never change product-level fields (ignored,
                // not merely hidden, so a crafted request can't bypass the
                // UI); an item with no catalog yet keeps the Stage 1
                // behavior of editing its own name/category/unit directly.
                if ($item->catalog_id === null) {
                    $item->update(array_intersect_key($validated, array_flip(['item_code', 'name', 'category', 'unit', 'description'])));
                }

                return;
            }

            $this->applyProductEdit($item->catalog, $validated);
        });

        if ((int) $oldBeginningBalance !== (int) $item->beginning_balance) {
            Audit::record(AuditLog::INVENTORY_ADJUSTED, $item, [
                'beginning_balance' => [$oldBeginningBalance, $item->beginning_balance],
            ]);
        }

        return back()->with('success', 'Item updated.');
    }

    /**
     * Director/super admin only (enforced by the caller): if the posted
     * product-level fields actually differ from the catalog row, update the
     * catalog and copy the new values onto every item sharing that
     * catalog_id, so branches never drift apart. One audit row either way
     * the fields changed.
     */
    private function applyProductEdit(InventoryCatalog $catalog, array $validated): void
    {
        $changed = [];
        foreach (['item_code', 'name', 'category', 'unit', 'description'] as $field) {
            $new = $validated[$field] ?? null;
            if ($new !== $catalog->{$field}) {
                $changed[$field] = [$catalog->{$field}, $new];
            }
        }

        if ($changed === []) {
            return;
        }

        // The new code must be free in every branch that stocks this product.
        if (isset($changed['item_code'])) {
            $clash = InventoryItem::withoutGlobalScope(ClinicScope::class)
                ->where('item_code', $validated['item_code'])
                ->where(fn ($q) => $q->where('catalog_id', '!=', $catalog->id)->orWhereNull('catalog_id'))
                ->whereIn('clinic_id', InventoryItem::withoutGlobalScope(ClinicScope::class)
                    ->where('catalog_id', $catalog->id)->select('clinic_id'))
                ->exists();

            if ($clash) {
                throw ValidationException::withMessages([
                    'item_code' => "This item code is already used by another item in one of the branches that stock this product. Change that item's code first, then try again.",
                ]);
            }
        }

        $catalog->update([
            'name' => $validated['name'],
            'item_code' => $validated['item_code'],
            'category' => $validated['category'],
            'unit' => $validated['unit'] ?? null,
            'description' => $validated['description'] ?? null,
            'match_key' => InventoryCatalog::matchKey($validated['name'], $validated['category'], $validated['unit'] ?? null),
        ]);

        $rowsUpdated = InventoryItem::withoutGlobalScope(ClinicScope::class)
            ->where('catalog_id', $catalog->id)
            ->update([
                'item_code' => $catalog->item_code,
                'name' => $catalog->name,
                'category' => $catalog->category,
                'unit' => $catalog->unit ?? 'tablet',
                'description' => $catalog->description,
            ]);

        Audit::record(AuditLog::INVENTORY_CATALOG_UPDATED, $catalog, [
            'changed' => $changed,
            'rows_updated' => $rowsUpdated,
        ]);
    }

    public function itemsDestroy(InventoryItem $item): RedirectResponse
    {
        Audit::record(AuditLog::INVENTORY_ITEM_DELETED, $item, [
            'name' => $item->name,
            'category' => $item->category,
            'clinic_id' => $item->clinic_id,
        ]);

        $item->delete();

        return back()->with('success', 'Item removed from the masterlist.');
    }

    public function itemsImport(ImportCsvFileRequest $request): RedirectResponse
    {
        $seen = [];

        if ($this->currentClinicId() === null) {
            $request->validate(['clinic_id' => ['required', 'integer', 'exists:clinics,id']]);
        }

        $target = $this->resolveTargetClinic($request);
        $branch = $target['clinic_branch'];

        $result = $this->csvImport->import(
            $request->file('file'),
            [
                'item_code' => ['required', 'string', 'max:50'],
                'category' => ['required', 'string', 'max:50'],
                'name' => ['required', 'string', 'max:255'],
                'unit' => ['nullable', 'string', 'max:50'],
                'beginning_balance' => ['required', 'integer', 'min:0'],
                'critical_threshold' => ['required', 'integer', 'min:0'],
                'description' => ['nullable', 'string'],
            ],
            function (array $row) use (&$seen, $target, $branch) {
                // Same rules as adding one item by hand: the product lives in
                // the catalog (reused when it already exists), the branch gets
                // one stock row per product, and the item code is shared by
                // every branch that stocks the product.
                $catalog = InventoryCatalog::where(
                    'match_key',
                    InventoryCatalog::matchKey($row['name'], $row['category'], $row['unit'] ?? null),
                )->first();

                if ($catalog !== null) {
                    $alreadyStocked = InventoryItem::withoutGlobalScope(ClinicScope::class)
                        ->where('catalog_id', $catalog->id)
                        ->where('clinic_id', $target['clinic_id'])
                        ->exists();

                    if ($alreadyStocked) {
                        return "{$catalog->name} is already in this branch's inventory — skipped.";
                    }
                }

                $code = $catalog?->item_code ?? $row['item_code'];

                // withTrashed: the per-branch unique index still counts a
                // soft-deleted row's code.
                $codeTaken = isset($seen[$code]) || InventoryItem::withoutGlobalScope(ClinicScope::class)
                    ->withTrashed()
                    ->where('clinic_id', $target['clinic_id'])
                    ->where('item_code', $code)
                    ->exists();

                if ($codeTaken) {
                    return "Item code {$code} is already used by another item in this branch — change that item's code (or this row's), then import again.";
                }

                $seen[$code] = true;

                DB::transaction(function () use ($row, $catalog, $code, $branch) {
                    $catalog ??= InventoryCatalog::create([
                        'name' => $row['name'],
                        'item_code' => $code,
                        'category' => $row['category'],
                        'unit' => $row['unit'] ?? null,
                        'description' => $row['description'] ?? null,
                        'match_key' => InventoryCatalog::matchKey($row['name'], $row['category'], $row['unit'] ?? null),
                    ]);

                    if ($catalog->item_code === null) {
                        $catalog->update(['item_code' => $code]);
                    }

                    InventoryItem::create([
                        'catalog_id' => $catalog->id,
                        'item_code' => $code,
                        'name' => $catalog->name,
                        'category' => $catalog->category,
                        'unit' => $catalog->unit ?? 'tablet',
                        'description' => $catalog->description,
                        'beginning_balance' => $row['beginning_balance'],
                        'critical_threshold' => $row['critical_threshold'],
                        'clinic_branch' => $branch,
                        'quantity' => 0,
                    ]);
                });

                return null;
            },
        );

        return back()->with('importResult', $result);
    }

    public function itemBatches(InventoryItem $item): JsonResponse
    {
        return response()->json(
            $item->batches()
                ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
                ->orderBy('received_on')
                ->get([
                    'id',
                    'batch_number',
                    'expiry_date',
                    'quantity_received',
                    'quantity_remaining',
                    'supplier_name',
                    'received_on',
                ])
                ->map(fn ($batch) => [
                    'id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                    'quantity_received' => $batch->quantity_received,
                    'quantity_remaining' => $batch->quantity_remaining,
                    'supplier_name' => $batch->supplier_name,
                    'received_on' => $batch->received_on?->toDateString(),
                ]),
        );
    }

    /**
     * Every supply movement recorded against this item, oldest first.
     * Route-model-binding on {item} already applies InventoryItem's
     * ClinicScope, so a branch-scoped staff member requesting another
     * clinic's item 404s before this method runs.
     */
    public function itemHistory(InventoryItem $item): Response
    {
        $rows = AuditLog::with('user:id,name')
            ->where('subject_type', 'InventoryItem')
            ->where('subject_id', (string) $item->id)
            ->oldest('created_at')
            ->get();

        return Inertia::render('ClinicStaff/Inventory/ItemHistory', [
            'item' => $item->only(['id', 'name', 'category', 'quantity']),
            'clinics' => Clinic::pluck('name', 'id'),
            'rows' => $rows->map(fn (AuditLog $row) => [
                'id' => $row->id,
                'created_at' => $row->created_at->toIso8601String(),
                'action' => $row->action,
                'changes' => $row->changes,
                'user' => $row->user?->name ?? 'System',
            ]),
        ]);
    }

    private function abortUnlessMainBranch(): void
    {
        $clinicId = $this->currentClinicId();

        abort_unless($clinicId === null || $clinicId === Clinic::mainBranchId(), 403, 'Only the main branch can receive stock.');
    }

    public function receiveIndex(): Response
    {
        $this->abortUnlessMainBranch();

        return Inertia::render('ClinicStaff/Inventory/ReceiveStocks', [
            'items' => $this->serializedItems(),
            'history' => $this->transactionHistory('receive'),
        ]);
    }

    public function receiveStore(Request $request): RedirectResponse
    {
        $this->abortUnlessMainBranch();

        $validated = $request->validate([
            'inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'supplier_name' => 'required|string|max:255',
            'occurred_on' => 'required|date',
            'quantity' => 'required|integer|min:1',
            'batch_number' => 'nullable|string|max:100',
            'expiry_date' => 'nullable|date',
        ]);

        $branch = $this->currentClinicBranch();

        DB::transaction(function () use ($validated, $branch) {
            $item = InventoryItem::lockForUpdate()->findOrFail($validated['inventory_item_id']);
            $before = $item->quantity;

            $transaction = InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'clinic_branch' => $branch,
                'type' => 'receive',
                'quantity' => $validated['quantity'],
                'batch_number' => $validated['batch_number'] ?? null,
                'expiry_date' => $validated['expiry_date'] ?? null,
                'supplier_name' => $validated['supplier_name'],
                'occurred_on' => $validated['occurred_on'],
            ]);

            $this->stock->receive($item, [
                ...$validated,
                'inventory_transaction_id' => $transaction->id,
            ]);

            $after = $item->refresh()->quantity;

            Audit::record(AuditLog::INVENTORY_STOCK_IN, $item, [
                'quantity' => $validated['quantity'],
                'batch_number' => $validated['batch_number'] ?? null,
                'expiry_date' => $validated['expiry_date'] ?? null,
                'supplier' => $validated['supplier_name'],
                'transaction_id' => $transaction->id,
                'balance' => [$before, $after],
            ]);
        });

        return back()->with('success', 'Stock received and logged as a new batch.');
    }

    private function isMainOrGlobal(?int $clinicId): bool
    {
        return $clinicId === null || $clinicId === Clinic::mainBranchId();
    }

    private function distributionTransfersQuery(?int $clinicId)
    {
        $mainOrGlobal = $this->isMainOrGlobal($clinicId);

        return InventoryTransfer::query()
            ->where('status', InventoryTransfer::PENDING)
            ->when($mainOrGlobal && $clinicId !== null, fn ($query) => $query->where('source_clinic_id', $clinicId))
            ->when(! $mainOrGlobal, fn ($query) => $query->where('destination_clinic_id', $clinicId))
            ->with(['sourceItem:id,name,unit', 'sourceClinic:id,name', 'destinationClinic:id,name'])
            ->orderBy('occurred_on');
    }

    private function serializeTransfer(InventoryTransfer $transfer): array
    {
        return [
            'id' => $transfer->id,
            'item_name' => $transfer->sourceItem?->name ?? 'Unknown item',
            'unit' => $transfer->sourceItem?->unit,
            'quantity' => $transfer->quantity,
            'source_branch' => $transfer->sourceClinic?->name,
            'destination_branch' => $transfer->destinationClinic?->name,
            'distributed_by' => $transfer->distributed_by_name ?? $transfer->authorized_by,
            'status' => $transfer->status,
            'occurred_on' => $transfer->occurred_on?->toDateString(),
        ];
    }

    private function distributionTransfers(?int $clinicId, int $limit = 2)
    {
        return $this->distributionTransfersQuery($clinicId)
            ->limit($limit)
            ->get()
            ->map(fn (InventoryTransfer $transfer) => $this->serializeTransfer($transfer))
            ->values();
    }

    private function paginatedTransfers(?int $clinicId, int $page): array
    {
        $paginator = $this->distributionTransfersQuery($clinicId)->paginate(30, ['*'], 'page', $page);

        return [
            'data' => $paginator->getCollection()->map(fn (InventoryTransfer $transfer) => $this->serializeTransfer($transfer))->values(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'current_page' => $paginator->currentPage(),
        ];
    }

    public function distributeIndex(Request $request): Response|JsonResponse
    {
        $clinicId = $this->currentClinicId();

        if ($request->wantsJson()) {
            $list = $request->query('list');
            $page = max(1, (int) $request->query('page', 1));

            return response()->json(match ($list) {
                'pending' => $this->paginatedTransfers($clinicId, $page),
                'history' => $this->paginatedTransactionHistory('distribute', $clinicId, $page),
                default => abort(400, 'Unknown list.'),
            });
        }

        return Inertia::render('ClinicStaff/Inventory/DistributeStocks', [
            'items' => $this->serializedItems(),
            'history' => $this->transactionHistory('distribute', 5),
            'historyTotal' => $this->transactionHistoryQuery('distribute', $clinicId)->count(),
            'clinics' => Clinic::where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'transfers' => $this->distributionTransfers($clinicId),
            'transfersTotal' => $this->distributionTransfersQuery($clinicId)->count(),
            'transferMode' => $this->isMainOrGlobal($clinicId) ? 'outgoing' : 'incoming',
        ]);
    }

    public function distributeStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'destination_clinic_id' => 'required|integer|exists:clinics,id',
            'occurred_on' => 'required|date',
            'quantity' => 'required|integer|min:1',
        ]);

        $source = InventoryItem::findOrFail($validated['inventory_item_id']);
        $destinationId = (int) $validated['destination_clinic_id'];

        if ($source->clinic_id === $destinationId) {
            return back()->withErrors(['destination_clinic_id' => "Choose a different clinic than the item's own branch."]);
        }

        if ($source->catalog_id === null) {
            return back()->withErrors([
                'inventory_item_id' => 'This item is not in the product catalog yet. Ask an administrator to add it, then try again.',
            ]);
        }

        // "Distributed by" is never trusted from the client: it is always the
        // name of the staff member who is actually authenticated right now.
        $distributorStaff = auth()->user()?->clinicStaff;
        $distributorName = auth()->user()?->name ?? 'Staff';

        DB::transaction(function () use ($validated, $source, $destinationId, $distributorStaff, $distributorName) {
            $before = $source->quantity;
            $breakdown = $this->stock->distribute($source, $validated['quantity']);
            $after = $source->refresh()->quantity;

            $destinationName = Clinic::whereKey($destinationId)->value('name');

            // The destination branch's item row is found or created when the
            // transfer is received, not here (see confirmTransfer()) — that
            // is the actual fix for a branch having no matching row yet.
            $transfer = InventoryTransfer::create([
                'source_item_id' => $source->id,
                'destination_item_id' => null,
                'source_clinic_id' => $source->clinic_id,
                'destination_clinic_id' => $destinationId,
                'quantity' => $validated['quantity'],
                'batch_breakdown' => $breakdown,
                'authorized_by' => $distributorName,
                'distributed_by_id' => $distributorStaff?->id,
                'distributed_by_name' => $distributorName,
                'occurred_on' => $validated['occurred_on'],
                'status' => InventoryTransfer::PENDING,
            ]);

            InventoryTransaction::create([
                'inventory_item_id' => $source->id,
                'clinic_branch' => $source->clinic_branch,
                'type' => 'distribute',
                'quantity' => $validated['quantity'],
                'destination_clinic' => $destinationName,
                'authorized_by' => $distributorName,
                'occurred_on' => $validated['occurred_on'],
            ]);

            Audit::record(AuditLog::INVENTORY_TRANSFER_SENT, $source, [
                'transfer_id' => $transfer->id,
                'quantity' => $validated['quantity'],
                'batches' => $breakdown,
                'from_clinic_id' => $source->clinic_id,
                'to_clinic_id' => $destinationId,
                'distributed_by' => ['user_id' => auth()->id(), 'clinic_staff_id' => $distributorStaff?->id, 'name' => $distributorName],
                'balance' => [$before, $after],
            ]);
        });

        return back()->with('success', 'Distribution sent. It becomes available at the destination once confirmed.');
    }

    public function confirmTransfer(InventoryTransfer $transfer): RedirectResponse
    {
        $clinicId = $this->currentClinicId();
        abort_unless($clinicId === null || $clinicId === $transfer->destination_clinic_id, 403);

        if ($transfer->status !== InventoryTransfer::PENDING) {
            return back()->withErrors(['transfer' => 'This transfer was already confirmed.']);
        }

        // Fails safe before anything is locked or touched: a source item
        // with no catalog_id has nothing to match the destination branch's
        // row against (should not happen once the catalog back-fill has
        // run).
        $sourceCatalogId = InventoryItem::withoutGlobalScope(ClinicScope::class)
            ->whereKey($transfer->source_item_id)
            ->value('catalog_id');

        if ($sourceCatalogId === null) {
            return back()->withErrors([
                'transfer' => 'This item is not in the product catalog yet. Ask an administrator to add it, then receive again.',
            ]);
        }

        $receiverStaff = auth()->user()?->clinicStaff;
        $receiverName = auth()->user()?->name ?? 'Staff';

        try {
            DB::transaction(function () use ($transfer, $receiverStaff, $receiverName, $sourceCatalogId) {
                $transfer = InventoryTransfer::lockForUpdate()->findOrFail($transfer->id);

                if ($transfer->status !== InventoryTransfer::PENDING) {
                    // Another request confirmed it while we were waiting for the lock.
                    throw new \RuntimeException('already_confirmed');
                }

                $destination = $this->findOrCreateDestinationItem($transfer, $sourceCatalogId);

                $before = $destination->quantity;

                foreach ($transfer->batch_breakdown as $batch) {
                    $transaction = InventoryTransaction::create([
                        'inventory_item_id' => $destination->id,
                        'clinic_branch' => Clinic::whereKey($transfer->destination_clinic_id)->value('name'),
                        'type' => 'receive',
                        'quantity' => $batch['quantity'],
                        'batch_number' => $batch['batch_number'],
                        'expiry_date' => $batch['expiry_date'],
                        'supplier_name' => 'Transfer from '.($transfer->sourceClinic?->name ?? 'shared stock'),
                        'occurred_on' => now()->toDateString(),
                    ]);

                    $this->stock->receive($destination, [
                        'batch_number' => $batch['batch_number'],
                        'expiry_date' => $batch['expiry_date'],
                        'quantity' => $batch['quantity'],
                        'supplier_name' => $transaction->supplier_name,
                        'occurred_on' => now()->toDateString(),
                        'inventory_transaction_id' => $transaction->id,
                    ]);
                }

                $transfer->update([
                    'status' => InventoryTransfer::RECEIVED,
                    'destination_item_id' => $destination->id,
                    'received_by' => $receiverName,
                    'received_by_id' => $receiverStaff?->id,
                    'received_at' => now(),
                ]);

                $after = $destination->refresh()->quantity;

                Audit::record(AuditLog::INVENTORY_TRANSFER_RECEIVED, $destination, [
                    'transfer_id' => $transfer->id,
                    'quantity' => $transfer->quantity,
                    'from_clinic_id' => $transfer->source_clinic_id,
                    'to_clinic_id' => $transfer->destination_clinic_id,
                    'received_by' => ['user_id' => auth()->id(), 'clinic_staff_id' => $receiverStaff?->id, 'name' => $receiverName],
                    'balance' => [$before, $after],
                ]);
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'already_confirmed') {
                return back()->withErrors(['transfer' => 'This transfer was already confirmed.']);
            }

            throw $e;
        }

        return back()->with('success', 'Transfer confirmed. Stock added to this branch.');
    }

    /**
     * Must run inside the transfer's locked transaction. A transfer created
     * before this flow shipped (its destination_item_id already set) is
     * reused as-is. Otherwise the receiving branch's row for this catalog
     * product is found (locked) or created from the catalog with zero
     * starting stock, so the branch is never shown as "out of stock" before
     * its first batch actually lands.
     */
    private function findOrCreateDestinationItem(InventoryTransfer $transfer, int $catalogId): InventoryItem
    {
        if ($transfer->destination_item_id !== null) {
            $pinned = InventoryItem::withoutGlobalScope(ClinicScope::class)
                ->lockForUpdate()
                ->find($transfer->destination_item_id);

            // Falls through to the catalog-based lookup below instead of a
            // bare 404 if that row has since been removed.
            if ($pinned !== null) {
                return $pinned;
            }
        }

        $existing = InventoryItem::withoutGlobalScope(ClinicScope::class)
            ->where('catalog_id', $catalogId)
            ->where('clinic_id', $transfer->destination_clinic_id)
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $catalog = InventoryCatalog::findOrFail($catalogId);
        $destinationClinic = Clinic::findOrFail($transfer->destination_clinic_id);
        $sourceItem = InventoryItem::withoutGlobalScope(ClinicScope::class)->find($transfer->source_item_id);

        // Same code as the product has everywhere else. If this branch
        // already uses that code for a different item, stop and ask for a
        // manual fix rather than inventing a different code.
        if ($catalog->item_code === null && $sourceItem?->item_code !== null) {
            $catalog->update(['item_code' => $sourceItem->item_code]);
        }

        if ($catalog->item_code !== null) {
            $codeTaken = InventoryItem::withoutGlobalScope(ClinicScope::class)
                ->where('clinic_id', $destinationClinic->id)
                ->where('item_code', $catalog->item_code)
                ->exists();

            if ($codeTaken) {
                throw ValidationException::withMessages([
                    'transfer' => "Item code {$catalog->item_code} is already used by another item in {$destinationClinic->name}. Change that item's code in the Items page, then receive this transfer again.",
                ]);
            }
        }

        $destination = InventoryItem::create([
            'catalog_id' => $catalog->id,
            'item_code' => $catalog->item_code,
            'name' => $catalog->name,
            'category' => $catalog->category,
            'unit' => $catalog->unit ?? 'tablet',
            'description' => $catalog->description,
            'clinic_id' => $destinationClinic->id,
            'clinic_branch' => $destinationClinic->name,
            'critical_threshold' => $sourceItem?->critical_threshold ?? 0,
            'beginning_balance' => 0,
            'quantity' => 0,
        ]);

        Audit::record(AuditLog::INVENTORY_ITEM_CREATED, $destination, [
            'name' => $destination->name,
            'category' => $destination->category,
            'clinic_id' => $destination->clinic_id,
            'catalog_id' => $destination->catalog_id,
            'created_by_transfer_id' => $transfer->id,
        ]);

        return $destination;
    }

    private function itemCodeRule(?int $clinicId, ?int $ignoreId = null): Unique
    {
        return Rule::unique('inventory_items', 'item_code')
            ->ignore($ignoreId)
            ->where(fn ($query) => $clinicId === null
                ? $query->whereNull('clinic_id')
                : $query->where('clinic_id', $clinicId));
    }

    /**
     * The clinic a new or edited item belongs to. Branch staff are always
     * forced to their own branch, never trusting client input. Global staff
     * (director, super admin) must choose a clinic explicitly; the choice
     * is validated in validateItem() before this is relied on.
     *
     * @return array{clinic_id: ?int, clinic_branch: ?string}
     */
    private function resolveTargetClinic(Request $request): array
    {
        $currentId = $this->currentClinicId();

        if ($currentId !== null) {
            return ['clinic_id' => $currentId, 'clinic_branch' => $this->currentClinicBranch()];
        }

        $clinic = Clinic::find($request->input('clinic_id'));

        return ['clinic_id' => $clinic?->id, 'clinic_branch' => $clinic?->name];
    }

    private function validateItem(Request $request, array $target, ?int $ignoreId = null): array
    {
        $rules = [
            'item_code' => ['required', 'string', 'max:50', $this->itemCodeRule($target['clinic_id'], $ignoreId)],
            'category' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'unit' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:255',
            'beginning_balance' => 'required|integer|min:0',
            'critical_threshold' => 'required|integer|min:0',
        ];

        if ($this->currentClinicId() === null) {
            $rules['clinic_id'] = ['required', 'integer', 'exists:clinics,id'];
        }

        return $request->validate($rules, [
            'item_code.unique' => "This item code is already used by another item in this branch. Change that item's code first, then try again.",
        ]);
    }

    private function serializedItems()
    {
        return InventoryItem::forBranch($this->currentClinicId())
            ->with(['clinic', 'batches' => fn ($query) => $query->where('quantity_remaining', '>', 0)])
            ->orderBy('item_code')
            ->get()
            ->map(function (InventoryItem $item) {
                $nearestBatch = $item->batches
                    ->sortBy(fn ($batch) => $batch->expiry_date ?? '9999-12-31')
                    ->first();

                return [
                    'id' => $item->id,
                    'item_code' => $item->item_code,
                    'catalog_id' => $item->catalog_id,
                    'name' => $item->name,
                    'category' => $item->category,
                    'clinic_id' => $item->clinic_id,
                    'clinic_branch' => $item->clinic?->name,
                    'unit' => $item->unit,
                    'description' => $item->description,
                    'beginning_balance' => $item->beginning_balance,
                    'quantity' => $item->quantity,
                    'critical_threshold' => $item->critical_threshold,
                    'expiry_date' => $item->expiry_date?->toDateString(),
                    'status' => $item->statusLabel(),
                    'batch_count' => $item->batches->count(),
                    'nearest_batch' => $nearestBatch ? [
                        'batch_number' => $nearestBatch->batch_number,
                        'expiry_date' => $nearestBatch->expiry_date?->toDateString(),
                        'quantity_remaining' => $nearestBatch->quantity_remaining,
                    ] : null,
                ];
            })
            ->values();
    }

    private function transactionHistoryQuery(string $type, ?int $clinicId)
    {
        return InventoryTransaction::with('item')
            ->where('type', $type)
            ->when($clinicId !== null, fn ($query) => $query->where('clinic_id', $clinicId))
            ->orderByDesc('occurred_on')
            ->orderByDesc('id');
    }

    private function serializeTransaction(InventoryTransaction $transaction): array
    {
        return [
            'id' => $transaction->id,
            'item_name' => $transaction->item->name ?? 'Unknown item',
            'quantity' => $transaction->quantity,
            'batch_number' => $transaction->batch_number,
            'expiry_date' => $transaction->expiry_date?->toDateString(),
            'supplier_name' => $transaction->supplier_name,
            'destination_clinic' => $transaction->destination_clinic,
            'authorized_by' => $transaction->authorized_by,
            'occurred_on' => $transaction->occurred_on?->toDateString(),
        ];
    }

    private function transactionHistory(string $type, int $limit = 10)
    {
        $clinicId = $this->currentClinicId();

        return $this->transactionHistoryQuery($type, $clinicId)
            ->limit($limit)
            ->get()
            ->map(fn (InventoryTransaction $transaction) => $this->serializeTransaction($transaction))
            ->values();
    }

    private function paginatedTransactionHistory(string $type, ?int $clinicId, int $page): array
    {
        $paginator = $this->transactionHistoryQuery($type, $clinicId)->paginate(30, ['*'], 'page', $page);

        return [
            'data' => $paginator->getCollection()->map(fn (InventoryTransaction $transaction) => $this->serializeTransaction($transaction))->values(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'current_page' => $paginator->currentPage(),
        ];
    }
}
