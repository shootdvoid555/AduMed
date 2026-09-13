<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    prefillStudentNumber?: string | null;
    registeredPatient?: {
        student_number: number;
        name: string;
        initial_password: string;
    } | null;
}>();

const form = useForm({
    patient_type: 'student' as 'student' | 'employee',
    student_number: props.prefillStudentNumber ?? '',
    employee_number: '',
    first_name: '',
    last_name: '',
    middle_initial: '',
    email: '',
    phone: '',
    college: '',
    department: '',
    program: '',
    role: '',
});

const submit = () => {
    form.post(route('clinical.patients.store'), {
        onSuccess: () => form.reset(),
    });
};
</script>

<template>
    <Head title="Register Patient" />

    <div class="mx-auto max-w-2xl space-y-6">
        <div>
            <h1 class="text-lg font-bold text-gray-900">Register Walk-in Patient</h1>
            <p class="mt-1 text-sm text-gray-600">
                Create a patient record on their first clinic visit. This is required before the
                patient can log in to their portal.
            </p>
        </div>

        <div v-if="registeredPatient" class="rounded-lg bg-green-50 p-4 text-green-800">
            <p class="font-medium">{{ registeredPatient.name }} was registered successfully.</p>
            <p class="mt-1 text-sm">
                ID number: <span class="font-mono">{{ registeredPatient.student_number }}</span>
            </p>
            <p class="text-sm">
                Initial password: <span class="font-mono">{{ registeredPatient.initial_password }}</span>
            </p>
            <p class="mt-1 text-xs text-green-700">
                Share this password with the patient now — it will not be shown again.
            </p>
        </div>

        <form @submit.prevent="submit" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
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
                    class="mt-1 block w-full"
                    v-model="form.employee_number"
                    required
                />
                <InputError class="mt-2" :message="form.errors.employee_number" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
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
            </div>

            <div>
                <InputLabel for="middle_initial" value="Middle Initial (optional)" />
                <TextInput
                    id="middle_initial"
                    type="text"
                    maxlength="1"
                    class="mt-1 block w-24"
                    v-model="form.middle_initial"
                />
                <InputError class="mt-2" :message="form.errors.middle_initial" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="email" value="Email" />
                    <TextInput
                        id="email"
                        type="email"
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
                        class="mt-1 block w-full"
                        v-model="form.phone"
                        required
                    />
                    <InputError class="mt-2" :message="form.errors.phone" />
                </div>
            </div>

            <div v-if="form.patient_type === 'student'" class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="college" value="College (optional)" />
                    <TextInput
                        id="college"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.college"
                    />
                    <InputError class="mt-2" :message="form.errors.college" />
                </div>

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

                <div>
                    <InputLabel for="program" value="Program (optional)" />
                    <TextInput
                        id="program"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.program"
                    />
                    <InputError class="mt-2" :message="form.errors.program" />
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

                <div>
                    <InputLabel for="role" value="Role (optional)" />
                    <TextInput
                        id="role"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.role"
                    />
                    <InputError class="mt-2" :message="form.errors.role" />
                </div>
            </div>

            <div class="flex items-center justify-end">
                <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                    Register Patient
                </PrimaryButton>
            </div>
        </form>
    </div>
</template>
