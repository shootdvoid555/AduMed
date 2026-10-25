<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import AppIcon from '@/Components/AppIcon.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import CsvImportModal from '@/Components/CsvImportModal.vue';
import CollegeSelect, { type College } from '@/Components/CollegeSelect.vue';
import CsvImportPanel from '@/Components/CsvImportPanel.vue';
import DepartmentSelect, { type Department } from '@/Components/DepartmentSelect.vue';
import StudentRoleFields from '@/Components/StudentRoleFields.vue';
import TextInput from '@/Components/TextInput.vue';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    prefillStudentNumber?: string | null;
    colleges: College[];
    departments: Department[];
    registeredPatient?: {
        student_number: number;
        name: string;
        patient_type: 'student' | 'employee';
        // ActivationInvite status; anything else is treated as unknown.
        activation_email?: string;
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
    college_id: '' as number | '',
    department_id: '' as number | '',
    program: '',
    is_athlete: false,
    sport: '',
    is_student_assistant: false,
    student_assistant_department: '',
});

// Identifiers are digits only; drop anything else as it is typed or pasted.
watch(() => form.student_number, (value) => {
    const digits = String(value).replace(/\D/g, '');
    if (digits !== value) form.student_number = digits;
});
watch(() => form.employee_number, (value) => {
    const digits = String(value).replace(/\D/g, '');
    if (digits !== value) form.employee_number = digits;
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
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Register Patient</h1>
    </LayoutTeleport>

    <div class="mx-auto max-w-4xl space-y-6">
        <div v-if="registeredPatient" class="rounded-lg bg-green-50 p-4 text-green-800">
            <p class="font-medium">{{ registeredPatient.name }} was registered successfully.</p>
            <p class="mt-1 text-sm">
                ID number: <span class="font-mono">{{ registeredPatient.student_number }}</span>
            </p>
            <!-- "Sent" means the email service accepted it, not that it arrived. -->
            <p v-if="registeredPatient.activation_email === 'sent'" class="mt-1 text-xs text-green-700">
                The activation email has been handed to the email service for the address on file. The patient sets
                their own password through its link — there is no password to give them. If it doesn't arrive, send it
                again from Patient Management.
            </p>
            <p v-else-if="registeredPatient.activation_email === 'no-email'" class="mt-1 text-xs text-green-700">
                No activation email was sent: there is no usable email address on file. Add one in Patient Management,
                then send the activation link from there.
            </p>
            <p v-else-if="registeredPatient.activation_email === 'failed'" class="mt-1 text-xs text-amber-700">
                The patient is registered, but the activation email couldn't be sent right now. Send it again from
                Patient Management in a few minutes.
            </p>
            <p v-else class="mt-1 text-xs text-green-700">
                Their portal account is pending activation. If the patient doesn't receive an activation email, send
                one from Patient Management.
            </p>
        </div>

        <div class="mt-4 space-y-6 rounded-lg bg-white p-6 pb-4 shadow-sm">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Register Walk-in Patient</h2>
                    <p class="mt-1 text-sm text-slate-600">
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
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="radio" value="student" v-model="form.patient_type" />
                        Student
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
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
                    <p class="text-xs text-slate-500 mt-2">Used for appointment reminders and status updates by SMS.</p>
                </div>
            </div>

            <div v-if="form.patient_type === 'student'" class="grid gap-4 sm:grid-cols-2">
                <CollegeSelect id="college_id" v-model="form.college_id" :colleges="colleges" :error="form.errors.college_id" />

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

            <StudentRoleFields v-if="form.patient_type === 'student'" :form="form" />

            <div v-else class="grid gap-4 sm:grid-cols-2">
                <DepartmentSelect id="department_id" v-model="form.department_id" :departments="departments" :error="form.errors.department_id" />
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
        <section class="rounded-lg border border-slate-200 p-5">
            <h3 class="mb-3 font-medium text-slate-900">Students</h3>
            <p class="mb-3 text-sm text-slate-500">
                Required columns: student_number, first_name, last_name, email, phone.
                Optional: middle_initial, suffix, birthdate (YYYY-MM-DD), college (an existing college name), department, program.
            </p>
            <CsvImportPanel
                submit-route="clinical.patients.import.students"
                :template-url="route('clinical.patients.import.students.template')"
                :result="importResult"
            />
        </section>

        <section class="rounded-lg border border-slate-200 p-5">
            <h3 class="mb-3 font-medium text-slate-900">Employees</h3>
            <p class="mb-3 text-sm text-slate-500">
                Required columns: employee_number, first_name, last_name, email, phone.
                Optional: middle_initial, suffix, birthdate (YYYY-MM-DD), department (an existing department name).
            </p>
            <CsvImportPanel
                submit-route="clinical.patients.import.employees"
                :template-url="route('clinical.patients.import.employees.template')"
                :result="importResult"
            />
        </section>
    </CsvImportModal>
</template>
