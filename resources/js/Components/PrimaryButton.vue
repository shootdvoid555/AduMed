<script setup lang="ts">
withDefaults(
    defineProps<{
        // Left undefined by default so the native default (submit inside a form) is preserved.
        type?: 'button' | 'submit' | 'reset';
        size?: 'md' | 'sm';
    }>(),
    {
        type: undefined,
        size: 'md',
    },
);
</script>

<template>
    <button
        :type="type"
        class="inline-flex items-center justify-center rounded-md border border-transparent bg-brand-700 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-brand-800 focus:bg-brand-800 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2 active:bg-brand-900 disabled:opacity-50"
        :class="size === 'sm' ? 'px-3 py-1.5' : 'px-4 py-2'"
    >
        <slot />
    </button>
</template>
