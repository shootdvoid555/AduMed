<script setup lang="ts">
import StatusBadge from '@/Components/StatusBadge.vue';
import { useToast } from '@/composables/useToast';
import { statusTone } from '@/statusTones';
import { ref } from 'vue';

export type TrafficStatusValue = 'low' | 'moderate' | 'slightly_crowded' | 'overcrowded';

export type TrafficStatus = {
    clinicId: number;
    branchName: string;
    status: TrafficStatusValue;
    label: string;
    updatedAt: string | null;
    canManage: boolean;
};

const STATUS_OPTIONS: { value: TrafficStatusValue; label: string }[] = [
    { value: 'low', label: 'Low Traffic' },
    { value: 'moderate', label: 'Moderate Traffic' },
    { value: 'slightly_crowded', label: 'Slightly Crowded' },
    { value: 'overcrowded', label: 'Overcrowded' },
];

const props = defineProps<{
    trafficStatus: TrafficStatus | null;
}>();

const emit = defineEmits<{ changed: [status: TrafficStatus] }>();

const { error: toastError } = useToast();

const pending = ref(false);

const getCsrfToken = (): string =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function selectStatus(value: TrafficStatusValue) {
    if (!props.trafficStatus || pending.value || value === props.trafficStatus.status) {
        return;
    }

    pending.value = true;

    try {
        const response = await fetch(route('clinic.traffic-status.update'), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ status: value }),
        });

        if (!response.ok) {
            toastError(`Couldn't update traffic status for ${props.trafficStatus.branchName}. Please try again.`);
            return;
        }

        const data = await response.json();

        // The server's response is authoritative — the displayed status only
        // changes once it confirms the new value, never optimistically.
        emit('changed', {
            ...props.trafficStatus,
            status: data.status,
            label: data.label,
            updatedAt: data.updated_at,
        });
    } catch {
        toastError(`Couldn't reach the server to update ${props.trafficStatus.branchName}. Check your connection and try again.`);
    } finally {
        pending.value = false;
    }
}

function formatUpdatedAt(value: string | null): string {
    if (!value) return 'No reports yet';

    return `Updated ${new Date(value.replace(' ', 'T')).toLocaleTimeString(undefined, {
        hour: 'numeric',
        minute: '2-digit',
    })}`;
}
</script>

<template>
    <article
        v-if="trafficStatus"
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
        aria-labelledby="traffic-status-title"
    >
        <p id="traffic-status-title" class="text-xs font-semibold uppercase tracking-wide text-slate-500">
            Clinic Traffic Status — {{ trafficStatus.branchName }}
        </p>

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <StatusBadge class="capitalize" :tone="statusTone(trafficStatus.status)">
                {{ trafficStatus.label }}
            </StatusBadge>
            <span class="text-sm text-slate-500">{{ formatUpdatedAt(trafficStatus.updatedAt) }}</span>
        </div>

        <div
            v-if="trafficStatus.canManage"
            class="mt-4 flex flex-wrap gap-2"
            role="group"
            aria-label="Set traffic status"
        >
            <button
                v-for="option in STATUS_OPTIONS"
                :key="option.value"
                type="button"
                :aria-pressed="trafficStatus.status === option.value"
                :disabled="pending"
                class="rounded-md border-2 p-1 transition disabled:cursor-not-allowed disabled:opacity-50"
                :class="
                    trafficStatus.status === option.value
                        ? 'border-slate-900'
                        : 'border-transparent hover:border-slate-200'
                "
                @click="selectStatus(option.value)"
            >
                <StatusBadge class="capitalize" :tone="statusTone(option.value)">
                    {{ option.label }}
                </StatusBadge>
            </button>
        </div>
    </article>
</template>
