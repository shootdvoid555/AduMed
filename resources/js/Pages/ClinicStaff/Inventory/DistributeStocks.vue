<script setup lang="ts">
import FilterMultiSelect, {
    type MultiOption,
} from '@/Components/Analytics/FilterMultiSelect.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import SupplyListModal from '@/Components/Inventory/SupplyListModal.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { statusTone } from '@/statusTones';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import PaginationBar from '@/Components/Inventory/PaginationBar.vue';
import { computed, onMounted, ref, watch } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type Item = {
    id: number;
    item_code: string | null;
    name: string;
    unit: string | null;
    quantity: number;
    critical_threshold: number;
    clinic_branch: string | null;
    status: 'in_stock' | 'low_stock' | 'critical' | 'out_of_stock';
};

type Batch = {
    id: number;
    batch_number: string | null;
    expiry_date: string | null;
    quantity_remaining: number;
};

type PendingTransfer = {
    id: number;
    item_name: string;
    unit: string | null;
    quantity: number;
    source_branch: string | null;
    destination_branch: string | null;
    distributed_by: string | null;
    occurred_on: string | null;
};

type HistoryRow = {
    id: number;
    item_name: string;
    quantity: number;
    destination_clinic: string | null;
    authorized_by: string | null;
    occurred_on: string | null;
};

const props = defineProps<{
    items: Item[];
    history: HistoryRow[];
    historyTotal: number;
    clinics: { id: number; name: string }[];
    transfers: PendingTransfer[];
    transfersTotal: number;
    transferMode: 'incoming' | 'outgoing';
}>();

// Distribution History pages through the same JSON endpoint the "View all"
// dialog already uses (30 rows per server page). Page 1 starts from the
// rows the page was loaded with (only the latest 5). Page 1 of the server
// list is fetched once on mount, and only when there are more rows than the
// page already holds, so "Page X of Y" always matches the rows shown.
const historyRows = ref<HistoryRow[]>([...props.history]);
const historyPage = ref(1);
const historyPageCount = ref(Math.max(1, Math.ceil(props.historyTotal / 30)));
const loadingHistory = ref(false);

async function loadHistory(pageNumber: number) {
    loadingHistory.value = true;
    try {
        const url = new URL(
            route('inventory.distribute.index', { list: 'history' }),
            window.location.origin,
        );
        url.searchParams.set('page', String(pageNumber));
        const response = await fetch(url.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const payload = await response.json();
        historyRows.value = payload.data;
        historyPage.value = payload.current_page;
        historyPageCount.value = payload.last_page;
    } finally {
        loadingHistory.value = false;
    }
}

onMounted(() => {
    if (props.historyTotal > props.history.length) loadHistory(1);
});

const showPendingModal = ref(false);
const showHistoryModal = ref(false);

const distributedByName = computed(
    () => usePage().props.auth.user?.name ?? 'Staff',
);

const form = useForm({
    inventory_item_id: '' as number | '',
    destination_clinic_id: '' as number | '',
    occurred_on: new Date().toISOString().slice(0, 10),
    quantity: '' as number | '',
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
            disabled: item.status === 'out_of_stock',
        },
    })),
);

const pickedItemIds = computed<(string | number)[]>({
    get: () => (form.inventory_item_id === '' ? [] : [form.inventory_item_id]),
    set: (values) => {
        form.inventory_item_id = (values[0] as number) ?? '';
    },
});

const remainingAfter = computed(() => {
    if (!selectedItem.value || !form.quantity)
        return selectedItem.value?.quantity ?? null;
    return selectedItem.value.quantity - Number(form.quantity);
});

const batches = ref<Batch[]>([]);
const loadingBatches = ref(false);

watch(
    () => form.inventory_item_id,
    async (itemId) => {
        batches.value = [];
        if (!itemId) return;

        loadingBatches.value = true;
        try {
            const response = await fetch(
                route('inventory.items.batches', itemId),
            );
            batches.value = await response.json();
        } finally {
            loadingBatches.value = false;
        }
    },
);

// Mirrors the server's FEFO draw-down (earliest expiry first, no-expiry batches last)
// so staff can see which batch(es) a distribution will actually come from before submitting.
const fefoPreview = computed(() => {
    if (!form.quantity || !batches.value.length) return [];

    let remaining = Number(form.quantity);
    const preview: {
        batch_number: string | null;
        expiry_date: string | null;
        quantity: number;
    }[] = [];

    const ordered = [...batches.value].sort((a, b) => {
        if (!a.expiry_date && !b.expiry_date) return 0;
        if (!a.expiry_date) return 1;
        if (!b.expiry_date) return -1;
        return a.expiry_date.localeCompare(b.expiry_date);
    });

    for (const batch of ordered) {
        if (remaining <= 0) break;
        const draw = Math.min(batch.quantity_remaining, remaining);
        if (draw <= 0) continue;
        preview.push({
            batch_number: batch.batch_number,
            expiry_date: batch.expiry_date,
            quantity: draw,
        });
        remaining -= draw;
    }

    return preview;
});

const confirmingDistribute = ref(false);

function startSubmit() {
    if (
        !form.inventory_item_id ||
        !form.quantity ||
        !form.destination_clinic_id
    )
        return;
    confirmingDistribute.value = true;
}

function submit() {
    form.post(route('inventory.distribute.store'), {
        onSuccess: () => {
            form.reset('quantity', 'destination_clinic_id');
            confirmingDistribute.value = false;
        },
    });
}

const destinationClinicName = computed(
    () =>
        props.clinics.find((c) => c.id === form.destination_clinic_id)?.name ??
        '',
);

const confirmingTransferId = ref<number | null>(null);
const transferError = ref<string>('');
const pendingReceiveTransfer = ref<{
    id: number;
    item_name: string;
    quantity: number;
} | null>(null);

function startConfirmTransfer(transfer: {
    id: number;
    item_name: string;
    quantity: number;
}) {
    pendingReceiveTransfer.value = transfer;
    transferError.value = '';
}

function cancelConfirmTransfer() {
    if (confirmingTransferId.value !== null) return;
    pendingReceiveTransfer.value = null;
}

const pendingModalRef = ref<InstanceType<typeof SupplyListModal> | null>(null);

function confirmTransfer() {
    const transfer = pendingReceiveTransfer.value;
    if (!transfer) return;
    confirmingTransferId.value = transfer.id;
    transferError.value = '';
    router.patch(
        route('inventory.transfers.confirm', transfer.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                pendingReceiveTransfer.value = null;
                pendingModalRef.value?.reload();
            },
            onError: (errors) =>
                (transferError.value =
                    Object.values(errors)[0] ?? 'Could not confirm.'),
            onFinish: () => (confirmingTransferId.value = null),
        },
    );
}
</script>

<template>
    <Head title="Distribute Items" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-bold tracking-tight text-ink sm:text-[28px]"
        >
            Distribute Items
        </h1>
    </LayoutTeleport>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="grid gap-4 lg:grid-cols-3">
            <form
                class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2 lg:col-start-1 lg:row-start-1"
                @submit.prevent="startSubmit"
            >
                <div>
                    <h2
                        class="mb-3 border-b border-slate-100 pb-2 text-sm font-semibold uppercase tracking-wide text-slate-600"
                    >
                        Transfer Route
                    </h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel
                                for="distribute-destination-clinic"
                                value="Destination Clinic *"
                            />
                            <select
                                id="distribute-destination-clinic"
                                v-model="form.destination_clinic_id"
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            >
                                <option value="" disabled>
                                    Choose a clinic
                                </option>
                                <option
                                    v-for="clinic in clinics"
                                    :key="clinic.id"
                                    :value="clinic.id"
                                >
                                    {{ clinic.name }}
                                </option>
                            </select>
                            <InputError
                                class="mt-1"
                                :message="form.errors.destination_clinic_id"
                            />
                        </div>
                        <div>
                            <InputLabel
                                for="distribute-date"
                                value="Distribution Date *"
                            />
                            <input
                                id="distribute-date"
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
                        Item & Quantity
                    </h2>
                    <div class="space-y-4">
                        <div>
                            <InputLabel
                                for="distribute-item"
                                value="Select Item *"
                            />
                            <FilterMultiSelect
                                field-id="distribute-item"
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
                                Available:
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
                                    for="distribute-quantity"
                                    value="Quantity to Distribute *"
                                />
                                <input
                                    id="distribute-quantity"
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
                                    v-if="remainingAfter !== null"
                                    class="mt-1 flex items-start gap-1 text-xs font-medium"
                                    :class="
                                        remainingAfter < 0
                                            ? 'text-red-700'
                                            : 'text-slate-600'
                                    "
                                >
                                    <AppIcon
                                        v-if="remainingAfter < 0"
                                        name="exclamation-triangle"
                                        class="mt-px h-4 w-4 shrink-0"
                                    />
                                    <span v-if="remainingAfter < 0"
                                        >Not enough stock.</span
                                    >
                                    <span
                                        >Remaining after: {{ remainingAfter }}
                                        {{ selectedItem?.unit }}</span
                                    >
                                </p>

                                <div
                                    v-if="fefoPreview.length"
                                    class="mt-2 rounded-lg bg-brand-50 p-2.5 text-xs text-brand-800"
                                >
                                    <p class="font-semibold">
                                        Will draw from (earliest expiry first):
                                    </p>
                                    <ul class="mt-1 space-y-0.5">
                                        <li
                                            v-for="(draw, index) in fefoPreview"
                                            :key="index"
                                        >
                                            {{ draw.quantity }}
                                            {{ selectedItem?.unit }} from
                                            <span class="font-mono">{{
                                                draw.batch_number ??
                                                'unlabeled batch'
                                            }}</span>
                                            <template v-if="draw.expiry_date">
                                                (exp.
                                                {{
                                                    draw.expiry_date
                                                }})</template
                                            >
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <div>
                                <InputLabel
                                    for="distribute-distributed-by"
                                    value="Distributed by"
                                />
                                <input
                                    id="distribute-distributed-by"
                                    :value="distributedByName"
                                    type="text"
                                    readonly
                                    class="mt-1 block w-full rounded-md border-slate-200 bg-slate-50 text-slate-600 shadow-sm"
                                />
                                <p class="mt-1 text-xs text-slate-600">
                                    Set automatically from your account.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <PrimaryButton
                    class="w-full justify-center py-3"
                    :disabled="form.processing"
                >
                    <AppIcon name="truck" class="mr-1.5 h-4 w-4" />
                    Confirm Distribution
                </PrimaryButton>
            </form>

            <button
                type="button"
                class="flex min-h-11 w-full flex-col justify-start rounded-lg border border-dashed p-5 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 lg:col-start-3 lg:row-start-1"
                :class="
                    transfers.length
                        ? 'border-amber-300 bg-amber-50'
                        : 'border-slate-200 bg-white'
                "
                :aria-label="`View all ${transferMode === 'incoming' ? 'incoming transfers' : 'pending distributions'}, ${transfersTotal} records`"
                @click="showPendingModal = true"
            >
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2
                        class="flex items-center gap-2 text-sm font-semibold text-slate-900"
                    >
                        <AppIcon
                            :name="
                                transferMode === 'incoming'
                                    ? 'inbox-arrow-down'
                                    : 'truck'
                            "
                            class="h-5 w-5 text-brand-700"
                        />
                        {{
                            transferMode === 'incoming'
                                ? 'Incoming Transfers'
                                : 'Pending Distributions'
                        }}
                    </h2>
                    <span
                        class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                        :class="
                            transfersTotal
                                ? 'bg-amber-100 text-amber-900'
                                : 'bg-slate-100 text-slate-700'
                        "
                        >{{ transfersTotal }} pending</span
                    >
                </div>

                <div
                    v-if="!transfers.length"
                    class="flex flex-col items-center gap-2 py-6 text-center"
                >
                    <AppIcon
                        :name="
                            transferMode === 'incoming'
                                ? 'inbox-arrow-down'
                                : 'truck'
                        "
                        class="h-8 w-8 text-slate-300"
                    />
                    <p class="text-sm text-slate-600">
                        {{
                            transferMode === 'incoming'
                                ? 'No incoming transfers right now.'
                                : 'No distributions waiting for confirmation.'
                        }}
                    </p>
                </div>

                <ul v-else class="space-y-3">
                    <li
                        v-for="transfer in transfers.slice(0, 2)"
                        :key="transfer.id"
                        class="border-b border-slate-100 pb-3 last:border-0"
                    >
                        <div class="flex items-center gap-2">
                            <h4 class="font-semibold text-slate-900">
                                {{ transfer.item_name }} ·
                                {{ transfer.quantity }}
                                {{ transfer.unit }}
                            </h4>
                            <StatusBadge :tone="statusTone('pending')">
                                {{
                                    transferMode === 'incoming'
                                        ? 'Pending'
                                        : 'Awaiting receipt'
                                }}
                            </StatusBadge>
                        </div>
                        <div
                            class="mt-2 flex flex-wrap items-center gap-4 text-sm text-slate-600"
                        >
                            <span
                                >{{
                                    transfer.source_branch ?? 'Shared stock'
                                }}
                                → {{ transfer.destination_branch }}</span
                            >
                            <span
                                >Distributed by
                                {{ transfer.distributed_by }}</span
                            >
                            <span>{{ transfer.occurred_on }}</span>
                        </div>
                    </li>
                </ul>
                <p class="mt-3 text-xs font-semibold text-brand-700">
                    View all ({{ transfersTotal }})
                </p>
            </button>
            <section
                id="distribution-history"
                class="flex scroll-mt-24 flex-col justify-start rounded-lg border border-slate-200 bg-white p-5 shadow-sm lg:col-span-3 lg:row-start-2"
                aria-labelledby="distribution-history-title"
            >
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2
                        id="distribution-history-title"
                        class="text-sm font-semibold text-slate-900"
                    >
                        Distribution History
                    </h2>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600"
                        >{{ historyTotal }} entries</span
                    >
                </div>
                <div class="space-y-3">
                    <div
                        v-for="row in historyRows"
                        :key="row.id"
                        class="border-b border-slate-50 pb-3 last:border-0"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-sm font-semibold text-slate-800">
                                    {{ row.item_name }}
                                </p>
                                <p class="text-xs text-brand-700">
                                    → {{ row.destination_clinic }}
                                </p>
                            </div>
                            <span class="text-sm font-semibold text-brand-700"
                                >-{{ row.quantity }}</span
                            >
                        </div>
                        <p class="mt-1 text-xs text-slate-600">
                            Distributed by {{ row.authorized_by }} ·
                            {{ row.occurred_on }}
                        </p>
                    </div>
                    <p v-if="!historyRows.length" class="text-sm text-slate-600">
                        No distributions logged yet.
                    </p>
                </div>
                <PaginationBar
                    v-if="historyPageCount > 1"
                    :page="historyPage"
                    :page-count="historyPageCount"
                    :busy="loadingHistory"
                    @update:page="loadHistory"
                />
                <button
                    type="button"
                    class="mt-3 inline-flex min-h-11 items-center self-start text-sm font-semibold text-brand-700 hover:text-brand-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    :aria-label="`View all distribution history, ${historyTotal} records`"
                    @click="showHistoryModal = true"
                >
                    View all ({{ historyTotal }})
                </button>
            </section>
        </div>
    </div>

    <SupplyListModal
        ref="pendingModalRef"
        :show="showPendingModal"
        :title="
            transferMode === 'incoming'
                ? 'Incoming Transfers'
                : 'Pending Distributions'
        "
        :fetch-url="route('inventory.distribute.index', { list: 'pending' })"
        @close="showPendingModal = false"
    >
        <template #row="{ row }">
            <div class="flex items-center justify-between gap-4">
                <div class="flex-1">
                    <div class="flex items-center gap-2">
                        <h4 class="font-semibold text-slate-900">
                            {{ row.item_name }} · {{ row.quantity }}
                            {{ row.unit }}
                        </h4>
                        <StatusBadge :tone="statusTone(row.status)">
                            {{
                                row.status === 'received'
                                    ? 'Received'
                                    : transferMode === 'incoming'
                                      ? 'Pending'
                                      : 'Awaiting receipt'
                            }}
                        </StatusBadge>
                    </div>
                    <div
                        class="mt-2 flex flex-wrap items-center gap-4 text-sm text-slate-600"
                    >
                        <span
                            >{{ row.source_branch ?? 'Shared stock' }} →
                            {{ row.destination_branch }}</span
                        >
                        <span>Distributed by {{ row.distributed_by }}</span>
                        <span>{{ row.occurred_on }}</span>
                    </div>
                    <p v-if="transferError" class="mt-1 text-xs text-red-600">
                        {{ transferError }}
                    </p>
                </div>
                <button
                    v-if="
                        transferMode === 'incoming' && row.status !== 'received'
                    "
                    type="button"
                    class="shrink-0 rounded-md bg-brand-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-800 disabled:opacity-50"
                    :disabled="confirmingTransferId === row.id"
                    @click="startConfirmTransfer(row)"
                >
                    Confirm received
                </button>
            </div>
        </template>
    </SupplyListModal>

    <SupplyListModal
        :show="showHistoryModal"
        title="Distribution History"
        :fetch-url="route('inventory.distribute.index', { list: 'history' })"
        @close="showHistoryModal = false"
    >
        <template #row="{ row }">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-semibold text-slate-800">
                        {{ row.item_name }}
                    </p>
                    <p class="text-xs text-brand-700">
                        → {{ row.destination_clinic }}
                    </p>
                </div>
                <span class="text-sm font-semibold text-brand-700"
                    >-{{ row.quantity }}</span
                >
            </div>
            <p class="mt-1 text-xs text-slate-600">
                Distributed by {{ row.authorized_by }} ·
                {{ row.occurred_on }}
            </p>
        </template>
    </SupplyListModal>

    <ConfirmDialog
        :show="confirmingDistribute"
        :title="`Distribute ${form.quantity} ${selectedItem?.name ?? 'item'} to ${destinationClinicName}?`"
        message="This deducts the quantity from stock immediately, drawing from the earliest-expiry batch first."
        icon="truck"
        tone="primary"
        confirm-label="Distribute"
        :processing="form.processing"
        processing-label="Sending…"
        :error="Object.values(form.errors).join(' ') || null"
        @confirm="submit"
        @cancel="confirmingDistribute = false"
    >
        <p>
            Item: <strong>{{ selectedItem?.name }}</strong>
        </p>
        <p>
            Quantity: <strong>{{ form.quantity }}</strong>
            {{ selectedItem?.unit }}
        </p>
        <p>
            To: <strong>{{ destinationClinicName }}</strong>
        </p>
        <p v-if="remainingAfter !== null">
            Remaining after: <strong>{{ remainingAfter }}</strong>
        </p>
    </ConfirmDialog>

    <ConfirmDialog
        :show="pendingReceiveTransfer !== null"
        :title="`Confirm receipt of ${pendingReceiveTransfer?.quantity ?? ''} ${pendingReceiveTransfer?.item_name ?? 'item'}?`"
        message="This marks the transfer as received and adds the quantity to this branch's stock."
        icon="inbox-arrow-down"
        tone="primary"
        confirm-label="Confirm received"
        :processing="confirmingTransferId !== null"
        processing-label="Confirming…"
        :error="transferError || null"
        @confirm="confirmTransfer"
        @cancel="cancelConfirmTransfer"
    />
</template>
