<script setup lang="ts">
import FilterMultiSelect from '@/Components/Analytics/FilterMultiSelect.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import CsvImportPanel from '@/Components/CsvImportPanel.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import ItemRecordRow from '@/Components/Inventory/ItemRecordRow.vue';
import StockLevelBar from '@/Components/Inventory/StockLevelBar.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import SideSheet from '@/Components/SideSheet.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextInput from '@/Components/TextInput.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { statusTone } from '@/statusTones';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { unitOptions } from '@/constants/inventoryUnits';
import { statusFromQuery } from '@/inventoryStatusPreset';
import { computed, ref } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type NearestBatch = {
    batch_number: string | null;
    expiry_date: string | null;
    quantity_remaining: number;
};

type Item = {
    id: number;
    item_code: string | null;
    catalog_id: number | null;
    clinic_id: number | null;
    clinic_branch: string | null;
    name: string;
    category: string;
    unit: string | null;
    description: string | null;
    beginning_balance: number;
    quantity: number;
    critical_threshold: number;
    expiry_date: string | null;
    status: 'in_stock' | 'low_stock' | 'critical' | 'out_of_stock';
    batch_count: number;
    nearest_batch: NearestBatch | null;
};

type BranchOption = { id: number | null; name: string };

type Batch = {
    id: number;
    batch_number: string | null;
    expiry_date: string | null;
    quantity_received: number;
    quantity_remaining: number;
    supplier_name: string | null;
    received_on: string | null;
};

type CatalogProduct = {
    id: number;
    name: string;
    item_code: string | null;
    category: string;
    unit: string | null;
    description: string | null;
    stocked_clinic_ids: number[];
};

const props = defineProps<{
    items: Item[];
    catalog: CatalogProduct[];
    currentClinicId: number | null;
    branches: BranchOption[];
    clinicOptions: { id: number; name: string }[];
}>();

const isGlobal = computed(
    () => (page.props.auth.staff?.clinic_branch ?? null) === null,
);

// Branch the new row will belong to: the staff member's own branch, or the
// branch picked in the form for director/super admin.
const addTargetClinicId = computed(() =>
    isGlobal.value ? addForm.clinic_id : props.currentClinicId,
);

// Products the target branch already stocks can't be added twice; hide them.
// The item code is shared by every branch once a product has one.
const addCodeLocked = computed(
    () =>
        addForm.catalog_id !== null &&
        !!props.catalog.find((entry) => entry.id === addForm.catalog_id)
            ?.item_code,
);

const availableCatalog = computed(() =>
    props.catalog.filter(
        (entry) =>
            addTargetClinicId.value === null ||
            !entry.stocked_clinic_ids.includes(addTargetClinicId.value),
    ),
);

function pickCatalogProduct(catalogId: number | null) {
    addForm.catalog_id = catalogId;

    if (catalogId === null) {
        addForm.item_code = '';
        addForm.name = '';
        addForm.category = 'Medicine';
        addForm.unit = '';
        addForm.description = '';
        return;
    }

    const match = props.catalog.find((entry) => entry.id === catalogId);
    if (!match) return;
    addForm.item_code = match.item_code ?? '';
    addForm.name = match.name;
    addForm.category = match.category;
    addForm.unit = match.unit ?? '';
    addForm.description = match.description ?? '';
}

const categories = [
    'All',
    'Medicine',
    'Dental Supply',
    'First Aid',
    'Equipment',
    'PPE',
];
const statuses = [
    'All',
    'In Stock or Low Stock',
    'Low Stock',
    'Critical',
    'Critical or Out of Stock',
    'Out of Stock',
];

const search = ref('');
const categoryFilter = ref('All');
// A dashboard card can link here with ?status=... (see inventoryStatusPreset).
const statusFilter = ref(statusFromQuery(window.location.search));
const branchFilter = ref<number | null | 'All'>('All');
const viewMode = ref<'branch' | 'item'>('branch');

const filteredItems = computed(() => {
    return props.items.filter((item) => {
        const matchesSearch =
            !search.value ||
            item.name.toLowerCase().includes(search.value.toLowerCase()) ||
            (item.item_code ?? '')
                .toLowerCase()
                .includes(search.value.toLowerCase());

        const matchesCategory =
            categoryFilter.value === 'All' ||
            item.category === categoryFilter.value;

        const matchesStatus =
            statusFilter.value === 'All' ||
            (statusFilter.value === 'In Stock or Low Stock' &&
                (item.status === 'in_stock' || item.status === 'low_stock')) ||
            (statusFilter.value === 'Low Stock' && item.status === 'low_stock') ||
            (statusFilter.value === 'Critical' && item.status === 'critical') ||
            (statusFilter.value === 'Critical or Out of Stock' &&
                (item.status === 'critical' ||
                    item.status === 'out_of_stock')) ||
            (statusFilter.value === 'Out of Stock' &&
                item.status === 'out_of_stock');

        const matchesBranch =
            branchFilter.value === 'All' || item.clinic_id === branchFilter.value;

        return matchesSearch && matchesCategory && matchesStatus && matchesBranch;
    });
});

type ItemGroup = {
    key: string;
    name: string;
    category: string;
    unit: string | null;
    total: number;
    rows: Item[];
};

const groupedItems = computed<ItemGroup[]>(() => {
    const groups = new Map<string, ItemGroup>();

    for (const item of filteredItems.value) {
        // Catalogued items group by catalog_id (the real product identity);
        // an item without one yet (pre-back-fill) falls back to the Stage 1
        // name/category/unit match.
        const key =
            item.catalog_id !== null
                ? `catalog:${item.catalog_id}`
                : [
                      item.name.trim().toLowerCase(),
                      item.category.trim().toLowerCase(),
                      (item.unit ?? '').trim().toLowerCase(),
                  ].join('|');

        const existing = groups.get(key);
        if (existing) {
            existing.total += item.quantity;
            existing.rows.push(item);
        } else {
            groups.set(key, {
                key,
                name: item.name,
                category: item.category,
                unit: item.unit,
                total: item.quantity,
                rows: [item],
            });
        }
    }

    return [...groups.values()];
});

const expandedGroups = ref<Set<string>>(new Set());

function toggleGroup(key: string) {
    if (expandedGroups.value.has(key)) {
        expandedGroups.value.delete(key);
    } else {
        expandedGroups.value.add(key);
    }
}

function statusLabel(status: string) {
    return (
        {
            in_stock: 'In Stock',
            low_stock: 'Low Stock',
            critical: 'Critical',
            out_of_stock: 'Out of Stock',
        }[status] ?? status
    );
}

function percentage(item: Item) {
    if (!item.beginning_balance) return 0;
    return Math.min(
        100,
        Math.round((item.quantity / item.beginning_balance) * 100),
    );
}

const showAddModal = ref(false);
const showEditModal = ref(false);
const showImportModal = ref(false);
const importClinicId = ref<number | null>(null);
const editingItem = ref<Item | null>(null);

type ImportResult = {
    created: number;
    skipped: number;
    errors: { row: number; errors: string[] }[];
};

const page = usePage();
const importResult = computed(
    () => (page.props as { importResult?: ImportResult }).importResult ?? null,
);

const addForm = useForm({
    catalog_id: null as number | null,
    item_code: '',
    category: 'Medicine',
    name: '',
    unit: '',
    description: '',
    clinic_id: null as number | null,
    beginning_balance: 0,
    critical_threshold: 0,
});

const editForm = useForm({
    item_code: '',
    category: '',
    name: '',
    unit: '',
    description: '',
    clinic_id: null as number | null,
    beginning_balance: 0,
    critical_threshold: 0,
});

// Director/super admin may edit product-level fields on a catalogued item
// (it cascades to every branch sharing that product); anyone may still edit
// an item that has no catalog_id yet (pre-back-fill, nothing to cascade to).
const canEditProductFields = computed(
    () => isGlobal.value || editingItem.value?.catalog_id == null,
);

function openAdd() {
    addForm.reset();
    showAddModal.value = true;
}

function submitAdd() {
    addForm.post(route('inventory.items.store'), {
        onSuccess: () => {
            showAddModal.value = false;
            addForm.reset();
        },
    });
}

function openEdit(item: Item) {
    editingItem.value = item;
    editForm.item_code = item.item_code ?? '';
    editForm.category = item.category;
    editForm.name = item.name;
    editForm.unit = item.unit ?? '';
    editForm.description = item.description ?? '';
    editForm.clinic_id = item.clinic_id;
    editForm.beginning_balance = item.beginning_balance;
    editForm.critical_threshold = item.critical_threshold;
    showEditModal.value = true;
}

function submitEdit() {
    if (!editingItem.value) return;
    editForm.patch(route('inventory.items.update', editingItem.value.id), {
        onSuccess: () => {
            showEditModal.value = false;
            editingItem.value = null;
        },
    });
}

const confirmingDeleteItem = ref<Item | null>(null);
const deletingItem = ref(false);

function startDestroyItem(item: Item) {
    confirmingDeleteItem.value = item;
}

function cancelDestroyItem() {
    if (deletingItem.value) return;
    confirmingDeleteItem.value = null;
}

function destroyItem() {
    if (!confirmingDeleteItem.value) return;
    deletingItem.value = true;
    router.delete(
        route('inventory.items.destroy', confirmingDeleteItem.value.id),
        {
            preserveScroll: true,
            onFinish: () => {
                deletingItem.value = false;
                confirmingDeleteItem.value = null;
            },
        },
    );
}

const batchesByItemId = ref<Record<number, Batch[]>>({});
const loadingBatches = ref(false);

const showViewModal = ref(false);
const viewingItem = ref<Item | null>(null);

async function openView(item: Item) {
    viewingItem.value = item;
    showViewModal.value = true;

    if (!batchesByItemId.value[item.id]) {
        loadingBatches.value = true;
        try {
            const response = await fetch(
                route('inventory.items.batches', item.id),
            );
            batchesByItemId.value[item.id] = await response.json();
        } finally {
            loadingBatches.value = false;
        }
    }
}
</script>

<template>
    <Head title="Items Record" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-bold tracking-tight text-ink sm:text-[28px]"
        >
            Items Record
        </h1>
    </LayoutTeleport>

    <LayoutTeleport to="#layout-topbar-extra">
        <div class="flex items-center gap-2">
            <SecondaryButton @click="showImportModal = true">
                <AppIcon name="inbox-arrow-down" class="mr-1.5 h-4 w-4" />
                Import CSV
            </SecondaryButton>
            <PrimaryButton @click="openAdd">
                <AppIcon name="box" class="mr-1.5 h-4 w-4" />
                Add New Item
            </PrimaryButton>
        </div>
    </LayoutTeleport>

    <Modal
        :show="showImportModal"
        max-width="lg"
        @close="showImportModal = false"
    >
        <div class="p-6">
            <h2 class="mb-1 text-lg font-medium text-slate-900">
                Import Items from CSV
            </h2>
            <p class="mb-4 text-sm text-slate-500">
                Required columns: item_code, category, name, beginning_balance,
                critical_threshold. Optional: unit, description. Products that
                already exist in the catalog are reused, and rows for a product
                the branch already has, or with an item code that branch already
                uses, are skipped and reported.
            </p>
            <div v-if="isGlobal" class="mb-4">
                <InputLabel for="import-branch" value="Import into branch *" />
                <select
                    id="import-branch"
                    v-model="importClinicId"
                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                >
                    <option :value="null" disabled>Select a branch</option>
                    <option v-for="c in clinicOptions" :key="c.id" :value="c.id">
                        {{ c.name }}
                    </option>
                </select>
            </div>
            <CsvImportPanel
                submit-route="inventory.items.import"
                :extra-data="isGlobal ? { clinic_id: importClinicId } : undefined"
                :template-url="route('inventory.items.import.template')"
                :result="importResult"
            />
        </div>
    </Modal>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <p class="mb-4 text-sm text-slate-500">
                Masterlist of all clinic supplies
            </p>

            <div
                class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between"
            >
                <div class="w-full lg:max-w-sm">
                    <label
                        for="items-search"
                        class="mb-1 block text-xs font-medium text-slate-700"
                        >Search items</label
                    >
                    <div class="relative">
                        <AppIcon
                            name="magnifying-glass"
                            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600"
                        />
                        <input
                            id="items-search"
                            v-model="search"
                            type="text"
                            placeholder="Item name or code"
                            class="h-11 w-full rounded-lg border-field pl-9 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        />
                    </div>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <div v-if="isGlobal">
                        <label
                            for="items-branch-filter"
                            class="mb-1 block text-xs font-medium text-slate-700"
                            >Branch</label
                        >
                        <select
                            id="items-branch-filter"
                            v-model="branchFilter"
                            class="h-11 rounded-lg border-field text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="All">All Branches</option>
                            <option
                                v-for="b in branches.filter((b) => b.id !== null)"
                                :key="b.name"
                                :value="b.id"
                            >
                                {{ b.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="items-category-filter"
                            class="mb-1 block text-xs font-medium text-slate-700"
                            >Category</label
                        >
                        <select
                            id="items-category-filter"
                            v-model="categoryFilter"
                            class="h-11 rounded-lg border-field text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option v-for="c in categories" :key="c" :value="c">
                                {{ c }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="items-status-filter"
                            class="mb-1 block text-xs font-medium text-slate-700"
                            >Status</label
                        >
                        <select
                            id="items-status-filter"
                            v-model="statusFilter"
                            class="h-11 rounded-lg border-field text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option v-for="s in statuses" :key="s" :value="s">
                                {{ s }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="isGlobal"
                        role="group"
                        aria-label="Group items by"
                        class="flex overflow-hidden rounded-lg border border-field text-sm"
                    >
                        <button
                            type="button"
                            class="min-h-11 px-4 font-medium"
                            :class="
                                viewMode === 'branch'
                                    ? 'bg-brand-700 text-white'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            :aria-pressed="viewMode === 'branch'"
                            @click="viewMode = 'branch'"
                        >
                            By branch
                        </button>
                        <button
                            type="button"
                            class="min-h-11 px-4 font-medium"
                            :class="
                                viewMode === 'item'
                                    ? 'bg-brand-700 text-white'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            :aria-pressed="viewMode === 'item'"
                            @click="viewMode = 'item'"
                        >
                            By item
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="isGlobal && viewMode === 'item'" class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-600"
                        >
                            <th class="py-2 pr-4">Item Name</th>
                            <th class="py-2 pr-4">Category</th>
                            <th class="py-2 pr-4">Total Across Branches</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="group in groupedItems" :key="group.key">
                            <tr
                                class="cursor-pointer border-b border-slate-50 hover:bg-slate-50"
                                @click="toggleGroup(group.key)"
                            >
                                <td class="py-3 pr-4">
                                    <p class="font-medium text-slate-800">
                                        {{ group.name }}
                                    </p>
                                    <p class="text-xs text-slate-600">
                                        {{ group.unit }}
                                    </p>
                                </td>
                                <td class="py-3 pr-4">
                                    <span
                                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600"
                                        >{{ group.category }}</span
                                    >
                                </td>
                                <td class="py-3 pr-4 font-semibold text-slate-800">
                                    {{ group.total }} total
                                </td>
                            </tr>
                            <tr v-if="expandedGroups.has(group.key)">
                                <td colspan="3" class="bg-slate-50 px-4 py-3">
                                    <ul class="flex flex-wrap gap-2 text-xs text-slate-600">
                                        <li
                                            v-for="row in group.rows"
                                            :key="row.id"
                                            class="rounded-full bg-white px-2.5 py-1 shadow-sm"
                                        >
                                            {{ row.clinic_branch ?? 'Shared' }}: {{ row.quantity }}
                                        </li>
                                    </ul>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!groupedItems.length">
                            <td colspan="3" class="py-6 text-center text-sm text-slate-500">
                                No items match your filters.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <template v-else>
            <div class="hidden overflow-x-auto xl:block">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-600"
                        >
                            <th class="py-2 pr-4">Item Code</th>
                            <th
                                class="sticky left-0 z-10 bg-white py-2 pr-4"
                            >
                                Item Name
                            </th>
                            <th class="py-2 pr-4">Category</th>
                            <th v-if="isGlobal" class="py-2 pr-4">Branch</th>
                            <th class="hidden py-2 pr-4 2xl:table-cell">
                                Beginning Balance
                            </th>
                            <th class="py-2 pr-4">Current Balance</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 pr-4">Expiry Date</th>
                            <th
                                class="sticky right-0 z-10 bg-white py-2 pl-2"
                            >
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="item in filteredItems" :key="item.id">
                            <tr
                                class="group cursor-pointer border-b border-slate-100 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600"
                                tabindex="0"
                                @click="openView(item)"
                                @keydown.enter.self="openView(item)"
                                @keydown.space.self.prevent="openView(item)"
                            >
                                <td
                                    class="py-3 pr-4 font-mono text-xs text-slate-600"
                                >
                                    {{ item.item_code }}
                                </td>
                                <td
                                    class="sticky left-0 z-10 bg-white py-3 pr-4 group-hover:bg-slate-50"
                                >
                                    <p class="font-medium text-slate-900">
                                        {{ item.name }}
                                    </p>
                                    <p class="text-xs text-slate-600">
                                        {{ item.unit }}
                                    </p>
                                    <p class="text-xs text-slate-600 2xl:hidden">
                                        Beginning balance:
                                        {{ item.beginning_balance }}
                                    </p>
                                </td>
                                <td class="py-3 pr-4">
                                    <span
                                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600"
                                        >{{ item.category }}</span
                                    >
                                </td>
                                <td
                                    v-if="isGlobal"
                                    class="py-3 pr-4 text-slate-600"
                                >
                                    {{ item.clinic_branch ?? 'Shared' }}
                                </td>
                                <td
                                    class="hidden py-3 pr-4 text-slate-700 2xl:table-cell"
                                >
                                    {{ item.beginning_balance }}
                                </td>
                                <td class="py-3 pr-4">
                                    <p class="font-semibold text-slate-900">
                                        {{ item.quantity }}
                                    </p>
                                    <div
                                        class="mt-1 h-1.5 w-24 rounded-full bg-slate-200"
                                        aria-hidden="true"
                                    >
                                        <div
                                            class="h-1.5 rounded-full"
                                            :class="
                                                item.status === 'in_stock'
                                                    ? 'bg-emerald-500'
                                                    : item.status ===
                                                        'low_stock'
                                                      ? 'bg-amber-500'
                                                      : 'bg-red-500'
                                            "
                                            :style="{
                                                width: `${percentage(item)}%`,
                                            }"
                                        />
                                    </div>
                                </td>
                                <td class="py-3 pr-4">
                                    <StatusBadge
                                        :tone="statusTone(item.status)"
                                        >{{
                                            statusLabel(item.status)
                                        }}</StatusBadge
                                    >
                                </td>
                                <td class="py-3 pr-4 text-slate-700">
                                    <span>{{
                                        item.nearest_batch?.expiry_date ?? 'N/A'
                                    }}</span>
                                    <span
                                        v-if="item.batch_count > 1"
                                        class="ml-1 rounded-full bg-slate-100 px-1.5 py-0.5 text-xs font-semibold text-slate-700"
                                    >
                                        +{{ item.batch_count - 1 }} more
                                    </span>
                                </td>
                                <td
                                    class="sticky right-0 z-10 bg-white py-3 pl-2 group-hover:bg-slate-50"
                                >
                                    <div class="flex items-center gap-1">
                                        <button
                                            type="button"
                                            class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 hover:text-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
                                            title="History"
                                            :aria-label="`View history of ${item.name}`"
                                            @click.stop="router.visit(route('inventory.items.history', item.id))"
                                        >
                                            <AppIcon
                                                name="document"
                                                class="h-5 w-5"
                                            />
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 hover:text-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
                                            :aria-label="`Edit ${item.name}`"
                                            @click.stop="openEdit(item)"
                                        >
                                            <AppIcon
                                                name="pencil"
                                                class="h-5 w-5"
                                            />
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-red-50 hover:text-red-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700"
                                            :aria-label="`Delete ${item.name}`"
                                            @click.stop="startDestroyItem(item)"
                                        >
                                            <AppIcon
                                                name="x-circle"
                                                class="h-5 w-5"
                                            />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!filteredItems.length">
                            <td
                                :colspan="isGlobal ? 9 : 8"
                                class="py-6 text-center text-sm text-slate-500"
                            >
                                No items match your filters.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <ul class="space-y-2 xl:hidden">
                <ItemRecordRow
                    v-for="item in filteredItems"
                    :key="item.id"
                    :name="item.name"
                    :code="item.item_code"
                    :category="item.category"
                    :unit="item.unit"
                    :branch="isGlobal ? (item.clinic_branch ?? 'Shared') : null"
                    :status-label="statusLabel(item.status)"
                    :status-tone="statusTone(item.status)"
                    :quantity="item.quantity"
                    :beginning-balance="item.beginning_balance"
                    :percent="percentage(item)"
                    :expiry="item.nearest_batch?.expiry_date ?? null"
                    :extra-batches="item.batch_count - 1"
                    @click="openView(item)"
                    @keydown.enter.self="openView(item)"
                    @keydown.space.self.prevent="openView(item)"
                >
                    <template #actions>
                        <button
                            type="button"
                            class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 hover:text-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
                            title="History"
                            :aria-label="`View history of ${item.name}`"
                            @click.stop="router.visit(route('inventory.items.history', item.id))"
                        >
                            <AppIcon name="document" class="h-5 w-5" />
                        </button>
                        <button
                            type="button"
                            class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 hover:text-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
                            :aria-label="`Edit ${item.name}`"
                            @click.stop="openEdit(item)"
                        >
                            <AppIcon name="pencil" class="h-5 w-5" />
                        </button>
                        <button
                            type="button"
                            class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-red-50 hover:text-red-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700"
                            :aria-label="`Delete ${item.name}`"
                            @click.stop="startDestroyItem(item)"
                        >
                            <AppIcon name="x-circle" class="h-5 w-5" />
                        </button>
                    </template>
                </ItemRecordRow>
                <li
                    v-if="!filteredItems.length"
                    class="py-6 text-center text-sm text-slate-600"
                >
                    No items match your filters.
                </li>
            </ul>
            </template>

            <p class="mt-4 text-xs text-slate-600">
                Showing {{ filteredItems.length }} of {{ items.length }} items
            </p>
        </div>
    </div>

    <Modal :show="showAddModal" max-width="lg" @close="showAddModal = false">
        <div class="bg-brand-700 px-6 py-4 text-white">
            <h2 class="text-lg font-semibold">Add New Item</h2>
        </div>
        <form class="space-y-4 p-6" @submit.prevent="submitAdd">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <InputLabel
                        for="add-catalog-product"
                        value="Product (from the catalog)"
                    />
                    <select
                        id="add-catalog-product"
                        v-model="addForm.catalog_id"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        @change="pickCatalogProduct(addForm.catalog_id)"
                    >
                        <option :value="null">New product</option>
                        <option
                            v-for="entry in availableCatalog"
                            :key="entry.id"
                            :value="entry.id"
                        >
                            {{ entry.name }} ({{ entry.category }})
                        </option>
                    </select>
                    <p class="mt-1 text-xs text-slate-500">
                        Only products this branch doesn't have yet are listed.
                        Picking one adds it to this branch at zero stock;
                        stock arrives by transfer from ST. Choosing "New
                        product" adds it to the catalog for every branch to
                        reuse.
                    </p>
                    <InputError
                        class="mt-1"
                        :message="addForm.errors.catalog_id"
                    />
                </div>
                <div>
                    <InputLabel for="add-item-code" value="Item Code *" />
                    <TextInput
                        id="add-item-code"
                        v-model="addForm.item_code"
                        :disabled="addCodeLocked"
                        class="mt-1 block w-full"
                    />
                    <InputError
                        class="mt-1"
                        :message="addForm.errors.item_code"
                    />
                </div>
                <div>
                    <InputLabel for="add-category" value="Category *" />
                    <select
                        id="add-category"
                        v-model="addForm.category"
                        :disabled="addForm.catalog_id !== null"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600 disabled:bg-slate-50 disabled:text-slate-500"
                    >
                        <option>Medicine</option>
                        <option>Dental Supply</option>
                        <option>First Aid</option>
                        <option>Equipment</option>
                        <option>PPE</option>
                    </select>
                    <InputError
                        class="mt-1"
                        :message="addForm.errors.category"
                    />
                </div>
            </div>
            <div>
                <InputLabel for="add-item-name" value="Item Name *" />
                <TextInput
                    id="add-item-name"
                    v-model="addForm.name"
                    :disabled="addForm.catalog_id !== null"
                    class="mt-1 block w-full disabled:bg-slate-50 disabled:text-slate-500"
                />
                <InputError class="mt-1" :message="addForm.errors.name" />
            </div>
            <div>
                <InputLabel for="add-unit" value="Unit" />
                <FilterMultiSelect
                    class="mt-1"
                    label="Unit"
                    field-id="add-unit"
                    mode="single"
                    search="always"
                    :options="unitOptions(addForm.unit)"
                    :model-value="addForm.unit ? [addForm.unit] : []"
                    :disabled="addForm.catalog_id !== null"
                    @update:model-value="addForm.unit = String($event[0] ?? '')"
                />
            </div>
            <div>
                <InputLabel for="add-description" value="Description" />
                <TextInput
                    id="add-description"
                    v-model="addForm.description"
                    :disabled="addForm.catalog_id !== null"
                    class="mt-1 block w-full disabled:bg-slate-50 disabled:text-slate-500"
                />
            </div>
            <div v-if="isGlobal">
                <InputLabel for="add-clinic" value="Branch *" />
                <select
                    id="add-clinic"
                    v-model="addForm.clinic_id"
                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                >
                    <option :value="null" disabled>Choose a branch</option>
                    <option v-for="c in clinicOptions" :key="c.id" :value="c.id">
                        {{ c.name }}
                    </option>
                </select>
                <InputError class="mt-1" :message="addForm.errors.clinic_id" />
            </div>
            <p class="text-xs text-slate-500">
                Stock quantity and expiry are tracked per batch — add initial
                stock via Receive Stocks after creating this item.
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel
                        for="add-beginning-balance"
                        value="Beginning Balance"
                    />
                    <input
                        id="add-beginning-balance"
                        v-model.number="addForm.beginning_balance"
                        type="number"
                        min="0"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    />
                    <InputError
                        class="mt-1"
                        :message="addForm.errors.beginning_balance"
                    />
                </div>
                <div>
                    <InputLabel
                        for="add-critical-threshold"
                        value="Critical Threshold"
                    />
                    <input
                        id="add-critical-threshold"
                        v-model.number="addForm.critical_threshold"
                        type="number"
                        min="0"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    />
                    <InputError
                        class="mt-1"
                        :message="addForm.errors.critical_threshold"
                    />
                </div>
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button
                    type="button"
                    class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    @click="showAddModal = false"
                >
                    Cancel
                </button>
                <PrimaryButton :disabled="addForm.processing"
                    >Save Item</PrimaryButton
                >
            </div>
        </form>
    </Modal>

    <Modal :show="showEditModal" max-width="lg" @close="showEditModal = false">
        <div class="bg-brand-700 px-6 py-4 text-white">
            <h2 class="text-lg font-semibold">Edit Item</h2>
        </div>
        <form class="space-y-4 p-6" @submit.prevent="submitEdit">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="edit-item-code" value="Item Code *" />
                    <TextInput
                        id="edit-item-code"
                        v-model="editForm.item_code"
                        :disabled="!canEditProductFields"
                        class="mt-1 block w-full"
                    />
                    <InputError
                        class="mt-1"
                        :message="editForm.errors.item_code"
                    />
                </div>
                <div>
                    <InputLabel for="edit-category" value="Category *" />
                    <select
                        id="edit-category"
                        v-model="editForm.category"
                        :disabled="!canEditProductFields"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600 disabled:bg-slate-50 disabled:text-slate-500"
                    >
                        <option>Medicine</option>
                        <option>Dental Supply</option>
                        <option>First Aid</option>
                        <option>Equipment</option>
                        <option>PPE</option>
                    </select>
                    <InputError
                        class="mt-1"
                        :message="editForm.errors.category"
                    />
                </div>
            </div>
            <div>
                <InputLabel for="edit-item-name" value="Item Name *" />
                <TextInput
                    id="edit-item-name"
                    v-model="editForm.name"
                    :disabled="!canEditProductFields"
                    class="mt-1 block w-full disabled:bg-slate-50 disabled:text-slate-500"
                />
                <InputError class="mt-1" :message="editForm.errors.name" />
            </div>
            <div>
                <InputLabel for="edit-unit" value="Unit" />
                <FilterMultiSelect
                    class="mt-1"
                    label="Unit"
                    field-id="edit-unit"
                    mode="single"
                    search="always"
                    :options="unitOptions(editForm.unit)"
                    :model-value="editForm.unit ? [editForm.unit] : []"
                    :disabled="!canEditProductFields"
                    @update:model-value="
                        editForm.unit = String($event[0] ?? '')
                    "
                />
            </div>
            <div>
                <InputLabel for="edit-description" value="Description" />
                <TextInput
                    id="edit-description"
                    v-model="editForm.description"
                    :disabled="!canEditProductFields"
                    class="mt-1 block w-full disabled:bg-slate-50 disabled:text-slate-500"
                />
            </div>
            <p
                v-if="!canEditProductFields"
                class="text-xs text-slate-500"
            >
                Product details are shared with every branch carrying this
                item. Only a director or super admin can change them.
            </p>
            <div v-if="isGlobal">
                <InputLabel for="edit-clinic" value="Branch *" />
                <select
                    id="edit-clinic"
                    v-model="editForm.clinic_id"
                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                >
                    <option :value="null" disabled>Choose a branch</option>
                    <option v-for="c in clinicOptions" :key="c.id" :value="c.id">
                        {{ c.name }}
                    </option>
                </select>
                <InputError class="mt-1" :message="editForm.errors.clinic_id" />
            </div>
            <p class="text-xs text-slate-500">
                Current Balance ({{ editingItem?.quantity }}) and Expiry Date
                are derived from this item's batches — use Receive Stocks or
                Distribute Items to change them.
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel
                        for="edit-beginning-balance"
                        value="Beginning Balance"
                    />
                    <input
                        id="edit-beginning-balance"
                        v-model.number="editForm.beginning_balance"
                        type="number"
                        min="0"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    />
                </div>
                <div>
                    <InputLabel
                        for="edit-critical-threshold"
                        value="Critical Threshold"
                    />
                    <input
                        id="edit-critical-threshold"
                        v-model.number="editForm.critical_threshold"
                        type="number"
                        min="0"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    />
                </div>
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button
                    type="button"
                    class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    @click="showEditModal = false"
                >
                    Cancel
                </button>
                <PrimaryButton :disabled="editForm.processing"
                    >Save Changes</PrimaryButton
                >
            </div>
        </form>
    </Modal>

    <SideSheet
        :show="showViewModal"
        aria-labelledby="item-sheet-title"
        @close="showViewModal = false"
    >
        <div v-if="viewingItem" class="flex min-h-full flex-col">
            <header
                class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-4"
            >
                <div class="min-w-0">
                    <h2
                        id="item-sheet-title"
                        class="text-xl font-semibold text-ink"
                    >
                        {{ viewingItem.name }}
                    </h2>
                    <p
                        class="mt-2 flex flex-wrap items-center gap-2 text-sm text-slate-700"
                    >
                        <span class="font-mono">{{ viewingItem.item_code }}</span>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                            >{{ viewingItem.category }}</span
                        >
                        <StatusBadge :tone="statusTone(viewingItem.status)">{{
                            statusLabel(viewingItem.status)
                        }}</StatusBadge>
                    </p>
                </div>
                <button
                    type="button"
                    autofocus
                    aria-label="Close item details"
                    class="-mr-2 inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
                    @click="showViewModal = false"
                >
                    <AppIcon name="x-mark" class="h-6 w-6" />
                </button>
            </header>

            <div class="flex-1 space-y-6 px-6 py-5">
                <section>
                    <p class="text-sm font-medium text-slate-700">
                        Current balance
                    </p>
                    <p class="mt-1 flex items-baseline gap-2">
                        <span
                            class="text-4xl font-semibold tabular-nums text-ink"
                            >{{ viewingItem.quantity }}</span
                        >
                        <span class="text-base text-slate-700">{{
                            viewingItem.unit ?? 'units'
                        }}</span>
                    </p>
                    <StockLevelBar
                        class="mt-3"
                        size="md"
                        :percent="percentage(viewingItem)"
                        :tone="statusTone(viewingItem.status)"
                        label="Current stock as a share of beginning balance"
                    />
                    <p class="mt-2 text-sm text-slate-700">
                        {{ percentage(viewingItem) }}% of beginning balance
                        · Critical threshold
                        {{ viewingItem.critical_threshold }}
                    </p>
                </section>

                <dl class="grid grid-cols-3 gap-4 border-t border-slate-100 pt-5">
                    <div>
                        <dt class="text-xs font-medium text-slate-700">
                            Beginning balance
                        </dt>
                        <dd class="mt-1 text-sm text-ink">
                            {{ viewingItem.beginning_balance }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-slate-700">Unit</dt>
                        <dd class="mt-1 text-sm text-ink">
                            {{ viewingItem.unit ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-slate-700">Branch</dt>
                        <dd class="mt-1 text-sm text-ink">
                            {{ viewingItem.clinic_branch ?? 'Shared' }}
                        </dd>
                    </div>
                </dl>

                <section class="border-t border-slate-100 pt-5">
                    <h3 class="mb-2 text-sm font-semibold text-ink">Batches</h3>
                    <p
                        v-if="loadingBatches && !batchesByItemId[viewingItem.id]"
                        class="text-sm text-slate-700"
                    >
                        Loading batches...
                    </p>
                    <div
                        v-else-if="batchesByItemId[viewingItem.id]?.length"
                        class="overflow-x-auto"
                    >
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b border-slate-200 text-xs font-medium text-slate-700"
                                >
                                    <th class="py-2 pr-3">Expiry</th>
                                    <th class="py-2 pr-3">Batch</th>
                                    <th class="py-2 pr-3">Remaining</th>
                                    <th class="py-2 pr-3">Received</th>
                                    <th class="py-2 pr-3">Supplier</th>
                                    <th class="py-2">Received on</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="batch in batchesByItemId[viewingItem.id]"
                                    :key="batch.id"
                                    class="border-b border-slate-100 align-top text-slate-800"
                                >
                                    <td class="py-2 pr-3">
                                        <span class="whitespace-nowrap">{{
                                            batch.expiry_date ?? 'No expiry'
                                        }}</span>
                                        <span
                                            v-if="
                                                batch.expiry_date &&
                                                batch.expiry_date <
                                                    new Date().toLocaleDateString(
                                                        'en-CA',
                                                    )
                                            "
                                            class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800"
                                            >Expired</span
                                        >
                                    </td>
                                    <td class="py-2 pr-3 font-mono text-xs">
                                        {{ batch.batch_number ?? '—' }}
                                    </td>
                                    <td class="py-2 pr-3 font-semibold">
                                        <span
                                            v-if="batch.quantity_remaining === 0"
                                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700"
                                            >0 left</span
                                        >
                                        <template v-else>{{
                                            batch.quantity_remaining
                                        }}</template>
                                    </td>
                                    <td class="py-2 pr-3">
                                        {{ batch.quantity_received }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        {{ batch.supplier_name ?? '—' }}
                                    </td>
                                    <td class="py-2 whitespace-nowrap">
                                        {{ batch.received_on }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="text-sm text-slate-700">
                        No active batches for this item.
                    </p>
                </section>
            </div>

            <footer
                class="sticky bottom-0 flex flex-wrap justify-end gap-2 border-t border-slate-200 bg-white px-6 py-3"
            >
                <SecondaryButton
                    class="min-h-11"
                    @click="router.visit(route('inventory.items.history', viewingItem.id))"
                >
                    <AppIcon name="document" class="mr-1.5 h-4 w-4" />
                    History
                </SecondaryButton>
                <SecondaryButton class="min-h-11" @click="showViewModal = false">
                    Close
                </SecondaryButton>
                <PrimaryButton
                    class="min-h-11"
                    @click="
                        showViewModal = false;
                        viewingItem && openEdit(viewingItem);
                    "
                >
                    <AppIcon name="pencil" class="mr-1.5 h-4 w-4" />
                    Edit
                </PrimaryButton>
            </footer>
        </div>
    </SideSheet>

    <ConfirmDialog
        :show="confirmingDeleteItem !== null"
        :title="`Delete ${confirmingDeleteItem?.name ?? 'this item'}?`"
        message="This removes it from the inventory masterlist. It will no longer be available to receive, distribute or dispense."
        icon="trash"
        tone="danger"
        confirm-label="Delete item"
        :processing="deletingItem"
        processing-label="Deleting…"
        @confirm="destroyItem"
        @cancel="cancelDestroyItem"
    />
</template>
