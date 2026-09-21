<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';

export interface Department {
    id: number;
    name: string;
}

// The departments come from the server (the `departments` table); nothing here
// decides which ones exist.
withDefaults(
    defineProps<{
        id: string;
        departments: Department[];
        error?: string;
        label?: string;
    }>(),
    { label: 'Department (optional)' },
);

// '' is "no department" and reaches the server as null.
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
            <option value="">No department</option>
            <option v-for="department in departments" :key="department.id" :value="department.id">
                {{ department.name }}
            </option>
        </select>
        <InputError class="mt-2" :message="error" />
    </div>
</template>
