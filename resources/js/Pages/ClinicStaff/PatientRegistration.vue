<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import AppIcon from '@/Components/AppIcon.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import CsvImportModal from '@/Components/CsvImportModal.vue';
import CsvImportPanel from '@/Components/CsvImportPanel.vue';
import Checkbox from '@/Components/Checkbox.vue';
import TextInput from '@/Components/TextInput.vue';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    prefillStudentNumber?: string | null;
    registeredPatient?: {
        student_number: number;
        name: string;
        patient_type: 'student' | 'employee';
    } | null;
}>();

const form = useForm({
    patient_type: 'student' as 'student' | 'employee',
    student_number: props.prefillStudentNumber ?? '',
    employee_number: '',
    first_name: '',
    last_name: '',
    middle_initial: '',
    suffix: '',
    birthdate: '',
    email: '',
    phone: '',
    college: '',
    department: '',
    program: '',
    is_athlete: false,
    sport: '',
    is_student_assistant: false,
    student_assistant_department: '',
});

type ImportResult = {
    created: number;
    skipped: number;
    errors: { row: number; errors: string[] }[];
};

const page = usePage();
const showImport = ref(false);
const importResult = computed(
    () => (page.props as { importResult?: ImportResult }).importResult ?? null,
);

const submit = () => {
    form.post(route('clinical.patients.store'), {
        onSuccess: () => form.reset(),
    });
};
</script>

<template>
    <Head title="Register Patient" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Register Patient</h1>
    </LayoutTeleport>

    <div class="mx-auto max-w-4xl space-y-6">
        <div v-if="registeredPatient" class="rounded-lg bg-green-50 p-4 text-green-800">
            <p class="font-medium">{{ registeredPatient.name }} was registered successfully.</p>
            <p class="mt-1 text-sm">
                ID number: <span class="font-mono">{{ registeredPatient.student_number }}</span>
            </p>
            <p class="text-sm">
                Initial password:
                <span class="font-medium">
                    last name + {{ registeredPatient.patient_type === 'employee' ? 'employee' : 'student' }} number
                </span>
                (small caps)
            </p>
            <p class="mt-1 text-xs text-green-700">
                Tell the patient how to build their password — it is never displayed.
            </p>
        </div>

        <div class="mt-4 space-y-6 rounded-lg bg-white p-6 pb-4 shadow-sm">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-gray-900">Register Walk-in Patient</h2>
                    <p class="mt-1 text-sm text-gray-600">
                        Create a patient record on their first clinic visit. This is required before the
                        patient can log in to their portal.
                    </p>
                </div>
                <PrimaryButton type="button" class="shrink-0" @click="showImport = true">
                    <AppIcon name="inbox-arrow-down" class="mr-1.5 h-4 w-4" />
                    BULK IMPORT VIA CSV
                </PrimaryButton>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
            <!--
                A field belonging to the branch that is not rendered still gets
                validated, and its InputError has nowhere to appear. Without this
                the form would bounce back looking untouched, as if the button
                did nothing. Every error is listed here regardless of branch.
            -->
            <div
                v-if="Object.keys(form.errors).length"
                class="rounded-md border border-red-200 bg-red-50 p-3"
            >
                <p class="text-sm font-semibold text-red-800">Please fix the following:</p>
                <ul class="mt-1 list-inside list-disc text-sm text-red-700">
                    <li v-for="(message, field) in form.errors" :key="field">{{ message }}</li>
                </ul>
            </div>

            <div>
                <InputLabel value="Patient Type" />
                <div class="mt-1 flex gap-4">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="radio" value="student" v-model="form.patient_type" />
                        Student
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="radio" value="employee" v-model="form.patient_type" />
                        Employee
                    </label>
                </div>
                <InputError class="mt-2" :message="form.errors.patient_type" />
            </div>

            <div v-if="form.patient_type === 'student'">
                <InputLabel for="student_number" value="Student Number" />
                <TextInput
                    id="student_number"
                    type="text"
                    inputmode="numeric"
                    pattern="\d{9}"
                    maxlength="9"
                    placeholder="e.g., 202601234"
                    class="mt-1 block w-full"
                    v-model="form.student_number"
                    required
                    autofocus
                />
                <InputError class="mt-2" :message="form.errors.student_number" />
            </div>

            <div v-else>
                <InputLabel for="employee_number" value="Employee Number" />
                <TextInput
                    id="employee_number"
                    type="text"
                    inputmode="numeric"
                    pattern="\d{10}"
                    maxlength="10"
                    placeholder="e.g., 2026001234"
                    class="mt-1 block w-full"
                    v-model="form.employee_number"
                    required
                />
                <InputError class="mt-2" :message="form.errors.employee_number" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <InputLabel for="first_name" value="First Name" />
                    <TextInput
                        id="first_name"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.first_name"
                        required
                    />
                    <InputError class="mt-2" :message="form.errors.first_name" />
                </div>

                <div>
                    <InputLabel for="last_name" value="Last Name" />
                    <TextInput
                        id="last_name"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.last_name"
                        required
                    />
                    <InputError class="mt-2" :message="form.errors.last_name" />
                </div>

                <div>
                    <InputLabel for="middle_initial" value="Middle Initial (optional)" />
                    <TextInput
                        id="middle_initial"
                        type="text"
                        maxlength="1"
                        placeholder="M.I."
                        class="mt-1 block w-full"
                        v-model="form.middle_initial"
                    />
                    <InputError class="mt-2" :message="form.errors.middle_initial" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="suffix" value="Suffix (optional)" />
                    <TextInput
                        id="suffix"
                        type="text"
                        maxlength="20"
                        placeholder="Jr, III"
                        class="mt-1 block w-full"
                        v-model="form.suffix"
                    />
                    <InputError class="mt-2" :message="form.errors.suffix" />
                </div>

                <div>
                    <InputLabel for="birthdate" value="Birthdate" />
                    <TextInput
                        id="birthdate"
                        type="date"
                        class="mt-1 block w-full"
                        v-model="form.birthdate"
                        required
                    />
                    <InputError class="mt-2" :message="form.errors.birthdate" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="email" value="Email" />
                    <TextInput
                        id="email"
                        type="email"
                        placeholder="you@example.com"
                        class="mt-1 block w-full"
                        v-model="form.email"
                        required
                    />
                    <InputError class="mt-2" :message="form.errors.email" />
                </div>

                <div>
                    <InputLabel for="phone" value="Phone" />
                    <TextInput
                        id="phone"
                        type="text"
                        placeholder="09171234567"
                        class="mt-1 block w-full"
                        v-model="form.phone"
                        required
                    />
                    <InputError class="mt-2" :message="form.errors.phone" />
                    <p class="text-xs text-gray-500 mt-2">Used for appointment reminders and status updates by SMS.</p>
                </div>
            </div>

            <div v-if="form.patient_type === 'student'" class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="college" value="College (optional)" />
                    <TextInput
                        id="college"
                        type="text"
                        placeholder="e.g., College of Engineering"
                        class="mt-1 block w-full"
                        v-model="form.college"
                    />
                    <InputError class="mt-2" :message="form.errors.college" />
                </div>

                <div>
                    <InputLabel for="program" value="Program (optional)" />
                    <TextInput
                        id="program"
                        type="text"
                        placeholder="e.g., BS Computer Science"
                        class="mt-1 block w-full"
                        v-model="form.program"
                    />
                    <InputError class="mt-2" :message="form.errors.program" />
                </div>
            </div>

            <!--
                A student can be both, so these are independent. Each detail
                field stays disabled and dimmed until its box is ticked, which
                is also what the server enforces via required_if.
            -->
            <div v-if="form.patient_type === 'student'" class="space-y-4 rounded-lg border border-gray-200 p-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="flex items-center gap-2">
                            <Checkbox v-model:checked="form.is_athlete" />
                            <span class="text-sm text-gray-700">Athlete</span>
                        </label>

                        <TextInput
                            id="sport"
                            type="text"
                            placeholder="Sport represented"
                            class="mt-2 block w-full disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-400"
                            v-model="form.sport"
                            :disabled="!form.is_athlete"
                        />
                        <InputError class="mt-2" :message="form.errors.sport" />
                    </div>

                    <div>
                        <label class="flex items-center gap-2">
                            <Checkbox v-model:checked="form.is_student_assistant" />
                            <span class="text-sm text-gray-700">Student assistant</span>
                        </label>

                        <TextInput
                            id="student_assistant_department"
                            type="text"
                            placeholder="Department they reside in"
                            class="mt-2 block w-full disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-400"
                            v-model="form.student_assistant_department"
                            :disabled="!form.is_student_assistant"
                        />
                        <InputError class="mt-2" :message="form.errors.student_assistant_department" />
                    </div>
                </div>
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="department" value="Department (optional)" />
                    <TextInput
                        id="department"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.department"
                    />
                    <InputError class="mt-2" :message="form.errors.department" />
                </div>
            </div>

            <div class="flex items-center justify-end">
                <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                    Register Patient
                </PrimaryButton>
            </div>
        </form>
        </div>
    </div>

    <CsvImportModal
        :show="showImport"
        title="Import Patients from CSV"
        description="Use this to register many students or employees at once instead of the single-record form. Rows with a duplicate ID number or missing required fields are skipped and reported — the rest of the file still imports."
        @close="showImport = false"
    >
        <section class="rounded-lg border border-gray-200 p-5">
            <h3 class="mb-3 font-medium text-gray-900">Students</h3>
            <p class="mb-3 text-sm text-gray-500">
                Required columns: student_number, first_name, last_name, email, phone.
                Optional: middle_initial, suffix, birthdate (YYYY-MM-DD), college, department, program.
            </p>
            <CsvImportPanel
                submit-route="clinical.patients.import.students"
                :template-url="route('clinical.patients.import.students.template')"
                :result="importResult"
            />
        </section>

        <section class="rounded-lg border border-gray-200 p-5">
            <h3 class="mb-3 font-medium text-gray-900">Employees</h3>
            <p class="mb-3 text-sm text-gray-500">
                Required columns: employee_number, first_name, last_name, email, phone.
                Optional: middle_initial, suffix, birthdate (YYYY-MM-DD), department.
            </p>
            <CsvImportPanel
                submit-route="clinical.patients.import.employees"
                :template-url="route('clinical.patients.import.employees.template')"
                :result="importResult"
            />
        </section>
    </CsvImportModal>
</template>
