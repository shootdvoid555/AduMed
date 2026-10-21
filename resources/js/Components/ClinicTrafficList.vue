<script setup lang="ts">
import StatusBadge from '@/Components/StatusBadge.vue';
import { statusTone } from '@/statusTones';

export type ClinicTrafficBranch = {
    id: number;
    name: string;
    count: number;
    level: 'low' | 'moderate' | 'high';
    updatedAt: string | null;
};

defineProps<{
    branches: ClinicTrafficBranch[];
}>();

function formatUpdatedAt(value: string | null): string {
    if (!value) return 'No reports yet';

    return `Updated ${new Date(value.replace(' ', 'T')).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    })}`;
}
</script>

<template>
    <section
        class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
        aria-labelledby="clinic-traffic-title"
    >
        <h2 id="clinic-traffic-title" class="text-base font-semibold text-slate-900">
            Clinic foot traffic
        </h2>
        <p class="mt-1 text-sm text-slate-600">
            Reported manually by on-site clinic staff. These are indicative
            traffic levels, not a guaranteed real-time count or a confirmed
            capacity limit.
        </p>

        <ul v-if="branches.length" class="mt-4 space-y-2">
            <li
                v-for="branch in branches"
                :key="branch.id"
                class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-4 py-3"
            >
                <div>
                    <p class="text-sm font-semibold text-slate-800">
                        {{ branch.name }}
                    </p>
                    <p class="text-xs text-slate-500">
                        {{ formatUpdatedAt(branch.updatedAt) }}
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-lg font-semibold text-slate-900">
                        {{ branch.count }}
                    </span>
                    <StatusBadge class="capitalize" :tone="statusTone(branch.level)">
                        {{ branch.level }}
                    </StatusBadge>
                </div>
            </li>
        </ul>

        <div
            v-else
            class="mt-4 rounded-md border border-dashed border-slate-300 px-3 py-4 text-sm text-slate-500"
        >
            No clinic branches available right now.
        </div>
    </section>
</template>
