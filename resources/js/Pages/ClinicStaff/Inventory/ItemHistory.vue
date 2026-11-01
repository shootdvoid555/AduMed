<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

defineOptions({ layout: ClinicStaffLayout });

interface HistoryRow {
    id: number;
    created_at: string;
    action: string;
    changes: Record<string, unknown> | null;
    user: string;
}

const props = defineProps<{
    item: { id: number; name: string; category: string; quantity: number };
    clinics: Record<string, string>;
    rows: HistoryRow[];
}>();

function clinicName(id: unknown): string {
    if (id === null || id === undefined) return 'Shared stock';
    return props.clinics[String(id)] ?? `Clinic ${id}`;
}

const movementLabels: Record<string, string> = {
    'inventory.stock_in': 'Received',
    'inventory.transfer_sent': 'Sent to Branch',
    'inventory.transfer_received': 'Received from Branch',
    'inventory.dispensed': 'Dispensed',
    'inventory.adjusted': 'Adjusted',
    'inventory.item_created': 'Created',
    'inventory.item_deleted': 'Deleted',
};

function movementLabel(action: string): string {
    return movementLabels[action] ?? action;
}

function quantityOf(changes: Record<string, unknown> | null): string {
    if (!changes || !('quantity' in changes)) return '';
    return String(changes.quantity);
}

function fromTo(changes: Record<string, unknown> | null): string {
    if (!changes) return '';
    if ('from_clinic_id' in changes || 'to_clinic_id' in changes) {
        return `${clinicName(changes.from_clinic_id)} to ${clinicName(changes.to_clinic_id)}`;
    }
    if ('supplier' in changes) {
        return String(changes.supplier ?? '');
    }
    return '';
}

function balanceAfter(changes: Record<string, unknown> | null): string {
    const balance = changes?.balance;
    if (Array.isArray(balance) && balance.length === 2) {
        return String(balance[1]);
    }
    return '';
}

function goBack(): void {
    router.visit(route('inventory.items.index'));
}
</script>

<template>
    <Head :title="`${item.name} history`" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Item History</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-5xl space-y-4">
            <div class="flex items-center justify-between rounded-lg bg-white p-4 shadow-sm">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900">{{ item.name }}</h2>
                    <p class="text-sm text-slate-500">{{ item.category }}, current quantity {{ item.quantity }}</p>
                </div>
                <SecondaryButton type="button" @click="goBack">Back to items</SecondaryButton>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Date and time</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Movement</th>
                            <th class="px-4 py-3 text-right font-semibold text-slate-700">Quantity</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">From / To</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">User</th>
                            <th class="px-4 py-3 text-right font-semibold text-slate-700">Balance after</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="row in props.rows" :key="row.id">
                            <td class="px-4 py-3 whitespace-nowrap text-slate-600">{{ new Date(row.created_at).toLocaleString('en-US') }}</td>
                            <td class="px-4 py-3 text-slate-900">{{ movementLabel(row.action) }}</td>
                            <td class="px-4 py-3 text-right text-slate-600">{{ quantityOf(row.changes) }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ fromTo(row.changes) }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ row.user }}</td>
                            <td class="px-4 py-3 text-right text-slate-600">{{ balanceAfter(row.changes) }}</td>
                        </tr>
                        <tr v-if="props.rows.length === 0">
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">No movements recorded for this item yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
