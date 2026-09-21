<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';

const props = defineProps<{
    type: 'success' | 'error' | 'warning' | 'info';
    message: string;
    duration?: number;
}>();

const emit = defineEmits<{
    close: [];
}>();

const isVisible = ref(true);
const timeoutId = ref<ReturnType<typeof window.setTimeout> | null>(null);

const bgClass = computed(() => {
    switch (props.type) {
        case 'success':
            return 'bg-emerald-50 border-emerald-200 text-emerald-800';
        case 'error':
            return 'bg-red-50 border-red-200 text-red-800';
        case 'warning':
            return 'bg-amber-50 border-amber-200 text-amber-800';
        case 'info':
            return 'bg-blue-50 border-blue-200 text-blue-800';
    }
});

const iconName = computed(() => {
    switch (props.type) {
        case 'success':
            return 'check-circle';
        case 'error':
            return 'x-circle';
        case 'warning':
            return 'exclamation-triangle';
        case 'info':
            return 'information-circle';
    }
});

const close = () => {
    isVisible.value = false;
    emit('close');
};

onMounted(() => {
    if (props.duration && props.duration > 0) {
        timeoutId.value = window.setTimeout(() => {
            close();
        }, props.duration);
    }
});

onUnmounted(() => {
    if (timeoutId.value) {
        window.clearTimeout(timeoutId.value);
    }
});
</script>

<template>
    <Transition
        enter-active-class="transition ease-out duration-200"
        enter-from-class="opacity-0 translate-y-2"
        enter-to-class="opacity-100 translate-y-0"
        leave-active-class="transition ease-in duration-200"
        leave-from-class="opacity-100 translate-y-0"
        leave-to-class="opacity-0 translate-y-2"
    >
        <div v-if="isVisible" :class="['rounded-lg border px-4 py-3 flex items-start justify-between gap-3', bgClass]">
            <div class="flex items-start gap-3">
                <AppIcon :name="iconName" class="mt-0.5 h-5 w-5 flex-shrink-0" />
                <p class="text-sm font-medium">{{ message }}</p>
            </div>
            <button
                type="button"
                class="flex-shrink-0 opacity-60 hover:opacity-100 transition"
                @click="close"
            >
                <AppIcon name="x-mark" class="h-4 w-4" />
            </button>
        </div>
    </Transition>
</template>
