<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import type { Department } from '@/Components/DepartmentSelect.vue';
import PatientProfileFields from '@/Components/PatientProfileFields.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { type PatientProfile, usePatientProfileForm } from '@/composables/usePatientProfileForm';
import { Head } from '@inertiajs/vue3';

const props = defineProps<{
    patientName: string;
    idLabel: string;
    idNumber: string;
    isStudent: boolean;
    departments: Department[];
    profile: PatientProfile;
    // The signed URL this page was opened with. Posting back to the same URL
    // keeps the signature intact, which is what authorizes the request.
    activateUrl: string;
}>();

const form = usePatientProfileForm(props.profile).transform(({ current_password: _unused, ...data }) => data);

const submit = () => {
    form.post(props.activateUrl, {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Activate Your Account" />

        <div class="mb-4 text-sm text-slate-600">
            Welcome, {{ props.patientName }}. Verify your information and set a password to activate your
            Adamson University clinic portal account.
        </div>

        <form @submit.prevent="submit">
            <PatientProfileFields :form="form" :id-label="props.idLabel" :id-number="props.idNumber" :is-student="props.isStudent" :departments="props.departments" />

            <div class="mt-4 flex items-center justify-end">
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing || !form.privacy_consent }"
                    :disabled="form.processing || !form.privacy_consent"
                >
                    Activate Account
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
