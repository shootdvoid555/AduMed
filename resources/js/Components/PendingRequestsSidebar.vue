<script setup lang="ts">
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

withDefaults(
    defineProps<{
        pendingRequests: RequestItem[];
        approvingId?: number | null;
        // False when the clinic calendar has no open, unbooked, future slot.
        // Rescheduling means offering the patient a specific time, so with
        // nothing to offer the action is unavailable rather than a dead end.
        canOfferSlot?: boolean;
        // Whether a request's branch may be changed by this staff member; the
        // list can mix branches. The endpoints enforce it regardless.
        canManage?: (branch: string | null) => boolean;
    }>(),
    { approvingId: null, canOfferSlot: true, canManage: () => true },
);

const VIEW_ONLY_HINT = 'View only: you can\'t manage this branch\'s appointments.';

const emit = defineEmits<{
    approve: [id: number];
    reject: [id: number];
    reschedule: [id: number];
}>();

const formatDateTime = (value: string | null) => {
    if (!value) {
        return 'TBA';
    }

    const normalized = value.includes('T') ? value.replace('T', ' ').slice(0, 19) : value.slice(0, 19);
    const [datePart, timePart] = normalized.split(' ');
    const [year, month, day] = datePart.split('-').map(Number);
    const [hour, minute] = (timePart ?? '00:00').split(':').map(Number);
    const date = new Date(year, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0);

    return date.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const requestStatusClasses = (status: string) => {
    if (status === 'rejected') {
        return 'bg-rose-100 text-rose-700';
    }
    if (status === 'pending') {
        return 'bg-amber-100 text-amber-700';
    }

    return 'bg-slate-100 text-slate-700';
};
</script>

<template>
    <div class="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-sm font-bold text-[#18181B]">Pending Online Requests</h2>
                <p class="mt-0.5 text-xs text-slate-400">From patient portal (live data)</p>
            </div>
            <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-700">
                {{ pendingRequests.length }} waiting
            </span>
        </div>

        <div v-if="pendingRequests.length === 0" class="mt-4 text-sm text-slate-600">
            There are no pending online requests at the moment.
        </div>

        <div v-else class="mt-4 max-h-[420px] space-y-4 overflow-y-auto pr-1">
            <div
                v-for="request in pendingRequests"
                :key="request.id"
                class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-bold text-slate-900">{{ request.full_name || 'Unnamed Patient' }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ request.id_number || 'No ID provided' }}</p>
                    </div>
                    <span :class="['rounded-full px-2.5 py-1 text-xs font-bold', requestStatusClasses(request.status)]">
                        {{ request.status.toUpperCase() }}
                    </span>
                </div>
                <p class="mt-3 text-sm text-slate-700">{{ formatDateTime(request.scheduled_at) }}</p>
                <p class="mt-1 text-xs font-bold uppercase tracking-widest text-[#2463EB]">Web Portal Request</p>
                <p class="mt-2 text-sm text-slate-500">{{ request.clinic_branch || 'Unassigned branch' }}</p>
                <p v-if="!canManage(request.clinic_branch)" class="mt-3 text-xs text-slate-500">{{ VIEW_ONLY_HINT }}</p>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-700 disabled:opacity-60 disabled:cursor-not-allowed"
                        :disabled="approvingId === request.id || !canManage(request.clinic_branch)"
                        :title="canManage(request.clinic_branch) ? undefined : VIEW_ONLY_HINT"
                        @click="emit('approve', request.id)"
                    >
                        <span v-if="approvingId === request.id" class="h-3 w-3 animate-spin rounded-full border-2 border-white/70 border-t-transparent"></span>
                        {{ approvingId === request.id ? 'Approving…' : 'Approve' }}
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-700 transition hover:bg-amber-100 disabled:opacity-60 disabled:cursor-not-allowed"
                        :disabled="approvingId === request.id || !canOfferSlot || !canManage(request.clinic_branch)"
                        :title="!canManage(request.clinic_branch) ? VIEW_ONLY_HINT : canOfferSlot ? undefined : 'No open slots available to offer. Open a slot on the calendar first.'"
                        @click="emit('reschedule', request.id)"
                    >
                        Reschedule
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-700 transition hover:bg-rose-100 disabled:opacity-60 disabled:cursor-not-allowed"
                        :disabled="approvingId === request.id || !canManage(request.clinic_branch)"
                        :title="canManage(request.clinic_branch) ? undefined : VIEW_ONLY_HINT"
                        @click="emit('reject', request.id)"
                    >
                        Reject
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
