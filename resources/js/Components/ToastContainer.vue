<script setup lang="ts">
import { ref } from 'vue';
import Toast from '@/Components/Toast.vue';

export type ToastItem = {
    id: string;
    type: 'success' | 'error' | 'warning' | 'info';
    message: string;
    duration?: number;
};

const toasts = ref<ToastItem[]>([]);

let toastId = 0;

const addToast = (type: 'success' | 'error' | 'warning' | 'info', message: string, duration: number = 4000) => {
    const id = `toast-${++toastId}`;
    toasts.value.push({ id, type, message, duration });
    return id;
};

const removeToast = (id: string) => {
    toasts.value = toasts.value.filter((t) => t.id !== id);
};

const success = (message: string, duration?: number) => addToast('success', message, duration);
const error = (message: string, duration?: number) => addToast('error', message, duration);
const warning = (message: string, duration?: number) => addToast('warning', message, duration);
const info = (message: string, duration?: number) => addToast('info', message, duration);

defineExpose({
    addToast,
    removeToast,
    success,
    error,
    warning,
    info,
});
</script>

<template>
    <div class="fixed bottom-4 right-4 z-50 space-y-2 max-w-sm">
        <Toast
            v-for="toast in toasts"
            :key="toast.id"
            :type="toast.type"
            :message="toast.message"
            :duration="toast.duration"
            @close="removeToast(toast.id)"
        />
    </div>
</template>
