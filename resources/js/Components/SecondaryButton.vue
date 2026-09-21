<script setup lang="ts">
withDefaults(
    defineProps<{
        type?: 'button' | 'submit' | 'reset';
        size?: 'md' | 'sm';
    }>(),
    {
        type: 'button',
        size: 'md',
    },
);
</script>

<template>
    <button
        :type="type"
        class="inline-flex items-center justify-center rounded-md border border-slate-300 bg-white text-xs font-semibold uppercase tracking-widest text-slate-700 shadow-sm transition duration-150 ease-in-out hover:bg-slate-50 active:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2 disabled:opacity-50"
        :class="size === 'sm' ? 'px-3 py-1.5' : 'px-4 py-2'"
    >
        <slot />
    </button>
</template>
