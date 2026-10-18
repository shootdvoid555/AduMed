<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';

// A small info button that explains a figure. Opens on hover, focus or click and
// closes on Escape or an outside click, so it works with a keyboard and on touch.
defineProps<{ label: string }>();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const id = `infotip-${Math.random().toString(36).slice(2, 9)}`;

const onDocumentClick = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node))
        open.value = false;
};
const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') open.value = false;
};

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onKey);
});
</script>

<template>
    <span
        ref="root"
        class="relative inline-flex"
        @mouseenter="open = true"
        @mouseleave="open = false"
    >
        <button
            type="button"
            class="rounded-full text-slate-400 hover:text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            :aria-label="label"
            :aria-expanded="open"
            :aria-describedby="open ? id : undefined"
            @click.stop="open = !open"
            @focus="open = true"
            @blur="open = false"
        >
            <AppIcon name="information-circle" class="h-4 w-4" />
        </button>
        <span
            v-if="open"
            :id="id"
            role="tooltip"
            class="absolute left-1/2 top-full z-30 mt-2 w-64 -translate-x-1/2 rounded-md border border-slate-200 bg-white p-3 text-left text-xs font-normal normal-case leading-snug tracking-normal text-slate-600 shadow-lg"
        >
            <slot />
        </span>
    </span>
</template>
