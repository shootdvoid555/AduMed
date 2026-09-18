<script setup lang="ts">
import IconPlaceholder from '@/Components/IconPlaceholder.vue';

type RequestItem = {
    id: number;
    full_name: string | null;
    id_number: string | null;
    scheduled_at: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
    rejection_note: string | null;
};

defineProps<{
    rejectedRequests: RequestItem[];
}>();

const formatDateTime = (value: string | null) => {
    if (!value) {
        return 'TBA';
    }

    const date = new Date(value);
    return date.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <div class="mt-8 rounded-2xl border border-slate-200 bg-slate-50 p-4">
        <h3 class="text-sm font-semibold text-slate-900">Rejected Requests</h3>
        <p class="mt-1 text-sm text-slate-500">These patients were notified with the staff remark.</p>

        <div v-if="rejectedRequests.length === 0" class="mt-4 text-sm text-slate-600">
            No rejected requests yet.
        </div>

        <div v-else class="mt-4 max-h-[420px] space-y-3 overflow-y-auto pr-1">
            <div
                v-for="request in rejectedRequests"
                :key="request.id"
                class="rounded-2xl border border-rose-200 bg-white p-3"
            >
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-900">{{ request.full_name || 'Unnamed Patient' }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ formatDateTime(request.scheduled_at) }}</p>
                    </div>
                    <IconPlaceholder icon="no-symbol" custom-class="bg-rose-200 text-rose-700" />
                </div>
                <p class="mt-3 rounded-2xl bg-rose-50 p-3 text-sm text-rose-700">
                    {{ request.rejection_note || 'No remark provided.' }}
                </p>
            </div>
        </div>
    </div>
</template>
