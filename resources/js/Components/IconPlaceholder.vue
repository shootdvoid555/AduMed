<template>
  <span
    :class="[
      'inline-flex h-11 w-11 items-center justify-center rounded-2xl border border-slate-200 bg-slate-100 text-slate-700 shadow-sm',
      customClass,
    ]"
  >
    <slot>
      <AppIcon :name="icon" class="h-5 w-5" />
    </slot>
  </span>
</template>

<script setup lang="ts">
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';

const props = withDefaults(
  defineProps<{
    icon?: IconName;
    customClass?: string;
  }>(),
  {
    icon: 'sparkles',
    customClass: '',
  },
);
</script>
