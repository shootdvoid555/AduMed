<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

// A right-hand sheet built on the same native <dialog> as Modal.vue, so it
// gets the same focus trap, Escape handling and focus return to the element
// that opened it. Name it from the page with aria-labelledby (it falls
// through to the <dialog>), and mark one control inside with `autofocus`.
const props = withDefaults(
    defineProps<{
        show?: boolean;
        closeable?: boolean;
    }>(),
    { show: false, closeable: true },
);

const emit = defineEmits(['close']);
const dialog = ref<HTMLDialogElement | null>(null);
const showSlot = ref(props.show);
let closeTimer: ReturnType<typeof setTimeout> | undefined;

async function open() {
    clearTimeout(closeTimer);
    document.body.style.overflow = 'hidden';
    showSlot.value = true;
    // Wait for the slot to render, otherwise the dialog has nothing to focus
    // and leaves focus on the dialog itself.
    await nextTick();
    if (dialog.value && !dialog.value.open) dialog.value.showModal();
    dialog.value?.querySelector<HTMLElement>('[autofocus]')?.focus();
}

function shut() {
    document.body.style.overflow = '';
    clearTimeout(closeTimer);
    closeTimer = setTimeout(() => {
        // close() hands focus back to the element that opened the sheet.
        dialog.value?.close();
        showSlot.value = false;
    }, 200);
}

watch(
    () => props.show,
    (show) => (show ? open() : shut()),
);

const close = () => {
    if (props.closeable) emit('close');
};

const closeOnEscape = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && props.show) {
        e.preventDefault();
        close();
    }
};

onMounted(() => {
    document.addEventListener('keydown', closeOnEscape);
    if (props.show) open();
});

onUnmounted(() => {
    document.removeEventListener('keydown', closeOnEscape);
    clearTimeout(closeTimer);
    document.body.style.overflow = '';
});
</script>

<template>
    <dialog
        ref="dialog"
        class="z-50 m-0 max-h-none min-h-full min-w-full max-w-none overflow-hidden bg-transparent backdrop:bg-transparent"
        @cancel.prevent="close"
    >
        <div class="fixed inset-0 z-50 flex justify-end">
            <Transition
                enter-active-class="ease-out duration-200"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="ease-in duration-200"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-show="show"
                    class="fixed inset-0 bg-slate-900/50"
                    @click="close"
                />
            </Transition>

            <Transition
                enter-active-class="ease-out duration-200"
                enter-from-class="translate-x-full"
                enter-to-class="translate-x-0"
                leave-active-class="ease-in duration-200"
                leave-from-class="translate-x-0"
                leave-to-class="translate-x-full"
            >
                <div
                    v-show="show"
                    class="relative h-full w-full max-w-xl overflow-y-auto bg-white shadow-xl"
                >
                    <slot v-if="showSlot" />
                </div>
            </Transition>
        </div>
    </dialog>
</template>
