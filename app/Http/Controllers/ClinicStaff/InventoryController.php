<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicStaff\ImportCsvFileRequest;
use App\Models\InventoryItem;
use App\Enums\InventoryTransactionType;
use App\Models\InventoryTransaction;
use App\Services\CsvImportService;
use App\Services\InventoryStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function dashboard(): Response
    {
        $branch = $this->currentClinicBranch();
        $items = InventoryItem::forBranch($branch)->get();

        $criticalItems = $items->filter(
            fn (InventoryItem $item) => in_array($item->statusLabel(), ['critical', 'out_of_stock'], true),
        )->values();

        $since = now()->subDays(30);

        $receivedThisMonth = (int) InventoryTransaction::where('type', 'receive')
            ->when($branch !== null, fn ($query) => $query->where('clinic_branch', $branch))
            ->whereMonth('occurred_on', now()->month)
            ->whereYear('occurred_on', now()->year)
            ->sum('quantity');

        $distributedThisMonth = (int) InventoryTransaction::where('type', 'distribute')
            ->when($branch !== null, fn ($query) => $query->where('clinic_branch', $branch))
            ->whereMonth('occurred_on', now()->month)
            ->whereYear('occurred_on', now()->year)
            ->sum('quantity');

        $usedSuppliesTrend = InventoryTransaction::query()
            ->select('inventory_item_id', DB::raw('SUM(quantity) as total'))
            ->where('type', 'distribute')
            ->when($branch !== null, fn ($query) => $query->where('clinic_branch', $branch))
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
            ->when($branch !== null, fn ($query) => $query->where('clinic_branch', $branch))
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
        return Inertia::render('ClinicStaff/Inventory/ItemsRecord', [
            'items' => $this->serializedItems(),
            'importResult' => session('importResult'),
        ]);
    }

    public function itemsStore(Request $request): RedirectResponse
    {
        $validated = $this->validateItem($request);

        InventoryItem::create([
            ...$validated,
            'clinic_branch' => $this->currentClinicBranch(),
            'quantity' => 0,
        ]);

        return back()->with('success', 'Item added to the masterlist.');
    }

    public function itemsUpdate(Request $request, InventoryItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'item_code' => 'required|string|max:50|unique:inventory_items,item_code,' . $item->id,
            'category' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'unit' => 'nullable|string|max:50',
            'beginning_balance' => 'required|integer|min:0',
            'critical_threshold' => 'required|integer|min:0',
        ]);

        $item->update($validated);

        return back()->with('success', 'Item updated.');
    }

    public function itemsDestroy(InventoryItem $item): RedirectResponse
    {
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

    public function receiveIndex(): Response
    {
        return Inertia::render('ClinicStaff/Inventory/ReceiveStocks', [
            'items' => $this->serializedItems(),
            'history' => $this->transactionHistory('receive'),
        ]);
    }

    public function receiveStore(Request $request): RedirectResponse
    {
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
        });

        return back()->with('success', 'Stock received and logged as a new batch.');
    }

    public function distributeIndex(): Response
    {
        return Inertia::render('ClinicStaff/Inventory/DistributeStocks', [
            'items' => $this->serializedItems(),
            'history' => $this->transactionHistory('distribute'),
        ]);
    }

    public function distributeStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'destination_clinic' => 'required|string|in:ST Clinic (Main Branch),SV Clinic,CS Clinic',
            'authorized_by' => 'required|string|max:255',
            'occurred_on' => 'required|date',
            'quantity' => 'required|integer|min:1',
        ]);

        $branch = $this->currentClinicBranch();

        DB::transaction(function () use ($validated, $branch) {
            $item = InventoryItem::findOrFail($validated['inventory_item_id']);

            $this->stock->distribute($item, $validated['quantity']);

            InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'clinic_branch' => $branch,
                'type' => 'distribute',
                'quantity' => $validated['quantity'],
                'destination_clinic' => $validated['destination_clinic'],
                'authorized_by' => $validated['authorized_by'],
                'occurred_on' => $validated['occurred_on'],
            ]);
        });

        return back()->with('success', 'Distribution recorded.');
    }

    private function validateItem(Request $request): array
    {
        return $request->validate([
            'item_code' => 'required|string|max:50|unique:inventory_items,item_code',
            'category' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'unit' => 'nullable|string|max:50',
            'beginning_balance' => 'required|integer|min:0',
            'critical_threshold' => 'required|integer|min:0',
        ]);
    }

    private function serializedItems()
    {
        return InventoryItem::forBranch($this->currentClinicBranch())
            ->with(['batches' => fn ($query) => $query->where('quantity_remaining', '>', 0)])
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
        $branch = $this->currentClinicBranch();

        return InventoryTransaction::with('item')
            ->where('type', $type)
            ->when($branch !== null, fn ($query) => $query->where('clinic_branch', $branch))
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
