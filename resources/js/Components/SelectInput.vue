<script setup lang="ts">
// Native <select> with the same styling as TextInput. Pass <option>s in the default slot.
const model = defineModel<string | number | null>();
</script>

<template>
    <select
        v-model="model"
        class="rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600 disabled:opacity-50"
    >
        <slot />
    </select>
</template>
