<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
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
        clinic_branch: string | null;
    }[];
    roles: string[];
    roleLabels: Record<string, string>;
    branches: string[];
}>();

const { success, error } = useToast();

const changeRole = (staffId: number, role: string): void => {
    router.patch(
        route('staff.management.update', staffId),
        { role },
        {
            preserveScroll: true,
            only: ['staff'],
            onSuccess: () => success('Role updated successfully.'),
            onError: () => error('Failed to update role. Please try again.'),
        },
    );
};

const toggleActive = (staffId: number, isActive: boolean): void => {
    router.patch(
        route('staff.management.update', staffId),
        { is_active: !isActive },
        {
            preserveScroll: true,
            only: ['staff'],
            onSuccess: () => success('Status updated successfully.'),
            onError: () => error('Failed to update status. Please try again.'),
        },
    );
};

const changeBranch = (staffId: number, branch: string): void => {
    router.patch(
        route('staff.management.update', staffId),
        { clinic_branch: branch === '' ? null : branch },
        {
            preserveScroll: true,
            only: ['staff'],
            onSuccess: () => success('Branch updated successfully.'),
            onError: () => error('Failed to update branch. Please try again.'),
        },
    );
};
</script>

<template>
    <Head title="Staff Management" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Staff Management</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="space-y-4 px-4 sm:px-6 lg:px-8">
            <div class="flex justify-end">
                <Link :href="route('staff.management.create')">
                    <PrimaryButton>Add Staff Member</PrimaryButton>
                </Link>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Name</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Email</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Employee ID</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Position</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Role</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Branch</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Active</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Permissions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="member in props.staff" :key="member.id">
                            <td class="px-4 py-3 font-medium text-gray-900">{{ member.name }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ member.email }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ member.employee_id }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ member.position }}</td>
                            <td class="px-4 py-3">
                                <select
                                    :value="member.role ?? ''"
                                    @change="changeRole(member.id, ($event.target as HTMLSelectElement).value)"
                                    class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                    <option value="" disabled>No role assigned</option>
                                    <option v-for="role in props.roles" :key="role" :value="role">
                                        {{ props.roleLabels[role] }}
                                    </option>
                                </select>
                            </td>
                            <td class="px-4 py-3">
                                <select
                                    :value="member.clinic_branch ?? ''"
                                    @change="changeBranch(member.id, ($event.target as HTMLSelectElement).value)"
                                    class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                    <option value="">All Branches (Global)</option>
                                    <option v-for="branch in props.branches" :key="branch" :value="branch">
                                        {{ branch }}
                                    </option>
                                </select>
                            </td>
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    @click="toggleActive(member.id, member.is_active)"
                                    :class="[
                                        'rounded-full px-2.5 py-1 text-xs font-medium',
                                        member.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600',
                                    ]"
                                >
                                    {{ member.is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <Link :href="route('staff.management.edit', member.id)" class="text-indigo-600 hover:underline">
                                    Manage overrides
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
