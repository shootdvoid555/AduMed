<script setup lang="ts">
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
            <section class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <article
                    v-for="card in cards"
                    :key="card.label"
                    :class="[
                        'rounded-lg border p-4 shadow-sm',
                        card.glyph === 'exclamation-triangle' &&
                        card.value === 0
                            ? 'border-slate-300 bg-white'
                            : [card.cardBg, card.cardBorder],
                    ]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p
                                class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-700"
                            >
                                {{
                                    card.glyph === 'exclamation-triangle'
                                        ? 'Critical or Out of Stock'
                                        : card.label
                                }}
                            </p>
                            <p
                                class="mt-2 text-4xl font-semibold tracking-tight text-slate-900"
                            >
                                {{ card.value }}
                            </p>
                            <p class="mt-3 text-xs text-slate-700">
                                {{ card.note }}
                            </p>
                        </div>
                        <div
                            class="rounded-lg bg-white p-3 shadow-sm"
                            :class="
                                card.glyph === 'exclamation-triangle' &&
                                card.value === 0
                                    ? 'text-slate-600'
                                    : card.iconColor
                            "
                        >
                            <AppIcon :name="card.glyph" class="h-6 w-6" />
                        </div>
                    </div>
                </article>
            </section>

            <section class="grid gap-4 lg:grid-cols-2">
                <article
                    class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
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

                <article
                    class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="text-base font-semibold text-slate-900">
                            Critical Stock Alerts
                            <span
                                class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700"
                                >{{ criticalAlerts.length }}</span
                            >
                        </h2>
                        <Link
                            :href="route('inventory.items.index')"
                            class="text-sm font-semibold text-brand-700 hover:text-brand-800"
                        >
                            View all →
                        </Link>
                    </div>
                    <p class="mb-3 text-xs text-slate-600">
                        Items at critical level or out of stock. Each bar shows
                        current stock as a share of the item's beginning
                        balance.
                    </p>
                    <div class="space-y-3">
                        <div v-for="alert in criticalAlerts" :key="alert.id">
                            <div
                                class="mb-1 flex items-center justify-between text-sm"
                            >
                                <span class="font-medium text-slate-700">{{
                                    alert.name
                                }}</span>
                                <StatusBadge :tone="statusTone(alert.status)">{{ statusLabel(alert.status) }}</StatusBadge>
                            </div>
                            <p class="text-xs text-slate-500">
                                {{ alert.quantity }} /
                                {{ alert.beginning_balance }} {{ alert.unit }}
                            </p>
                            <div class="mt-1 h-1.5 rounded-full bg-slate-100">
                                <div
                                    class="h-1.5 rounded-full bg-red-500"
                                    :style="{
                                        width: `${alert.beginning_balance ? Math.min(100, (alert.quantity / alert.beginning_balance) * 100) : 0}%`,
                                    }"
                                />
                            </div>
                        </div>
                        <p
                            v-if="!criticalAlerts.length"
                            class="text-sm text-slate-500"
                        >
                            No critical alerts. Stock levels look healthy.
                        </p>
                    </div>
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
