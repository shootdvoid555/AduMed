<script setup lang="ts">
import Modal from '@/Components/Modal.vue';

defineProps<{
    show: boolean;
    title: string;
    description?: string;
}>();

defineEmits<{ close: [] }>();
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="$emit('close')">
        <div class="max-h-[85vh] overflow-y-auto p-6">
            <h2 class="text-lg font-medium text-slate-900">{{ title }}</h2>
            <p v-if="description" class="mb-4 mt-1 text-sm text-slate-500">
                {{ description }}
            </p>
            <div class="space-y-6">
                <slot />
            </div>
            <div class="mt-6 flex justify-end">
                <button
                    type="button"
                    class="rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-slate-700 shadow-sm hover:bg-slate-50"
                    @click="$emit('close')"
                >
                    Close
                </button>
            </div>
        </div>
    </Modal>
</template>
