<script setup lang="ts">
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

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
        <div class="p-4 sm:p-6">
            <h3 class="text-base font-semibold text-slate-900">{{ title ?? 'Confirm' }}</h3>
            <p class="mt-2 text-sm text-slate-600">{{ message }}</p>
            <div class="mt-5 flex justify-end gap-3">
                <SecondaryButton @click="emit('cancel')">
                    {{ cancelLabel ?? 'Cancel' }}
                </SecondaryButton>
                <DangerButton v-if="danger" type="button" @click="emit('confirm')">
                    {{ confirmLabel ?? 'Confirm' }}
                </DangerButton>
                <PrimaryButton v-else type="button" @click="emit('confirm')">
                    {{ confirmLabel ?? 'Confirm' }}
                </PrimaryButton>
            </div>
        </div>
    </Modal>
</template>
