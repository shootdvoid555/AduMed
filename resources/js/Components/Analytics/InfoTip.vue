<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';

// A small info button that explains a figure. A mouse opens it on hover,
// the keyboard on focus, and a tap or click toggles it. It closes on Escape,
// blur or an outside click.
withDefaults(defineProps<{ label: string; align?: 'start' | 'end' }>(), {
    align: 'start',
});

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const id = `infotip-${Math.random().toString(36).slice(2, 9)}`;
let lastInput: 'mouse' | 'touch' | 'keyboard' = 'mouse';

const onDocumentClick = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node))
        open.value = false;
};
const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') open.value = false;
};

// Touch browsers emit an emulated mouseenter before the click, so only a real
// mouse pointer may open it on hover. Otherwise a tap would open it on
// "hover" and the click that follows would close it again.
const onPointerEnter = (event: PointerEvent) => {
    if (event.pointerType === 'mouse') open.value = true;
};
const onPointerLeave = (event: PointerEvent) => {
    if (event.pointerType === 'mouse') open.value = false;
};
const onPointerDown = (event: PointerEvent) => {
    lastInput = event.pointerType === 'mouse' ? 'mouse' : 'touch';
};
const onClick = () => {
    // A mouse click on an icon that hover already opened keeps it open.
    if (lastInput === 'mouse' && open.value) return;
    open.value = !open.value;
};
const onKeydown = () => {
    lastInput = 'keyboard';
};

// Keyboard focus opens it; a pointer press also focuses the button, which must not.
const onFocus = (event: FocusEvent) => {
    if ((event.target as HTMLElement).matches(':focus-visible'))
        open.value = true;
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
        @pointerenter="onPointerEnter"
        @pointerleave="onPointerLeave"
    >
        <button
            type="button"
            class="rounded-full text-slate-400 hover:text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            :aria-label="label"
            :aria-expanded="open"
            :aria-describedby="open ? id : undefined"
            @pointerdown="onPointerDown"
            @keydown="onKeydown"
            @click.stop="onClick"
            @focus="onFocus"
            @blur="open = false"
        >
            <AppIcon name="information-circle" class="h-4 w-4" />
        </button>
        <span
            v-if="open"
            :id="id"
            role="tooltip"
            class="absolute top-full z-30 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-md border border-slate-200 bg-white p-3 text-left text-xs font-normal normal-case leading-snug tracking-normal text-slate-600 shadow-lg"
            :class="align === 'end' ? 'right-0' : 'left-0'"
        >
            <slot />
        </span>
    </span>
</template>
