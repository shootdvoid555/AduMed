<script setup lang="ts">
import PortalPageTitle from '@/Components/PortalPageTitle.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import {
    usePatientLinks,
    usePatientNavigation,
} from '@/composables/usePatientNavigation';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Detail = {
    label: string;
    value: string | null;
};

const props = defineProps<{
    patientType: 'student' | 'employee';
    studentName: string | null;
    studentNumber: string | number;
    notificationCount: number;
    contact: { email: string | null; phone: string | null };
    preferences: { sms_opt_out: boolean; email_opt_out: boolean };
    details: Detail[];
    status?: string;
    apeEligible?: boolean;
}>();

const routeName = (name: string) => `${props.patientType}.${name}`;

const navigationItems = usePatientNavigation(
    () => props.patientType,
    () => props.notificationCount,
    () => props.apeEligible ?? false,
);
const { homeHref, profileHref } = usePatientLinks(() => props.patientType);

const contactForm = useForm({
    email: props.contact.email ?? '',
    phone: props.contact.phone ?? '',
    current_password: '',
});

// Password-reset codes go to this address, so the server asks for the
// current password whenever it changes.
const emailChanged = computed(
    () =>
        contactForm.email.trim().toLowerCase() !==
        (props.contact.email ?? '').trim().toLowerCase(),
);

const passwordInput = ref<HTMLInputElement | null>(null);
const currentPasswordInput = ref<HTMLInputElement | null>(null);

const passwordForm = useForm({
    password: '',
    password_confirmation: '',
});

const passwordCodeForm = useForm({
    code: '',
});

const passwordResetState = ref<'idle' | 'requesting' | 'verifying' | 'resetting'>('idle');

const preferencesForm = useForm({
    sms_opt_out: props.preferences.sms_opt_out,
    email_opt_out: props.preferences.email_opt_out,
});

function submitContact() {
    contactForm.patch(route(routeName('account.update')), {
        preserveScroll: true,
        onFinish: () => contactForm.reset('current_password'),
    });
}

function sendPasswordResetCode() {
    passwordCodeForm.post(route(routeName('account.password.code')), {
        preserveScroll: true,
        onSuccess: () => {
            passwordResetState.value = 'verifying';
            passwordCodeForm.reset();
        },
    });
}

function resendPasswordResetCode() {
    passwordCodeForm.post(route(routeName('account.password.code.resend')), {
        preserveScroll: true,
        onSuccess: () => {
            passwordCodeForm.reset();
        },
    });
}

function verifyPasswordCode() {
    passwordCodeForm.post(route(routeName('account.password.verify')), {
        preserveScroll: true,
        onSuccess: () => {
            passwordResetState.value = 'resetting';
            passwordCodeForm.reset();
            passwordForm.reset();
        },
        onError: () => {
            passwordCodeForm.reset('code');
        },
    });
}

function submitPassword() {
    passwordForm.put(route(routeName('account.password')), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            passwordResetState.value = 'idle';
            passwordInput.value?.focus();
        },
        onError: () => {
            if (passwordForm.errors.password) {
                passwordForm.reset('password', 'password_confirmation');
                passwordInput.value?.focus();
            }
        },
    });
}

function cancelPasswordReset() {
    passwordResetState.value = 'idle';
    passwordForm.reset();
    passwordCodeForm.reset();
}

function submitPreferences() {
    preferencesForm.patch(route(routeName('account.preferences')), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Account" />

    <ClinicPortalLayout
        brand-title="AdU CMS"
        brand-tagline="Patient Portal"
        :home-href="homeHref"
        :profile-href="profileHref"
        :navigation-items="navigationItems"
        :user-name="
            studentName || (patientType === 'employee' ? 'Employee' : 'Student')
        "
        :user-meta="`ID ${studentNumber}`"
        :logout-href="route('patient.logout')"
        role-label="Patient Access"
    >
        <PortalPageTitle icon="user-circle" title="Account" />
        <div class="min-w-0 flex-1">

            <div class="space-y-6 p-4 sm:p-6 lg:p-8">
                <div
                    v-if="status"
                    class="rounded-lg bg-green-50 px-4 py-3 text-sm font-medium text-green-800 ring-1 ring-green-200"
                >
                    {{ status }}
                </div>

                <!-- Clinic-owned details -->
                <section
                    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <h2 class="text-base font-semibold text-slate-900">
                        Your details
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        These are held by the clinic. Contact them or the
                        registrar if anything here is wrong.
                    </p>

                    <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div v-for="detail in details" :key="detail.label">
                            <dt
                                class="text-xs font-semibold uppercase tracking-wide text-slate-500"
                            >
                                {{ detail.label }}
                            </dt>
                            <dd class="mt-1 text-sm text-slate-800">
                                {{ detail.value || '—' }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <!-- Contact details -->
                <section
                    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <h2 class="text-base font-semibold text-slate-900">
                        Contact details
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        The clinic sends appointment updates and reminders here,
                        so keep both current.
                    </p>

                    <form
                        class="mt-6 max-w-lg space-y-4"
                        @submit.prevent="submitContact"
                    >
                        <div>
                            <InputLabel for="email" value="Email address" />
                            <TextInput
                                id="email"
                                v-model="contactForm.email"
                                type="email"
                                class="mt-1 block w-full"
                                autocomplete="email"
                            />
                            <InputError
                                class="mt-2"
                                :message="contactForm.errors.email"
                            />
                        </div>

                        <div v-if="emailChanged">
                            <InputLabel
                                for="contact_current_password"
                                value="Current password"
                            />
                            <TextInput
                                id="contact_current_password"
                                v-model="contactForm.current_password"
                                type="password"
                                class="mt-1 block w-full"
                                autocomplete="current-password"
                            />
                            <p class="mt-1 text-xs text-slate-500">
                                Required to change your email address.
                            </p>
                            <InputError
                                class="mt-2"
                                :message="contactForm.errors.current_password"
                            />
                        </div>

                        <div>
                            <InputLabel for="phone" value="Mobile number" />
                            <TextInput
                                id="phone"
                                v-model="contactForm.phone"
                                type="tel"
                                class="mt-1 block w-full"
                                autocomplete="tel"
                                placeholder="09XXXXXXXXX"
                            />
                            <InputError
                                class="mt-2"
                                :message="contactForm.errors.phone"
                            />
                        </div>

                        <div class="flex items-center gap-4">
                            <PrimaryButton :disabled="contactForm.processing"
                                >Save</PrimaryButton
                            >
                            <Transition
                                enter-active-class="transition ease-in-out"
                                enter-from-class="opacity-0"
                                leave-active-class="transition ease-in-out"
                                leave-to-class="opacity-0"
                            >
                                <p
                                    v-if="contactForm.recentlySuccessful"
                                    class="text-sm text-slate-600"
                                >
                                    Saved.
                                </p>
                            </Transition>
                        </div>
                    </form>
                </section>

                <!-- Password -->
                <section
                    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <h2 class="text-base font-semibold text-slate-900">
                        Password
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Use a long password you do not use anywhere else.
                    </p>

                    <div class="mt-6 max-w-lg">
                        <!-- Step 1: Request code -->
                        <template v-if="passwordResetState === 'idle'">
                            <div class="flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:gap-4">
                                <SecondaryButton
                                    :disabled="passwordCodeForm.processing"
                                    @click="sendPasswordResetCode"
                                >
                                    Reset password
                                </SecondaryButton>
                                <p class="text-sm text-slate-600">
                                    We'll send a verification code to your email.
                                </p>
                            </div>
                        </template>

                        <!-- Step 2: Verify code -->
                        <template v-else-if="passwordResetState === 'verifying'">
                            <form
                                class="space-y-4"
                                @submit.prevent="verifyPasswordCode"
                            >
                                <div>
                                    <InputLabel for="code" value="Verification Code" />
                                    <TextInput
                                        id="code"
                                        v-model="passwordCodeForm.code"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="6"
                                        class="mt-1 block w-full text-center text-xl tracking-widest"
                                        @input="(e: Event) => {
                                            const input = e.target as HTMLInputElement;
                                            input.value = input.value.toUpperCase().slice(0, 6);
                                        }"
                                        required
                                        autofocus
                                    />
                                    <p class="mt-1 text-xs text-slate-600">
                                        Check your email for the 6-character code.
                                    </p>
                                    <InputError
                                        class="mt-2"
                                        :message="passwordCodeForm.errors.code"
                                    />
                                </div>

                                <div class="flex items-center gap-4">
                                    <PrimaryButton :disabled="passwordCodeForm.processing"
                                        >Verify Code</PrimaryButton
                                    >
                                    <button
                                        type="button"
                                        @click="resendPasswordResetCode"
                                        :disabled="passwordCodeForm.processing"
                                        class="text-sm text-brand-700 hover:text-brand-800 disabled:opacity-50"
                                    >
                                        Resend code
                                    </button>
                                    <button
                                        type="button"
                                        @click="cancelPasswordReset"
                                        class="text-sm text-slate-600 hover:text-slate-800"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        </template>

                        <!-- Step 3: Set new password -->
                        <template v-else-if="passwordResetState === 'resetting'">
                            <form
                                class="space-y-4"
                                @submit.prevent="submitPassword"
                            >
                                <div>
                                    <InputLabel for="password" value="New password" />
                                    <TextInput
                                        id="password"
                                        ref="passwordInput"
                                        v-model="passwordForm.password"
                                        type="password"
                                        class="mt-1 block w-full"
                                        autocomplete="new-password"
                                        required
                                    />
                                    <p class="mt-1 text-xs text-slate-600">
                                        Minimum 8 characters.
                                    </p>
                                    <InputError
                                        class="mt-2"
                                        :message="passwordForm.errors.password"
                                    />
                                </div>

                                <div>
                                    <InputLabel
                                        for="password_confirmation"
                                        value="Confirm new password"
                                    />
                                    <TextInput
                                        id="password_confirmation"
                                        v-model="passwordForm.password_confirmation"
                                        type="password"
                                        class="mt-1 block w-full"
                                        autocomplete="new-password"
                                        required
                                    />
                                    <InputError
                                        class="mt-2"
                                        :message="
                                            passwordForm.errors.password_confirmation
                                        "
                                    />
                                </div>

                                <div class="flex items-center gap-4">
                                    <PrimaryButton :disabled="passwordForm.processing"
                                        >Update password</PrimaryButton
                                    >
                                    <button
                                        type="button"
                                        @click="cancelPasswordReset"
                                        class="text-sm text-slate-600 hover:text-slate-800"
                                    >
                                        Cancel
                                    </button>
                                    <Transition
                                        enter-active-class="transition ease-in-out"
                                        enter-from-class="opacity-0"
                                        leave-active-class="transition ease-in-out"
                                        leave-to-class="opacity-0"
                                    >
                                        <p
                                            v-if="passwordForm.recentlySuccessful"
                                            class="text-sm text-slate-600"
                                        >
                                            Saved.
                                        </p>
                                    </Transition>
                                </div>
                            </form>
                        </template>
                    </div>
                </section>

                <!-- Delivery preferences -->
                <section
                    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <h2 class="text-base font-semibold text-slate-900">
                        Notification preferences
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Updates always appear in your Notifications page. These
                        control the copies sent to you.
                    </p>

                    <form
                        class="mt-6 max-w-lg space-y-4"
                        @submit.prevent="submitPreferences"
                    >
                        <label class="flex items-start gap-3">
                            <input
                                v-model="preferencesForm.email_opt_out"
                                type="checkbox"
                                class="mt-1 rounded border-slate-300 text-brand-700 focus:ring-brand-500"
                            />
                            <span>
                                <span
                                    class="block text-sm font-medium text-slate-800"
                                    >Stop sending me email</span
                                >
                                <span class="block text-xs text-slate-600">
                                    Account activation email is always sent,
                                    since you would otherwise be locked out.
                                </span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3">
                            <input
                                v-model="preferencesForm.sms_opt_out"
                                type="checkbox"
                                class="mt-1 rounded border-slate-300 text-brand-700 focus:ring-brand-500"
                            />
                            <span>
                                <span
                                    class="block text-sm font-medium text-slate-800"
                                    >Stop sending me text messages</span
                                >
                                <span class="block text-xs text-slate-600">
                                    You will still get appointment reminders by
                                    email unless you also turn those off.
                                </span>
                            </span>
                        </label>

                        <div class="flex items-center gap-4">
                            <PrimaryButton
                                :disabled="preferencesForm.processing"
                                >Save preferences</PrimaryButton
                            >
                            <Transition
                                enter-active-class="transition ease-in-out"
                                enter-from-class="opacity-0"
                                leave-active-class="transition ease-in-out"
                                leave-to-class="opacity-0"
                            >
                                <p
                                    v-if="preferencesForm.recentlySuccessful"
                                    class="text-sm text-slate-600"
                                >
                                    Saved.
                                </p>
                            </Transition>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </ClinicPortalLayout>
</template>
