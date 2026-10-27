<script setup lang="ts">
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import Pagination, { type PaginatorLink } from '@/Components/Pagination.vue';
import TextInput from '@/Components/TextInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';

defineOptions({ layout: ClinicStaffLayout });

interface AuditLogRow {
    id: number;
    created_at: string;
    role: string | null;
    action: string;
    subject_type: string | null;
    subject_id: string | null;
    changes: Record<string, unknown> | null;
    ip_address: string | null;
    user: { id: number; name: string } | null;
}

const props = defineProps<{
    logs: {
        data: AuditLogRow[];
        from: number | null;
        to: number | null;
        total: number;
        last_page: number;
        links: PaginatorLink[];
    };
    filters: { action?: string; user_id?: number | string; start_date?: string; end_date?: string };
}>();

const action = ref(props.filters.action ?? '');
const userId = ref(String(props.filters.user_id ?? ''));
const startDate = ref(props.filters.start_date ?? '');
const endDate = ref(props.filters.end_date ?? '');

function applyFilters(): void {
    router.get(
        route('audit.index'),
        {
            action: action.value || undefined,
            user_id: userId.value || undefined,
            start_date: startDate.value || undefined,
            end_date: endDate.value || undefined,
        },
        { preserveState: true, preserveScroll: true, only: ['logs', 'filters'] },
    );
}

function formatDate(value: string): string {
    return new Intl.DateTimeFormat('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        timeZone: 'Asia/Manila',
    }).format(new Date(value));
}

function humanizeAction(value: string): string {
    return value
        .split('.')
        .join(' ')
        .split('_')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

function describeChanges(changes: Record<string, unknown> | null): string {
    if (!changes) return '';

    return Object.entries(changes)
        .map(([key, value]) => {
            if (Array.isArray(value) && value.length === 2) {
                return `${key}: ${value[0] ?? 'none'} to ${value[1] ?? 'none'}`;
            }
            if (typeof value === 'object' && value !== null) {
                return `${key}: ${JSON.stringify(value)}`;
            }
            return `${key}: ${value}`;
        })
        .join(', ');
}
</script>

<template>
    <Head title="Audit Log" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Audit Log</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-6xl space-y-4">
            <div class="flex flex-wrap items-end gap-4 rounded-lg bg-white p-4 shadow-sm">
                <div>
                    <label for="audit-filter-action" class="block text-xs font-medium text-slate-500">Action starts with</label>
                    <TextInput id="audit-filter-action" v-model="action" type="text" placeholder="e.g. appointment." class="mt-1" />
                </div>
                <div>
                    <label for="audit-filter-user" class="block text-xs font-medium text-slate-500">User id</label>
                    <TextInput id="audit-filter-user" v-model="userId" type="text" class="mt-1" />
                </div>
                <div>
                    <label for="audit-filter-start" class="block text-xs font-medium text-slate-500">Start date</label>
                    <input id="audit-filter-start" v-model="startDate" type="date" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600" />
                </div>
                <div>
                    <label for="audit-filter-end" class="block text-xs font-medium text-slate-500">End date</label>
                    <input id="audit-filter-end" v-model="endDate" type="date" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600" />
                </div>
                <PrimaryButton type="button" @click="applyFilters">Filter</PrimaryButton>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Date and time</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">User</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Role</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Action</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Subject</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Changes</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="log in props.logs.data" :key="log.id">
                            <td class="px-4 py-3 whitespace-nowrap text-slate-600">{{ formatDate(log.created_at) }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ log.user?.name ?? 'System' }}</td>
                            <td class="px-4 py-3 capitalize text-slate-600">{{ log.role ?? 'none' }}</td>
                            <td class="px-4 py-3 text-slate-900">{{ humanizeAction(log.action) }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ log.subject_type ? `${log.subject_type} #${log.subject_id}` : 'none' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ describeChanges(log.changes) }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ log.ip_address ?? 'none' }}</td>
                        </tr>
                        <tr v-if="props.logs.data.length === 0">
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">No audit rows match your filters.</td>
                        </tr>
                    </tbody>
                </table>

                <Pagination
                    :from="props.logs.from"
                    :to="props.logs.to"
                    :total="props.logs.total"
                    :last-page="props.logs.last_page"
                    :links="props.logs.links"
                />
            </div>
        </div>
    </div>
</template>
