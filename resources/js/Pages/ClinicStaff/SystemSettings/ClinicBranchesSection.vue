<script setup lang="ts">
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useToast } from '@/composables/useToast';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Clinic {
    id: number;
    name: string;
    is_active: boolean;
    accepts_appointments: boolean;
    services: string[] | null;
}

const props = defineProps<{
    clinics: Clinic[];
    services: string[];
}>();

const { success, error } = useToast();

const createForm = useForm({
    name: '',
});

const create = (): void => {
    createForm.post(route('clinic.management.store'), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset();
            success('Clinic branch created successfully.');
        },
        onError: () =>
            error('Failed to create clinic branch. Please try again.'),
    });
};

const pendingToggle = ref<Clinic | null>(null);
const togglingId = ref<number | null>(null);

const startToggleActive = (clinic: Clinic): void => {
    pendingToggle.value = clinic;
};

const cancelToggleActive = (): void => {
    if (togglingId.value !== null) return;
    pendingToggle.value = null;
};

const toggleActive = (): void => {
    const clinic = pendingToggle.value;
    if (!clinic) return;
    togglingId.value = clinic.id;
    router.patch(
        route('clinic.management.update', clinic.id),
        { is_active: !clinic.is_active },
        {
            preserveScroll: true,
            only: ['clinics'],
            onSuccess: () =>
                success('Clinic branch status updated successfully.'),
            onError: () =>
                error(
                    'Failed to update clinic branch status. Please try again.',
                ),
            onFinish: () => {
                togglingId.value = null;
                pendingToggle.value = null;
            },
        },
    );
};

const editingId = ref<number | null>(null);

const editForm = useForm({
    name: '',
    is_active: true,
    accepts_appointments: true,
    services: [] as string[],
});

const openEdit = (clinic: Clinic): void => {
    editForm.clearErrors();
    editForm.name = clinic.name;
    editForm.is_active = clinic.is_active;
    editForm.accepts_appointments = clinic.accepts_appointments;
    editForm.services = [...(clinic.services ?? props.services)];
    editingId.value = clinic.id;
};

const closeEdit = (): void => {
    editingId.value = null;
};

const toggleService = (service: string): void => {
    const index = editForm.services.indexOf(service);
    if (index === -1) {
        editForm.services.push(service);
    } else {
        editForm.services.splice(index, 1);
    }
};

const saveEdit = (): void => {
    if (editingId.value === null) {
        return;
    }

    editForm.patch(route('clinic.management.update', editingId.value), {
        preserveScroll: true,
        onSuccess: () => {
            closeEdit();
            success('Clinic branch updated successfully.');
        },
        onError: () =>
            error('Failed to update clinic branch. Please try again.'),
    });
};

const confirmingDeleteId = ref<number | null>(null);
const confirmingDeleteClinic = computed(
    () => props.clinics.find((c) => c.id === confirmingDeleteId.value) ?? null,
);

const deleteClinic = (): void => {
    if (confirmingDeleteId.value === null) {
        return;
    }

    router.delete(
        route('clinic.management.destroy', confirmingDeleteId.value),
        {
            preserveScroll: true,
            onSuccess: () => success('Clinic branch deleted successfully.'),
            onError: () =>
                error('Failed to delete clinic branch. Please try again.'),
            onFinish: () => (confirmingDeleteId.value = null),
        },
    );
};
</script>

<template>
    <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div>
            <h2 class="text-base font-semibold text-slate-900">
                Clinic Branches
            </h2>
            <p class="text-xs text-slate-500">
                Add, edit or remove the branches used for staff assignment and
                booking.
            </p>
        </div>

        <form @submit.prevent="create" class="flex items-end gap-3">
            <div class="flex-1">
                <InputLabel for="clinic-name" value="New branch name" />
                <TextInput
                    id="clinic-name"
                    v-model="createForm.name"
                    type="text"
                    class="mt-1 block w-full"
                    required
                />
                <InputError :message="createForm.errors.name" class="mt-1" />
            </div>
            <PrimaryButton :disabled="createForm.processing">Add</PrimaryButton>
        </form>

        <div class="overflow-x-auto rounded-md border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th
                            class="px-3 py-2 text-left font-semibold text-slate-700"
                        >
                            Name
                        </th>
                        <th
                            class="px-3 py-2 text-left font-semibold text-slate-700"
                        >
                            Status
                        </th>
                        <th
                            class="px-3 py-2 text-left font-semibold text-slate-700"
                        >
                            Appointments
                        </th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="clinic in props.clinics" :key="clinic.id">
                        <td class="px-3 py-2 font-medium text-slate-900">
                            {{ clinic.name }}
                        </td>
                        <td class="px-3 py-2">
                            <button
                                type="button"
                                @click="startToggleActive(clinic)"
                                :class="[
                                    'rounded-full px-2.5 py-1 text-xs font-medium',
                                    clinic.is_active
                                        ? 'bg-green-100 text-green-800'
                                        : 'bg-slate-100 text-slate-600',
                                ]"
                            >
                                {{ clinic.is_active ? 'Active' : 'Inactive' }}
                            </button>
                        </td>
                        <td class="px-3 py-2">
                            <span
                                :class="[
                                    'rounded-full px-2.5 py-1 text-xs font-medium',
                                    clinic.accepts_appointments
                                        ? 'bg-blue-100 text-blue-800'
                                        : 'bg-slate-100 text-slate-600',
                                ]"
                            >
                                {{
                                    clinic.accepts_appointments
                                        ? 'Yes'
                                        : 'Paused'
                                }}
                            </span>
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex items-center justify-end gap-3">
                                <button
                                    type="button"
                                    class="text-brand-700 hover:underline"
                                    @click="openEdit(clinic)"
                                >
                                    Edit
                                </button>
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

        <Modal :show="editingId !== null" max-width="lg" @close="closeEdit">
            <form @submit.prevent="saveEdit" class="space-y-4 p-6">
                <h3 class="text-lg font-semibold text-slate-900">
                    Edit Clinic Branch
                </h3>

                <div>
                    <InputLabel
                        for="edit-clinic-name"
                        value="Clinic branch name"
                    />
                    <TextInput
                        id="edit-clinic-name"
                        v-model="editForm.name"
                        type="text"
                        class="mt-1 block w-full"
                        required
                    />
                    <InputError :message="editForm.errors.name" class="mt-1" />
                </div>

                <div
                    class="flex items-start justify-between gap-4 rounded-md border border-slate-200 p-4"
                >
                    <div>
                        <p class="text-sm font-medium text-slate-900">
                            Active branch
                        </p>
                        <p class="text-xs text-slate-500">
                            Inactive branches are hidden from staff assignment
                            and appointment booking entirely.
                        </p>
                    </div>
                    <input
                        v-model="editForm.is_active"
                        type="checkbox"
                        class="mt-1 h-5 w-5 rounded border-slate-300 text-brand-700 focus:ring-brand-600"
                    />
                </div>

                <div
                    class="flex items-start justify-between gap-4 rounded-md border border-slate-200 p-4"
                >
                    <div>
                        <p class="text-sm font-medium text-slate-900">
                            Accepting new appointments
                        </p>
                        <p class="text-xs text-slate-500">
                            Pause new student bookings for this branch without
                            deactivating it or affecting staff already assigned
                            here.
                        </p>
                    </div>
                    <input
                        v-model="editForm.accepts_appointments"
                        type="checkbox"
                        class="mt-1 h-5 w-5 rounded border-slate-300 text-brand-700 focus:ring-brand-600"
                    />
                </div>

                <div class="rounded-md border border-slate-200 p-4">
                    <p class="text-sm font-medium text-slate-900">
                        Services offered
                    </p>
                    <p class="text-xs text-slate-500">
                        Patients booking a service this branch doesn't offer
                        won't be able to select it here.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <label
                            v-for="service in props.services"
                            :key="service"
                            class="flex items-center gap-2 rounded-md border border-slate-200 px-3 py-2 text-sm text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="editForm.services.includes(service)"
                                class="h-4 w-4 rounded border-slate-300 text-brand-700 focus:ring-brand-600"
                                @change="toggleService(service)"
                            />
                            {{ service }}
                        </label>
                    </div>
                    <InputError
                        :message="editForm.errors.services"
                        class="mt-2"
                    />
                </div>

                <InputError :message="editForm.errors.is_active" class="mt-1" />
                <InputError
                    :message="editForm.errors.accepts_appointments"
                    class="mt-1"
                />

                <div class="flex justify-end gap-3">
                    <button
                        type="button"
                        class="text-sm text-slate-600 hover:underline"
                        @click="closeEdit"
                    >
                        Cancel
                    </button>
                    <PrimaryButton :disabled="editForm.processing"
                        >Save changes</PrimaryButton
                    >
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="confirmingDeleteId !== null"
            :title="`Delete ${confirmingDeleteClinic?.name ?? 'this clinic branch'}?`"
            message="This cannot be undone. The branch is removed from staff assignment and appointment booking immediately."
            confirm-label="Delete branch"
            cancel-label="Keep it"
            icon="trash"
            tone="danger"
            @confirm="deleteClinic"
            @cancel="confirmingDeleteId = null"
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
                    ? 'Staff can no longer be assigned to this branch and it is removed from appointment booking.'
                    : 'This branch becomes available for staff assignment and appointment booking again.'
            "
            :icon="pendingToggle?.is_active ? 'power' : 'check-circle'"
            :tone="pendingToggle?.is_active ? 'danger' : 'success'"
            :confirm-label="
                pendingToggle?.is_active
                    ? 'Deactivate branch'
                    : 'Activate branch'
            "
            :processing="togglingId !== null"
            processing-label="Saving…"
            @confirm="toggleActive"
            @cancel="cancelToggleActive"
        />
    </section>
</template>
