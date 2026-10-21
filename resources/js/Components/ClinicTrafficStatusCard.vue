<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import IconPlaceholder from '@/Components/IconPlaceholder.vue';
import { useToast } from '@/composables/useToast';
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

/**
 * Per-status visual treatment for this card only — not promoted to
 * statusTones.ts because these bg/border/icon pairs are specific to this
 * selector's own idle/selected states, not a generic badge tone.
 */
const STATUS_STYLES: Record<
    TrafficStatusValue,
    { label: string; bg: string; borderIdle: string; borderSelected: string; iconColor: string }
> = {
    low: {
        label: 'Low Traffic',
        bg: 'bg-emerald-50',
        borderIdle: 'border-emerald-200',
        borderSelected: 'border-emerald-500',
        iconColor: 'text-emerald-700',
    },
    moderate: {
        label: 'Moderate Traffic',
        bg: 'bg-amber-50',
        borderIdle: 'border-amber-200',
        borderSelected: 'border-amber-500',
        iconColor: 'text-amber-700',
    },
    slightly_crowded: {
        label: 'Slightly Crowded',
        bg: 'bg-orange-50',
        borderIdle: 'border-orange-200',
        borderSelected: 'border-orange-500',
        iconColor: 'text-orange-700',
    },
    overcrowded: {
        label: 'Overcrowded',
        bg: 'bg-red-50',
        borderIdle: 'border-red-200',
        borderSelected: 'border-red-500',
        iconColor: 'text-red-700',
    },
};

const STATUS_OPTIONS = Object.keys(STATUS_STYLES) as TrafficStatusValue[];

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
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
        aria-labelledby="traffic-status-title"
    >
        <div class="flex items-start justify-between gap-4">
            <div>
                <p
                    id="traffic-status-title"
                    class="text-xs font-semibold uppercase tracking-wide text-slate-500"
                >
                    Clinic Traffic Status
                </p>
                <p class="mt-3 text-lg font-bold text-slate-900">
                    {{ trafficStatus.label }}
                </p>
                <p class="mt-2 text-sm text-slate-500">
                    {{ trafficStatus.branchName }} ·
                    <span v-if="pending" class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 animate-spin rounded-full border-2 border-slate-300 border-t-transparent" />
                        Saving…
                    </span>
                    <span v-else>{{ formatUpdatedAt(trafficStatus.updatedAt) }}</span>
                </p>
            </div>
            <IconPlaceholder icon="users" :custom-class="`bg-white ${STATUS_STYLES[trafficStatus.status].iconColor}`" />
        </div>

        <div
            v-if="trafficStatus.canManage"
            class="mt-4 flex flex-wrap gap-2"
            role="group"
            aria-label="Set traffic status"
        >
            <button
                v-for="option in STATUS_OPTIONS"
                :key="option"
                type="button"
                :aria-pressed="trafficStatus.status === option"
                :disabled="pending"
                class="flex items-center gap-1.5 rounded-md border p-2 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50"
                :class="[
                    STATUS_STYLES[option].bg,
                    trafficStatus.status === option
                        ? STATUS_STYLES[option].borderSelected
                        : [STATUS_STYLES[option].borderIdle, 'hover:border-slate-300'],
                    STATUS_STYLES[option].iconColor,
                ]"
                @click="selectStatus(option)"
            >
                <AppIcon
                    v-if="trafficStatus.status === option"
                    name="check"
                    class="h-3.5 w-3.5"
                />
                {{ STATUS_STYLES[option].label }}
            </button>
        </div>
    </article>
</template>
