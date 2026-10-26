<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import Modal from '@/Components/Modal.vue';

// The one shared modal for every Outbreak Analytics detail view (Symptom
// Clusters, the 4 metric cards, drill-through): a fixed header, a body that
// scrolls inside the modal, and an optional fixed footer, so the dashboard
// page itself never grows no matter how much the content holds.

withDefaults(
    defineProps<{
        show: boolean;
        title: string;
        subtitle?: string | null;
        maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl' | '4xl';
    }>(),
    {
        subtitle: null,
        maxWidth: '4xl',
    },
);

const emit = defineEmits<{ close: [] }>();
</script>

<template>
    <Modal :show="show" :max-width="maxWidth" @close="emit('close')">
        <div class="flex max-h-[80vh] flex-col">
            <div
                class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4"
            >
                <div class="min-w-0">
                    <h2 class="text-base font-semibold text-slate-900">
                        {{ title }}
                    </h2>
                    <p v-if="subtitle" class="mt-0.5 text-xs text-slate-500">
                        {{ subtitle }}
                    </p>
                </div>
                <button
                    type="button"
                    class="shrink-0 rounded p-1 text-slate-400 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    aria-label="Close"
                    @click="emit('close')"
                >
                    <AppIcon name="x-mark" class="h-5 w-5" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-5 py-4">
                <slot />
            </div>

            <div
                v-if="$slots.footer"
                class="border-t border-slate-200 px-5 py-3"
            >
                <slot name="footer" />
            </div>
        </div>
    </Modal>
</template>
