<script setup lang="ts">
import Toast from '@/Components/Toast.vue';
import { removeToast, toasts } from '@/composables/useToast';
</script>

<template>
    <div class="pointer-events-none fixed bottom-4 left-4 right-4 z-[60] space-y-2 sm:left-auto sm:max-w-sm">
        <Toast
            v-for="toast in toasts"
            :key="toast.id"
            class="pointer-events-auto"
            :type="toast.type"
            :message="toast.message"
            :duration="toast.duration"
            @close="removeToast(toast.id)"
        />
    </div>
</template>
