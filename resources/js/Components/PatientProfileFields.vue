<script setup lang="ts">
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import DepartmentSelect, { type Department } from '@/Components/DepartmentSelect.vue';
import InputLabel from '@/Components/InputLabel.vue';
import StudentRoleFields from '@/Components/StudentRoleFields.vue';
import TextInput from '@/Components/TextInput.vue';
import type { PatientProfileForm } from '@/composables/usePatientProfileForm';
import { privacyConsentStatement } from '@/data/privacyPolicyContent';

defineProps<{
    form: PatientProfileForm;
    idLabel: string;
    idNumber: string;
    isStudent: boolean;
    departments: Department[];
}>();
</script>

<template>
    <div>
        <p class="text-sm text-slate-600">
            Please review your information. The clinic may have entered it for you, so correct anything that is wrong.
            Fields marked <span class="text-red-600">*</span> are required.
        </p>

        <div class="mt-4 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700">
            {{ idLabel }}: <span class="font-mono">{{ idNumber }}</span>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <InputLabel for="first_name">First name <span class="text-red-600">*</span></InputLabel>
                <TextInput id="first_name" class="mt-1 block w-full" v-model="form.first_name" required autocomplete="given-name" />
                <InputError class="mt-2" :message="form.errors.first_name" />
            </div>

            <div>
                <InputLabel for="last_name">Last name <span class="text-red-600">*</span></InputLabel>
                <TextInput id="last_name" class="mt-1 block w-full" v-model="form.last_name" required autocomplete="family-name" />
                <InputError class="mt-2" :message="form.errors.last_name" />
            </div>

            <div>
                <InputLabel for="middle_initial" value="Middle initial (optional)" />
                <TextInput id="middle_initial" class="mt-1 block w-full" v-model="form.middle_initial" maxlength="1" />
                <InputError class="mt-2" :message="form.errors.middle_initial" />
            </div>

            <div>
                <InputLabel for="suffix" value="Suffix (optional)" />
                <TextInput id="suffix" class="mt-1 block w-full" v-model="form.suffix" maxlength="20" />
                <InputError class="mt-2" :message="form.errors.suffix" />
            </div>
        </div>

        <div class="mt-4">
            <InputLabel for="birthdate">Birthdate <span class="text-red-600">*</span></InputLabel>
            <TextInput id="birthdate" type="date" class="mt-1 block w-full" v-model="form.birthdate" required />
            <InputError class="mt-2" :message="form.errors.birthdate" />
        </div>

        <div class="mt-4">
            <InputLabel for="email">Email <span class="text-red-600">*</span></InputLabel>
            <TextInput id="email" type="email" class="mt-1 block w-full" v-model="form.email" required autocomplete="email" />
            <InputError class="mt-2" :message="form.errors.email" />
        </div>

        <div v-if="isStudent" class="mt-4">
            <p class="mb-2 text-sm font-medium text-slate-700">Student athlete / student assistant (optional)</p>
            <StudentRoleFields :form="form" :offices="departments" />
        </div>

        <div v-else class="mt-4">
            <DepartmentSelect id="department_id" v-model="form.department_id" :departments="departments" :error="form.errors.department_id" />
        </div>

        <div class="mt-4">
            <InputLabel for="password">New password <span class="text-red-600">*</span></InputLabel>
            <TextInput id="password" type="password" class="mt-1 block w-full" v-model="form.password" required autocomplete="new-password" />
            <p class="mt-1 text-xs text-slate-600">8 to 72 characters (fewer with accented letters or emoji). Avoid passwords exposed in data breaches.</p>
            <InputError class="mt-2" :message="form.errors.password" />
        </div>

        <div class="mt-4">
            <InputLabel for="password_confirmation">Confirm new password <span class="text-red-600">*</span></InputLabel>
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

        <div class="mt-4">
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <Checkbox v-model:checked="form.verified" class="mt-0.5" />
                <span>I confirm the information above is correct. <span class="text-red-600">*</span></span>
            </label>
            <InputError class="mt-2" :message="form.errors.verified" />
        </div>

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
    </div>
</template>
