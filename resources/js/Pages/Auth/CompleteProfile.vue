<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import type { Department } from '@/Components/DepartmentSelect.vue';
import PatientProfileFields from '@/Components/PatientProfileFields.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { type PatientProfile, usePatientProfileForm } from '@/composables/usePatientProfileForm';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    patientName: string;
    idLabel: string;
    idNumber: string;
    isStudent: boolean;
    departments: Department[];
    profile: PatientProfile;
}>();

const page = usePage();
const routeName = computed(() =>
    page.url.startsWith('/employee') ? 'employee.profile.complete.store' : 'student.profile.complete.store',
);

const form = usePatientProfileForm(props.profile);

const submit = () => {
    form.post(route(routeName.value), {
        onFinish: () => {
            form.reset('current_password', 'password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Complete Your Profile" />

        <div class="mb-4 text-sm text-slate-600">
            Welcome, {{ props.patientName }}. Before continuing, confirm your current password, verify your
            information and set a new password for your account.
        </div>

        <form @submit.prevent="submit">
            <div class="mb-4">
                <InputLabel for="current_password">Current password <span class="text-red-600">*</span></InputLabel>

                <TextInput
                    id="current_password"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.current_password"
                    required
                    autofocus
                    autocomplete="current-password"
                />

                <InputError class="mt-2" :message="form.errors.current_password" />
            </div>

            <PatientProfileFields :form="form" :id-label="props.idLabel" :id-number="props.idNumber" :is-student="props.isStudent" :departments="props.departments" />

            <div class="mt-4 flex items-center justify-between">
                <Link :href="route('patient.logout')" method="post" as="button">
                    <SecondaryButton type="button">Log out</SecondaryButton>
                </Link>

                <PrimaryButton
                    :class="{ 'opacity-25': form.processing || !form.privacy_consent }"
                    :disabled="form.processing || !form.privacy_consent"
                >
                    Save and Continue
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
