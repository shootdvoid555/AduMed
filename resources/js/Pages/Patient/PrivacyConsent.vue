<script setup lang="ts">
import Checkbox from '@/Components/Checkbox.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { privacyConsentStatement } from '@/data/privacyPolicyContent';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    patientName: string;
}>();

const form = useForm({
    privacy_consent: false,
});

const submit = () => {
    form.post(route('patient.privacy-consent.store'));
};
</script>

<template>
    <GuestLayout>
        <Head title="Privacy Policy Update" />

        <div class="mb-4 text-sm text-slate-600">
            Welcome back, {{ props.patientName }}. Our Data Privacy Policy has been updated. Please read and
            accept it to continue using the patient portal.
        </div>

        <form @submit.prevent="submit">
            <div class="mt-4">
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <Checkbox v-model:checked="form.privacy_consent" class="mt-0.5" />
                    <span>
                        {{ privacyConsentStatement }}
                        <span class="text-red-600">*</span>
                        <a
                            href="/privacy-policy"
                            target="_blank"
                            rel="noopener"
                            class="ml-1 whitespace-nowrap font-medium text-slate-900 underline"
                        >Read the Data Privacy Policy</a>
                    </span>
                </label>
                <InputError class="mt-2" :message="form.errors.privacy_consent" />
            </div>

            <div class="mt-4 flex items-center justify-between">
                <Link :href="route('patient.logout')" method="post" as="button">
                    <SecondaryButton type="button">Log out</SecondaryButton>
                </Link>

                <PrimaryButton
                    :class="{ 'opacity-25': form.processing || !form.privacy_consent }"
                    :disabled="form.processing || !form.privacy_consent"
                >
                    Continue
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
