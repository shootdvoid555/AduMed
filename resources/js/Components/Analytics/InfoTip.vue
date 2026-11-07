<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';

// A small info button that explains a figure. A mouse opens it after a short
// hover delay, the keyboard on focus, and a tap or click toggles it. It closes
// on Escape, blur or an outside click, and fades in and out.
withDefaults(
    defineProps<{
        label: string;
        align?: 'start' | 'end';
        width?: 'md' | 'lg';
    }>(),
    { align: 'start', width: 'md' },
);

const OPEN_DELAY = 500;
const CLOSE_DELAY = 150;

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const id = `infotip-${Math.random().toString(36).slice(2, 9)}`;
let lastInput: 'mouse' | 'touch' | 'keyboard' = 'mouse';
let openTimer: ReturnType<typeof setTimeout> | undefined;
let closeTimer: ReturnType<typeof setTimeout> | undefined;

const clearTimers = () => {
    clearTimeout(openTimer);
    clearTimeout(closeTimer);
    openTimer = closeTimer = undefined;
};
const show = () => {
    clearTimers();
    open.value = true;
};
const hide = () => {
    clearTimers();
    open.value = false;
};

const onDocumentClick = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node)) hide();
};
const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') hide();
};

// Touch browsers emit an emulated mouseenter before the click, so only a real
// mouse pointer may open it on hover. The panel sits inside the root, so moving
// from the icon onto the panel never counts as leaving.
const onPointerEnter = (event: PointerEvent) => {
    if (event.pointerType !== 'mouse') return;
    clearTimers();
    if (!open.value) openTimer = setTimeout(show, OPEN_DELAY);
};
const onPointerLeave = (event: PointerEvent) => {
    if (event.pointerType !== 'mouse') return;
    clearTimers();
    if (open.value) closeTimer = setTimeout(hide, CLOSE_DELAY);
};
const onPointerDown = (event: PointerEvent) => {
    lastInput = event.pointerType === 'mouse' ? 'mouse' : 'touch';
};
const onClick = () => {
    // A mouse click on an icon that hover already opened keeps it open.
    if (lastInput === 'mouse' && open.value) return;
    if (open.value) hide();
    else show();
};
const onKeydown = () => {
    lastInput = 'keyboard';
};

// Keyboard focus opens it; a pointer press also focuses the button, which must not.
const onFocus = (event: FocusEvent) => {
    if ((event.target as HTMLElement).matches(':focus-visible')) show();
};

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    clearTimers();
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
            @blur="hide"
        >
            <AppIcon name="information-circle" class="h-4 w-4" />
        </button>
        <Transition
            enter-active-class="transition-opacity duration-150 ease-out motion-reduce:transition-none"
            enter-from-class="opacity-0"
            leave-active-class="transition-opacity duration-200 ease-in motion-reduce:transition-none"
            leave-to-class="opacity-0"
        >
            <!-- The transparent top padding bridges the gap to the icon so the
                 pointer can move onto the panel without closing it. -->
            <span
                v-if="open"
                class="absolute top-full z-30 pt-2"
                :class="align === 'end' ? 'right-0' : 'left-0'"
            >
                <span
                    :id="id"
                    role="tooltip"
                    class="block max-w-[calc(100vw-2rem)] rounded-md border border-slate-200 bg-white p-3 text-left text-xs font-normal normal-case leading-snug tracking-normal text-slate-600 shadow-lg"
                    :class="width === 'lg' ? 'w-96' : 'w-72'"
                >
                    <slot />
                </span>
            </span>
        </Transition>
    </span>
</template>
