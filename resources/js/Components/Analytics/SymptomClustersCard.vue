<script setup lang="ts">
import AnalyticsDetailModal from '@/Components/Analytics/AnalyticsDetailModal.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import StatusBadge, { type StatusTone } from '@/Components/StatusBadge.vue';
import {
    formatDay,
    symptomColor,
    TYPE_LABELS,
} from '@/composables/useAnalyticsFilters';
import {
    confirmOutbreak,
    dismissOutbreak,
    undoReview,
} from '@/composables/useOutbreakReview';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

export type ClusterStatus =
    | 'Warning'
    | 'Outbreak'
    | 'Dismissed'
    | 'Below threshold';

export type Cluster = {
    status: ClusterStatus;
    symptom: string;
    symptom_key: number;
    unit_key: number;
    unit_type: string;
    college_id: number | null;
    department_id: number | null;
    unit_name: string;
    patient_type: 'student' | 'employee';
    cases: number;
    threshold: number;
    attack_rate: number | null;
    first_detected: string;
    episode_start: string | null;
    episode_end: string | null;
    review: {
        id: number;
        status: 'confirmed' | 'dismissed';
        by: string;
        at: string;
        note: string | null;
    } | null;
};

const props = defineProps<{
    clusters: Cluster[];
    rangeText: string;
    sourceText: string;
    emptyText: string;
    sortBy: 'status' | 'attack_rate';
}>();

const emit = defineEmits<{ select: [cluster: Cluster] }>();

const STATUS_TONE: Record<ClusterStatus, StatusTone> = {
    Warning: 'warning',
    Outbreak: 'danger',
    Dismissed: 'neutral',
    'Below threshold': 'neutral',
};
const STATUS_RANK: Record<ClusterStatus, number> = {
    Warning: 0,
    Outbreak: 1,
    Dismissed: 2,
    'Below threshold': 3,
};

const PREVIEW_SIZE = 5;
const showModal = ref(false);
const search = ref('');
const modalSortBy = ref<'status' | 'attack_rate'>('status');
const statusFilter = ref<'all' | ClusterStatus>('all');

const sorted = computed(() => {
    if (props.sortBy === 'attack_rate') {
        return [...props.clusters].sort(
            (a, b) =>
                (b.attack_rate ?? -1) - (a.attack_rate ?? -1) ||
                b.cases - a.cases,
        );
    }
    return props.clusters; // already Warning/Outbreak first, then attack rate, from the server
});

// The card itself only ever shows a short, fixed-size preview now; the full
// list lives in the modal. Priority: Warning first, then Outbreak, then
// highest cases.
const preview = computed(() => {
    const needsAttention = sorted.value.filter(
        (c) => c.status === 'Warning' || c.status === 'Outbreak',
    );
    const rest = sorted.value
        .filter((c) => c.status !== 'Warning' && c.status !== 'Outbreak')
        .sort((a, b) => b.cases - a.cases);

    return [...needsAttention, ...rest].slice(0, PREVIEW_SIZE);
});

const modalSorted = computed(() => {
    if (modalSortBy.value === 'attack_rate') {
        return [...props.clusters].sort(
            (a, b) =>
                (b.attack_rate ?? -1) - (a.attack_rate ?? -1) ||
                b.cases - a.cases,
        );
    }
    return [...props.clusters].sort(
        (a, b) =>
            STATUS_RANK[a.status] - STATUS_RANK[b.status] || b.cases - a.cases,
    );
});

const searched = computed(() => {
    const byStatus =
        statusFilter.value === 'all'
            ? modalSorted.value
            : modalSorted.value.filter((c) => c.status === statusFilter.value);
    const q = search.value.trim().toLowerCase();
    if (!q) return byStatus;
    return byStatus.filter(
        (c) =>
            c.symptom.toLowerCase().includes(q) ||
            c.unit_name.toLowerCase().includes(q),
    );
});

const select = (cluster: Cluster) => {
    showModal.value = false;
    emit('select', cluster);
};

/** Opened from the dashboard's status strip "Review" button, pre-filtered to Warnings. */
function openWithStatus(status: 'all' | ClusterStatus) {
    statusFilter.value = status;
    showModal.value = true;
}
defineExpose({ openWithStatus });

// ─── Review actions (Confirm / Dismiss / Undo) ─────────────────────────────
// A small confirm step with an optional note, shown inline below the row
// instead of a modal-on-modal. Re-fetches only clusters/tiles afterward, so
// the dashboard's filters and scroll position are untouched.

const pending = ref<{
    cluster: Cluster;
    decision: 'confirmed' | 'dismissed';
} | null>(null);
const note = ref('');
const saving = ref(false);
const actionError = ref<string | null>(null);

function startAction(cluster: Cluster, decision: 'confirmed' | 'dismissed') {
    pending.value = { cluster, decision };
    note.value = '';
    actionError.value = null;
}

function cancelAction() {
    if (saving.value) return;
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

async function submitAction() {
    if (!pending.value) return;
    saving.value = true;
    actionError.value = null;
    try {
        const { cluster, decision } = pending.value;
        // Review actions are only offered while status === 'Warning', which
        // the server only produces when episode_start is set.
        if (cluster.episode_start === null) return;
        const reviewable = { ...cluster, episode_start: cluster.episode_start };
        if (decision === 'confirmed') {
            await confirmOutbreak(reviewable, note.value);
        } else {
            await dismissOutbreak(reviewable, note.value);
        }
        pending.value = null;
        router.reload({ only: ['clusters', 'tiles'] });
    } catch {
        actionError.value = 'Could not save this decision. Try again.';
    } finally {
        saving.value = false;
    }
}

const undoingId = ref<number | null>(null);
const pendingUndo = ref<Cluster | null>(null);

function startUndo(cluster: Cluster) {
    pendingUndo.value = cluster;
    actionError.value = null;
}

function cancelUndo() {
    if (undoingId.value !== null) return;
    pendingUndo.value = null;
}

async function confirmUndo() {
    const cluster = pendingUndo.value;
    if (!cluster?.review) return;
    undoingId.value = cluster.review.id;
    try {
        await undoReview(cluster.review.id);
        pendingUndo.value = null;
        router.reload({ only: ['clusters', 'tiles'] });
    } catch {
        actionError.value = 'Could not undo this decision. Try again.';
    } finally {
        undoingId.value = null;
    }
}
</script>

<template>
    <article
        id="symptom-clusters"
        tabindex="-1"
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm focus:outline-none sm:p-5"
        aria-labelledby="clusters-title"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-1.5">
                    <h2
                        id="clusters-title"
                        class="text-base font-semibold text-slate-900"
                    >
                        Symptom clusters
                    </h2>
                    <WidgetInfo
                        label="About symptom clusters"
                        :source="sourceText"
                        width="lg"
                    >
                        Each row is one symptom in one college or office. A
                        Warning means the case rule tripped and needs a staff
                        decision.
                        <template #details>
                            <ul class="mt-0.5 list-disc space-y-0.5 pl-4">
                                <li>
                                    Rule: cases over 7 days reach the required
                                    count, which is the attack rate threshold
                                    applied to the unit's population, and never
                                    fewer than 3 cases. The Threshold column
                                    shows that count.
                                </li>
                                <li>
                                    Confirming makes it an Outbreak; dismissing
                                    clears it until a new episode trips again.
                                </li>
                                <li>Cases: the total in the date range.</li>
                                <li>
                                    Attack rate: cases ÷ unit population × 100.
                                </li>
                            </ul>
                        </template>
                    </WidgetInfo>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    Clusters detected from completed consultations,
                    {{ rangeText }}
                </p>
            </div>
            <button
                v-if="clusters.length > 0"
                type="button"
                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                @click="openWithStatus('all')"
            >
                View all clusters ({{ clusters.length }})
            </button>
        </div>

        <div
            v-if="clusters.length === 0"
            class="mt-4 flex min-h-[10rem] flex-col items-center justify-center gap-2 px-4 text-center"
        >
            <AppIcon name="activity" class="h-8 w-8 text-slate-300" />
            <p class="text-sm font-medium text-slate-500">{{ emptyText }}</p>
        </div>

        <div v-else class="relative mt-4 overflow-x-auto">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <caption class="sr-only">
                    Symptom clusters by college or office. Select a row to see
                    the records.
                </caption>
                <thead>
                    <tr
                        class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"
                    >
                        <th scope="col" class="py-2 pr-3">Status</th>
                        <th scope="col" class="py-2 pr-3">Symptom</th>
                        <th scope="col" class="py-2 pr-3">College or office</th>
                        <th scope="col" class="py-2 pr-3 text-right">Cases</th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Threshold
                        </th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Attack rate
                        </th>
                        <th scope="col" class="py-2 pr-3">First detected</th>
                        <th scope="col" class="w-8 py-2">
                            <span class="sr-only">Open records</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="cluster in preview"
                        :key="`${cluster.symptom}-${cluster.unit_key}`"
                        class="cursor-pointer border-b border-slate-100 last:border-0 focus-within:bg-slate-50 hover:bg-slate-50"
                        @click="select(cluster)"
                    >
                        <td class="py-2.5 pr-3">
                            <StatusBadge :tone="STATUS_TONE[cluster.status]">{{
                                cluster.status
                            }}</StatusBadge>
                        </td>
                        <td class="py-2.5 pr-3 font-medium text-slate-800">
                            <span
                                class="mr-1.5 inline-block h-2.5 w-2.5 rounded-full align-middle"
                                :style="{
                                    backgroundColor: symptomColor(
                                        cluster.symptom_key,
                                    ),
                                }"
                                aria-hidden="true"
                            />
                            {{ cluster.symptom }}
                        </td>
                        <td class="py-2.5 pr-3 text-slate-700">
                            {{ cluster.unit_name }}
                            <span class="ml-1 text-xs text-slate-400"
                                >({{ TYPE_LABELS[cluster.patient_type] }})</span
                            >
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                        >
                            {{ cluster.cases }}
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-600"
                        >
                            {{ cluster.threshold }}
                        </td>
                        <td
                            class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                        >
                            {{
                                cluster.attack_rate === null
                                    ? 'n/a'
                                    : `${cluster.attack_rate}%`
                            }}
                        </td>
                        <td class="py-2.5 pr-3 text-slate-600">
                            {{ formatDay(cluster.first_detected) }}
                        </td>
                        <td class="py-2.5 text-right">
                            <button
                                type="button"
                                class="rounded p-1 text-slate-400 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :aria-label="`Show records for ${cluster.symptom} in ${cluster.unit_name}`"
                                @click.stop="select(cluster)"
                            >
                                <AppIcon name="chevron-right" class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-if="clusters.length > preview.length"
                class="mt-2 text-xs text-slate-500"
            >
                Showing the top {{ preview.length }} of {{ clusters.length }}
                clusters. View all clusters to see the rest.
            </p>
        </div>
    </article>

    <AnalyticsDetailModal
        :show="showModal"
        title="Symptom clusters"
        :subtitle="`${searched.length} of ${clusters.length} clusters, ${rangeText}`"
        max-width="4xl"
        @close="showModal = false"
    >
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <label class="min-w-[12rem] flex-1">
                <span class="sr-only">Search clusters</span>
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search by symptom or college/office"
                    class="w-full rounded-lg border border-slate-200 px-3 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                />
            </label>
            <label
                class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700"
            >
                <span class="font-normal text-slate-500">Status:</span>
                <select
                    v-model="statusFilter"
                    class="border-0 bg-transparent p-0 pr-6 text-xs font-semibold focus:ring-0"
                >
                    <option value="all">All</option>
                    <option value="Warning">Warning</option>
                    <option value="Outbreak">Outbreak</option>
                    <option value="Dismissed">Dismissed</option>
                    <option value="Below threshold">Below threshold</option>
                </select>
            </label>
            <div
                class="flex items-center gap-1.5"
                role="group"
                aria-label="Sort clusters"
            >
                <button
                    type="button"
                    :class="[
                        'rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
                        modalSortBy === 'status'
                            ? 'border-slate-900 bg-slate-900 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                    ]"
                    :aria-pressed="modalSortBy === 'status'"
                    @click="modalSortBy = 'status'"
                >
                    Status
                </button>
                <button
                    type="button"
                    :class="[
                        'rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
                        modalSortBy === 'attack_rate'
                            ? 'border-slate-900 bg-slate-900 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                    ]"
                    :aria-pressed="modalSortBy === 'attack_rate'"
                    @click="modalSortBy = 'attack_rate'"
                >
                    Attack rate
                </button>
            </div>
        </div>

        <p
            v-if="actionError"
            class="mb-3 rounded-md bg-red-50 px-3 py-2 text-xs text-red-700"
            role="alert"
        >
            {{ actionError }}
        </p>

        <div
            v-if="searched.length === 0"
            class="flex min-h-[8rem] items-center justify-center text-sm text-slate-500"
        >
            No clusters match this search and filter.
        </div>

        <div v-else class="relative overflow-x-auto">
            <table class="w-full min-w-[48rem] text-left text-sm">
                <caption class="sr-only">
                    All symptom clusters by college or office. Select a row to
                    see the records, or use the buttons to confirm or dismiss a
                    Warning.
                </caption>
                <thead>
                    <tr
                        class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"
                    >
                        <th scope="col" class="py-2 pr-3">Status</th>
                        <th scope="col" class="py-2 pr-3">Symptom</th>
                        <th scope="col" class="py-2 pr-3">College or office</th>
                        <th scope="col" class="py-2 pr-3 text-right">Cases</th>
                        <th scope="col" class="py-2 pr-3 text-right">
                            Attack rate
                        </th>
                        <th scope="col" class="py-2 pr-3">First detected</th>
                        <th scope="col" class="py-2 pr-3">
                            <span class="sr-only">Review actions</span>
                        </th>
                        <th scope="col" class="w-8 py-2">
                            <span class="sr-only">Open records</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <template
                        v-for="cluster in searched"
                        :key="`${cluster.symptom}-${cluster.unit_key}`"
                    >
                        <tr
                            class="cursor-pointer border-b border-slate-100 last:border-0 focus-within:bg-slate-50 hover:bg-slate-50"
                            @click="select(cluster)"
                        >
                            <td class="py-2.5 pr-3">
                                <StatusBadge
                                    :tone="STATUS_TONE[cluster.status]"
                                    >{{ cluster.status }}</StatusBadge
                                >
                            </td>
                            <td class="py-2.5 pr-3 font-medium text-slate-800">
                                <span
                                    class="mr-1.5 inline-block h-2.5 w-2.5 rounded-full align-middle"
                                    :style="{
                                        backgroundColor: symptomColor(
                                            cluster.symptom_key,
                                        ),
                                    }"
                                    aria-hidden="true"
                                />
                                {{ cluster.symptom }}
                            </td>
                            <td class="py-2.5 pr-3 text-slate-700">
                                {{ cluster.unit_name }}
                                <span class="ml-1 text-xs text-slate-400"
                                    >({{
                                        TYPE_LABELS[cluster.patient_type]
                                    }})</span
                                >
                            </td>
                            <td
                                class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                            >
                                {{ cluster.cases }}
                            </td>
                            <td
                                class="py-2.5 pr-3 text-right tabular-nums text-slate-800"
                            >
                                {{
                                    cluster.attack_rate === null
                                        ? 'n/a'
                                        : `${cluster.attack_rate}%`
                                }}
                            </td>
                            <td class="py-2.5 pr-3 text-slate-600">
                                {{ formatDay(cluster.first_detected) }}
                            </td>
                            <td class="py-2.5 pr-3" @click.stop>
                                <div
                                    v-if="cluster.status === 'Warning'"
                                    class="flex gap-1.5"
                                >
                                    <button
                                        type="button"
                                        class="rounded-md border border-red-200 bg-red-50 px-2 py-1 text-xs font-semibold text-red-700 hover:bg-red-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                        @click="
                                            startAction(cluster, 'confirmed')
                                        "
                                    >
                                        Confirm outbreak
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                        @click="
                                            startAction(cluster, 'dismissed')
                                        "
                                    >
                                        Dismiss
                                    </button>
                                </div>
                                <button
                                    v-else-if="
                                        (cluster.status === 'Outbreak' ||
                                            cluster.status === 'Dismissed') &&
                                        cluster.review
                                    "
                                    type="button"
                                    class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-50"
                                    :disabled="undoingId === cluster.review.id"
                                    @click="startUndo(cluster)"
                                >
                                    {{
                                        undoingId === cluster.review.id
                                            ? 'Undoing…'
                                            : 'Undo'
                                    }}
                                </button>
                            </td>
                            <td class="py-2.5 text-right" @click.stop>
                                <button
                                    type="button"
                                    class="rounded p-1 text-slate-400 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                    :aria-label="`Show records for ${cluster.symptom} in ${cluster.unit_name}`"
                                    @click="select(cluster)"
                                >
                                    <AppIcon
                                        name="chevron-right"
                                        class="h-4 w-4"
                                    />
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </AnalyticsDetailModal>

    <ConfirmDialog
        :show="pending !== null"
        :title="pendingTitle"
        :message="pendingMessage"
        :icon="pendingIcon"
        :tone="pendingTone"
        :confirm-label="pendingConfirmLabel"
        :processing="saving"
        processing-label="Saving…"
        note-label="Note (optional)"
        :note="note"
        @update:note="note = $event"
        :error="actionError"
        @confirm="submitAction"
        @cancel="cancelAction"
    />

    <ConfirmDialog
        :show="pendingUndo !== null"
        :title="
            pendingUndo
                ? `Undo the decision for ${pendingUndo.symptom} in ${pendingUndo.unit_name}?`
                : ''
        "
        message="This returns the cluster to Warning, as if it had not been reviewed yet."
        icon="refresh"
        tone="neutral"
        confirm-label="Undo decision"
        :processing="undoingId !== null"
        processing-label="Undoing…"
        :error="actionError"
        @confirm="confirmUndo"
        @cancel="cancelUndo"
    />
</template>
