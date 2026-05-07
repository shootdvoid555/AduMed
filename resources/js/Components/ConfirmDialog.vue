<script setup lang="ts">
import Modal from '@/Components/Modal.vue';

defineProps<{
    show: boolean;
    title?: string;
    message: string;
    confirmLabel?: string;
    cancelLabel?: string;
    danger?: boolean;
}>();

const emit = defineEmits<{
    confirm: [];
    cancel: [];
}>();
</script>

<template>
    <Modal :show="show" max-width="sm" :closeable="false">
        <div class="p-6">
            <h3 class="text-base font-semibold text-slate-900">{{ title ?? 'Confirm' }}</h3>
            <p class="mt-2 text-sm text-slate-600">{{ message }}</p>
            <div class="mt-5 flex justify-end gap-3">
                <button
                    type="button"
                    class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="emit('cancel')"
                >
                    {{ cancelLabel ?? 'Cancel' }}
                </button>
                <button
                    type="button"
                    class="rounded-md px-4 py-2 text-sm font-medium text-white"
                    :class="danger ? 'bg-red-600 hover:bg-red-700' : 'bg-blue-600 hover:bg-blue-700'"
                    @click="emit('confirm')"
                >
                    {{ confirmLabel ?? 'Confirm' }}
                </button>
            </div>
        </div>
    </Modal>
</template>
