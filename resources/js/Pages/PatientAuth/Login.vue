<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{
    status?: string;
}>();

const form = useForm({
    id_number: '',
    password: '',
});

const showPassword = ref(false);

const submit = () => {
    form.post(route('patient.login.store'), {
        onFinish: () => {
            form.reset('password');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Patient Login" />

        <div class="mb-6">
            <h1 class="text-xl font-semibold text-slate-900">Patient Login</h1>
            <p class="mt-1 text-sm text-slate-500">
                Sign in with your student or employee number to access
                appointment scheduling.
            </p>
        </div>

        <div v-if="status" class="mb-4 text-sm font-medium text-green-600">
            {{ status }}
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel for="id_number" value="Student / Employee Number" />

                <TextInput
                    id="id_number"
                    type="text"
                    inputmode="numeric"
                    pattern="\d{9,10}"
                    maxlength="10"
                    class="mt-1 block w-full"
                    v-model="form.id_number"
                    required
                    autofocus
                    autocomplete="username"
                />
                <p class="mt-1 text-xs text-slate-500">
                    9 digits for students, 10 digits for employees.
                </p>

                <InputError class="mt-2" :message="form.errors.id_number" />
            </div>

            <div class="mt-4">
                <InputLabel for="password" value="Password" />

                <div class="relative mt-1">
                    <TextInput
                        id="password"
                        :type="showPassword ? 'text' : 'password'"
                        class="block w-full pr-10"
                        v-model="form.password"
                        required
                        autocomplete="current-password"
                    />
                    <button
                        type="button"
                        class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-500 hover:text-slate-700"
                        :aria-label="
                            showPassword ? 'Hide password' : 'Show password'
                        "
                        @click="showPassword = !showPassword"
                    >
                        <AppIcon
                            :name="showPassword ? 'eye' : 'eye-slash'"
                            class="h-5 w-5"
                        />
                    </button>
                </div>

                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <div class="mt-4 flex items-center justify-between">
                <a
                    href="/patient/forgot-password"
                    class="text-sm text-brand-700 hover:text-brand-800"
                >
                    Forgot your password?
                </a>
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    Log in
                </PrimaryButton>
            </div>

            <p class="mt-4 text-center text-xs text-slate-500">
                By logging in, you agree to the
                <Link
                    href="/privacy-policy"
                    class="text-brand-700 underline hover:text-brand-800"
                >
                    Data Privacy Policy </Link
                >.
            </p>
        </form>
    </GuestLayout>
</template>
