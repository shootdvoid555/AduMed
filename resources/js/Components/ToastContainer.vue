<script setup lang="ts">
import Toast from '@/Components/Toast.vue';
import { removeToast, toasts } from '@/composables/useToast';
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
