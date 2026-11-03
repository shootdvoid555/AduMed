<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';

defineProps<{
    count: number;
    activeIndex: number;
    paused: boolean;
}>();

defineEmits<{
    select: [index: number];
    togglePause: [];
}>();
</script>

<template>
    <div class="flex items-center rounded-full bg-ink/30 px-1">
        <button
            v-for="index in count"
            :key="index"
            type="button"
            class="inline-flex h-8 w-8 items-center justify-center rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand-sky"
            :aria-label="`Go to slide ${index} of ${count}`"
            :aria-current="activeIndex === index - 1 ? 'true' : undefined"
            @click="$emit('select', index - 1)"
        >
            <span
                class="block h-2 w-2 rounded-full transition"
                :class="
                    activeIndex === index - 1
                        ? 'bg-white'
                        : 'bg-white/50 hover:bg-white/70'
                "
            />
        </button>
        <button
            type="button"
            class="inline-flex h-11 w-11 items-center justify-center rounded-full text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-4px] focus-visible:outline-brand-sky"
            :aria-label="paused ? 'Play carousel' : 'Pause carousel'"
            @click="$emit('togglePause')"
        >
            <span
                class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-white/15 transition hover:bg-white/25"
            >
                <AppIcon
                    :name="paused ? 'play' : 'pause'"
                    class="h-3.5 w-3.5"
                />
            </span>
        </button>
    </div>
</template>
