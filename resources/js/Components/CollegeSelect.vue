<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';

export interface College {
    id: number;
    name: string;
}

// The colleges come from the server (the `colleges` table); nothing here
// decides which ones exist.
withDefaults(
    defineProps<{
        id: string;
        colleges: College[];
        error?: string;
        label?: string;
    }>(),
    { label: 'College (optional)' },
);

// '' is "no college" and reaches the server as null.
const model = defineModel<number | ''>({ required: true });
</script>

<template>
    <div>
        <InputLabel :for="id" :value="label" />
        <select
            :id="id"
            v-model="model"
            class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
        >
            <option value="">No college</option>
            <option v-for="college in colleges" :key="college.id" :value="college.id">
                {{ college.name }}
            </option>
        </select>
        <InputError class="mt-2" :message="error" />
    </div>
</template>
