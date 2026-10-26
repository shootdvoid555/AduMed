<script setup lang="ts">
import type { Cluster } from '@/Components/Analytics/SymptomClustersCard.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatDay, TYPE_LABELS } from '@/composables/useAnalyticsFilters';
import {
    confirmOutbreak,
    dismissOutbreak,
} from '@/composables/useOutbreakReview';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

// Content for the Active Outbreaks metric card's detail modal: confirmed
// outbreaks, with the Warnings waiting on a staff decision shown above them.

const props = defineProps<{ clusters: Cluster[]; rangeLabel: string }>();
const emit = defineEmits<{ select: [cluster: Cluster] }>();

const warnings = computed(() =>
    props.clusters
        .filter((c) => c.status === 'Warning')
        .sort((a, b) => b.cases - a.cases),
);
const outbreaks = computed(() =>
    props.clusters
        .filter((c) => c.status === 'Outbreak')
        .sort((a, b) => b.cases - a.cases),
);

const saving = ref<string | null>(null);
const error = ref<string | null>(null);

const rowKey = (c: Cluster) => `${c.symptom}-${c.unit_key}`;

const pending = ref<{
    cluster: Cluster;
    decision: 'confirmed' | 'dismissed';
} | null>(null);

function startDecide(cluster: Cluster, decision: 'confirmed' | 'dismissed') {
    pending.value = { cluster, decision };
    error.value = null;
}

function cancelDecide() {
    if (saving.value !== null) return;
    pending.value = null;
}

const pendingTitle = computed(() => {
    if (!pending.value) return '';
    const { cluster, decision } = pending.value;
    return decision === 'confirmed'
        ? `Confirm ${cluster.symptom} in ${cluster.unit_name} as an outbreak?`
        : `Dismiss the ${cluster.symptom} warning in ${cluster.unit_name}?`;
});
const pendingMessage = computed(() => {
    if (!pending.value) return '';
    return pending.value.decision === 'confirmed'
        ? 'This counts the cluster as an Active Outbreak on the dashboard. You can undo this afterward.'
        : 'This clears the warning until a new episode trips again. You can undo this afterward.';
});
const pendingIcon = computed(() =>
    pending.value?.decision === 'confirmed'
        ? 'exclamation-triangle'
        : 'x-circle',
);
const pendingTone = computed(() =>
    pending.value?.decision === 'confirmed' ? 'danger' : 'warning',
);
const pendingConfirmLabel = computed(() =>
    pending.value?.decision === 'confirmed'
        ? 'Confirm outbreak'
        : 'Dismiss warning',
);

async function confirmDecide() {
    if (!pending.value) return;
    const { cluster, decision } = pending.value;
    if (cluster.episode_start === null) return;
    saving.value = rowKey(cluster);
    error.value = null;
    try {
        const reviewable = { ...cluster, episode_start: cluster.episode_start };
        if (decision === 'confirmed') {
            await confirmOutbreak(reviewable);
        } else {
            await dismissOutbreak(reviewable);
        }
        pending.value = null;
        router.reload({ only: ['clusters', 'tiles'] });
    } catch {
        error.value = 'Could not save this decision. Try again.';
    } finally {
        saving.value = null;
    }
}
</script>

<template>
    <div class="space-y-5">
        <p
            v-if="error"
            class="rounded-md bg-red-50 px-3 py-2 text-xs text-red-700"
            role="alert"
        >
            {{ error }}
        </p>

        <section>
            <h3
                class="flex items-center gap-1.5 text-sm font-semibold text-slate-700"
            >
                <StatusBadge tone="warning">Warning</StatusBadge>
                Needs a decision
            </h3>
            <ul v-if="warnings.length" class="mt-2 divide-y divide-slate-100">
                <li
                    v-for="cluster in warnings"
                    :key="rowKey(cluster)"
                    class="flex items-center justify-between gap-3 py-2.5 text-sm"
                >
                    <button
                        type="button"
                        class="min-w-0 flex-1 text-left hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                        @click="emit('select', cluster)"
                    >
                        <span class="font-medium text-slate-800">{{
                            cluster.symptom
                        }}</span>
                        <span class="text-slate-500">
                            in {{ cluster.unit_name }} ({{
                                TYPE_LABELS[cluster.patient_type]
                            }}), {{ cluster.cases }} cases</span
                        >
                    </button>
                    <div class="flex shrink-0 gap-1.5">
                        <button
                            type="button"
                            class="rounded-md border border-red-200 bg-red-50 px-2 py-1 text-xs font-semibold text-red-700 hover:bg-red-100 disabled:opacity-50"
                            :disabled="saving === rowKey(cluster)"
                            @click="startDecide(cluster, 'confirmed')"
                        >
                            Confirm
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-50"
                            :disabled="saving === rowKey(cluster)"
                            @click="startDecide(cluster, 'dismissed')"
                        >
                            Dismiss
                        </button>
                    </div>
                </li>
            </ul>
            <p v-else class="mt-2 text-sm text-slate-500">
                No warnings pending.
            </p>
        </section>

        <section>
            <h3
                class="flex items-center gap-1.5 text-sm font-semibold text-slate-700"
            >
                <StatusBadge tone="danger">Outbreak</StatusBadge>
                Confirmed, {{ rangeLabel }}
            </h3>
            <ul v-if="outbreaks.length" class="mt-2 divide-y divide-slate-100">
                <li :key="rowKey(cluster)" v-for="cluster in outbreaks">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-3 py-2.5 text-left text-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                        @click="emit('select', cluster)"
                    >
                        <span>
                            <span class="font-medium text-slate-800">{{
                                cluster.symptom
                            }}</span>
                            <span class="text-slate-500">
                                in {{ cluster.unit_name }} ({{
                                    TYPE_LABELS[cluster.patient_type]
                                }})</span
                            >
                        </span>
                        <span class="shrink-0 text-right">
                            <span
                                class="block font-semibold tabular-nums text-slate-900"
                                >{{ cluster.cases }} cases</span
                            >
                            <span class="block text-xs text-slate-500"
                                >since
                                {{ formatDay(cluster.first_detected) }}</span
                            >
                        </span>
                    </button>
                </li>
            </ul>
            <p v-else class="mt-2 text-sm text-slate-500">
                No clusters at outbreak level.
            </p>
        </section>
    </div>

    <ConfirmDialog
        :show="pending !== null"
        :title="pendingTitle"
        :message="pendingMessage"
        :icon="pendingIcon"
        :tone="pendingTone"
        :confirm-label="pendingConfirmLabel"
        :processing="saving !== null"
        processing-label="Saving…"
        :error="error"
        @confirm="confirmDecide"
        @cancel="cancelDecide"
    />
</template>
