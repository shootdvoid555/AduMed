<script setup lang="ts">
import { computed, ref } from 'vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import AppIcon from '@/Components/AppIcon.vue';
import ReportSwitcher from '@/Components/Reports/ReportSwitcher.vue';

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

const props = withDefaults(
    defineProps<{
        academicTerms: AcademicTerm[];
        clinics: ClinicOption[];
        currentReportKey?: string;
        hideDateFilters?: boolean;
        hideClinicFilter?: boolean;
    }>(),
    {
        hideDateFilters: false,
        hideClinicFilter: false,
    },
);

const emit = defineEmits<{
    run: [payload: { start_date: string; end_date: string; clinic_id: number | null }];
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

const exportDisabled = true;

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

    const toDateString = (date: Date) => date.toISOString().slice(0, 10);

    return { start_date: toDateString(start), end_date: toDateString(end) };
}

function runReport(): void {
    // When date filters are hidden, use empty dates (e.g., for real-time snapshots like inventory status)
    if (props.hideDateFilters) {
        emit('run', { start_date: '', end_date: '', clinic_id: selectedClinicId.value });
        return;
    }

    const range = mode.value === 'academic' ? resolveAcademicRange() : resolveCalendarRange();

    if (!range || !range.start_date || !range.end_date) {
        return;
    }

    emit('run', { ...range, clinic_id: selectedClinicId.value });
}

function printReport(): void {
    window.print();
}
</script>

<template>
    <div class="no-print space-y-4 rounded-lg bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-wrap items-end gap-4">
                <ReportSwitcher :current-report-key="props.currentReportKey" />

                <template v-if="!hideDateFilters">
                    <div class="flex rounded-md border border-gray-300 p-0.5">
                    <button
                        type="button"
                        class="rounded px-3 py-1.5 text-xs font-semibold uppercase tracking-wide"
                        :class="mode === 'academic' ? 'bg-brand-700 text-white' : 'text-gray-600 hover:bg-gray-50'"
                        @click="mode = 'academic'"
                    >
                        Academic
                    </button>
                    <button
                        type="button"
                        class="rounded px-3 py-1.5 text-xs font-semibold uppercase tracking-wide"
                        :class="mode === 'calendar' ? 'bg-brand-700 text-white' : 'text-gray-600 hover:bg-gray-50'"
                        @click="mode = 'calendar'"
                    >
                        Calendar
                    </button>
                </div>

                <template v-if="mode === 'academic'">
                    <div>
                        <label class="block text-xs font-medium text-gray-500">School Year</label>
                        <select
                            v-model="selectedSchoolYear"
                            class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="" disabled>Select year</option>
                            <option v-for="year in schoolYears" :key="year" :value="year">{{ year }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500">Semester</label>
                        <select
                            v-model="selectedTermId"
                            class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option :value="null" disabled>Select semester</option>
                            <option v-for="term in termsForYear" :key="term.id" :value="term.id">
                                {{ term.semester }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500">Grading Period</label>
                        <select
                            v-model="selectedPeriodId"
                            class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option :value="null">Entire semester</option>
                            <option v-for="period in periodsForTerm" :key="period.id" :value="period.id">
                                {{ period.name }}
                            </option>
                        </select>
                    </div>
                </template>

                <template v-else>
                    <div>
                        <label class="block text-xs font-medium text-gray-500">Range</label>
                        <select
                            v-model="calendarPreset"
                            class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="daily">Daily</option>
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>
                    <template v-if="calendarPreset === 'custom'">
                        <div>
                            <label class="block text-xs font-medium text-gray-500">Start Date</label>
                            <input
                                v-model="customStartDate"
                                type="date"
                                class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500">End Date</label>
                            <input
                                v-model="customEndDate"
                                type="date"
                                class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                        </div>
                    </template>
                </template>
                </template>

                <slot name="filters" />

                <div v-if="!hideClinicFilter">
                    <label class="block text-xs font-medium text-gray-500">Clinic Branch</label>
                    <select
                        v-model="selectedClinicId"
                        class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    >
                        <option :value="null">All Branches</option>
                        <option v-for="clinic in clinics" :key="clinic.id" :value="clinic.id">
                            {{ clinic.name }}
                        </option>
                    </select>
                </div>

                <PrimaryButton type="button" @click="runReport">Run Report</PrimaryButton>
            </div>

            <div class="flex items-center gap-2">
                <select
                    disabled
                    :title="exportDisabled ? 'Export is coming soon' : undefined"
                    class="rounded-md border-gray-300 text-sm text-gray-400 shadow-sm"
                >
                    <option>Export...</option>
                </select>
                <SecondaryButton type="button" @click="printReport">
                    <AppIcon name="printer" class="h-4 w-4" />
                </SecondaryButton>
            </div>
        </div>
    </div>
</template>
