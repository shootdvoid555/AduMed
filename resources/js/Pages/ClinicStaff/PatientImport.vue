<script setup lang="ts">
import CsvImportPanel from '@/Components/CsvImportPanel.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: ClinicStaffLayout });

type ImportResult = {
    created: number;
    skipped: number;
    errors: { row: number; errors: string[] }[];
};

const page = usePage();

const importResult = computed(
    () =>
        (page.props as { importResult?: ImportResult }).importResult ?? null,
);
</script>

<template>
    <Head title="Import Patients" />

    <div class="mx-auto max-w-3xl space-y-8 p-6">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">
                Import Patients from CSV
            </h1>
            <p class="mt-1 text-sm text-gray-600">
                Use this to register many students or employees at once
                instead of the single-record form. Rows with a duplicate ID
                number or missing required fields are skipped and reported —
                the rest of the file still imports.
            </p>
        </div>

        <section class="rounded-lg border border-gray-200 p-5">
            <h2 class="mb-3 font-medium text-gray-900">Students</h2>
            <p class="mb-3 text-sm text-gray-500">
                Required columns: student_number, first_name, last_name,
                email, phone. Optional: middle_initial, suffix, college,
                department, program.
            </p>
            <CsvImportPanel
                submit-route="clinical.patients.import.students"
                :template-url="route('clinical.patients.import.students.template')"
                :result="importResult"
            />
        </section>

        <section class="rounded-lg border border-gray-200 p-5">
            <h2 class="mb-3 font-medium text-gray-900">Employees</h2>
            <p class="mb-3 text-sm text-gray-500">
                Required columns: employee_number, first_name, last_name,
                email, phone. Optional: middle_initial, suffix, department.
            </p>
            <CsvImportPanel
                submit-route="clinical.patients.import.employees"
                :template-url="route('clinical.patients.import.employees.template')"
                :result="importResult"
            />
        </section>
    </div>
</template>
