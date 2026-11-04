<script setup lang="ts">
import StatusBadge from '@/Components/StatusBadge.vue';
import { statusTone } from '@/statusTones';
import MetricCard from '@/Components/Analytics/MetricCard.vue';
import { type MetricGlyphName } from '@/Components/Analytics/MetricGlyph.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type Summary = {
    totalItemsInStock: number;
    healthyItemsCount: number;
    criticalItemsCount: number;
    criticalItemNames: string[];
    lowStockItemsCount: number;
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

const canReceiveStock = computed(
    () => usePage().props.auth.staff?.can_receive_stock ?? false,
);

const cards = computed<
    {
        key: string;
        label: string;
        value: number;
        note: string;
        cardBg: string;
        cardBorder: string;
        iconColor: string;
        glyph: MetricGlyphName;
        href?: string;
        ariaLabel: string;
    }[]
>(() => [
    {
        key: 'total',
        label: 'Total Items In Stock',
        value: props.summary.totalItemsInStock,
        note: `${props.summary.healthyItemsCount} items healthy · ${props.summary.criticalItemsCount} alerts`,
        cardBg: 'bg-brand-50',
        cardBorder: 'border-brand-300',
        iconColor: 'text-brand-300',
        glyph: 'box',
        href: route('inventory.items.index'),
        ariaLabel: `View all ${props.summary.totalItemsInStock} items in stock`,
    },
    {
        key: 'critical',
        label: 'Critical or Out of Stock',
        value: props.summary.criticalItemsCount,
        note: props.summary.criticalItemNames.length
            ? `${props.summary.criticalItemNames.join(', ')} · Requires immediate reorder`
            : 'No critical items right now',
        cardBg: 'bg-red-50',
        cardBorder: 'border-red-300',
        iconColor: 'text-red-300',
        glyph: 'exclamation-triangle',
        href: route('inventory.items.index', { status: 'critical_or_out' }),
        ariaLabel: `View ${props.summary.criticalItemsCount} critical or out-of-stock items`,
    },
    {
        key: 'low',
        label: 'Low Stock',
        value: props.summary.lowStockItemsCount,
        note: 'Items running low, plan a reorder',
        cardBg: 'bg-amber-50',
        cardBorder: 'border-amber-300',
        iconColor: 'text-amber-300',
        glyph: 'box',
        href: route('inventory.items.index', { status: 'low_stock' }),
        ariaLabel: `View ${props.summary.lowStockItemsCount} low-stock items`,
    },
    {
        key: 'received',
        label: 'Received Stocks (This Month)',
        value: props.summary.receivedThisMonth,
        note: 'Units received from suppliers',
        cardBg: 'bg-emerald-50',
        cardBorder: 'border-emerald-300',
        iconColor: 'text-emerald-300',
        glyph: 'inbox-arrow-down',
        href: canReceiveStock.value
            ? `${route('inventory.receive.index')}#receipt-history`
            : undefined,
        ariaLabel: `View receipt history, ${props.summary.receivedThisMonth} units received this month`,
    },
    {
        key: 'distributed',
        label: 'Distributed Supplies (This Month)',
        value: props.summary.distributedThisMonth,
        note: 'Units sent to branch clinics',
        cardBg: 'bg-slate-50',
        cardBorder: 'border-slate-300',
        iconColor: 'text-slate-300',
        glyph: 'truck',
        href: `${route('inventory.distribute.index')}#distribution-history`,
        ariaLabel: `View distribution history, ${props.summary.distributedThisMonth} units distributed this month`,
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
            class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]"
        >
            Inventory Dashboard
        </h1>
    </LayoutTeleport>

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-col gap-4">
            <section
                class="grid gap-3 md:grid-cols-2 xl:grid-cols-5"
                aria-label="Stock summary"
            >
                <MetricCard
                    v-for="card in cards"
                    :key="card.key"
                    :label="card.label"
                    :value="card.value"
                    :note="card.note"
                    :card-bg="card.cardBg"
                    :card-border="card.cardBorder"
                    :icon-color="card.iconColor"
                    icon-box="-right-[5px] -top-[18px] h-[87px] w-[87px]"
                    :glyph="card.glyph"
                    :href="card.href"
                    :aria-label="card.ariaLabel"
                />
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
                    <p class="mb-3 text-xs text-slate-500">
                        Items below reorder threshold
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
                                class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-400"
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
                                            ? 'text-emerald-600'
                                            : 'text-blue-600'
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
