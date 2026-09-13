<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    patientName: string;
    patientPhone: string | null;
    // The signed URL this page was opened with. Posting back to the same URL
    // keeps the signature intact, which is what authorizes the request.
    activateUrl: string;
}>();

const form = useForm({
    birthdate: '',
    password: '',
    password_confirmation: '',
    phone: props.patientPhone ?? '',
});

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

        <div class="mb-4 text-sm text-gray-600">
            Welcome, {{ props.patientName }}. Set a password and confirm your birthdate to
            activate your Adamson University clinic portal account.
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel for="birthdate" value="Birthdate" />

                <TextInput
                    id="birthdate"
                    type="date"
                    class="mt-1 block w-full"
                    v-model="form.birthdate"
                    required
                    autofocus
                />

                <InputError class="mt-2" :message="form.errors.birthdate" />
            </div>

            <div class="mt-4">
                <InputLabel for="phone" value="Mobile Number" />

                <TextInput
                    id="phone"
                    type="tel"
                    class="mt-1 block w-full"
                    v-model="form.phone"
                    placeholder="09171234567"
                    autocomplete="tel"
                    required
                />

                <p class="mt-1 text-xs text-gray-500">
                    Used for appointment reminders and status updates by SMS.
                </p>

                <InputError class="mt-2" :message="form.errors.phone" />
            </div>

            <div class="mt-4">
                <InputLabel for="password" value="Password" />

                <TextInput
                    id="password"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.password"
                    required
                    autocomplete="new-password"
                />

                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <div class="mt-4">
                <InputLabel for="password_confirmation" value="Confirm Password" />

                <TextInput
                    id="password_confirmation"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.password_confirmation"
                    required
                    autocomplete="new-password"
                />

                <InputError class="mt-2" :message="form.errors.password_confirmation" />
            </div>

            <div class="mt-4 flex items-center justify-end">
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    Activate Account
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
