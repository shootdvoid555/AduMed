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

const availableServices = ['Cleaning', 'Pasta', 'General'] as const;

const props = defineProps<{
    clinic: {
        id: number;
        name: string;
        is_active: boolean;
        accepts_appointments: boolean;
        services: string[] | null;
    };
}>();

const form = useForm({
    name: props.clinic.name,
    is_active: props.clinic.is_active,
    accepts_appointments: props.clinic.accepts_appointments,
    services: props.clinic.services ?? [...availableServices],
});

const toggleService = (service: string): void => {
    const index = form.services.indexOf(service);
    if (index === -1) {
        form.services.push(service);
    } else {
        form.services.splice(index, 1);
    }
};

const { success, error } = useToast();

const submit = (): void => {
    form.patch(route('clinic.management.update', props.clinic.id), {
        onSuccess: () => success('Clinic branch updated successfully.'),
        onError: () => error('Failed to update clinic branch. Please try again.'),
    });
};
</script>

<template>
    <Head title="Edit Clinic Branch" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">Edit Clinic Branch</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="mx-auto max-w-xl space-y-4 px-4 sm:px-6 lg:px-8">
            <form @submit.prevent="submit" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <div>
                    <InputLabel for="name" value="Clinic branch name" />
                    <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required />
                    <InputError :message="form.errors.name" class="mt-1" />
                </div>

                <div class="flex items-start justify-between gap-4 rounded-md border border-gray-200 p-4">
                    <div>
                        <p class="text-sm font-medium text-gray-900">Active branch</p>
                        <p class="text-xs text-gray-500">
                            Inactive branches are hidden from staff assignment and appointment booking entirely.
                        </p>
                    </div>
                    <input
                        v-model="form.is_active"
                        type="checkbox"
                        class="mt-1 h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                    />
                </div>

                <div class="flex items-start justify-between gap-4 rounded-md border border-gray-200 p-4">
                    <div>
                        <p class="text-sm font-medium text-gray-900">Accepting new appointments</p>
                        <p class="text-xs text-gray-500">
                            Pause new student bookings for this branch (e.g. during renovation or overbooking) without
                            deactivating it or affecting staff already assigned here.
                        </p>
                    </div>
                    <input
                        v-model="form.accepts_appointments"
                        type="checkbox"
                        class="mt-1 h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                    />
                </div>

                <div class="rounded-md border border-gray-200 p-4">
                    <p class="text-sm font-medium text-gray-900">Services offered</p>
                    <p class="text-xs text-gray-500">
                        Patients booking a service this branch doesn't offer won't be able to select it here.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <label
                            v-for="service in availableServices"
                            :key="service"
                            class="flex items-center gap-2 rounded-md border border-gray-200 px-3 py-2 text-sm text-gray-700"
                        >
                            <input
                                type="checkbox"
                                :checked="form.services.includes(service)"
                                class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                @change="toggleService(service)"
                            />
                            {{ service }}
                        </label>
                    </div>
                    <InputError :message="form.errors.services" class="mt-2" />
                </div>

                <InputError :message="form.errors.is_active" class="mt-1" />
                <InputError :message="form.errors.accepts_appointments" class="mt-1" />

                <PrimaryButton :disabled="form.processing">Save changes</PrimaryButton>
            </form>
        </div>
    </div>
</template>
