<script setup lang="ts">
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import type { BodyRegion } from '@/types/clinical';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ClinicBranchesSection from './ClinicBranchesSection.vue';
import OutbreakSymptomEligibilitySection from './OutbreakSymptomEligibilitySection.vue';
import PopulationMasterlistSection from './PopulationMasterlistSection.vue';
import SymptomManagementSection from './SymptomManagementSection.vue';

defineOptions({ layout: ClinicStaffLayout });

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

const props = defineProps<{
    outbreakAttackRateThreshold: number;
    outbreakMinCases: number;
    academicTerms: AcademicTerm[];
    mainClinicId: number | null;
    canManageClinics: boolean;
    clinics:
        | {
              id: number;
              name: string;
              is_active: boolean;
              accepts_appointments: boolean;
              services: string[] | null;
          }[]
        | null;
    clinicServices: string[];
    bodyRegions: BodyRegion[];
    masterlistDepartments: {
        id: number;
        name: string;
        population: number | null;
        population_source: string | null;
        population_term: string | null;
    }[];
    masterlistColleges: {
        id: number;
        name: string;
        population: number | null;
        population_source: string | null;
        population_term: string | null;
    }[];
    masterlistPreview?: {
        token: string;
        unitType: 'office' | 'college';
        matched: { id: number; name: string; population: number }[];
        unmatchedRows: { row: number; name: string; population: number }[];
        grandTotal: number;
    } | null;
    masterlistImportResult?: {
        updated: number;
        unitType: 'office' | 'college';
    } | null;
}>();

const form = useForm({
    outbreak_attack_rate_threshold: props.outbreakAttackRateThreshold,
    main_clinic_id: props.mainClinicId,
});

// Mirrors OutbreakThreshold::requiredCases() on the server: the minimum, or the
// percentage of the population rounded up, whichever is higher.
const requiredCases = (population: number, percent: number): number => {
    if (population <= 0 || !(percent > 0)) return props.outbreakMinCases;

    return Math.max(
        props.outbreakMinCases,
        Math.ceil(Number(((population * percent) / 100).toFixed(6))),
    );
};

const thresholdExample = computed(() => {
    const college = props.masterlistColleges.find(
        (c) => c.population !== null && c.population > 0,
    );
    const percent = Number(form.outbreak_attack_rate_threshold);

    if (!college || college.population === null || Number.isNaN(percent)) {
        return null;
    }

    return {
        name: college.name,
        population: college.population,
        required: requiredCases(college.population, percent),
    };
});

const confirmingThreshold = ref(false);
const thresholdChanged = computed(
    () =>
        form.outbreak_attack_rate_threshold !==
        props.outbreakAttackRateThreshold,
);
const mainClinicChanged = computed(
    () => form.main_clinic_id !== props.mainClinicId,
);

const startSubmit = (): void => {
    if (!thresholdChanged.value && !mainClinicChanged.value) {
        return;
    }
    confirmingThreshold.value = true;
};

const confirmTitle = computed(() =>
    thresholdChanged.value
        ? 'Change the outbreak attack rate threshold?'
        : 'Change the main branch?',
);
const confirmMessage = computed(() =>
    thresholdChanged.value
        ? 'This changes how many cases a college or office needs before a symptom cluster is flagged for review, dashboard-wide, immediately.'
        : 'This changes which branch may receive fresh stock from suppliers, immediately.',
);

const submit = (): void => {
    form.patch(route('system.settings.update'), {
        preserveScroll: true,
        onSuccess: () => (confirmingThreshold.value = false),
    });
};

const termForm = useForm({
    school_year: '',
    semester: '',
    start_date: '',
    end_date: '',
});

const submitTerm = (): void => {
    termForm.post(route('system.settings.academic-terms.store'), {
        preserveScroll: true,
        onSuccess: () => termForm.reset(),
    });
};

const setActiveTerm = (term: AcademicTerm): void => {
    router.patch(
        route('system.settings.academic-terms.update', term.id),
        { is_active: true },
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head title="System Settings" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-black tracking-tight text-[#18181B] sm:text-[28px]"
        >
            System Settings
        </h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-3xl space-y-4">
            <form
                @submit.prevent="startSubmit"
                class="space-y-4 rounded-lg bg-white p-6 shadow-sm"
            >
                <div>
                    <InputLabel
                        for="threshold"
                        value="Outbreak attack rate threshold (%)"
                    />
                    <input
                        id="threshold"
                        v-model.number="form.outbreak_attack_rate_threshold"
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        required
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    />
                    <p class="mt-1 text-xs text-slate-500">
                        A symptom cluster in a college or office is flagged
                        when its cases over 7 days reach this percentage of the
                        unit's population, but never fewer than
                        {{ outbreakMinCases }} cases. Small units use the
                        {{ outbreakMinCases }}-case minimum; large units use
                        the percentage. Currently
                        {{ props.outbreakAttackRateThreshold }}%.
                    </p>
                    <p
                        v-if="thresholdExample"
                        class="mt-1 text-xs text-slate-500"
                    >
                        At {{ form.outbreak_attack_rate_threshold }}%,
                        {{ thresholdExample.name }} ({{
                            thresholdExample.population
                        }}
                        people) needs {{ thresholdExample.required }} cases in
                        7 days.
                    </p>
                    <InputError
                        :message="form.errors.outbreak_attack_rate_threshold"
                        class="mt-1"
                    />
                </div>

                <div v-if="canManageClinics">
                    <InputLabel for="main-clinic" value="Main Branch" />
                    <select
                        id="main-clinic"
                        v-model="form.main_clinic_id"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    >
                        <option :value="null">ST Clinic (default)</option>
                        <option
                            v-for="clinic in clinics ?? []"
                            :key="clinic.id"
                            :value="clinic.id"
                        >
                            {{ clinic.name }}
                        </option>
                    </select>
                    <p class="mt-1 text-xs text-slate-500">
                        Nurses at the main branch may receive fresh stock from
                        suppliers; nurses at other branches cannot. Leave this
                        on the default to keep today's behavior (ST Clinic).
                    </p>
                    <InputError
                        :message="form.errors.main_clinic_id"
                        class="mt-1"
                    />
                </div>

                <PrimaryButton :disabled="form.processing"
                    >Save settings</PrimaryButton
                >
                <p
                    v-if="form.recentlySuccessful"
                    class="text-sm text-green-600"
                >
                    Saved.
                </p>
            </form>

            <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">
                        Academic Calendar Management
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Define school years and semesters used to filter reports
                        by academic period. The active term is the default
                        selection in report filters.
                    </p>
                </div>

                <div
                    v-if="academicTerms.length"
                    class="overflow-x-auto rounded-lg border border-slate-200"
                >
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th
                                    class="px-4 py-2 text-left font-semibold text-slate-700"
                                >
                                    School Year
                                </th>
                                <th
                                    class="px-4 py-2 text-left font-semibold text-slate-700"
                                >
                                    Semester
                                </th>
                                <th
                                    class="px-4 py-2 text-left font-semibold text-slate-700"
                                >
                                    Start
                                </th>
                                <th
                                    class="px-4 py-2 text-left font-semibold text-slate-700"
                                >
                                    End
                                </th>
                                <th
                                    class="px-4 py-2 text-left font-semibold text-slate-700"
                                >
                                    Active
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template
                                v-for="term in academicTerms"
                                :key="term.id"
                            >
                                <tr>
                                    <td
                                        class="px-4 py-2 font-medium text-slate-900"
                                    >
                                        {{ term.school_year }}
                                    </td>
                                    <td class="px-4 py-2 text-slate-600">
                                        {{ term.semester }}
                                    </td>
                                    <td class="px-4 py-2 text-slate-600">
                                        {{ term.start_date }}
                                    </td>
                                    <td class="px-4 py-2 text-slate-600">
                                        {{ term.end_date }}
                                    </td>
                                    <td class="px-4 py-2">
                                        <button
                                            v-if="!term.is_active"
                                            type="button"
                                            class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-200"
                                            @click="setActiveTerm(term)"
                                        >
                                            Set active
                                        </button>
                                        <span
                                            v-else
                                            class="rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-800"
                                        >
                                            Active
                                        </span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-slate-500">
                    No academic terms yet. Add one below.
                </p>

                <form
                    @submit.prevent="submitTerm"
                    class="space-y-4 rounded-lg border border-slate-200 p-4"
                >
                    <h3 class="text-sm font-semibold text-slate-900">
                        Add Academic Term
                    </h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="school_year" value="School Year" />
                            <input
                                id="school_year"
                                v-model="termForm.school_year"
                                type="text"
                                placeholder="2026-2027"
                                required
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                            <InputError
                                :message="termForm.errors.school_year"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <InputLabel for="semester" value="Semester" />
                            <input
                                id="semester"
                                v-model="termForm.semester"
                                type="text"
                                placeholder="1st Semester"
                                required
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                            <InputError
                                :message="termForm.errors.semester"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <InputLabel
                                for="term_start_date"
                                value="Start Date"
                            />
                            <input
                                id="term_start_date"
                                v-model="termForm.start_date"
                                type="date"
                                required
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                            <InputError
                                :message="termForm.errors.start_date"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <InputLabel for="term_end_date" value="End Date" />
                            <input
                                id="term_end_date"
                                v-model="termForm.end_date"
                                type="date"
                                required
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                            />
                            <InputError
                                :message="termForm.errors.end_date"
                                class="mt-1"
                            />
                        </div>
                    </div>
                    <PrimaryButton :disabled="termForm.processing"
                        >Add Term</PrimaryButton
                    >
                </form>
            </div>

            <ClinicBranchesSection
                v-if="props.clinics"
                :clinics="props.clinics"
                :services="props.clinicServices"
            />

            <SymptomManagementSection :body-regions="props.bodyRegions" />

            <OutbreakSymptomEligibilitySection />

            <PopulationMasterlistSection
                :masterlist-departments="props.masterlistDepartments"
                :masterlist-colleges="props.masterlistColleges"
                :masterlist-preview="props.masterlistPreview"
                :masterlist-import-result="props.masterlistImportResult"
            />
        </div>
    </div>

    <ConfirmDialog
        :show="confirmingThreshold"
        :title="confirmTitle"
        :message="confirmMessage"
        icon="exclamation-triangle"
        tone="warning"
        confirm-label="Save settings"
        :processing="form.processing"
        processing-label="Saving…"
        @confirm="submit"
        @cancel="confirmingThreshold = false"
    >
        <p v-if="thresholdChanged">
            Threshold: <strong>{{ outbreakAttackRateThreshold }}%</strong> to
            <strong>{{ form.outbreak_attack_rate_threshold }}%</strong>
        </p>
        <p v-if="mainClinicChanged">
            Main branch:
            <strong>{{
                clinics?.find((c) => c.id === mainClinicId)?.name ??
                'ST Clinic (default)'
            }}</strong>
            to
            <strong>{{
                clinics?.find((c) => c.id === form.main_clinic_id)?.name ??
                'ST Clinic (default)'
            }}</strong>
        </p>
    </ConfirmDialog>
</template>
