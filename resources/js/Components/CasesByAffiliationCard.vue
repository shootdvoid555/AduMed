<script setup lang="ts">
import { computed } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';

type AffiliationCase = {
    college: string | null;
    program: string | null;
    department: string | null;
    case_count: number;
};

const props = defineProps<{
    items: AffiliationCase[];
}>();

const highestCount = computed(() => Math.max(...props.items.map((item) => item.case_count), 1));

const affiliationLabel = (item: AffiliationCase) => (item.college ? `${item.college} ${item.program ?? ''}`.trim() : `${item.department ?? 'Unknown'} (Employee)`);
</script>

<template>
    <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Cases by Affiliation</h2>
                <p class="mt-1 text-xs text-slate-500">Actual clinic visits in the last 7 days, by college/program</p>
            </div>
        </div>

        <div
            v-if="items.length === 0"
            class="mt-4 flex h-56 flex-col items-center justify-center gap-2 text-center"
        >
            <AppIcon name="users" class="h-8 w-8 text-slate-300" />
            <p class="text-sm font-medium text-slate-500">No recorded visits in this window</p>
            <p class="text-xs text-slate-400">Completed consultations will appear here.</p>
        </div>

        <ul v-else class="mt-4 max-h-80 space-y-3 overflow-y-auto pr-1">
            <li v-for="item in items" :key="`${item.college}-${item.program ?? item.department}`" class="space-y-2">
                <div class="flex items-center justify-between gap-3 text-sm">
                    <span class="max-w-[16rem] truncate font-medium text-slate-600">
                        {{ affiliationLabel(item) }}
                    </span>
                    <span class="shrink-0 rounded-md bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-700">
                        {{ item.case_count }} case{{ item.case_count === 1 ? '' : 's' }}
                    </span>
                </div>
                <div class="h-3 rounded-full bg-slate-100">
                    <div
                        class="h-3 rounded-full bg-brand-600"
                        :style="{ width: `${Math.max((item.case_count / highestCount) * 100, 5)}%` }"
                    />
                </div>
            </li>
        </ul>
    </article>
</template>
