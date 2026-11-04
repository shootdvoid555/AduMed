<script setup lang="ts">
defineProps<{ page: number; pageCount: number; busy?: boolean }>();
defineEmits<{ 'update:page': [page: number] }>();
</script>

<template>
    <nav
        class="mt-3 flex shrink-0 items-center justify-between gap-3 border-t border-slate-100 pt-3"
        aria-label="Pagination"
    >
        <button
            type="button"
            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-800 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:cursor-not-allowed disabled:opacity-50"
            aria-label="Previous page"
            :disabled="page <= 1 || busy"
            @click="$emit('update:page', page - 1)"
        >
            Previous
        </button>
        <p class="text-sm text-slate-700" aria-live="polite">
            Page {{ page }} of {{ pageCount }}
        </p>
        <button
            type="button"
            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-800 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:cursor-not-allowed disabled:opacity-50"
            aria-label="Next page"
            :disabled="page >= pageCount || busy"
            @click="$emit('update:page', page + 1)"
        >
            Next
        </button>
    </nav>
</template>
