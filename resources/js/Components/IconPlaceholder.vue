<template>
  <span
    :class="[
      'inline-flex h-11 w-11 items-center justify-center rounded-2xl border border-slate-200 bg-slate-100 text-slate-700 shadow-sm',
      customClass,
    ]"
  >
    <slot>{{ icon }}</slot>
  </span>
</template>

<script setup lang="ts">
const props = defineProps({
  icon: { type: String, default: '✨' },
  customClass: { type: String, default: '' },
});
</script>
