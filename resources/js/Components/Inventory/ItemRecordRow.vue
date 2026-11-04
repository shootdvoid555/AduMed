<script setup lang="ts">
import StatusBadge, { type StatusTone } from '@/Components/StatusBadge.vue';
import StockLevelBar from '@/Components/Inventory/StockLevelBar.vue';

// Display only: the two-line row used instead of the wide table on tablets.
// The page owns every handler. Click and key listeners placed on this
// component fall through to the row, and the buttons come in through the
// "actions" slot, so no event or prop contract with the page is added.
defineProps<{
    name: string;
    code: string | null;
    category: string;
    unit: string | null;
    /** Shown only to staff who see more than one branch. */
    branch?: string | null;
    statusLabel: string;
    statusTone: StatusTone;
    quantity: number;
    beginningBalance: number;
    percent: number;
    expiry: string | null;
    extraBatches: number;
}>();
</script>

<template>
    <li
        tabindex="0"
        class="cursor-pointer rounded-lg border border-slate-200 bg-white px-4 py-3 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600"
    >
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <p class="font-semibold text-ink">{{ name }}</p>
            <span class="font-mono text-xs text-slate-700">{{ code }}</span>
            <span
                class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                >{{ category }}</span
            >
            <span v-if="branch" class="text-xs text-slate-700">{{
                branch
            }}</span>
            <StatusBadge :tone="statusTone" class="ml-auto">{{
                statusLabel
            }}</StatusBadge>
        </div>
        <div class="mt-2 flex flex-wrap items-center gap-x-6 gap-y-2">
            <div class="min-w-[12rem] flex-1">
                <p class="text-sm text-slate-700">
                    <span class="font-semibold text-slate-900">{{
                        quantity
                    }}</span>
                    of {{ beginningBalance }} {{ unit }}
                </p>
                <StockLevelBar
                    class="mt-1 max-w-[14rem]"
                    :percent="percent"
                    :tone="statusTone"
                    label="Current stock as a share of beginning balance"
                />
            </div>
            <p class="text-sm text-slate-700">
                Expires {{ expiry ?? 'N/A' }}
                <span
                    v-if="extraBatches > 0"
                    class="ml-1 rounded-full bg-slate-100 px-1.5 py-0.5 text-xs font-semibold text-slate-700"
                    >+{{ extraBatches }} more</span
                >
            </p>
            <div class="ml-auto flex items-center gap-1">
                <slot name="actions" />
            </div>
        </div>
    </li>
</template>
