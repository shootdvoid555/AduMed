<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

export interface PaginatorLink {
    url: string | null;
    label: string;
    active: boolean;
}

defineProps<{
    from: number | null;
    to: number | null;
    total: number;
    lastPage: number;
    links: PaginatorLink[];
}>();

// Laravel labels the ends with HTML entities ("&laquo; Previous"); render them as text.
const text = (label: string): string => label.replace('&laquo; ', '‹ ').replace(' &raquo;', ' ›');
</script>

<template>
    <div v-if="lastPage > 1" class="flex flex-col items-center justify-between gap-3 px-4 py-3 sm:flex-row">
        <p class="text-sm text-slate-600">Showing {{ from }}–{{ to }} of {{ total }}</p>

        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
            <template v-for="(link, index) in links" :key="index">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    preserve-state
                    :class="[
                        'rounded-md px-3 py-1.5 text-sm',
                        !link.active && index > 0 && index < links.length - 1 ? 'hidden sm:inline-block' : '',
                        link.active ? 'bg-brand-700 font-semibold text-white' : 'text-slate-700 hover:bg-slate-100',
                    ]"
                    :aria-current="link.active ? 'page' : undefined"
                >
                    {{ text(link.label) }}
                </Link>
                <span
                    v-else
                    :class="['rounded-md px-3 py-1.5 text-sm text-slate-300', index > 0 && index < links.length - 1 ? 'hidden sm:inline-block' : '']"
                >{{ text(link.label) }}</span>
            </template>
        </nav>
    </div>
</template>
