<script setup lang="ts">
import Modal from '@/Components/Modal.vue';
import { ref, watch } from 'vue';

// Row shape is whatever the backend's paginated JSON sends (varies per
// caller: pending transfers vs distribution history); callers cast within
// their own #row slot, this component only renders the pagination shell.
/* eslint-disable @typescript-eslint/no-explicit-any */
type Paginated = {
    data: any[];
    from: number | null;
    to: number | null;
    total: number;
    last_page: number;
    current_page: number;
};

const props = defineProps<{
    show: boolean;
    title: string;
    fetchUrl: string;
}>();

const emit = defineEmits<{ close: [] }>();

const page = ref<Paginated | null>(null);
const loading = ref(false);
const currentPage = ref(1);

async function load(pageNumber: number) {
    loading.value = true;
    try {
        const url = new URL(props.fetchUrl, window.location.origin);
        url.searchParams.set('page', String(pageNumber));
        const response = await fetch(url.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        page.value = await response.json();
        currentPage.value = pageNumber;
    } finally {
        loading.value = false;
    }
}

watch(
    () => props.show,
    (show) => {
        if (show) load(1);
    },
);

function reload() {
    load(currentPage.value);
}

defineExpose({ reload });
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="emit('close')">
        <div
            class="flex items-center justify-between border-b border-slate-100 px-6 py-4"
        >
            <h2 class="text-lg font-semibold text-slate-900">{{ title }}</h2>
            <button
                type="button"
                class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus-visible:ring-2 focus-visible:ring-brand-500"
                aria-label="Close"
                @click="emit('close')"
            >
                ✕
            </button>
        </div>

        <div class="max-h-[60vh] overflow-y-auto px-6 py-4">
            <p
                v-if="loading && !page"
                class="py-6 text-center text-sm text-slate-500"
            >
                Loading…
            </p>
            <ul
                v-else-if="page && page.data.length"
                class="divide-y divide-slate-100"
            >
                <li v-for="(row, index) in page.data" :key="index" class="py-3">
                    <slot name="row" :row="row" />
                </li>
            </ul>
            <p v-else class="py-6 text-center text-sm text-slate-500">
                No records found.
            </p>
        </div>

        <div
            v-if="page && page.total > 0"
            class="flex items-center justify-between border-t border-slate-100 px-6 py-3 text-xs text-slate-500"
        >
            <span
                >Showing {{ page.from }} to {{ page.to }} of
                {{ page.total }}</span
            >
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="rounded-md border border-slate-200 px-2.5 py-1 font-semibold text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="currentPage <= 1 || loading"
                    @click="load(currentPage - 1)"
                >
                    Previous
                </button>
                <span
                    >Page {{ page.current_page }} of {{ page.last_page }}</span
                >
                <button
                    type="button"
                    class="rounded-md border border-slate-200 px-2.5 py-1 font-semibold text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="currentPage >= page.last_page || loading"
                    @click="load(currentPage + 1)"
                >
                    Next
                </button>
            </div>
        </div>
    </Modal>
</template>
