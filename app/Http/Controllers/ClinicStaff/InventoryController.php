<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicStaff\ImportCsvFileRequest;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\InventoryItem;
use App\Enums\InventoryTransactionType;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Services\Audit\Audit;
use App\Services\CsvImportService;
use App\Services\InventoryStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{

    public function __construct(
        private readonly InventoryStockService $stock,
        private readonly CsvImportService $csvImport,
    ) {
    }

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
        $catalog = InventoryItem::withoutGlobalScope(AppModelsScopesClinicScope::class)
            ->select('item_code', 'name', 'category', 'unit')
            ->whereNotNull('item_code')
            ->orderBy('item_code')
            ->get()
            ->unique(fn (InventoryItem $item) => $item->item_code.'|'.$item->name)
            ->values();

        return Inertia::render('ClinicStaff/Inventory/ItemsRecord', [
            'items' => $this->serializedItems(),
            'catalog' => $catalog,
            'importResult' => session('importResult'),
        ]);
    }

    public function itemsStore(Request $request): RedirectResponse
    {
        $validated = $this->validateItem($request);

        $item = InventoryItem::create([
            ...$validated,
            'clinic_branch' => $this->currentClinicBranch(),
            'quantity' => 0,
        ]);

        Audit::record(AuditLog::INVENTORY_ITEM_CREATED, $item, [
            'name' => $item->name,
            'category' => $item->category,
            'clinic_id' => $item->clinic_id,
        ]);

        return back()->with('success', 'Item added to the masterlist.');
    }

    public function itemsUpdate(Request $request, InventoryItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'item_code' => ['required', 'string', 'max:50', $this->itemCodeRule($item->clinic_id, $item->id)],
            'category' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'unit' => 'nullable|string|max:50',
            'beginning_balance' => 'required|integer|min:0',
            'critical_threshold' => 'required|integer|min:0',
        ]);

        $oldBeginningBalance = $item->beginning_balance;

        $item->update($validated);

        if ((int) $oldBeginningBalance !== (int) $item->beginning_balance) {
            Audit::record(AuditLog::INVENTORY_ADJUSTED, $item, [
                'beginning_balance' => [$oldBeginningBalance, $item->beginning_balance],
            ]);
        }

        return back()->with('success', 'Item updated.');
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
        $branch = $this->currentClinicBranch();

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
            function (array $row) use (&$seen, $branch) {
                $code = $row['item_code'];

                if (isset($seen[$code]) || InventoryItem::where('item_code', $code)->exists()) {
                    return "Item code {$code} already exists — skipped.";
                }

                $seen[$code] = true;

                InventoryItem::create([
                    ...$row,
                    'clinic_branch' => $branch,
                    'quantity' => 0,
                ]);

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

    private function distributionTransfers(?int $clinicId)
    {
        $mainOrGlobal = $this->isMainOrGlobal($clinicId);

        return InventoryTransfer::query()
            ->where('status', InventoryTransfer::PENDING)
            ->when($mainOrGlobal && $clinicId !== null, fn ($query) => $query->where('source_clinic_id', $clinicId))
            ->when(! $mainOrGlobal, fn ($query) => $query->where('destination_clinic_id', $clinicId))
            ->with(['sourceItem:id,name,unit', 'sourceClinic:id,name', 'destinationClinic:id,name'])
            ->orderBy('occurred_on')
            ->get()
            ->map(fn (InventoryTransfer $transfer) => [
                'id' => $transfer->id,
                'item_name' => $transfer->sourceItem?->name ?? 'Unknown item',
                'unit' => $transfer->sourceItem?->unit,
                'quantity' => $transfer->quantity,
                'source_branch' => $transfer->sourceClinic?->name,
                'destination_branch' => $transfer->destinationClinic?->name,
                'authorized_by' => $transfer->authorized_by,
                'occurred_on' => $transfer->occurred_on?->toDateString(),
            ])
            ->values();
    }

    public function distributeIndex(): Response
    {
        $clinicId = $this->currentClinicId();

        return Inertia::render('ClinicStaff/Inventory/DistributeStocks', [
            'items' => $this->serializedItems(),
            'history' => $this->transactionHistory('distribute'),
            'clinics' => Clinic::orderBy('id')->get(['id', 'name']),
            'transfers' => $this->distributionTransfers($clinicId),
            'transferMode' => $this->isMainOrGlobal($clinicId) ? 'outgoing' : 'incoming',
        ]);
    }

    public function distributeStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'destination_clinic_id' => 'required|integer|exists:clinics,id',
            'authorized_by' => 'required|string|max:255',
            'occurred_on' => 'required|date',
            'quantity' => 'required|integer|min:1',
        ]);

        $source = InventoryItem::findOrFail($validated['inventory_item_id']);
        $destinationId = (int) $validated['destination_clinic_id'];
        $destinationName = Clinic::whereKey($destinationId)->value('name');

        if ($source->clinic_id === $destinationId) {
            return back()->withErrors(['destination_clinic_id' => "Choose a different clinic than the item's own branch."]);
        }

        DB::transaction(function () use ($validated, $source, $destinationId, $destinationName) {
            $before = $source->quantity;
            $breakdown = $this->stock->distribute($source, $validated['quantity']);
            $after = $source->refresh()->quantity;

            $destination = InventoryItem::withoutGlobalScope(AppModelsScopesClinicScope::class)
                ->firstOrCreate(
                    ['item_code' => $source->item_code, 'clinic_id' => $destinationId],
                    [
                        'clinic_branch' => $destinationName,
                        'name' => $source->name,
                        'category' => $source->category,
                        'unit' => $source->unit,
                        'critical_threshold' => $source->critical_threshold,
                        'beginning_balance' => 0,
                        'quantity' => 0,
                    ],
                );

            $transfer = InventoryTransfer::create([
                'source_item_id' => $source->id,
                'destination_item_id' => $destination->id,
                'source_clinic_id' => $source->clinic_id,
                'destination_clinic_id' => $destinationId,
                'quantity' => $validated['quantity'],
                'batch_breakdown' => $breakdown,
                'authorized_by' => $validated['authorized_by'],
                'occurred_on' => $validated['occurred_on'],
                'status' => InventoryTransfer::PENDING,
            ]);

            InventoryTransaction::create([
                'inventory_item_id' => $source->id,
                'clinic_branch' => $source->clinic_branch,
                'type' => 'distribute',
                'quantity' => $validated['quantity'],
                'destination_clinic' => $destinationName,
                'authorized_by' => $validated['authorized_by'],
                'occurred_on' => $validated['occurred_on'],
            ]);

            Audit::record(AuditLog::INVENTORY_TRANSFER_SENT, $source, [
                'transfer_id' => $transfer->id,
                'quantity' => $validated['quantity'],
                'batches' => $breakdown,
                'from_clinic_id' => $source->clinic_id,
                'to_clinic_id' => $destinationId,
                'authorized_by' => ['user_id' => auth()->id(), 'name' => $validated['authorized_by']],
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

        DB::transaction(function () use ($transfer) {
            $transfer = InventoryTransfer::lockForUpdate()->findOrFail($transfer->id);
            $destination = InventoryItem::withoutGlobalScope(\App\Models\Scopes\ClinicScope::class)
                ->findOrFail($transfer->destination_item_id);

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
                'received_by' => auth()->user()?->name ?? 'Staff',
                'received_at' => now(),
            ]);

            $after = $destination->refresh()->quantity;

            Audit::record(AuditLog::INVENTORY_TRANSFER_RECEIVED, $destination, [
                'transfer_id' => $transfer->id,
                'quantity' => $transfer->quantity,
                'from_clinic_id' => $transfer->source_clinic_id,
                'to_clinic_id' => $transfer->destination_clinic_id,
                'received_by' => ['user_id' => auth()->id()],
                'balance' => [$before, $after],
            ]);
        });

        return back()->with('success', 'Transfer confirmed. Stock added to this branch.');
    }

    private function itemCodeRule(?int $clinicId, ?int $ignoreId = null): \Illuminate\Validation\Rules\Unique
    {
        return Rule::unique('inventory_items', 'item_code')
            ->ignore($ignoreId)
            ->where(fn ($query) => $clinicId === null
                ? $query->whereNull('clinic_id')
                : $query->where('clinic_id', $clinicId));
    }

    private function validateItem(Request $request): array
    {
        return $request->validate([
            'item_code' => ['required', 'string', 'max:50', $this->itemCodeRule($this->currentClinicId())],
            'category' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'unit' => 'nullable|string|max:50',
            'beginning_balance' => 'required|integer|min:0',
            'critical_threshold' => 'required|integer|min:0',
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
                    'name' => $item->name,
                    'category' => $item->category,
                    'clinic_branch' => $item->clinic?->name,
                    'unit' => $item->unit,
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

    private function transactionHistory(string $type)
    {
        $clinicId = $this->currentClinicId();

        return InventoryTransaction::with('item')
            ->where('type', $type)
            ->when($clinicId !== null, fn ($query) => $query->where('clinic_id', $clinicId))
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (InventoryTransaction $transaction) => [
                'id' => $transaction->id,
                'item_name' => $transaction->item->name ?? 'Unknown item',
                'quantity' => $transaction->quantity,
                'batch_number' => $transaction->batch_number,
                'expiry_date' => $transaction->expiry_date?->toDateString(),
                'supplier_name' => $transaction->supplier_name,
                'destination_clinic' => $transaction->destination_clinic,
                'authorized_by' => $transaction->authorized_by,
                'occurred_on' => $transaction->occurred_on?->toDateString(),
            ])
            ->values();
    }
}
