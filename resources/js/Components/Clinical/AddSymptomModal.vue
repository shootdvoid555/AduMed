<script setup lang="ts">
import { reactive, watch } from 'vue';
import type { BodyRegion, CatalogSymptom } from '@/types/clinical';
import Modal from '@/Components/Modal.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import TextInput from '@/Components/TextInput.vue';
import Checkbox from '@/Components/Checkbox.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import FilterMultiSelect from '@/Components/Analytics/FilterMultiSelect.vue';

const props = defineProps<{
    show: boolean;
    bodyRegions: BodyRegion[];
    /** Present in edit mode, prefills the form; null/undefined means create. */
    symptom?: CatalogSymptom | null;
    submitUrl: string;
    method: 'post' | 'patch';
    /** Preselect this region's checkbox when opened to add a symptom from triage. */
    defaultBodyRegionId?: number | null;
}>();

const emit = defineEmits<{
    close: [];
    saved: [symptom: CatalogSymptom];
}>();

const state = reactive({
    name: '',
    isSystemic: false,
    regionIds: [] as (string | number)[],
    isSubmitting: false,
    errors: {} as Record<string, string>,
});

watch(
    () => [props.show] as const,
    ([show]) => {
        if (!show) return;

        state.name = props.symptom?.name ?? '';
        state.isSystemic = props.symptom?.is_systemic ?? false;
        state.regionIds = props.symptom?.body_region_ids
            ?? (props.defaultBodyRegionId ? [props.defaultBodyRegionId] : []);
        state.errors = {};
        state.isSubmitting = false;
    },
    { immediate: true },
);

const getCsrfToken = (): string =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const submit = async () => {
    state.errors = {};
    state.isSubmitting = true;

    try {
        const response = await fetch(props.submitUrl, {
            method: props.method === 'patch' ? 'PATCH' : 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                name: state.name,
                is_systemic: state.isSystemic,
                body_region_ids: state.regionIds,
            }),
        });

        const data = await response.json();

        if (!response.ok) {
            if (data.errors) {
                for (const [key, messages] of Object.entries(data.errors)) {
                    state.errors[key] = Array.isArray(messages) ? (messages[0] as string) : String(messages);
                }
            } else {
                state.errors.name = data.message ?? 'Failed to save symptom.';
            }
            return;
        }

        emit('saved', data as CatalogSymptom);
    } catch (error) {
        console.error('Error saving symptom:', error);
        state.errors.name = 'Failed to save symptom.';
    } finally {
        state.isSubmitting = false;
    }
};
</script>

<template>
    <Modal :show="show" max-width="md" @close="$emit('close')">
        <div class="p-6">
            <h2 class="text-lg font-semibold text-slate-900">
                {{ symptom ? 'Edit Symptom' : 'Add Symptom' }}
            </h2>

            <div class="mt-4 space-y-4">
                <div>
                    <InputLabel for="symptom-name" value="Symptom Name" />
                    <TextInput
                        id="symptom-name"
                        v-model="state.name"
                        type="text"
                        class="mt-1 block w-full"
                        placeholder="e.g., Sore Throat"
                        @keyup.enter="submit"
                    />
                    <InputError :message="state.errors.name" class="mt-1" />
                </div>

                <!-- A group name, not a label: the multi-select's button keeps its own
                     "Regions: <selected>" name, and this caption names the group around it. -->
                <fieldset class="min-w-0">
                    <legend class="block text-sm font-medium text-slate-700">Applicable Body Regions</legend>
                    <div class="mt-1">
                        <FilterMultiSelect
                            label="Regions"
                            :options="bodyRegions.map((r) => ({ value: r.id, label: r.name }))"
                            v-model="state.regionIds"
                            search="always"
                        />
                    </div>
                    <InputError :message="state.errors.body_region_ids" class="mt-1" />
                </fieldset>

                <label class="flex items-center gap-2">
                    <Checkbox v-model:checked="state.isSystemic" />
                    <span class="text-sm text-slate-700">Systemic / General (not restricted to an anatomical region)</span>
                </label>
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <SecondaryButton :disabled="state.isSubmitting" @click="$emit('close')">
                    Cancel
                </SecondaryButton>
                <PrimaryButton :disabled="state.isSubmitting" @click="submit">
                    {{ state.isSubmitting ? 'Saving...' : 'Save Symptom' }}
                </PrimaryButton>
            </div>
        </div>
    </Modal>
</template>
