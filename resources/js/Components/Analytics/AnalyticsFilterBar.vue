<script setup lang="ts">
import FilterChips from '@/Components/Analytics/FilterChips.vue';
import FilterMultiSelect from '@/Components/Analytics/FilterMultiSelect.vue';
import InfoTip from '@/Components/Analytics/InfoTip.vue';
import AppIcon from '@/Components/AppIcon.vue';
import {
    SOURCE_LABELS,
    TYPE_LABELS,
    type AnalyticsFilterState,
    type FilterOptions,
    type WindowInfo,
} from '@/composables/useAnalyticsFilters';
import { computed } from 'vue';

const props = defineProps<{
    filters: AnalyticsFilterState;
    options: FilterOptions;
    window: WindowInfo;
}>();

const emit = defineEmits<{ change: [filters: AnalyticsFilterState] }>();

const DAY_OPTIONS = [3, 7, 14, 30] as const;

const update = (patch: Partial<AnalyticsFilterState>) =>
    emit('change', { ...props.filters, ...patch });

const unitOptions = computed(() =>
    props.options.units
        .filter((u) => !props.filters.type || u.type === props.filters.type)
        .map((u) => ({
            value: u.key,
            label: props.filters.type
                ? u.name
                : `${u.name} (${TYPE_LABELS[u.type]})`,
        })),
);

const unitLabel = computed(() =>
    props.filters.type === 'employee'
        ? 'Office'
        : props.filters.type === 'student'
          ? 'College'
          : 'College or office',
);

const setType = (event: Event) => {
    const value = (event.target as HTMLSelectElement).value as
        | ''
        | 'student'
        | 'employee';
    const type = value === '' ? undefined : value;
    // Units belong to one patient type, so drop any that no longer apply.
    const allowed = new Set(
        props.options.units
            .filter((u) => !type || u.type === type)
            .map((u) => u.key),
    );
    update({
        type,
        unit: (props.filters.unit ?? []).filter((k) => allowed.has(k)),
    });
};

const shiftBack = () => update({ shift: (props.filters.shift ?? 0) - 1 });
const shiftNext = () =>
    update({ shift: Math.min(0, (props.filters.shift ?? 0) + 1) });

const btn =
    'rounded-lg border px-3 py-1.5 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500';
const btnIdle = 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50';
const btnOn = 'border-slate-900 bg-slate-900 text-white';
</script>

<template>
    <section
        class="rounded-lg border border-slate-200 bg-white p-3 shadow-sm sm:p-4"
        aria-label="Dashboard filters"
    >
        <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
            <!-- Date window -->
            <div
                class="flex flex-wrap items-center gap-2"
                role="group"
                aria-label="Date range"
            >
                <button
                    v-for="days in DAY_OPTIONS"
                    :key="days"
                    type="button"
                    :class="[btn, window.days === days ? btnOn : btnIdle]"
                    :aria-pressed="window.days === days"
                    @click="update({ days, shift: 0 })"
                >
                    {{ days }}D
                </button>
            </div>

            <div
                class="flex items-center gap-2"
                role="group"
                aria-label="Move the date window"
            >
                <button
                    type="button"
                    :class="[btn, btnIdle, 'flex items-center gap-1.5']"
                    @click="shiftBack"
                >
                    <AppIcon name="chevron-left" class="h-3.5 w-3.5" /> Prev
                </button>
                <button
                    type="button"
                    :class="[
                        btn,
                        window.shift === 0
                            ? 'cursor-not-allowed border-slate-100 bg-white text-slate-300'
                            : btnIdle,
                    ]"
                    :disabled="window.shift === 0"
                    @click="update({ shift: 0 })"
                >
                    Current
                </button>
                <button
                    type="button"
                    :class="[
                        btn,
                        window.shift === 0
                            ? 'cursor-not-allowed border-slate-100 bg-white text-slate-300'
                            : btnIdle,
                        'flex items-center gap-1.5',
                    ]"
                    :disabled="window.shift === 0"
                    @click="shiftNext"
                >
                    Next <AppIcon name="chevron-right" class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>

        <!-- Attribute filters -->
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <label
                class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 focus-within:ring-2 focus-within:ring-brand-500"
            >
                <span class="font-normal text-slate-500">Patient type:</span>
                <select
                    class="border-0 bg-transparent p-0 pr-6 text-xs font-semibold focus:ring-0"
                    :value="filters.type ?? ''"
                    @change="setType"
                >
                    <option value="">All</option>
                    <option value="student">Students</option>
                    <option value="employee">Employees</option>
                </select>
            </label>

            <FilterMultiSelect
                :label="unitLabel"
                :options="unitOptions"
                :model-value="filters.unit ?? []"
                @update:model-value="update({ unit: $event as number[] })"
            />

            <span class="inline-flex items-center gap-1.5">
                <FilterMultiSelect
                    label="Symptom"
                    :options="
                        options.symptoms.map((s) => ({ value: s, label: s }))
                    "
                    :model-value="filters.symptom ?? []"
                    @update:model-value="
                        update({ symptom: $event as string[] })
                    "
                />
                <InfoTip label="About the symptom filter">
                    Shows every visit that includes a selected symptom, even if
                    other symptoms were also recorded.
                </InfoTip>
            </span>

            <FilterMultiSelect
                label="Branch"
                :options="
                    options.branches.map((b) => ({
                        value: b.key,
                        label: b.name,
                    }))
                "
                :model-value="filters.branch ?? []"
                @update:model-value="update({ branch: $event as number[] })"
            />

            <FilterMultiSelect
                label="Source"
                :options="
                    Object.entries(SOURCE_LABELS).map(([value, label]) => ({
                        value,
                        label,
                    }))
                "
                :model-value="filters.source ?? []"
                @update:model-value="
                    update({ source: $event as ('online' | 'walk_in')[] })
                "
            />

            <InfoTip label="About combining filters">
                Different filters combine with AND. Several choices inside one
                filter combine with OR.
            </InfoTip>
        </div>

        <FilterChips
            class="mt-3"
            :filters="filters"
            :options="options"
            @change="emit('change', $event)"
        />
    </section>
</template>
