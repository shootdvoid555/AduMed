<script setup lang="ts">
import { onMounted, ref } from 'vue';

defineProps<{ to: string }>();

// The topbar target divs are rendered by this same Vue app (in
// ClinicPortalLayout), so on the very first mount they don't exist in the
// live DOM yet when Teleport would normally resolve `to`. Waiting for
// onMounted guarantees the whole tree — including the target — is already
// attached, since Vue only fires onMounted after DOM insertion completes.
const ready = ref(false);
onMounted(() => { ready.value = true; });
</script>

<template>
    <Teleport v-if="ready" :to="to">
        <slot />
    </Teleport>
</template>
