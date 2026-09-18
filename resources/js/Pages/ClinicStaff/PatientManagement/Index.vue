<script setup lang="ts">
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import TextInput from '@/Components/TextInput.vue';
import { useToast } from '@/composables/useToast';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    patients: {
        type: 'student' | 'employee';
        id: string | number;
        name: string;
        email: string | null;
        department: string | null;
        is_active: boolean;
    }[];
}>();

const search = ref('');

const filtered = () =>
    props.patients.filter((patient) => {
        const q = search.value.trim().toLowerCase();
        if (!q) return true;
        return (
            patient.name.toLowerCase().includes(q) ||
            String(patient.id).toLowerCase().includes(q) ||
            (patient.email ?? '').toLowerCase().includes(q)
        );
    });

const { success, error } = useToast();

const toggleActive = (patient: { type: string; id: string | number; is_active: boolean }): void => {
    router.patch(
        route('patient.management.update', { type: patient.type, id: patient.id }),
        { is_active: !patient.is_active },
        {
            preserveScroll: true,
            only: ['patients'],
            onSuccess: () => success('Patient status updated successfully.'),
            onError: () => error('Failed to update patient status. Please try again.'),
        },
    );
};
</script>

<template>
    <Head title="Patient Management" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Patient Management</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="space-y-4 px-4 sm:px-6 lg:px-8">
            <TextInput v-model="search" type="text" placeholder="Search by name, number, or email" class="w-full max-w-md" />

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Type</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">ID</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Name</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Email</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Department</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="patient in filtered()" :key="`${patient.type}-${patient.id}`">
                            <td class="px-4 py-3 capitalize text-gray-600">{{ patient.type }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ patient.id }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ patient.name }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ patient.email ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ patient.department ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    @click="toggleActive(patient)"
                                    :class="[
                                        'rounded-full px-2.5 py-1 text-xs font-medium',
                                        patient.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600',
                                    ]"
                                >
                                    {{ patient.is_active ? 'Active' : 'Deactivated' }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
