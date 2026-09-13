<script setup lang="ts">
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';

/**
 * A sidebar icon with its unread marker.
 *
 * The marker is a dot rather than the count it replaces. The old numeric pill
 * was hidden whenever the sidebar collapsed to icons, so the one state where a
 * hint matters most showed nothing at all. A dot pinned to the icon reads the
 * same expanded, collapsed and on mobile; the number survives for screen
 * readers, which is the only place it was load-bearing.
 */
defineProps<{
    name?: IconName;
    count?: number;
    label: string;
}>();
</script>

<template>
    <span class="relative flex shrink-0">
        <AppIcon v-if="name" :name="name" class="h-4 w-4 shrink-0" />
        <!--
            Pinned to the icon's corner. Without an icon there is nothing to pin
            to, so the dot falls back to sitting inline — every nav item sets an
            icon today, but the prop is optional and a floating dot would be a
            silent layout bug.
        -->
        <span
            v-if="count && count > 0"
            class="h-2 w-2 rounded-full bg-rose-500 ring-2 ring-white"
            :class="name ? 'absolute -right-1 -top-1' : 'block'"
        >
            <span class="sr-only">{{ count }} unread</span>
        </span>
    </span>
</template>
