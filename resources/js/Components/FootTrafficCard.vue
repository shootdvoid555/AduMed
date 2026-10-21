<script setup lang="ts">
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { useToast } from '@/composables/useToast';
import { statusTone } from '@/statusTones';
import { ref } from 'vue';

export type FootTrafficBranch = {
    clinicId: number;
    branchName: string;
    count: number;
    level: 'low' | 'moderate' | 'high';
    updatedAt: string | null;
    canEdit: boolean;
};

defineProps<{
    branches: FootTrafficBranch[];
}>();

const emit = defineEmits<{ changed: [branch: FootTrafficBranch] }>();

const { error: toastError } = useToast();

const pending = ref<Record<number, boolean>>({});

const getCsrfToken = (): string =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function adjust(branch: FootTrafficBranch, direction: 'increment' | 'decrement') {
    if (pending.value[branch.clinicId] || (direction === 'decrement' && branch.count <= 0)) {
        return;
    }

    pending.value[branch.clinicId] = true;

    try {
        const response = await fetch(route('dashboard.foot-traffic.update', branch.clinicId), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ direction }),
        });

        if (!response.ok) {
            // The displayed count stays exactly as it was — nothing here is
            // optimistic, so there is nothing to roll back.
            toastError(`Couldn't update foot traffic for ${branch.branchName}. Please try again.`);
            return;
        }

        const data = await response.json();

        // The server's response is authoritative — the displayed count only
        // changes once it confirms the new value, never optimistically.
        emit('changed', {
            ...branch,
            count: data.current_count,
            level: data.level,
            updatedAt: data.updated_at,
        });
    } catch {
        // A thrown fetch (offline, DNS failure, etc.) is handled the same
        // way as a non-2xx response: no unhandled rejection, no count change.
        toastError(`Couldn't reach the server to update ${branch.branchName}. Check your connection and try again.`);
    } finally {
        pending.value[branch.clinicId] = false;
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
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
        aria-labelledby="foot-traffic-title"
    >
        <div class="flex items-center gap-1.5">
            <h2
                id="foot-traffic-title"
                class="text-base font-semibold text-slate-900"
            >
                Clinic Foot Traffic
            </h2>
            <WidgetInfo
                label="About foot traffic"
                source="Manually reported by on-site clinic staff."
            >
                A count of people currently at the branch, adjusted by staff
                with the plus/minus controls. Levels are provisional
                estimates, not confirmed branch capacity limits.
            </WidgetInfo>
        </div>

        <ul v-if="branches.length" class="mt-4 space-y-3">
            <li
                v-for="branch in branches"
                :key="branch.clinicId"
                class="rounded-lg border border-slate-200 px-4 py-3"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-slate-800">
                            {{ branch.branchName }}
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ formatUpdatedAt(branch.updatedAt) }}
                        </p>
                    </div>

                    <div class="flex items-center gap-3">
                        <StatusBadge class="capitalize" :tone="statusTone(branch.level)">
                            {{ branch.level }}
                        </StatusBadge>
                        <span class="w-10 text-right text-2xl font-semibold tracking-tight text-slate-900">
                            {{ branch.count }}
                        </span>

                        <div v-if="branch.canEdit" class="flex items-center gap-1.5">
                            <button
                                type="button"
                                class="flex h-8 w-8 items-center justify-center rounded-md border border-slate-300 bg-white text-base font-semibold text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="pending[branch.clinicId] || branch.count <= 0"
                                :aria-label="`Decrease foot traffic for ${branch.branchName}`"
                                @click="adjust(branch, 'decrement')"
                            >
                                &minus;
                            </button>
                            <button
                                type="button"
                                class="flex h-8 w-8 items-center justify-center rounded-md border border-slate-300 bg-white text-base font-semibold text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="pending[branch.clinicId]"
                                :aria-label="`Increase foot traffic for ${branch.branchName}`"
                                @click="adjust(branch, 'increment')"
                            >
                                +
                            </button>
                        </div>
                    </div>
                </div>
            </li>
        </ul>

        <p v-else class="mt-4 text-sm text-slate-500">
            No clinic branches to report foot traffic for.
        </p>
    </article>
</template>
