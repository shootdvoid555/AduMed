<script setup lang="ts">
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useToast } from '@/composables/useToast';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ManageStaffModal from './ManageStaffModal.vue';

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
    // Within the viewer's branch scope; the server enforces it regardless.
    canManage: boolean;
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
const managing = computed(
    () => props.staff.find((member) => member.id === managingId.value) ?? null,
);

const pendingToggle = ref<StaffMember | null>(null);
const togglingId = ref<number | null>(null);

const startToggleActive = (member: StaffMember): void => {
    pendingToggle.value = member;
};

const cancelToggleActive = (): void => {
    if (togglingId.value !== null) return;
    pendingToggle.value = null;
};

const toggleActive = (): void => {
    const member = pendingToggle.value;
    if (!member) return;
    togglingId.value = member.id;
    router.patch(
        route('staff.management.update', member.id),
        { is_active: !member.is_active },
        {
            preserveScroll: true,
            only: ['staff'],
            onSuccess: () => success('Status updated successfully.'),
            onError: () => error('Failed to update status. Please try again.'),
            onFinish: () => {
                togglingId.value = null;
                pendingToggle.value = null;
            },
        },
    );
};
</script>

<template>
    <Head title="Staff Management" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1
            class="truncate text-xl font-black tracking-tight text-[#18181B] sm:text-[28px]"
        >
            Staff Management
        </h1>
    </LayoutTeleport>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="space-y-4">
            <div class="flex justify-end">
                <Link :href="route('staff.management.create')">
                    <PrimaryButton>Add Staff Member</PrimaryButton>
                </Link>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Name
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Email
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Employee ID
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Role
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Assigned Branch
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Active
                            </th>
                            <th
                                class="px-4 py-3 text-left font-semibold text-slate-700"
                            >
                                Permissions
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="member in props.staff" :key="member.id">
                            <td class="px-4 py-3 font-medium text-slate-900">
                                {{ member.name }}
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ member.email }}
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ member.employee_id }}
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{
                                    member.role
                                        ? props.roleLabels[member.role]
                                        : 'No role assigned'
                                }}
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                {{
                                    member.clinic_branch ??
                                    'All Branches (Global)'
                                }}
                            </td>
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    :disabled="!member.canManage"
                                    @click="startToggleActive(member)"
                                    :class="[
                                        'rounded-full px-2.5 py-1 text-xs font-medium',
                                        member.is_active
                                            ? 'bg-green-100 text-green-800'
                                            : 'bg-slate-100 text-slate-600',
                                    ]"
                                >
                                    {{
                                        member.is_active ? 'Active' : 'Inactive'
                                    }}
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <SecondaryButton
                                    v-if="member.canManage"
                                    @click="managingId = member.id"
                                    >Manage</SecondaryButton
                                >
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

    <ConfirmDialog
        :show="pendingToggle !== null"
        :title="
            pendingToggle?.is_active
                ? `Deactivate ${pendingToggle?.name}?`
                : `Activate ${pendingToggle?.name}?`
        "
        :message="
            pendingToggle?.is_active
                ? 'The staff member can no longer log in until reactivated.'
                : 'The staff member can log in again with their existing credentials.'
        "
        :icon="pendingToggle?.is_active ? 'power' : 'check-circle'"
        :tone="pendingToggle?.is_active ? 'danger' : 'success'"
        :confirm-label="
            pendingToggle?.is_active ? 'Deactivate account' : 'Activate account'
        "
        :processing="togglingId !== null"
        processing-label="Saving…"
        @confirm="toggleActive"
        @cancel="cancelToggleActive"
    />
</template>
