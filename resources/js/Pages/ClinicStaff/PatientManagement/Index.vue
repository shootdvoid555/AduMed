<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import Dropdown from '@/Components/Dropdown.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import Pagination, { type PaginatorLink } from '@/Components/Pagination.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import type { College } from '@/Components/CollegeSelect.vue';
import type { Department } from '@/Components/DepartmentSelect.vue';
import type { Program } from '@/constants/programOptions';
import ManagePatientModal, { type ManagedPatient } from './ManagePatientModal.vue';

defineOptions({ layout: ClinicStaffLayout });

interface PatientRow extends ManagedPatient {
    college: string | null;
    department: string | null;
}

const props = defineProps<{
    patients: {
        data: PatientRow[];
        from: number | null;
        to: number | null;
        total: number;
        last_page: number;
        links: PaginatorLink[];
    };
    filters: {
        search: string;
        type: string;
        department: string;
        college_id: number | '';
        sort: string;
    };
    departments: Department[];
    offices: Department[];
    programs: Program[];
    canAdministerAccounts: boolean;
    filterOptions: {
        colleges: College[];
        departments: string[];
    };
}>();

const sortOptions = [
    { value: 'name_asc', label: 'Name: A → Z' },
    { value: 'name_desc', label: 'Name: Z → A' },
    { value: 'registered_desc', label: 'Recently registered' },
    { value: 'registered_asc', label: 'Oldest registered' },
    { value: 'updated_desc', label: 'Recently updated' },
    { value: 'updated_asc', label: 'Least recently updated' },
];

const search = ref(props.filters.search);
const type = ref(props.filters.type);
const department = ref(props.filters.department);
const college = ref(props.filters.college_id);
const sort = ref(props.filters.sort);

const activeFilterCount = computed(() => [type.value, department.value, college.value].filter(Boolean).length);

// Filtering, sorting and paging are all server-side, so any change re-queries
// from page 1 (the page param is deliberately not sent).
const applyQuery = (): void => {
    const query: Record<string, string> = {};
    if (search.value.trim()) query.search = search.value.trim();
    if (type.value) query.type = type.value;
    if (department.value) query.department = department.value;
    if (college.value) query.college_id = String(college.value);
    if (sort.value !== 'name_asc') query.sort = sort.value;

    router.get(route('patient.management.index'), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['patients', 'filters', 'filterOptions'],
    });
};

let searchTimer: ReturnType<typeof setTimeout> | undefined;
const onSearchInput = (): void => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyQuery, 300);
};
onBeforeUnmount(() => clearTimeout(searchTimer));

const clearFilters = (): void => {
    type.value = '';
    department.value = '';
    college.value = '';
    applyQuery();
};

// Tracked by key so the open modal picks up fresh props after a save.
const managingKey = ref<string | null>(null);
const keyOf = (patient: { type: string; id: string | number }): string => `${patient.type}-${patient.id}`;
const managing = computed(() => props.patients.data.find((patient) => keyOf(patient) === managingKey.value) ?? null);

const selectClass =
    'mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600';
</script>

<template>
    <Head title="Patient Management" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Patient Management</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="space-y-4">
            <div class="flex flex-wrap items-end gap-3">
                <TextInput
                    v-model="search"
                    type="text"
                    placeholder="Search by name, number, or email"
                    class="w-full max-w-md"
                    @input="onSearchInput"
                />

                <Dropdown align="left" width="72" content-classes="bg-white p-4">
                    <template #trigger>
                        <SecondaryButton aria-label="Filter patients">
                            <svg class="mr-2 h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path
                                    fill-rule="evenodd"
                                    d="M2.628 1.601C5.028 1.206 7.49 1 10 1s4.973.206 7.372.601a.75.75 0 0 1 .628.74v2.288a2.25 2.25 0 0 1-.659 1.59l-4.682 4.683a2.25 2.25 0 0 0-.659 1.59v3.037c0 .684-.31 1.33-.844 1.757l-1.937 1.55A.75.75 0 0 1 8 18.25v-5.757a2.25 2.25 0 0 0-.659-1.591L2.659 6.22A2.25 2.25 0 0 1 2 4.629V2.34a.75.75 0 0 1 .628-.74Z"
                                    clip-rule="evenodd"
                                />
                            </svg>
                            Filter
                            <span
                                v-if="activeFilterCount"
                                class="ml-2 rounded-full bg-slate-900 px-1.5 text-[10px] leading-4 text-white"
                            >
                                {{ activeFilterCount }}
                            </span>
                        </SecondaryButton>
                    </template>

                    <template #content>
                        <!-- Dropdown closes on any content click; stop it so the selects stay usable. -->
                        <div class="space-y-3" @click.stop>
                            <div>
                                <label for="filter_type" class="text-xs font-medium text-slate-700">Patient type</label>
                                <select id="filter_type" v-model="type" :class="selectClass" @change="applyQuery">
                                    <option value="">All types</option>
                                    <option value="student">Student</option>
                                    <option value="employee">Employee</option>
                                </select>
                            </div>

                            <div>
                                <label for="filter_department" class="text-xs font-medium text-slate-700">Department</label>
                                <select id="filter_department" v-model="department" :class="selectClass" @change="applyQuery">
                                    <option value="">All departments</option>
                                    <option v-for="option in filterOptions.departments" :key="option" :value="option">
                                        {{ option }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label for="filter_college" class="text-xs font-medium text-slate-700">College</label>
                                <select id="filter_college" v-model="college" :class="selectClass" @change="applyQuery">
                                    <option value="">All colleges</option>
                                    <option v-for="option in filterOptions.colleges" :key="option.id" :value="option.id">
                                        {{ option.name }}
                                    </option>
                                </select>
                            </div>

                            <button
                                v-if="activeFilterCount"
                                type="button"
                                class="text-xs font-medium text-brand-700 hover:underline"
                                @click="clearFilters"
                            >
                                Clear filters
                            </button>
                        </div>
                    </template>
                </Dropdown>

                <div class="flex items-center gap-2">
                    <label for="patient_sort" class="text-sm text-slate-600">Sort by</label>
                    <select
                        id="patient_sort"
                        v-model="sort"
                        class="rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        @change="applyQuery"
                    >
                        <option v-for="option in sortOptions" :key="option.value" :value="option.value">
                            {{ option.label }}
                        </option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Type</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">ID</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Name</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Email</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">College</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Manage</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="patient in props.patients.data" :key="keyOf(patient)">
                            <td class="px-4 py-3 capitalize text-slate-600">{{ patient.type }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ patient.id }}</td>
                            <td class="px-4 py-3 font-medium text-slate-900">{{ patient.name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ patient.email ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ patient.college ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <SecondaryButton @click="managingKey = keyOf(patient)">Manage</SecondaryButton>
                            </td>
                        </tr>
                        <tr v-if="props.patients.data.length === 0">
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">No patients match your search or filters.</td>
                        </tr>
                    </tbody>
                </table>

                <Pagination
                    :from="props.patients.from"
                    :to="props.patients.to"
                    :total="props.patients.total"
                    :last-page="props.patients.last_page"
                    :links="props.patients.links"
                />
            </div>
        </div>
    </div>

    <ManagePatientModal :show="managing !== null" :patient="managing" :colleges="filterOptions.colleges" :departments="departments" :offices="offices" :programs="programs" :can-administer-accounts="canAdministerAccounts" @close="managingKey = null" />
</template>
