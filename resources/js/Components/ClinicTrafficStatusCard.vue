<script setup lang="ts">
import MetricGlyph from '@/Components/Analytics/MetricGlyph.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import AppIcon from '@/Components/AppIcon.vue';
import Dropdown from '@/Components/Dropdown.vue';
import { useToast } from '@/composables/useToast';
import { computed, ref } from 'vue';

export type TrafficStatusValue =
    | 'low'
    | 'moderate'
    | 'slightly_crowded'
    | 'overcrowded';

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
 * statusTones.ts because these bg/border/text/dot pairs are specific to this
 * card's own background and dropdown option styling, not a generic badge tone.
 */
const STATUS_STYLES: Record<
    TrafficStatusValue,
    {
        label: string;
        cardBg: string;
        cardBorder: string;
        textColor: string;
        iconColor: string;
        dot: string;
    }
> = {
    low: {
        label: 'Low Traffic',
        cardBg: 'bg-emerald-50',
        cardBorder: 'border-emerald-200',
        textColor: 'text-emerald-900',
        iconColor: 'text-emerald-700',
        dot: 'bg-emerald-500',
    },
    moderate: {
        label: 'Moderate Traffic',
        cardBg: 'bg-amber-50',
        cardBorder: 'border-amber-200',
        textColor: 'text-amber-900',
        iconColor: 'text-amber-700',
        dot: 'bg-amber-500',
    },
    slightly_crowded: {
        label: 'Slightly Crowded',
        cardBg: 'bg-orange-50',
        cardBorder: 'border-orange-200',
        textColor: 'text-orange-900',
        iconColor: 'text-orange-700',
        dot: 'bg-orange-500',
    },
    overcrowded: {
        label: 'Overcrowded',
        cardBg: 'bg-red-50',
        cardBorder: 'border-red-200',
        textColor: 'text-red-900',
        iconColor: 'text-red-700',
        dot: 'bg-red-500',
    },
};

const STATUS_OPTIONS = Object.keys(STATUS_STYLES) as TrafficStatusValue[];

const props = defineProps<{
    trafficStatus: TrafficStatus | null;
    availableBranches?: string[];
    canToggleBranch?: boolean;
}>();

const otherStatusOptions = computed(() =>
    STATUS_OPTIONS.filter((option) => option !== props.trafficStatus?.status),
);

const otherBranchOptions = computed(() =>
    (props.availableBranches ?? []).filter(
        (branch) => branch !== props.trafficStatus?.branchName,
    ),
);

const emit = defineEmits<{
    changed: [status: TrafficStatus];
    'view-branch': [branch: string];
}>();

const { error: toastError } = useToast();

const pending = ref(false);

const getCsrfToken = (): string =>
    document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content') ?? '';

async function selectStatus(value: TrafficStatusValue) {
    if (
        !props.trafficStatus ||
        pending.value ||
        value === props.trafficStatus.status
    ) {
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
            toastError(
                `Couldn't update traffic status for ${props.trafficStatus.branchName}. Please try again.`,
            );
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
        toastError(
            `Couldn't reach the server to update ${props.trafficStatus.branchName}. Check your connection and try again.`,
        );
    } finally {
        pending.value = false;
    }
}

function formatUpdatedAt(value: string | null): string {
    if (!value) return 'No reports yet';

    return `Updated ${new Date(value.replace(' ', 'T')).toLocaleTimeString(
        undefined,
        {
            hour: 'numeric',
            minute: '2-digit',
        },
    )}`;
}
</script>

<template>
    <article
        v-if="trafficStatus"
        class="relative flex min-h-[140px] flex-col rounded-[10px] border px-3 py-[17px] text-[#565A7A] shadow-sm transition-colors"
        :class="[
            STATUS_STYLES[trafficStatus.status].cardBg,
            STATUS_STYLES[trafficStatus.status].cardBorder,
        ]"
        aria-labelledby="traffic-status-title"
    >
        <div
            class="pointer-events-none absolute inset-0 overflow-hidden rounded-[10px] opacity-[0.22]"
            aria-hidden="true"
        >
            <MetricGlyph
                name="users"
                class="absolute -right-[5px] -top-[18px] h-[87px] w-[87px]"
                :class="STATUS_STYLES[trafficStatus.status].iconColor"
            />
        </div>
        <span
            class="absolute right-3 top-[14px] z-10 inline-flex items-center gap-1 rounded-full border bg-white px-2 py-0.5 text-[11px] font-semibold leading-none text-[#334155]"
            :class="STATUS_STYLES[trafficStatus.status].cardBorder"
        >
            <span
                class="h-1.5 w-1.5 rounded-full"
                :class="STATUS_STYLES[trafficStatus.status].dot"
                aria-hidden="true"
            />
            Live
        </span>

        <div class="relative flex items-start gap-1 pr-[64px]">
            <p
                id="traffic-status-title"
                class="text-sm leading-[1.15] tracking-[-0.025em]"
            >
                Clinic Traffic Status
            </p>
            <span class="relative z-10 mt-0.5 shrink-0">
                <WidgetInfo
                    label="About clinic traffic status"
                    :source="`Clinic traffic report for ${trafficStatus.branchName}, updated live`"
                    >How busy the clinic is right now, as last reported by
                    clinic staff for this branch.</WidgetInfo
                >
            </span>
        </div>

        <p
            class="relative mt-1.5 text-[32px] font-semibold leading-[1.1] tracking-[-0.025em]"
            :class="STATUS_STYLES[trafficStatus.status].textColor"
        >
            {{ trafficStatus.label }}
        </p>

        <div
            class="relative mt-auto flex flex-wrap items-end justify-between gap-x-2 gap-y-1 pt-1"
        >
            <p class="text-[11px] leading-snug">
                {{ trafficStatus.branchName }} ·
                <span v-if="pending" class="inline-flex items-center gap-1.5">
                    <span
                        class="h-3 w-3 animate-spin rounded-full border-2 border-slate-300 border-t-transparent"
                    />
                    Saving…
                </span>
                <span v-else>{{ formatUpdatedAt(trafficStatus.updatedAt) }}</span>
            </p>

            <Dropdown v-if="trafficStatus.canManage" align="right" width="48">
                <template #trigger>
                    <button
                        type="button"
                        :disabled="pending"
                        aria-label="Change traffic status"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-md border bg-white/70 px-3 text-xs font-semibold shadow-sm transition hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50"
                        :class="[
                            STATUS_STYLES[trafficStatus.status].cardBorder,
                            STATUS_STYLES[trafficStatus.status].textColor,
                        ]"
                    >
                        Change status
                        <AppIcon name="chevron-down" class="h-3.5 w-3.5" />
                    </button>
                </template>
                <template #content>
                    <button
                        v-for="option in otherStatusOptions"
                        :key="option"
                        type="button"
                        :disabled="pending"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-50"
                        @click="selectStatus(option)"
                    >
                        <span
                            class="h-2 w-2 rounded-full"
                            :class="STATUS_STYLES[option].dot"
                        />
                        {{ STATUS_STYLES[option].label }}
                    </button>
                </template>
            </Dropdown>
            <Dropdown
                v-else-if="canToggleBranch && otherBranchOptions.length"
                align="right"
                width="48"
            >
                <template #trigger>
                    <button
                        type="button"
                        aria-label="View another clinic branch"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-md border bg-white/70 px-3 text-xs font-semibold shadow-sm transition hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1"
                        :class="[
                            STATUS_STYLES[trafficStatus.status].cardBorder,
                            STATUS_STYLES[trafficStatus.status].textColor,
                        ]"
                    >
                        View branch
                        <AppIcon name="chevron-down" class="h-3.5 w-3.5" />
                    </button>
                </template>
                <template #content>
                    <button
                        v-for="branch in otherBranchOptions"
                        :key="branch"
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 transition hover:bg-slate-100"
                        @click="emit('view-branch', branch)"
                    >
                        {{ branch }}
                    </button>
                </template>
            </Dropdown>
        </div>
    </article>

    <article
        v-else
        class="relative flex min-h-[140px] flex-col rounded-[10px] border border-slate-200 bg-slate-50 px-3 py-[17px] text-[#565A7A] shadow-sm"
        aria-labelledby="traffic-status-title"
    >
        <span
            class="absolute right-3 top-[14px] z-10 inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-semibold leading-none text-[#334155]"
        >
            Live
        </span>
        <p
            id="traffic-status-title"
            class="pr-[64px] text-sm leading-[1.15] tracking-[-0.025em]"
        >
            Clinic Traffic
        </p>
        <p class="mt-1.5 text-sm text-slate-600">
            No clinic-specific traffic status applies to this account.
        </p>

        <div
            v-if="canToggleBranch && (availableBranches ?? []).length"
            class="mt-auto flex justify-end pt-1"
        >
            <Dropdown align="right" width="48">
                <template #trigger>
                    <button
                        type="button"
                        aria-label="View a clinic branch"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1"
                    >
                        View branch
                        <AppIcon name="chevron-down" class="h-3.5 w-3.5" />
                    </button>
                </template>
                <template #content>
                    <button
                        v-for="branch in availableBranches"
                        :key="branch"
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 transition hover:bg-slate-100"
                        @click="emit('view-branch', branch)"
                    >
                        {{ branch }}
                    </button>
                </template>
            </Dropdown>
        </div>
    </article>
</template>
