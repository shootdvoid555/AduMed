<script setup lang="ts">
const model = defineModel<string | null>();
</script>

<template>
    <textarea
        v-model="model"
        class="rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600 disabled:opacity-50"
    />
</template>
