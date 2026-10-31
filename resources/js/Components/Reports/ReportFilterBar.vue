<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import { usePage } from '@inertiajs/vue3';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import ReportSwitcher from '@/Components/Reports/ReportSwitcher.vue';
import ExportMenu from '@/Components/Reports/ExportMenu.vue';

// Unique per instance, so labels stay linked when this component renders more than once on a page.
const uid = useId();

interface AcademicPeriod {
    id: number;
    name: string;
    start_date: string;
    end_date: string;
}

interface AcademicTerm {
    id: number;
    school_year: string;
    semester: string;
    start_date: string;
    end_date: string;
    is_active: boolean;
    periods: AcademicPeriod[];
}

interface ClinicOption {
    id: number;
    name: string;
}

interface CompareOption {
    value: string;
    label: string;
}

const props = withDefaults(
    defineProps<{
        academicTerms: AcademicTerm[];
        clinics: ClinicOption[];
        currentReportKey?: string;
        hideDateFilters?: boolean;
        hideClinicFilter?: boolean;
        initial?: { start_date?: string; end_date?: string; clinic_id?: number | null };
        approvers?: { list: { id: number; name: string; role_label: string }[]; default_id: number | null };
        exportParams?: Record<string, string | number | null | undefined>;
        supportsCompare?: boolean;
        availableCompare?: CompareOption[];
        compareInitial?: { compare?: string; compare_start?: string; compare_end?: string };
    }>(),
    {
        hideDateFilters: false,
        hideClinicFilter: false,
        supportsCompare: false,
        availableCompare: () => [],
    },
);

const emit = defineEmits<{
    run: [payload: { start_date: string; end_date: string; clinic_id: number | null; compare: string; compare_start?: string; compare_end?: string }];
}>();

type Mode = 'academic' | 'calendar';
const mode = ref<Mode>('academic');

const selectedSchoolYear = ref<string>('');
const selectedTermId = ref<number | null>(null);
const selectedPeriodId = ref<number | null>(null);

const schoolYears = computed(() => [...new Set(props.academicTerms.map((term) => term.school_year))]);

const termsForYear = computed(() =>
    props.academicTerms.filter((term) => term.school_year === selectedSchoolYear.value),
);

const selectedTerm = computed(() => props.academicTerms.find((term) => term.id === selectedTermId.value) ?? null);

const periodsForTerm = computed(() => selectedTerm.value?.periods ?? []);

type CalendarPreset = 'daily' | 'weekly' | 'monthly' | 'custom';
const calendarPreset = ref<CalendarPreset>('monthly');
const customStartDate = ref<string>('');
const customEndDate = ref<string>('');

const selectedClinicId = ref<number | null>(null);
const error = ref('');

const serverErrors = computed(() => (usePage().props?.errors ?? {}) as Record<string, string>);

const selectedCompare = ref<string>('none');
const compareStart = ref<string>('');
const compareEnd = ref<string>('');

(function restoreCompare() {
    const c = props.compareInitial;
    if (!c) return;
    if (c.compare) selectedCompare.value = c.compare;
    if (c.compare_start) compareStart.value = c.compare_start;
    if (c.compare_end) compareEnd.value = c.compare_end;
})();

(function restore() {
    const i = props.initial;
    if (!i) return;
    if (i.clinic_id) selectedClinicId.value = Number(i.clinic_id);
    if (!i.start_date || !i.end_date) return;
    const term = props.academicTerms.find(
        (t) => t.start_date.slice(0, 10) === i.start_date && t.end_date.slice(0, 10) === i.end_date,
    );
    if (term) {
        mode.value = 'academic';
        selectedSchoolYear.value = term.school_year;
        selectedTermId.value = term.id;
        return;
    }
    for (const t of props.academicTerms) {
        const p = t.periods.find((x) => x.start_date.slice(0, 10) === i.start_date && x.end_date.slice(0, 10) === i.end_date);
        if (p) {
            mode.value = 'academic';
            selectedSchoolYear.value = t.school_year;
            selectedTermId.value = t.id;
            selectedPeriodId.value = p.id;
            return;
        }
    }
    mode.value = 'calendar';
    calendarPreset.value = 'custom';
    customStartDate.value = i.start_date;
    customEndDate.value = i.end_date;
})();

function resolveAcademicRange(): { start_date: string; end_date: string } | null {
    if (selectedPeriodId.value !== null) {
        const period = periodsForTerm.value.find((p) => p.id === selectedPeriodId.value);
        if (period) {
            return { start_date: period.start_date, end_date: period.end_date };
        }
    }

    if (selectedTerm.value) {
        return { start_date: selectedTerm.value.start_date, end_date: selectedTerm.value.end_date };
    }

    return null;
}

function resolveCalendarRange(): { start_date: string; end_date: string } {
    if (calendarPreset.value === 'custom') {
        return { start_date: customStartDate.value, end_date: customEndDate.value };
    }

    const end = new Date();
    const start = new Date();

    if (calendarPreset.value === 'daily') {
        // start === end === today
    } else if (calendarPreset.value === 'weekly') {
        start.setDate(start.getDate() - 7);
    } else {
        start.setDate(1);
    }

    const toDateString = (date: Date) =>
        `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

    return { start_date: toDateString(start), end_date: toDateString(end) };
}

function compareFields(): { compare: string; compare_start?: string; compare_end?: string } {
    if (!props.supportsCompare || selectedCompare.value === 'none') {
        return { compare: 'none' };
    }

    return selectedCompare.value === 'custom'
        ? { compare: 'custom', compare_start: compareStart.value, compare_end: compareEnd.value }
        : { compare: selectedCompare.value };
}

function runReport(): void {
    // When date filters are hidden, use empty dates (e.g., for real-time snapshots like inventory status)
    if (props.hideDateFilters) {
        error.value = '';
        emit('run', { start_date: '', end_date: '', clinic_id: selectedClinicId.value, ...compareFields() });
        return;
    }

    const range = mode.value === 'academic' ? resolveAcademicRange() : resolveCalendarRange();

    if (!range || !range.start_date || !range.end_date) {
        error.value = 'Choose a school year and semester, or a date range.';
        return;
    }

    error.value = '';
    emit('run', { ...range, clinic_id: selectedClinicId.value, ...compareFields() });
}

</script>

<template>
    <div class="no-print divide-y divide-slate-100 rounded-lg bg-white shadow-sm">
        <div class="flex flex-wrap items-end justify-between gap-4 p-4">
            <ReportSwitcher :current-report-key="props.currentReportKey" />

            <div v-if="!hideDateFilters" class="flex rounded-md border border-slate-300 p-0.5">
                <button
                    type="button"
                    class="rounded px-3 py-1.5 text-xs font-semibold uppercase tracking-wide"
                    :class="mode === 'academic' ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-50'"
                    @click="mode = 'academic'"
                >
                    Academic
                </button>
                <button
                    type="button"
                    class="rounded px-3 py-1.5 text-xs font-semibold uppercase tracking-wide"
                    :class="mode === 'calendar' ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-50'"
                    @click="mode = 'calendar'"
                >
                    Calendar
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-end gap-4 p-4">
            <template v-if="!hideDateFilters">
                <template v-if="mode === 'academic'">
                    <div>
                        <label :for="`${uid}-school-year`" class="block text-xs font-medium text-slate-500">School Year</label>
                        <select :id="`${uid}-school-year`" v-model="selectedSchoolYear" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                            <option value="" disabled>Select year</option>
                            <option v-for="year in schoolYears" :key="year" :value="year">{{ year }}</option>
                        </select>
                    </div>
                    <div>
                        <label :for="`${uid}-semester`" class="block text-xs font-medium text-slate-500">Semester</label>
                        <select :id="`${uid}-semester`" v-model="selectedTermId" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                            <option :value="null" disabled>Select semester</option>
                            <option v-for="term in termsForYear" :key="term.id" :value="term.id">
                                {{ term.semester }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label :for="`${uid}-grading-period`" class="block text-xs font-medium text-slate-500">Grading Period</label>
                        <select :id="`${uid}-grading-period`" v-model="selectedPeriodId" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                            <option :value="null">Entire semester</option>
                            <option v-for="period in periodsForTerm" :key="period.id" :value="period.id">
                                {{ period.name }}
                            </option>
                        </select>
                    </div>
                </template>

                <template v-else>
                    <div>
                        <label :for="`${uid}-range`" class="block text-xs font-medium text-slate-500">Range</label>
                        <select :id="`${uid}-range`" v-model="calendarPreset" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                            <option value="daily">Daily</option>
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>
                    <template v-if="calendarPreset === 'custom'">
                        <div>
                            <label :for="`${uid}-start-date`" class="block text-xs font-medium text-slate-500">Start Date</label>
                            <input :id="`${uid}-start-date`" v-model="customStartDate" type="date" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600" />
                        </div>
                        <div>
                            <label :for="`${uid}-end-date`" class="block text-xs font-medium text-slate-500">End Date</label>
                            <input :id="`${uid}-end-date`" v-model="customEndDate" type="date" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600" />
                        </div>
                    </template>
                </template>
            </template>

            <slot name="filters" />

            <div v-if="supportsCompare">
                <label :for="`${uid}-compare`" class="block text-xs font-medium text-slate-500">Compare to</label>
                <select :id="`${uid}-compare`" v-model="selectedCompare" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                    <option value="none">No comparison</option>
                    <option v-for="option in availableCompare" :key="option.value" :value="option.value">
                        {{ option.label }}
                    </option>
                </select>
                <p v-if="serverErrors.compare" class="mt-1 text-xs text-red-600">{{ serverErrors.compare }}</p>
            </div>

            <template v-if="supportsCompare && selectedCompare === 'custom'">
                <div>
                    <label :for="`${uid}-compare-start`" class="block text-xs font-medium text-slate-500">Compare Start</label>
                    <input :id="`${uid}-compare-start`" v-model="compareStart" type="date" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600" />
                    <p v-if="serverErrors.compare_start" class="mt-1 text-xs text-red-600">{{ serverErrors.compare_start }}</p>
                </div>
                <div>
                    <label :for="`${uid}-compare-end`" class="block text-xs font-medium text-slate-500">Compare End</label>
                    <input :id="`${uid}-compare-end`" v-model="compareEnd" type="date" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600" />
                    <p v-if="serverErrors.compare_end" class="mt-1 text-xs text-red-600">{{ serverErrors.compare_end }}</p>
                </div>
            </template>

            <div v-if="!hideClinicFilter && clinics.length > 1">
                <label :for="`${uid}-clinic-branch`" class="block text-xs font-medium text-slate-500">Clinic Branch</label>
                <select :id="`${uid}-clinic-branch`" v-model="selectedClinicId" class="mt-1 block rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                    <option :value="null">All Branches</option>
                    <option v-for="clinic in clinics" :key="clinic.id" :value="clinic.id">
                        {{ clinic.name }}
                    </option>
                </select>
            </div>
            <div v-else-if="!hideClinicFilter && clinics.length === 1">
                <span class="block text-xs font-medium text-slate-500">Clinic Branch</span>
                <p class="mt-1 py-1.5 text-sm text-slate-700">{{ clinics[0].name }}</p>
            </div>
        </div>

        <div class="flex items-center justify-between gap-4 bg-slate-50 px-4 py-3">
            <div class="flex items-center gap-3">
                <PrimaryButton type="button" @click="runReport">Run Report</PrimaryButton>
                <p v-if="error" class="text-xs text-red-600">{{ error }}</p>
            </div>

            <div v-if="approvers" class="flex items-center gap-2">
                <ExportMenu
                    :url="(format) => route('reports.export', { report: currentReportKey, format })"
                    :params="exportParams ?? {}"
                    :approvers="approvers"
                />
            </div>
        </div>
    </div>
</template>
