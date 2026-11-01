<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useToast } from '@/composables/useToast';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    roles: string[];
    roleLabels: Record<string, string>;
    branches: string[];
    // Set for a branch-scoped creator: new staff always go to this branch.
    lockedBranch: string | null;
}>();

// '' = not chosen yet; null = All Branches. Nothing is preselected, so an
// All Branches account is always a deliberate choice.
const ALL_BRANCHES = null;

const form = useForm({
    name: '',
    email: '',
    employee_id: '',
    role: '',
    clinic_branch: (props.lockedBranch ?? '') as string | null,
});

const { success, error } = useToast();

const submit = (): void => {
    form.transform((data) => {
        // Not chosen: leave it out and let the server decide or refuse.
        if (data.clinic_branch === '') {
            const { clinic_branch: _omitted, ...rest } = data;
            return rest;
        }
        return data;
    }).post(route('staff.management.store'), {
        onSuccess: () => success('Staff member created successfully.'),
        onError: () => error('Failed to create staff member. Please try again.'),
    });
};
</script>

<template>
    <Head title="Add Staff Member" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-xl font-black sm:text-[28px] tracking-tight text-[#18181B]">Add Staff Member</h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-xl space-y-4">
            <form @submit.prevent="submit" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <div>
                    <InputLabel for="name" value="Full name" />
                    <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required />
                    <InputError :message="form.errors.name" class="mt-1" />
                </div>

                <div>
                    <InputLabel for="email" value="Email" />
                    <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" required />
                    <InputError :message="form.errors.email" class="mt-1" />
                    <p class="mt-1 text-xs text-slate-500">The account can't sign in until you set its password with Reset password in the staff member's Manage panel.</p>
                </div>

                <div>
                    <InputLabel for="employee_id" value="Employee ID" />
                    <TextInput id="employee_id" v-model="form.employee_id" type="text" class="mt-1 block w-full" required />
                    <InputError :message="form.errors.employee_id" class="mt-1" />
                </div>

                <div>
                    <InputLabel for="role" value="Role" />
                    <select
                        id="role"
                        v-model="form.role"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        required
                    >
                        <option value="" disabled>Select a role</option>
                        <option v-for="role in props.roles" :key="role" :value="role">
                            {{ props.roleLabels[role] }}
                        </option>
                    </select>
                    <InputError :message="form.errors.role" class="mt-1" />
                </div>

                <div>
                    <InputLabel for="clinic_branch" value="Assigned branch" />
                    <select
                        v-if="!props.lockedBranch"
                        id="clinic_branch"
                        v-model="form.clinic_branch"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                        required
                    >
                        <option value="" disabled>Select a branch</option>
                        <option :value="ALL_BRANCHES">All Branches (Global)</option>
                        <option v-for="branch in props.branches" :key="branch" :value="branch">
                            {{ branch }}
                        </option>
                    </select>
                    <p v-else id="clinic_branch" class="mt-1 text-sm text-slate-700">{{ props.lockedBranch }}</p>
                    <InputError :message="form.errors.clinic_branch" class="mt-1" />
                </div>

                <PrimaryButton :disabled="form.processing">Create staff account</PrimaryButton>
            </form>
        </div>
    </div>
</template>
