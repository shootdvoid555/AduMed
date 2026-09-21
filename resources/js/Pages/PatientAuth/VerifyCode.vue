<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{
    email: string;
}>();

const form = useForm({
    code: '',
});

const resendForm = useForm({});
const status = ref<string>('');

const submit = () => {
    form.post(route('patient.password.verify.store'));
};

const resend = () => {
    status.value = '';
    resendForm.post(route('patient.password.resend'), {
        onSuccess: () => {
            status.value = 'A new code has been sent to your email.';
        },
    });
};

const handleCodeInput = (event: Event) => {
    const input = event.target as HTMLInputElement;
    input.value = input.value.toUpperCase().slice(0, 6);
};
</script>

<template>
    <GuestLayout>
        <Head title="Verify Code" />

        <div class="mb-4 text-sm text-slate-600">
            Enter the verification code we sent to {{ email }}.
        </div>

        <div
            v-if="status"
            class="mb-4 text-sm font-medium text-green-600"
        >
            {{ status }}
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel for="code" value="Verification Code" />

                <TextInput
                    id="code"
                    type="text"
                    inputmode="numeric"
                    maxlength="6"
                    pattern="[A-Z0-9]{6}"
                    class="mt-1 block w-full text-center text-2xl tracking-widest"
                    v-model="form.code"
                    @input="handleCodeInput"
                    required
                    autofocus
                />

                <p class="mt-1 text-xs text-slate-500">
                    6 characters, uppercase letters and numbers.
                </p>

                <InputError class="mt-2" :message="form.errors.code" />
            </div>

            <div class="mt-4 flex items-center justify-end gap-2">
                <button
                    type="button"
                    @click="resend"
                    :disabled="resendForm.processing"
                    class="text-sm text-brand-700 hover:text-brand-800 disabled:opacity-50"
                >
                    Resend code
                </button>
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    Verify Code
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
