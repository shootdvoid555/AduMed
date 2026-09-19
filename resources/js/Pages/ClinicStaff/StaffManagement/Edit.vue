<script setup lang="ts">
import { computed, reactive } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useToast } from '@/composables/useToast';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    staff: {
        id: number;
        name: string;
        email: string;
        employee_id: string;
        position: string;
        role: string | null;
        is_active: boolean;
    };
    roles: string[];
    roleLabels: Record<string, string>;
    permissions: string[];
    permissionLabels: Record<string, string>;
    roleDefaults: string[];
    overrides: Record<string, boolean>;
    canResetPassword: boolean;
}>();

type OverrideState = 'default' | 'grant' | 'revoke';

const initialState = (permission: string): OverrideState => {
    if (!(permission in props.overrides)) return 'default';
    return props.overrides[permission] ? 'grant' : 'revoke';
};

const overrideState = reactive<Record<string, OverrideState>>(
    Object.fromEntries(props.permissions.map((p) => [p, initialState(p)])),
);

const isRoleDefault = (permission: string): boolean => props.roleDefaults.includes(permission);

const effectiveGranted = (permission: string): boolean => {
    const state = overrideState[permission];
    if (state === 'grant') return true;
    if (state === 'revoke') return false;
    return isRoleDefault(permission);
};

const form = useForm({
    overrides: overrideState as Record<string, OverrideState>,
});

const { success, error } = useToast();

const submit = (): void => {
    form.overrides = { ...overrideState };
    form.patch(route('staff.management.permissions.update', props.staff.id), {
        preserveScroll: true,
        onSuccess: () => success('Permissions updated successfully.'),
        onError: () => error('Failed to update permissions. Please try again.'),
    });
};

const passwordForm = useForm({
    password: '',
    password_confirmation: '',
});

const resetPassword = (): void => {
    passwordForm.patch(route('staff.management.password.reset', props.staff.id), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            success('Password reset successfully.');
        },
        onError: () => error('Failed to reset password. Please try again.'),
    });
};

const roleDefaultLabel = computed(() => props.roleLabels[props.staff.role ?? ''] ?? 'No role assigned');
</script>

<template>
    <Head :title="`Manage Access — ${staff.name}`" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Manage Access — {{ staff.name }}</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="mx-auto max-w-2xl space-y-4 px-4 sm:px-6 lg:px-8">
            <div class="rounded-lg bg-white p-6 shadow-sm">
                <p class="text-sm text-gray-500">
                    Role: <span class="font-medium text-gray-900">{{ roleDefaultLabel }}</span>
                </p>
                <p class="mt-1 text-xs text-gray-500">
                    Each permission below defaults to what the role normally gets. Grant or revoke a specific
                    permission for this staff member only, without changing the role for everyone else.
                </p>
            </div>

            <form @submit.prevent="submit" class="space-y-2 rounded-lg bg-white p-6 shadow-sm">
                <div
                    v-for="permission in props.permissions"
                    :key="permission"
                    class="flex items-center justify-between gap-4 border-b border-gray-100 py-3 last:border-0"
                >
                    <div>
                        <p class="text-sm font-medium text-gray-900">{{ props.permissionLabels[permission] }}</p>
                        <p class="text-xs text-gray-500">
                            Role default: {{ isRoleDefault(permission) ? 'granted' : 'not granted' }}
                            — currently {{ effectiveGranted(permission) ? 'granted' : 'not granted' }}
                        </p>
                    </div>
                    <select
                        v-model="overrideState[permission]"
                        class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="default">Use role default</option>
                        <option value="grant">Grant</option>
                        <option value="revoke">Revoke</option>
                    </select>
                </div>

                <div class="pt-4">
                    <PrimaryButton :disabled="form.processing">Save permissions</PrimaryButton>
                </div>
            </form>

            <form v-if="canResetPassword" @submit.prevent="resetPassword" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <div>
                    <h2 class="text-sm font-medium text-gray-900">Reset password</h2>
                    <p class="mt-1 text-xs text-gray-500">
                        Set a new password for this staff member. Staff cannot reset their own password from the login page.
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
                    <InputError class="mt-2" :message="passwordForm.errors.password" />
                </div>

                <div>
                    <InputLabel for="new_password_confirmation" value="Confirm new password" />
                    <TextInput
                        id="new_password_confirmation"
                        v-model="passwordForm.password_confirmation"
                        type="password"
                        class="mt-1 block w-full"
                        autocomplete="new-password"
                    />
                </div>

                <PrimaryButton :disabled="passwordForm.processing">Reset password</PrimaryButton>
            </form>
        </div>
    </div>
</template>
