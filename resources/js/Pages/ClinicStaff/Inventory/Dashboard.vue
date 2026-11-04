<script setup lang="ts">
import StatTile from '@/Components/Inventory/StatTile.vue';
import StockLevelBar from '@/Components/Inventory/StockLevelBar.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { statusTone } from '@/statusTones';
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type Summary = {
    totalItemsInStock: number;
    healthyItemsCount: number;
    criticalItemsCount: number;
    criticalItemNames: string[];
    receivedThisMonth: number;
    distributedThisMonth: number;
};

type TrendRow = { name: string; category: string; total: number };

type CriticalAlert = {
    id: number;
    name: string;
    unit: string | null;
    quantity: number;
    beginning_balance: number;
    status: string;
};

type Transaction = {
    id: number;
    date: string | null;
    type: 'receive' | 'distribute';
    item_name: string;
    quantity: number;
    source: string | null;
    reference: string | null;
};

const props = defineProps<{
    summary: Summary;
    usedSuppliesTrend: TrendRow[];
    criticalAlerts: CriticalAlert[];
    recentTransactions: Transaction[];
}>();

const cards = computed<
    {
        label: string;
        value: number;
        note: string;
        cardBg: string;
        cardBorder: string;
        iconColor: string;
        glyph: IconName;
    }[]
>(() => [
    {
        label: 'Total Items In Stock',
        value: props.summary.totalItemsInStock,
        note: `${props.summary.healthyItemsCount} items healthy · ${props.summary.criticalItemsCount} alerts`,
        cardBg: 'bg-brand-50',
        cardBorder: 'border-brand-300',
        iconColor: 'text-brand-700',
        glyph: 'box',
    },
    {
        label: 'Critical Stocks / Low Supplies',
        value: props.summary.criticalItemsCount,
        note: props.summary.criticalItemNames.length
            ? `${props.summary.criticalItemNames.join(', ')} · Requires immediate reorder`
            : 'No critical items right now',
        cardBg: 'bg-red-50',
        cardBorder: 'border-red-300',
        iconColor: 'text-red-700',
        glyph: 'exclamation-triangle',
    },
    {
        label: 'Received Stocks (This Month)',
        value: props.summary.receivedThisMonth,
        note: 'Units received from suppliers',
        cardBg: 'bg-emerald-50',
        cardBorder: 'border-emerald-300',
        iconColor: 'text-emerald-700',
        glyph: 'inbox-arrow-down',
    },
    {
        label: 'Distributed Supplies (This Month)',
        value: props.summary.distributedThisMonth,
        note: 'Units sent to branch clinics',
        cardBg: 'bg-slate-50',
        cardBorder: 'border-slate-300',
        iconColor: 'text-slate-700',
        glyph: 'truck',
    },
]);

const maxTrend = computed(() =>
    Math.max(1, ...props.usedSuppliesTrend.map((row) => row.total)),
);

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
</script>

<template>
    <Head title="Inventory Dashboard" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-bold tracking-tight text-ink sm:text-[28px]"
        >
            Inventory Dashboard
        </h1>
    </LayoutTeleport>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-col gap-4">
            <section
                aria-label="Stock summary"
                class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-slate-200 bg-slate-200 shadow-sm xl:grid-cols-4"
            >
                <StatTile
                    v-for="card in cards"
                    :key="card.label"
                    :label="
                        card.glyph === 'exclamation-triangle'
                            ? 'Critical or Out of Stock'
                            : card.label
                    "
                    :value="card.value"
                    :note="card.note"
                    :glyph="card.glyph"
                    :tone="
                        card.glyph === 'exclamation-triangle' &&
                        card.value > 0
                            ? 'danger'
                            : 'neutral'
                    "
                />
            </section>

            <section class="grid gap-4 xl:grid-cols-5">
                <article
                    class="rounded-lg border border-slate-300 bg-white p-5 shadow-sm xl:col-span-3"
                >
                    <div class="mb-1 flex items-center justify-between gap-3">
                        <h2
                            class="flex items-center gap-2 text-lg font-semibold text-ink"
                        >
                            Critical Stock Alerts
                            <span
                                class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800"
                                >{{ criticalAlerts.length }}</span
                            >
                        </h2>
                        <Link
                            :href="route('inventory.items.index')"
                            class="inline-flex min-h-11 items-center text-sm font-semibold text-brand-700 hover:text-brand-800"
                        >
                            View all →
                        </Link>
                    </div>
                    <p class="mb-4 text-xs text-slate-600">
                        Items at critical level or out of stock. Each bar shows
                        current stock as a share of the item's beginning
                        balance.
                    </p>
                    <ul class="grid gap-x-8 gap-y-5 sm:grid-cols-2">
                        <li v-for="alert in criticalAlerts" :key="alert.id">
                            <div
                                class="mb-1 flex items-center justify-between gap-2 text-sm"
                            >
                                <span class="font-medium text-slate-900">{{
                                    alert.name
                                }}</span>
                                <StatusBadge
                                    :tone="statusTone(alert.status)"
                                    >{{ statusLabel(alert.status) }}</StatusBadge
                                >
                            </div>
                            <p class="mb-1 text-sm text-slate-700">
                                <span class="font-semibold text-slate-900">{{
                                    alert.quantity
                                }}</span>
                                of {{ alert.beginning_balance }}
                                {{ alert.unit }}
                            </p>
                            <StockLevelBar
                                :percent="
                                    alert.beginning_balance
                                        ? Math.min(
                                              100,
                                              (alert.quantity /
                                                  alert.beginning_balance) *
                                                  100,
                                          )
                                        : 0
                                "
                                :tone="statusTone(alert.status)"
                                label="Current stock as a share of beginning balance"
                            />
                        </li>
                    </ul>
                    <p
                        v-if="!criticalAlerts.length"
                        class="text-sm text-slate-600"
                    >
                        No critical alerts. Stock levels look healthy.
                    </p>
                </article>

                <article
                    class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm xl:col-span-2"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">
                                Used Supplies Trend
                            </h2>
                            <p class="text-xs text-slate-500">
                                Units distributed per item · last 30 days
                            </p>
                        </div>
                        <Link
                            :href="route('inventory.distribute.index')"
                            class="text-sm font-semibold text-brand-700 hover:text-brand-800"
                        >
                            Distribute →
                        </Link>
                    </div>
                    <div v-if="usedSuppliesTrend.length" class="space-y-3">
                        <div v-for="row in usedSuppliesTrend" :key="row.name">
                            <div
                                class="mb-1 flex items-center justify-between text-sm"
                            >
                                <span class="font-medium text-slate-700">{{
                                    row.name
                                }}</span>
                                <span class="text-slate-500">{{
                                    row.total
                                }}</span>
                            </div>
                            <div class="h-2 rounded-full bg-slate-100">
                                <div
                                    class="h-2 rounded-full bg-brand-600"
                                    :style="{
                                        width: `${(row.total / maxTrend) * 100}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                    <p v-else class="text-sm text-slate-500">
                        No distributions recorded in the last 30 days.
                    </p>
                </article>
            </section>

            <section
                class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
            >
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">
                        Recent Transactions
                    </h2>
                    <span class="text-xs text-slate-500"
                        >Last {{ recentTransactions.length }} entries</span
                    >
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-600"
                            >
                                <th class="pb-2 pr-4">Date</th>
                                <th class="pb-2 pr-4">Type</th>
                                <th class="pb-2 pr-4">Item</th>
                                <th class="pb-2 pr-4">Quantity</th>
                                <th class="pb-2 pr-4">
                                    Supplier / Destination
                                </th>
                                <th class="pb-2">Batch / Distributed by</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="tx in recentTransactions"
                                :key="tx.id"
                                class="border-b border-slate-50"
                            >
                                <td class="py-2 pr-4 text-slate-500">
                                    {{ tx.date }}
                                </td>
                                <td class="py-2 pr-4">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="
                                            tx.type === 'receive'
                                                ? 'bg-emerald-50 text-emerald-700'
                                                : 'bg-blue-50 text-blue-700'
                                        "
                                    >
                                        {{
                                            tx.type === 'receive'
                                                ? '▲ Receive'
                                                : '▼ Distribute'
                                        }}
                                    </span>
                                </td>
                                <td
                                    class="py-2 pr-4 font-medium text-slate-800"
                                >
                                    {{ tx.item_name }}
                                </td>
                                <td
                                    class="py-2 pr-4"
                                    :class="
                                        tx.type === 'receive'
                                            ? 'text-emerald-700'
                                            : 'text-blue-700'
                                    "
                                >
                                    {{ tx.type === 'receive' ? '+' : '-'
                                    }}{{ tx.quantity }}
                                </td>
                                <td class="py-2 pr-4 text-slate-500">
                                    {{ tx.source ?? '—' }}
                                </td>
                                <td class="py-2 text-slate-500">
                                    {{ tx.reference ?? '—' }}
                                </td>
                            </tr>
                            <tr v-if="!recentTransactions.length">
                                <td
                                    colspan="6"
                                    class="py-4 text-center text-sm text-slate-500"
                                >
                                    No transactions recorded yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</template>
