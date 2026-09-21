<script setup lang="ts">
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';

// The page title shown in the layout's topbar: an icon and the page name.
defineProps<{ icon: IconName; title: string }>();
</script>

<template>
    <LayoutTeleport to="#layout-topbar-title">
        <div class="flex min-w-0 items-center gap-2">
            <AppIcon :name="icon" class="h-5 w-5 shrink-0 text-brand-700 sm:h-6 sm:w-6" />
            <h1 class="truncate text-xl font-black tracking-tight text-[#18181B] sm:text-[28px]">{{ title }}</h1>
        </div>
    </LayoutTeleport>
</template>
