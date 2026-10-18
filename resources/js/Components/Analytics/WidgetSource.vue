<script setup lang="ts">
import InfoTip from '@/Components/Analytics/InfoTip.vue';

// The provenance line shown under every widget, with an info icon that
// explains the definitions behind the figure.
defineProps<{ line: string; infoLabel: string }>();
</script>

<template>
    <p class="flex items-start gap-1.5 text-xs text-slate-500">
        <span>{{ line }}</span>
        <InfoTip :label="infoLabel">
            <slot />
        </InfoTip>
    </p>
</template>
