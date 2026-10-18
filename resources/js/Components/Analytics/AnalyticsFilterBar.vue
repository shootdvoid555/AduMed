<script setup lang="ts">
import FilterChips from '@/Components/Analytics/FilterChips.vue';
import FilterMultiSelect, {
    type MultiOption,
} from '@/Components/Analytics/FilterMultiSelect.vue';
import InfoTip from '@/Components/Analytics/InfoTip.vue';
import AppIcon from '@/Components/AppIcon.vue';
import {
    SOURCE_LABELS,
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

// One list, two groups. Patient type narrows it: students show colleges only,
// employees show departments only, anything else shows both.
const unitOptions = computed<MultiOption[]>(() => {
    const type = props.filters.type;
    const colleges: MultiOption[] =
        type === 'employee'
            ? []
            : props.options.colleges.map((c) => ({
                  value: `c${c.id}`,
                  label: c.name,
                  group: 'Colleges (students)',
              }));
    const departments: MultiOption[] =
        type === 'student'
            ? []
            : props.options.departments.map((d) => ({
                  value: `d${d.id}`,
                  label: d.name,
                  group: 'Departments or offices (employees)',
              }));
    return [...colleges, ...departments];
});

const unitSelection = computed<(string | number)[]>(() => [
    ...(props.filters.college ?? []).map((id) => `c${id}`),
    ...(props.filters.department ?? []).map((id) => `d${id}`),
]);

const setUnits = (values: (string | number)[]) => {
    const ids = (prefix: string) =>
        values
            .map(String)
            .filter((v) => v.startsWith(prefix))
            .map((v) => Number(v.slice(1)));
    update({ college: ids('c'), department: ids('d'), unit: [] });
};

const setType = (event: Event) => {
    const value = (event.target as HTMLSelectElement).value as
        | ''
        | 'student'
        | 'employee';
    const type = value === '' ? undefined : value;
    // Drop units that the new patient type can no longer show.
    update({
        type,
        college: type === 'employee' ? [] : props.filters.college,
        department: type === 'student' ? [] : props.filters.department,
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
                label="College or office"
                search="always"
                :options="unitOptions"
                :model-value="unitSelection"
                @update:model-value="setUnits"
            />

            <span class="inline-flex items-center gap-1.5">
                <FilterMultiSelect
                    label="Symptom"
                    search="always"
                    :options="
                        options.symptoms.map((s) => ({
                            value: s.name,
                            label: s.name,
                        }))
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
                search="always"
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
