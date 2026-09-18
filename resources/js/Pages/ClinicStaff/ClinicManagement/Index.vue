<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useToast } from '@/composables/useToast';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    clinics: {
        id: number;
        name: string;
        is_active: boolean;
        accepts_appointments: boolean;
    }[];
}>();

const { success, error } = useToast();

const form = useForm({
    name: '',
});

const submit = (): void => {
    form.post(route('clinic.management.store'), {
        onSuccess: () => {
            form.reset();
            success('Clinic branch created successfully.');
        },
        onError: () => error('Failed to create clinic branch. Please try again.'),
    });
};

const toggleActive = (clinicId: number, isActive: boolean): void => {
    router.patch(
        route('clinic.management.update', clinicId),
        { is_active: !isActive },
        {
            preserveScroll: true,
            only: ['clinics'],
            onSuccess: () => success('Clinic branch status updated successfully.'),
            onError: () => error('Failed to update clinic branch status. Please try again.'),
        },
    );
};

const confirmingDeleteId = ref<number | null>(null);

const deleteClinic = (): void => {
    if (confirmingDeleteId.value === null) {
        return;
    }

    router.delete(route('clinic.management.destroy', confirmingDeleteId.value), {
        preserveScroll: true,
        onSuccess: () => success('Clinic branch deleted successfully.'),
        onError: () => error('Failed to delete clinic branch. Please try again.'),
        onFinish: () => (confirmingDeleteId.value = null),
    });
};
</script>

<template>
    <Head title="Clinic Branches" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Clinic Branches</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="space-y-4 px-4 sm:px-6 lg:px-8">
            <form @submit.prevent="submit" class="flex items-end gap-3 rounded-lg bg-white p-6 shadow-sm">
                <div class="flex-1">
                    <InputLabel for="name" value="Clinic branch name" />
                    <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required />
                    <InputError :message="form.errors.name" class="mt-1" />
                </div>
                <PrimaryButton :disabled="form.processing">Add Clinic</PrimaryButton>
            </form>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Name</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Status</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700">Accepting Appointments</th>
                            <th class="px-4 py-3 text-left font-semibold text-gray-700"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="clinic in props.clinics" :key="clinic.id">
                            <td class="px-4 py-3 font-medium text-gray-900">{{ clinic.name }}</td>
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    @click="toggleActive(clinic.id, clinic.is_active)"
                                    :class="[
                                        'rounded-full px-2.5 py-1 text-xs font-medium',
                                        clinic.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600',
                                    ]"
                                >
                                    {{ clinic.is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    :class="[
                                        'rounded-full px-2.5 py-1 text-xs font-medium',
                                        clinic.accepts_appointments ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-600',
                                    ]"
                                >
                                    {{ clinic.accepts_appointments ? 'Yes' : 'Paused' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <Link :href="route('clinic.management.edit', clinic.id)" class="text-indigo-600 hover:underline">
                                        Edit
                                    </Link>
                                    <button
                                        type="button"
                                        class="text-red-600 hover:underline"
                                        @click="confirmingDeleteId = clinic.id"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <ConfirmDialog
            :show="confirmingDeleteId !== null"
            title="Delete Clinic Branch"
            message="Are you sure you want to delete this clinic branch? This cannot be undone, and it will no longer be available for staff assignment or appointment booking."
            confirm-label="Yes, delete it"
            cancel-label="Keep it"
            :danger="true"
            @confirm="deleteClinic"
            @cancel="confirmingDeleteId = null"
        />
    </div>
</template>
