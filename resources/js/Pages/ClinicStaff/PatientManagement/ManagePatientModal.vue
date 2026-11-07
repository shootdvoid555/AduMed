<script setup lang="ts">
import CollegeSelect, { type College } from '@/Components/CollegeSelect.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import DepartmentSelect, {
    type Department,
} from '@/Components/DepartmentSelect.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import ProgramSelect from '@/Components/ProgramSelect.vue';
import type { Program } from '@/constants/programOptions';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import StudentRoleFields from '@/Components/StudentRoleFields.vue';
import TextInput from '@/Components/TextInput.vue';
import type { PatientProfile } from '@/composables/usePatientProfileForm';
import { useToast } from '@/composables/useToast';
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

export interface ManagedPatient {
    type: 'student' | 'employee';
    id: string | number;
    name: string;
    email: string | null;
    // Never activated: no staff-set password, only an activation link.
    pending_activation: boolean;
    profile: PatientProfile & {
        is_active: boolean;
        // Student-only; absent for employees.
        college_id?: number | null;
        department?: string | null;
        program?: string | null;
        program_id?: number | null;
    };
}

const props = defineProps<{
    show: boolean;
    patient: ManagedPatient | null;
    colleges: College[];
    departments: Department[];
    // Active offices only: what a student assistant can newly be assigned to.
    offices: Department[];
    programs: Program[];
    // patient_account_admin: password, activation link, email and status.
    // The server enforces it; this only hides controls that would 403.
    canAdministerAccounts: boolean;
}>();

const emit = defineEmits<{ close: [] }>();

const { success, error } = useToast();

const form = useForm({
    is_active: true,
    first_name: '',
    last_name: '',
    middle_initial: '',
    suffix: '',
    birthdate: '',
    email: '',
    college_id: '' as number | '',
    department: '',
    department_id: '' as number | '',
    program: '',
    program_id: '' as number | '',
    is_athlete: false,
    sport: '',
    is_student_assistant: false,
    student_assistant_department: '',
});

// Stored program text that matched no official program. It is only kept while
// the college is unchanged (the server clears it otherwise).
const legacyProgram = computed(() => {
    const profile = props.patient?.profile;
    if (!profile || profile.program_id || !profile.program) return null;
    return form.college_id === (profile.college_id ?? '') ? profile.program : null;
});

// Whether the stored legacy program is still the choice; picking anything
// else (including "No program") drops it.
const legacySelected = ref(true);

const passwordForm = useForm({
    password: '',
    password_confirmation: '',
});

const activationForm = useForm({});
// The form sends no fields, so its errors type is empty; the server reports
// refusals under `activation`.
const activationError = computed(
    () =>
        (activationForm.errors as Record<string, string | undefined>)
            .activation,
);

// Local, unsaved copy of the patient's record; rebuilt from the server props
// each time the modal opens (or a different patient is chosen).
watch(
    () => [props.show, props.patient?.type, props.patient?.id] as const,
    ([show]) => {
        if (!show || !props.patient) return;

        const profile = props.patient.profile;
        form.defaults({
            is_active: profile.is_active,
            first_name: profile.first_name ?? '',
            last_name: profile.last_name ?? '',
            middle_initial: profile.middle_initial ?? '',
            suffix: profile.suffix ?? '',
            birthdate: profile.birthdate ?? '',
            email: profile.email ?? '',
            college_id: profile.college_id ?? '',
            department: profile.department ?? '',
            department_id: profile.department_id ?? '',
            program: profile.program ?? '',
            program_id: profile.program_id ?? '',
            is_athlete: profile.is_athlete ?? false,
            sport: profile.sport ?? '',
            is_student_assistant: profile.is_student_assistant ?? false,
            student_assistant_department:
                profile.student_assistant_department ?? '',
        }).reset();
        legacySelected.value = true;
        form.clearErrors();
        passwordForm.reset();
        passwordForm.clearErrors();
        activationForm.clearErrors();
    },
    { immediate: true },
);

const routeParams = () => ({
    type: props.patient!.type,
    id: props.patient!.id,
});

const submit = (): void => {
    if (!props.patient) return;

    form.transform((data) => ({
        ...data,
        // The legacy text is only sent while it is still the selection.
        program: data.program_id === '' && legacySelected.value ? data.program : '',
    })).patch(route('patient.management.update', routeParams()), {
        preserveScroll: true,
        only: ['patients'],
        onSuccess: () => {
            success('Patient updated successfully.');
            emit('close');
        },
        onError: () => error('Failed to update patient. Please try again.'),
    });
};

const sendActivationLink = (): void => {
    if (!props.patient) return;

    activationForm.post(
        route('patient.management.activation-link', routeParams()),
        {
            preserveScroll: true,
            only: ['patients'],
            onSuccess: () =>
                success("Activation link sent to the patient's email."),
            onError: () => error('Could not send the activation link.'),
        },
    );
};

const confirmingReset = ref(false);

const startResetPassword = (): void => {
    if (!props.patient || !passwordForm.password) return;
    confirmingReset.value = true;
};

const resetPassword = (): void => {
    if (!props.patient) return;

    passwordForm.patch(
        route('patient.management.password.reset', routeParams()),
        {
            preserveScroll: true,
            only: ['patients'],
            onSuccess: () => {
                passwordForm.reset();
                confirmingReset.value = false;
                success('Password changed successfully.');
            },
            onError: () =>
                error('Failed to change password. Please try again.'),
        },
    );
};
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="emit('close')">
        <div v-if="patient" class="max-h-[85vh] overflow-y-auto p-6">
            <h2 class="text-lg font-medium text-slate-900">
                Manage — {{ patient.name }}
            </h2>
            <p class="mt-1 text-sm capitalize text-slate-500">
                {{ patient.type }} · ID {{ patient.id }}
            </p>

            <form @submit.prevent="submit" class="mt-6 space-y-4">
                <div>
                    <InputLabel for="manage_status" value="Status" />
                    <select
                        id="manage_status"
                        v-model="form.is_active"
                        :disabled="!canAdministerAccounts"
                        class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    >
                        <option :value="true">Active</option>
                        <option :value="false">Deactivated</option>
                    </select>
                    <InputError :message="form.errors.is_active" class="mt-1" />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel
                            for="manage_first_name"
                            value="First name"
                        />
                        <TextInput
                            id="manage_first_name"
                            v-model="form.first_name"
                            class="mt-1 block w-full"
                        />
                        <InputError
                            class="mt-1"
                            :message="form.errors.first_name"
                        />
                    </div>
                    <div>
                        <InputLabel for="manage_last_name" value="Last name" />
                        <TextInput
                            id="manage_last_name"
                            v-model="form.last_name"
                            class="mt-1 block w-full"
                        />
                        <InputError
                            class="mt-1"
                            :message="form.errors.last_name"
                        />
                    </div>
                    <div>
                        <InputLabel
                            for="manage_middle_initial"
                            value="Middle initial (optional)"
                        />
                        <TextInput
                            id="manage_middle_initial"
                            v-model="form.middle_initial"
                            maxlength="1"
                            class="mt-1 block w-full"
                        />
                        <InputError
                            class="mt-1"
                            :message="form.errors.middle_initial"
                        />
                    </div>
                    <div>
                        <InputLabel
                            for="manage_suffix"
                            value="Suffix (optional)"
                        />
                        <TextInput
                            id="manage_suffix"
                            v-model="form.suffix"
                            maxlength="20"
                            class="mt-1 block w-full"
                        />
                        <InputError
                            class="mt-1"
                            :message="form.errors.suffix"
                        />
                    </div>
                    <div>
                        <InputLabel for="manage_birthdate" value="Birthdate" />
                        <TextInput
                            id="manage_birthdate"
                            type="date"
                            v-model="form.birthdate"
                            class="mt-1 block w-full"
                        />
                        <InputError
                            class="mt-1"
                            :message="form.errors.birthdate"
                        />
                    </div>
                </div>

                <div>
                    <InputLabel for="manage_email" value="Email" />
                    <TextInput
                        id="manage_email"
                        type="email"
                        v-model="form.email"
                        :disabled="!canAdministerAccounts"
                        class="mt-1 block w-full"
                    />
                    <InputError class="mt-1" :message="form.errors.email" />
                </div>

                <template v-if="patient.type === 'student'">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <CollegeSelect
                            id="manage_college"
                            v-model="form.college_id"
                            label="College"
                            :colleges="colleges"
                            :error="form.errors.college_id"
                        />
                        <div>
                            <InputLabel
                                for="manage_department"
                                value="Department"
                            />
                            <TextInput
                                id="manage_department"
                                v-model="form.department"
                                class="mt-1 block w-full"
                            />
                            <InputError
                                class="mt-1"
                                :message="form.errors.department"
                            />
                        </div>
                        <ProgramSelect
                            id="manage_program"
                            v-model="form.program_id"
                            label="Program"
                            :programs="programs"
                            :college-id="form.college_id"
                            :legacy-program="legacyProgram"
                            :legacy-selected="legacySelected"
                            @legacy="legacySelected = $event"
                            :error="form.errors.program_id ?? form.errors.program"
                        />
                    </div>

                    <div>
                        <p class="mb-2 text-sm font-medium text-slate-700">
                            Student athlete / student assistant
                        </p>
                        <StudentRoleFields :form="form" :offices="offices" />
                    </div>
                </template>

                <DepartmentSelect
                    v-else
                    id="manage_department_id"
                    v-model="form.department_id"
                    label="Department"
                    :departments="departments"
                    :error="form.errors.department_id"
                />

                <div class="flex justify-end gap-3">
                    <SecondaryButton @click="emit('close')"
                        >Cancel</SecondaryButton
                    >
                    <PrimaryButton :disabled="form.processing"
                        >Save</PrimaryButton
                    >
                </div>
            </form>

            <form
                v-if="canAdministerAccounts && patient.pending_activation"
                @submit.prevent="sendActivationLink"
                class="mt-8 space-y-4 border-t border-slate-100 pt-6"
            >
                <div>
                    <h3 class="text-sm font-medium text-slate-900">
                        Pending portal activation
                    </h3>
                    <p class="mt-1 text-xs text-slate-500">
                        This patient hasn't activated their portal account, so
                        their password can't be set here. Send an activation
                        link to the email on file and they will set their own
                        password. Clinic visits don't depend on this.
                    </p>
                </div>

                <p v-if="!patient.email" class="text-xs text-amber-700">
                    Add and save an email address first — confirm the patient's
                    identity before recording it.
                </p>
                <InputError :message="activationError" />

                <PrimaryButton
                    :disabled="activationForm.processing || !patient.email"
                    >Send activation link</PrimaryButton
                >
            </form>

            <form
                v-else-if="canAdministerAccounts"
                @submit.prevent="startResetPassword"
                class="mt-8 space-y-4 border-t border-slate-100 pt-6"
            >
                <div>
                    <h3 class="text-sm font-medium text-slate-900">
                        Change password
                    </h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Sets a temporary password immediately, without email
                        verification. The patient must choose their own password
                        the next time they sign in. Use this when the patient
                        cannot complete the normal password reset.
                    </p>
                </div>

                <div>
                    <InputLabel
                        for="patient_new_password"
                        value="New password"
                    />
                    <TextInput
                        id="patient_new_password"
                        v-model="passwordForm.password"
                        type="password"
                        class="mt-1 block w-full"
                        autocomplete="new-password"
                    />
                    <p class="mt-1 text-xs text-slate-600">
                        8 to 72 characters (fewer with accented letters or emoji). Avoid passwords exposed in data breaches.
                    </p>
                    <InputError
                        class="mt-2"
                        :message="passwordForm.errors.password"
                    />
                </div>

                <div>
                    <InputLabel
                        for="patient_new_password_confirmation"
                        value="Confirm new password"
                    />
                    <TextInput
                        id="patient_new_password_confirmation"
                        v-model="passwordForm.password_confirmation"
                        type="password"
                        class="mt-1 block w-full"
                        autocomplete="new-password"
                    />
                </div>

                <PrimaryButton :disabled="passwordForm.processing"
                    >Change password</PrimaryButton
                >
            </form>
        </div>
    </Modal>

    <ConfirmDialog
        :show="confirmingReset"
        :title="`Reset password for ${patient?.name ?? 'this patient'}?`"
        message="The patient can no longer log in with their old password. Give them the new one directly."
        icon="key"
        tone="danger"
        confirm-label="Reset password"
        :processing="passwordForm.processing"
        processing-label="Resetting…"
        @confirm="resetPassword"
        @cancel="confirmingReset = false"
    />
</template>
