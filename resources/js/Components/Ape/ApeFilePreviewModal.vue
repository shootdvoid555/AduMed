<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import Modal from '@/Components/Modal.vue';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    show: boolean;
    fileUrl: string | null;
    filename: string | null;
    mimeType: string | null;
}>();

const emit = defineEmits<{
    close: [];
}>();

const isImage = computed(() => (props.mimeType ?? '').startsWith('image/'));

const ZOOM_MIN = 0.5;
const ZOOM_MAX = 3;
const ZOOM_STEP = 0.25;

const scale = ref(1);

watch(
    () => props.show,
    (show) => {
        if (show) scale.value = 1;
    },
);

const zoomIn = () => {
    scale.value = Math.min(ZOOM_MAX, +(scale.value + ZOOM_STEP).toFixed(2));
};

const zoomOut = () => {
    scale.value = Math.max(ZOOM_MIN, +(scale.value - ZOOM_STEP).toFixed(2));
};

const resetZoom = () => {
    scale.value = 1;
};
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="emit('close')">
        <div class="flex max-h-[85vh] flex-col">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                <p class="truncate text-sm font-semibold text-slate-900">{{ filename ?? 'Document' }}</p>
                <div class="flex items-center gap-2">
                    <template v-if="isImage">
                        <button
                            type="button"
                            class="rounded-md border border-slate-300 px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                            @click="zoomOut"
                        >
                            &minus;
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-slate-300 px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                            @click="resetZoom"
                        >
                            {{ Math.round(scale * 100) }}%
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-slate-300 px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                            @click="zoomIn"
                        >
                            +
                        </button>
                    </template>
                    <button type="button" class="text-slate-400 hover:text-slate-600" @click="emit('close')">
                        <AppIcon name="x-mark" class="h-5 w-5" />
                    </button>
                </div>
            </div>

            <div class="flex-1 overflow-auto bg-slate-100">
                <div v-if="isImage" class="flex min-h-[60vh] items-center justify-center p-4">
                    <img
                        v-if="fileUrl"
                        :src="fileUrl"
                        :alt="filename ?? 'Document preview'"
                        class="max-w-none transition-transform duration-150"
                        :style="{ transform: `scale(${scale})` }"
                    />
                </div>
                <iframe v-else-if="fileUrl" :src="fileUrl" :title="filename ?? 'Document preview'" class="h-[75vh] w-full border-0" />
            </div>
        </div>
    </Modal>
</template>
