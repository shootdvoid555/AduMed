<script setup lang="ts">
import FilterMultiSelect, {
    type MultiOption,
} from '@/Components/Analytics/FilterMultiSelect.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { statusTone } from '@/statusTones';
import { Head, useForm } from '@inertiajs/vue3';
import PaginationBar from '@/Components/Inventory/PaginationBar.vue';
import { HISTORY_PAGE_SIZE, pageCountFor, paginate } from '@/paginate';
import { computed, ref } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type Item = {
    id: number;
    item_code: string | null;
    clinic_branch: string | null;
    name: string;
    unit: string | null;
    quantity: number;
    critical_threshold: number;
    status: 'in_stock' | 'low_stock' | 'critical' | 'out_of_stock';
};

type HistoryRow = {
    id: number;
    item_name: string;
    quantity: number;
    batch_number: string | null;
    expiry_date: string | null;
    supplier_name: string | null;
    occurred_on: string | null;
};

const props = defineProps<{ items: Item[]; history: HistoryRow[] }>();

const form = useForm({
    inventory_item_id: '' as number | '',
    supplier_name: '',
    occurred_on: new Date().toISOString().slice(0, 10),
    quantity: '' as number | '',
    batch_number: '',
    expiry_date: '',
});

const selectedItem = computed(
    () =>
        props.items.find((item) => item.id === form.inventory_item_id) ?? null,
);

const itemOptions = computed<MultiOption[]>(() =>
    props.items.map((item) => ({
        value: item.id,
        label: item.name,
        meta: {
            code: item.item_code ?? undefined,
            branchLabel: item.clinic_branch ?? 'Shared',
            stockLabel: `${item.quantity} ${item.unit ?? ''}`.trim(),
            stockTone: statusTone(item.status),
        },
    })),
);

const pickedItemIds = computed<(string | number)[]>({
    get: () => (form.inventory_item_id === '' ? [] : [form.inventory_item_id]),
    set: (values) => {
        form.inventory_item_id = (values[0] as number) ?? '';
    },
});

const newBalance = computed(() => {
    if (!selectedItem.value || !form.quantity) return null;
    return selectedItem.value.quantity + Number(form.quantity);
});

const historyPage = ref(1);
const historyPageCount = computed(() =>
    pageCountFor(props.history.length, HISTORY_PAGE_SIZE),
);
const pagedHistory = computed(() => paginate(props.history, historyPage.value));

const confirmingReceive = ref(false);

function startSubmit() {
    if (!form.inventory_item_id || !form.quantity) return;
    confirmingReceive.value = true;
}

function submit() {
    form.post(route('inventory.receive.store'), {
        onSuccess: () => {
            form.reset(
                'quantity',
                'batch_number',
                'expiry_date',
                'supplier_name',
            );
            confirmingReceive.value = false;
        },
    });
}
</script>

<template>
    <Head title="Receive Stocks" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-bold tracking-tight text-ink sm:text-[28px]"
        >
            Receive Stocks
        </h1>
    </LayoutTeleport>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <p class="mb-4 text-sm text-slate-600">
            Record incoming supplies from external suppliers. Fields marked *
            are required.
        </p>

        <div class="grid gap-4 lg:grid-cols-3">
            <form
                class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2"
                @submit.prevent="startSubmit"
            >
                <div>
                    <h2
                        class="mb-3 border-b border-slate-100 pb-2 text-sm font-semibold uppercase tracking-wide text-slate-600"
                    >
                        Supplier Information
                    </h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel
                                for="receive-supplier-name"
                                value="Supplier Name *"
                            />
                            <TextInput
                                id="receive-supplier-name"
                                v-model="form.supplier_name"
                                class="mt-1 block w-full"
                            />
                            <InputError
                                class="mt-1"
                                :message="form.errors.supplier_name"
                            />
                        </div>
                        <div>
                            <InputLabel
                                for="receive-date"
                                value="Date Received *"
                            />
                            <input
                                id="receive-date"
                                v-model="form.occurred_on"
                                type="date"
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                            <InputError
                                class="mt-1"
                                :message="form.errors.occurred_on"
                            />
                        </div>
                    </div>
                </div>

                <div>
                    <h2
                        class="mb-3 border-b border-slate-100 pb-2 text-sm font-semibold uppercase tracking-wide text-slate-600"
                    >
                        Item Details
                    </h2>
                    <div class="space-y-4">
                        <div>
                            <InputLabel
                                for="receive-item"
                                value="Select Item *"
                            />
                            <FilterMultiSelect
                                field-id="receive-item"
                                label="Item"
                                mode="single"
                                :options="itemOptions"
                                v-model="pickedItemIds"
                                class="mt-1"
                            />
                            <InputError
                                class="mt-1"
                                :message="form.errors.inventory_item_id"
                            />

                            <div
                                v-if="selectedItem"
                                class="mt-2 rounded-lg bg-slate-50 p-3 text-xs text-slate-600"
                            >
                                <AppIcon
                                    name="box"
                                    class="mr-1 inline-block h-3.5 w-3.5 align-middle"
                                />
                                Current stock:
                                <span class="font-semibold"
                                    >{{ selectedItem.quantity }}
                                    {{ selectedItem.unit }}</span
                                >
                                · Critical threshold:
                                <span class="font-semibold">{{
                                    selectedItem.critical_threshold
                                }}</span>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel
                                    for="receive-quantity"
                                    value="Quantity Received *"
                                />
                                <input
                                    id="receive-quantity"
                                    v-model.number="form.quantity"
                                    type="number"
                                    min="1"
                                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                                />
                                <InputError
                                    class="mt-1"
                                    :message="form.errors.quantity"
                                />
                                <p
                                    v-if="newBalance !== null"
                                    class="mt-1 text-xs font-medium text-emerald-700"
                                >
                                    New balance: {{ newBalance }}
                                    {{ selectedItem?.unit }}
                                </p>
                            </div>
                            <div>
                                <InputLabel
                                    for="receive-batch-number"
                                    value="Batch / Lot Number"
                                />
                                <TextInput
                                    id="receive-batch-number"
                                    v-model="form.batch_number"
                                    class="mt-1 block w-full"
                                    placeholder="e.g. B2024-0401"
                                />
                                <InputError
                                    class="mt-1"
                                    :message="form.errors.batch_number"
                                />
                            </div>
                        </div>

                        <div>
                            <InputLabel
                                for="receive-expiry-date"
                                value="Expiry Date"
                            />
                            <input
                                id="receive-expiry-date"
                                v-model="form.expiry_date"
                                type="date"
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                            <InputError
                                class="mt-1"
                                :message="form.errors.expiry_date"
                            />
                        </div>
                    </div>
                </div>

                <PrimaryButton
                    class="w-full justify-center py-3"
                    :disabled="form.processing"
                >
                    <AppIcon name="box" class="mr-1.5 h-4 w-4" />
                    Log Received Stock
                </PrimaryButton>
            </form>

            <aside
                id="receipt-history"
                class="flex scroll-mt-24 flex-col self-start rounded-lg border border-slate-200 bg-white p-5 shadow-sm lg:max-h-[calc(100vh-10rem)]"
            >
                <div class="mb-3 flex shrink-0 items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">
                        Receipt History
                    </h2>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600"
                        >{{ history.length }} entries</span
                    >
                </div>
                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto">
                    <div
                        v-for="row in pagedHistory"
                        :key="row.id"
                        class="border-b border-slate-50 pb-3 last:border-0"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-sm font-semibold text-slate-800">
                                    {{ row.item_name }}
                                </p>
                                <p class="text-xs text-slate-600">
                                    {{ row.supplier_name }}
                                </p>
                            </div>
                            <span class="text-sm font-semibold text-emerald-700"
                                >+{{ row.quantity }}</span
                            >
                        </div>
                        <div
                            class="mt-1 flex items-center gap-2 text-xs text-slate-600"
                        >
                            <span
                                v-if="row.batch_number"
                                class="rounded bg-slate-100 px-1.5 py-0.5 font-mono"
                                >{{ row.batch_number }}</span
                            >
                            <span v-if="row.expiry_date"
                                >Exp: {{ row.expiry_date }}</span
                            >
                        </div>
                        <p class="mt-1 text-xs text-slate-600">
                            {{ row.occurred_on }}
                        </p>
                    </div>
                    <p v-if="!history.length" class="text-sm text-slate-600">
                        No receipts logged yet.
                    </p>
                </div>
                <PaginationBar
                    v-if="historyPageCount > 1"
                    v-model:page="historyPage"
                    :page-count="historyPageCount"
                />
            </aside>
        </div>
    </div>

    <ConfirmDialog
        :show="confirmingReceive"
        :title="`Log ${form.quantity} received ${selectedItem?.name ?? 'item'}?`"
        message="This adds to the item's stock immediately."
        icon="inbox-arrow-down"
        tone="primary"
        confirm-label="Log received stock"
        :processing="form.processing"
        processing-label="Saving…"
        :error="Object.values(form.errors).join(' ') || null"
        @confirm="submit"
        @cancel="confirmingReceive = false"
    >
        <p>
            Item: <strong>{{ selectedItem?.name }}</strong>
        </p>
        <p>
            Quantity: <strong>{{ form.quantity }}</strong>
        </p>
        <p v-if="newBalance !== null">
            New balance: <strong>{{ newBalance }}</strong>
        </p>
        <p v-if="form.supplier_name">Supplier: {{ form.supplier_name }}</p>
    </ConfirmDialog>
</template>
