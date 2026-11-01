<script setup lang="ts">
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import type { DispensedItem, InventoryItem } from '@/types/clinical';
import { computed, ref, useId, watch } from 'vue';

// Unique per instance, so labels stay linked when this component renders more than once on a page.
const uid = useId();

interface Props {
    dispensedItems: DispensedItem[];
    notes: string;
    inventoryResults: InventoryItem[];
    isSearchingInventory: boolean;
    patientName?: string;
    isDispensing?: boolean;
    error?: string;
    success?: boolean;
}

interface Emits {
    (e: 'search-inventory', q: string): void;
    (e: 'add-item', item: InventoryItem): void;
    (e: 'remove-item', id: number): void;
    (e: 'update-qty', id: number, qty: number): void;
    (e: 'update-notes', notes: string): void;
    (e: 'submit'): void;
}

const props = withDefaults(defineProps<Props>(), {
    isDispensing: false,
    error: '',
    success: false,
});

const emit = defineEmits<Emits>();

const searchInput = ref('');
const showDropdown = ref(false);

const handleSearch = (value: string) => {
    searchInput.value = value;
    showDropdown.value = value.trim().length > 0;
    emit('search-inventory', value);
};

const handleSelectItem = (item: InventoryItem) => {
    emit('add-item', item);
    searchInput.value = '';
    showDropdown.value = false;
};

const handleBlur = () => {
    setTimeout(() => {
        showDropdown.value = false;
    }, 150);
};

const confirmingSubmit = ref(false);

const startSubmit = (): void => {
    if (props.dispensedItems.length === 0) return;
    confirmingSubmit.value = true;
};

const confirmSubmit = (): void => {
    emit('submit');
};

watch(
    () => props.isDispensing,
    (dispensing, wasDispensing) => {
        if (!dispensing && wasDispensing) confirmingSubmit.value = false;
    },
);

const itemsSummary = computed(() =>
    props.dispensedItems
        .map((item) => `${item.name} x${item.quantity}`)
        .join(', '),
);
</script>

<template>
    <div class="flex min-h-0 flex-col lg:h-full">
        <!-- Header -->
        <div class="border-b border-slate-200 pb-4">
            <h3
                class="text-sm font-bold uppercase tracking-wide text-slate-900"
            >
                Dispense Medicine / Supplies
            </h3>
        </div>

        <!-- Scrolling field area -->
        <div
            data-triage-scroll
            class="min-h-0 flex-1 space-y-4 overflow-y-auto py-4"
        >
            <!-- Search Inventory -->
            <div class="space-y-2">
                <label
                    :for="`${uid}-search`"
                    class="block text-xs font-semibold uppercase tracking-wide text-slate-500"
                >
                    Search Inventory (Medicine / Supply)
                </label>
                <div class="relative">
                    <div
                        class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3"
                    >
                        <svg
                            class="h-4 w-4 text-slate-400"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
                            />
                        </svg>
                    </div>
                    <input
                        :id="`${uid}-search`"
                        :value="searchInput"
                        @input="
                            handleSearch(
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                        @focus="showDropdown = searchInput.trim().length > 0"
                        @blur="handleBlur"
                        type="text"
                        placeholder="Search by medicine or supply name..."
                        class="w-full rounded-lg border border-slate-300 py-2.5 pl-10 pr-4 text-sm placeholder-slate-400 shadow-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                    />
                    <div
                        v-if="isSearchingInventory"
                        class="absolute inset-y-0 right-3 flex items-center"
                    >
                        <svg
                            class="h-4 w-4 animate-spin text-slate-400"
                            fill="none"
                            viewBox="0 0 24 24"
                        >
                            <circle
                                class="opacity-25"
                                cx="12"
                                cy="12"
                                r="10"
                                stroke="currentColor"
                                stroke-width="4"
                            />
                            <path
                                class="opacity-75"
                                fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"
                            />
                        </svg>
                    </div>

                    <!-- Dropdown Results -->
                    <div
                        v-if="showDropdown && inventoryResults.length > 0"
                        class="absolute z-20 mt-1 w-full rounded-lg border border-slate-200 bg-white shadow-lg"
                    >
                        <ul class="max-h-48 overflow-y-auto py-1">
                            <li
                                v-for="item in inventoryResults"
                                :key="item.id"
                                @mousedown="handleSelectItem(item)"
                                class="flex cursor-pointer items-center justify-between px-4 py-2.5 text-sm hover:bg-slate-50"
                            >
                                <div>
                                    <span class="font-medium text-slate-800">{{
                                        item.name
                                    }}</span>
                                    <span class="ml-2 text-xs text-slate-500">{{
                                        item.unit
                                    }}</span>
                                    <span
                                        v-if="item.clinic_branch"
                                        class="ml-2 text-xs text-slate-400"
                                        >({{ item.clinic_branch }})</span
                                    >
                                </div>
                                <span
                                    :class="[
                                        'text-xs font-medium',
                                        item.quantity > 10
                                            ? 'text-green-600'
                                            : item.quantity > 0
                                              ? 'text-amber-600'
                                              : 'text-red-500',
                                    ]"
                                >
                                    {{ item.quantity }} in stock
                                </span>
                            </li>
                        </ul>
                    </div>

                    <!-- No results -->
                    <div
                        v-if="
                            showDropdown &&
                            !isSearchingInventory &&
                            inventoryResults.length === 0 &&
                            searchInput.trim().length > 0
                        "
                        class="absolute z-20 mt-1 w-full rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-lg"
                    >
                        <p class="text-sm text-slate-500">
                            No items found for "{{ searchInput }}"
                        </p>
                    </div>
                </div>
            </div>

            <!-- Selected Items -->
            <div class="space-y-2">
                <!-- Captions the table below, not a form control, so it is a heading rather than a label. -->
                <h4
                    class="block text-xs font-semibold uppercase tracking-wide text-slate-500"
                >
                    Selected Items
                </h4>

                <!-- Empty State -->
                <div
                    v-if="dispensedItems.length === 0"
                    class="rounded-lg border-2 border-dashed border-slate-200 py-8 text-center"
                >
                    <p class="text-sm text-slate-400">No items selected yet.</p>
                    <p class="mt-1 text-xs text-slate-400">
                        Search above to add medicines or supplies.
                    </p>
                </div>

                <!-- Items Table -->
                <div
                    v-else
                    class="overflow-hidden rounded-lg border border-slate-200"
                >
                    <table class="w-full">
                        <thead class="bg-slate-50">
                            <tr>
                                <th
                                    class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-slate-500"
                                >
                                    Item Name
                                </th>
                                <th
                                    class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500"
                                >
                                    Quantity
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            <tr v-for="item in dispensedItems" :key="item.id">
                                <td class="px-4 py-3">
                                    <p
                                        class="text-sm font-medium text-slate-800"
                                    >
                                        {{ item.name }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{ item.stock }} in stock
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <!-- Minus -->
                                        <button
                                            type="button"
                                            @click="
                                                emit(
                                                    'update-qty',
                                                    item.id,
                                                    item.quantity - 1,
                                                )
                                            "
                                            :disabled="item.quantity <= 1"
                                            class="flex h-7 w-7 items-center justify-center rounded-full border border-slate-300 bg-white text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <svg
                                                class="h-3 w-3"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                            >
                                                <path
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    stroke-width="2"
                                                    d="M20 12H4"
                                                />
                                            </svg>
                                        </button>

                                        <!-- Count -->
                                        <span
                                            class="w-6 text-center text-sm font-semibold text-slate-800"
                                        >
                                            {{ item.quantity }}
                                        </span>

                                        <!-- Plus -->
                                        <button
                                            type="button"
                                            @click="
                                                emit(
                                                    'update-qty',
                                                    item.id,
                                                    item.quantity + 1,
                                                )
                                            "
                                            :disabled="
                                                item.quantity >= item.stock
                                            "
                                            class="flex h-7 w-7 items-center justify-center rounded-full border border-slate-300 bg-white text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <svg
                                                class="h-3 w-3"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                            >
                                                <path
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    stroke-width="2"
                                                    d="M12 4v16m8-8H4"
                                                />
                                            </svg>
                                        </button>

                                        <!-- Remove -->
                                        <button
                                            type="button"
                                            @click="
                                                emit('remove-item', item.id)
                                            "
                                            class="ml-1 flex h-7 w-7 items-center justify-center rounded-full text-slate-400 transition hover:text-red-500"
                                        >
                                            <svg
                                                class="h-4 w-4"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                            >
                                                <path
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    stroke-width="2"
                                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"
                                                />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="text-xs text-brand-700">
                    Note: Dispensing will automatically deduct from current
                    stock and log a distribution record.
                </p>
            </div>

            <!-- Optional Notes -->
            <div>
                <label
                    :for="`${uid}-notes`"
                    class="block text-sm font-medium text-slate-700"
                >
                    Notes <span class="text-slate-400">(Optional)</span>
                </label>
                <textarea
                    :id="`${uid}-notes`"
                    :value="notes"
                    @input="
                        emit(
                            'update-notes',
                            ($event.target as HTMLTextAreaElement).value,
                        )
                    "
                    rows="2"
                    placeholder="e.g., Take 1 tablet every 8 hours after meals..."
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm placeholder-slate-400 shadow-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                />
            </div>
        </div>

        <!-- Pinned footer: messages + dispense action -->
        <div class="space-y-4 border-t border-slate-200 pt-4">
            <!-- Error Message -->
            <div v-if="error" class="rounded-md bg-red-50 px-4 py-3">
                <p class="text-sm text-red-700">{{ error }}</p>
            </div>

            <!-- Success Message -->
            <div v-if="success" class="rounded-md bg-green-50 px-4 py-3">
                <p class="text-sm font-medium text-green-800">
                    Items dispensed successfully! Stock has been updated.
                </p>
            </div>

            <!-- Dispense Button -->
            <button
                type="button"
                @click="startSubmit"
                :disabled="isDispensing || dispensedItems.length === 0"
                class="flex w-full items-center justify-center gap-2 rounded-lg bg-green-600 px-6 py-3.5 font-semibold text-white shadow-sm transition hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
            >
                <svg
                    class="h-4 w-4"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"
                    />
                </svg>
                {{
                    isDispensing
                        ? 'Dispensing...'
                        : 'Dispense & Update Inventory'
                }}
            </button>
        </div>
    </div>

    <ConfirmDialog
        :show="confirmingSubmit"
        :title="`Dispense items to ${patientName ?? 'this patient'}?`"
        message="This deducts the quantities below from current stock and logs a distribution record. It cannot be undone."
        icon="pill"
        tone="primary"
        confirm-label="Dispense items"
        :processing="isDispensing"
        processing-label="Dispensing…"
        @confirm="confirmSubmit"
        @cancel="confirmingSubmit = false"
    >
        <p>{{ itemsSummary }}</p>
        <p v-if="notes.trim()" class="mt-1">
            <span class="font-medium">Notes:</span> {{ notes }}
        </p>
    </ConfirmDialog>
</template>
