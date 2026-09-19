<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    patientName: string;
    patientPhone: string | null;
    patientBirthdate: string | null;
}>();

const page = usePage();
const routeName = computed(() =>
    page.url.startsWith('/employee') ? 'employee.profile.complete.store' : 'student.profile.complete.store',
);

const form = useForm({
    current_password: '',
    birthdate: props.patientBirthdate ?? '',
    password: '',
    password_confirmation: '',
    phone: props.patientPhone ?? '',
});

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

        <div class="mb-4 text-sm text-gray-600">
            Welcome, {{ props.patientName }}. Before continuing, please confirm your current password
            and set your birthdate and a new password for your account.
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel for="current_password" value="Current Password" />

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

            <div class="mt-4">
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
                <InputLabel for="password" value="New Password" />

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
                <InputLabel for="password_confirmation" value="Confirm New Password" />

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
                    Save and Continue
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
