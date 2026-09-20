<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import ManageStaffModal from './ManageStaffModal.vue';
import { useToast } from '@/composables/useToast';

defineOptions({ layout: ClinicStaffLayout });

interface StaffMember {
    id: number;
    name: string;
    email: string;
    employee_id: string;
    role: string | null;
    is_active: boolean;
    clinic_branch: string | null;
    overrides: Record<string, boolean>;
    canResetPassword: boolean;
}

const props = defineProps<{
    staff: StaffMember[];
    roles: string[];
    roleLabels: Record<string, string>;
    permissions: string[];
    permissionLabels: Record<string, string>;
    roleDefaults: Record<string, string[]>;
    branches: string[];
}>();

const { success, error } = useToast();

// Tracked by id so the open modal picks up fresh props after a save.
const managingId = ref<number | null>(null);
const managing = computed(() => props.staff.find((member) => member.id === managingId.value) ?? null);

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
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Role</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Assigned Branch</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Active</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Permissions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="member in props.staff" :key="member.id">
                            <td class="px-4 py-3 font-medium text-gray-900">{{ member.name }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ member.email }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ member.employee_id }}</td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ member.role ? props.roleLabels[member.role] : 'No role assigned' }}
                            </td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ member.clinic_branch ?? 'All Branches (Global)' }}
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
                                <SecondaryButton @click="managingId = member.id">Manage</SecondaryButton>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <ManageStaffModal
        :show="managing !== null"
        :staff="managing"
        :roles="props.roles"
        :role-labels="props.roleLabels"
        :permissions="props.permissions"
        :permission-labels="props.permissionLabels"
        :role-defaults="props.roleDefaults"
        :branches="props.branches"
        @close="managingId = null"
    />
</template>
