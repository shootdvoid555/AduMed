<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import {
    SOURCE_LABELS,
    TYPE_LABELS,
    type AnalyticsFilterState,
    type FilterOptions,
} from '@/composables/useAnalyticsFilters';
import { computed } from 'vue';

export type ExtraChip = { key: string; label: string; remove?: () => void };

const props = defineProps<{
    filters: AnalyticsFilterState;
    options: FilterOptions;
    extra?: ExtraChip[];
}>();

const emit = defineEmits<{ change: [filters: AnalyticsFilterState] }>();

type Chip = { key: string; label: string; remove?: () => void };

const without = <T,>(list: T[] | undefined, value: T): T[] =>
    (list ?? []).filter((v) => v !== value);

const chips = computed<Chip[]>(() => {
    const f = props.filters;
    const list: Chip[] = [...(props.extra ?? [])];

    if (f.type)
        list.push({
            key: 'type',
            label: TYPE_LABELS[f.type],
            remove: () => emit('change', { ...f, type: undefined }),
        });
    for (const id of f.college ?? []) {
        const name =
            props.options.colleges.find((c) => c.id === id)?.name ??
            `College ${id}`;
        list.push({
            key: `college-${id}`,
            label: name,
            remove: () =>
                emit('change', { ...f, college: without(f.college, id) }),
        });
    }
    for (const id of f.department ?? []) {
        const name =
            props.options.departments.find((d) => d.id === id)?.name ??
            `Department ${id}`;
        list.push({
            key: `department-${id}`,
            label: name,
            remove: () =>
                emit('change', { ...f, department: without(f.department, id) }),
        });
    }
    for (const key of f.unit ?? []) {
        list.push({
            key: `unit-${key}`,
            label: 'Unassigned or older unit',
            remove: () => emit('change', { ...f, unit: without(f.unit, key) }),
        });
    }
    for (const name of f.symptom ?? []) {
        list.push({
            key: `symptom-${name}`,
            label: name,
            remove: () =>
                emit('change', { ...f, symptom: without(f.symptom, name) }),
        });
    }
    for (const key of f.branch ?? []) {
        const name =
            props.options.branches.find((b) => b.key === key)?.name ??
            `Branch ${key}`;
        list.push({
            key: `branch-${key}`,
            label: name,
            remove: () =>
                emit('change', { ...f, branch: without(f.branch, key) }),
        });
    }
    for (const source of f.source ?? []) {
        list.push({
            key: `source-${source}`,
            label: SOURCE_LABELS[source],
            remove: () =>
                emit('change', { ...f, source: without(f.source, source) }),
        });
    }

    return list;
});

const removable = computed(() => chips.value.filter((c) => c.remove));

const clearAll = () => {
    emit('change', { days: props.filters.days, shift: props.filters.shift });
};
</script>

<template>
    <div
        v-if="chips.length"
        class="flex flex-wrap items-center gap-2"
        role="list"
        aria-label="Active filters"
    >
        <span
            v-for="chip in chips"
            :key="chip.key"
            role="listitem"
            class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white py-1 pl-3 text-xs font-medium text-slate-700"
            :class="chip.remove ? 'pr-1' : 'pr-3'"
        >
            {{ chip.label }}
            <button
                v-if="chip.remove"
                type="button"
                class="rounded-full p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                :aria-label="`Remove filter ${chip.label}`"
                @click="chip.remove()"
            >
                <AppIcon name="x-mark" class="h-3.5 w-3.5" />
            </button>
        </span>
        <button
            v-if="removable.length"
            type="button"
            class="rounded-md px-2 py-1 text-xs font-semibold text-brand-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            @click="clearAll"
        >
            Clear all
        </button>
    </div>
</template>
