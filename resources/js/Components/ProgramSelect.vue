<script setup lang="ts">
import FilterMultiSelect from '@/Components/Analytics/FilterMultiSelect.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import {
    LEGACY_PROGRAM,
    programAfterCollegeChange,
    programOptions,
    type Program,
} from '@/constants/programOptions';
import { computed, watch } from 'vue';

// The programs come from the server (the `programs` table); nothing here
// decides which ones exist. Only those of the selected college are offered.
const props = withDefaults(
    defineProps<{
        id: string;
        programs: Program[];
        collegeId: number | '';
        /** Stored program text that matched no official program, if any. */
        legacyProgram?: string | null;
        /** Whether the stored legacy value is the current choice. */
        legacySelected?: boolean;
        error?: string;
        label?: string;
    }>(),
    { label: 'Program (optional)', legacySelected: true },
);

const emit = defineEmits<{ legacy: [selected: boolean] }>();

// '' is "no program" and reaches the server as null.
const model = defineModel<number | ''>({ required: true });

const options = computed(() =>
    programOptions(props.programs, props.collegeId, props.legacyProgram),
);

const selected = computed(() => {
    if (model.value !== '') return [model.value];
    return props.legacyProgram && props.legacySelected && props.collegeId !== ''
        ? [LEGACY_PROGRAM]
        : [];
});

const hint = computed(() =>
    props.collegeId === '' ? 'Select a college first.' : '',
);

function choose(value: (string | number)[]): void {
    const picked = value[0];
    model.value = typeof picked === 'number' ? picked : '';
    emit('legacy', picked === LEGACY_PROGRAM);
}

// A program from another college is never kept.
watch(
    () => props.collegeId,
    (college) => {
        model.value = programAfterCollegeChange(props.programs, college, model.value);
    },
);
</script>

<template>
    <div>
        <InputLabel :for="id" :value="label" />
        <FilterMultiSelect
            class="mt-1"
            label="Program"
            :field-id="id"
            mode="single"
            search="always"
            :options="options"
            :model-value="selected"
            :disabled="collegeId === ''"
            @update:model-value="choose"
        />
        <p v-if="hint" class="mt-1 text-xs text-slate-500">{{ hint }}</p>
        <InputError class="mt-2" :message="error" />
    </div>
</template>
