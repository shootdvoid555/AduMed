<script setup lang="ts">
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useToast } from '@/composables/useToast';
import { useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

type OverrideState = 'default' | 'grant' | 'revoke';

const props = defineProps<{
    show: boolean;
    staff: {
        id: number;
        name: string;
        email: string;
        employee_id: string;
        role: string | null;
        clinic_branch: string | null;
        overrides: Record<string, boolean>;
        canResetPassword: boolean;
    } | null;
    roles: string[];
    roleLabels: Record<string, string>;
    permissions: string[];
    permissionLabels: Record<string, string>;
    roleDefaults: Record<string, string[]>;
    branches: string[];
}>();

const emit = defineEmits<{ close: [] }>();

const { success, error } = useToast();

const initialState = (permission: string): OverrideState => {
    const overrides = props.staff?.overrides ?? {};
    if (!(permission in overrides)) return 'default';
    return overrides[permission] ? 'grant' : 'revoke';
};

// Local, unsaved copy of the staff member's settings. Nothing here is persisted
// until Save; it is rebuilt from the server props every time the modal opens.
const overrideState = reactive<Record<string, OverrideState>>({});

const form = useForm({
    role: '',
    clinic_branch: '',
    overrides: {} as Record<string, OverrideState>,
});

const passwordForm = useForm({
    password: '',
    password_confirmation: '',
});

watch(
    () => [props.show, props.staff?.id] as const,
    ([show]) => {
        if (!show || !props.staff) return;

        for (const permission of props.permissions) {
            overrideState[permission] = initialState(permission);
        }
        form.role = props.staff.role ?? '';
        form.clinic_branch = props.staff.clinic_branch ?? '';
        form.clearErrors();
        passwordForm.reset();
        passwordForm.clearErrors();
    },
    { immediate: true },
);

const roleDefaultPermissions = computed(
    () => props.roleDefaults[form.role] ?? [],
);

const isRoleDefault = (permission: string): boolean =>
    roleDefaultPermissions.value.includes(permission);

const effectiveGranted = (permission: string): boolean => {
    const state = overrideState[permission];
    if (state === 'grant') return true;
    if (state === 'revoke') return false;
    return isRoleDefault(permission);
};

const submit = (): void => {
    if (!props.staff) return;

    form.transform((data) => ({
        ...data,
        // Legacy staff with no role: omit it rather than send an invalid ''.
        role: data.role || undefined,
        // '' = All Branches (Global), stored as null.
        clinic_branch: data.clinic_branch || null,
        overrides: { ...overrideState },
    })).patch(route('staff.management.permissions.update', props.staff.id), {
        preserveScroll: true,
        only: ['staff'],
        onSuccess: () => {
            success('Staff member updated successfully.');
            emit('close');
        },
        onError: () =>
            error('Failed to update staff member. Please try again.'),
    });
};

const confirmingReset = ref(false);

const startResetPassword = (): void => {
    if (!props.staff || !passwordForm.password) return;
    confirmingReset.value = true;
};

const resetPassword = (): void => {
    if (!props.staff) return;

    passwordForm.patch(
        route('staff.management.password.reset', props.staff.id),
        {
            preserveScroll: true,
            only: ['staff'],
            onSuccess: () => {
                passwordForm.reset();
                confirmingReset.value = false;
                success('Password reset successfully.');
            },
            onError: () => error('Failed to reset password. Please try again.'),
        },
    );
};
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="emit('close')">
        <div v-if="staff" class="max-h-[85vh] overflow-y-auto p-6">
            <h2 class="text-lg font-medium text-slate-900">
                Manage — {{ staff.name }}
            </h2>
            <p class="mt-1 text-sm text-slate-500">
                {{ staff.email }} · ID {{ staff.employee_id }}
            </p>

            <form @submit.prevent="submit" class="mt-6 space-y-4">
                <div>
                    <InputLabel for="manage_role" value="Role" />
                    <select
                        id="manage_role"
                        v-model="form.role"
                        class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    >
                        <option value="" disabled>No role assigned</option>
                        <option v-for="role in roles" :key="role" :value="role">
                            {{ roleLabels[role] }}
                        </option>
                    </select>
                    <InputError :message="form.errors.role" class="mt-1" />
                </div>

                <div>
                    <InputLabel for="manage_branch" value="Assigned Branch" />
                    <select
                        id="manage_branch"
                        v-model="form.clinic_branch"
                        class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    >
                        <option value="">All Branches (Global)</option>
                        <option
                            v-for="branch in branches"
                            :key="branch"
                            :value="branch"
                        >
                            {{ branch }}
                        </option>
                    </select>
                    <InputError
                        :message="form.errors.clinic_branch"
                        class="mt-1"
                    />
                </div>

                <div>
                    <h3 class="text-sm font-medium text-slate-900">
                        Permission overrides
                    </h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Each permission defaults to what the role normally gets.
                        Grant or revoke a specific permission for this staff
                        member only, without changing the role for everyone
                        else.
                    </p>
                </div>

                <div>
                    <div
                        v-for="permission in permissions"
                        :key="permission"
                        class="flex items-center justify-between gap-4 border-b border-slate-100 py-3 last:border-0"
                    >
                        <div>
                            <p class="text-sm font-medium text-slate-900">
                                {{ permissionLabels[permission] }}
                            </p>
                            <p class="text-xs text-slate-500">
                                Role default:
                                {{
                                    isRoleDefault(permission)
                                        ? 'granted'
                                        : 'not granted'
                                }}
                                — currently
                                {{
                                    effectiveGranted(permission)
                                        ? 'granted'
                                        : 'not granted'
                                }}
                            </p>
                        </div>
                        <select
                            v-model="overrideState[permission]"
                            class="rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        >
                            <option value="default">Use role default</option>
                            <option value="grant">Grant</option>
                            <option value="revoke">Revoke</option>
                        </select>
                    </div>
                </div>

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
                v-if="staff.canResetPassword"
                @submit.prevent="startResetPassword"
                class="mt-8 space-y-4 border-t border-slate-100 pt-6"
            >
                <div>
                    <h3 class="text-sm font-medium text-slate-900">
                        Reset password
                    </h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Set a new password for this staff member. Staff cannot
                        reset their own password from the login page.
                    </p>
                </div>

                <div>
                    <InputLabel for="new_password" value="New password" />
                    <TextInput
                        id="new_password"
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
                        for="new_password_confirmation"
                        value="Confirm new password"
                    />
                    <TextInput
                        id="new_password_confirmation"
                        v-model="passwordForm.password_confirmation"
                        type="password"
                        class="mt-1 block w-full"
                        autocomplete="new-password"
                    />
                </div>

                <PrimaryButton :disabled="passwordForm.processing"
                    >Reset password</PrimaryButton
                >
            </form>
        </div>
    </Modal>

    <ConfirmDialog
        :show="confirmingReset"
        :title="`Reset password for ${staff?.name ?? 'this staff member'}?`"
        message="The staff member can no longer log in with their old password. Give them the new one directly."
        icon="key"
        tone="danger"
        confirm-label="Reset password"
        :processing="passwordForm.processing"
        processing-label="Resetting…"
        @confirm="resetPassword"
        @cancel="confirmingReset = false"
    />
</template>
