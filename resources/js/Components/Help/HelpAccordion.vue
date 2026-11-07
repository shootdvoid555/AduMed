<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';

// One collapsible entry, shared by the FAQ and the User Manual so both read
// and behave the same. The parent owns the open state, which is what lets a
// cross-link elsewhere on the page open this entry.
const props = defineProps<{
    id: string;
    title: string;
    open: boolean;
    /** Heading level of the title, to keep the page outline correct. */
    level?: 2 | 3;
}>();

defineEmits<{ toggle: [] }>();

const buttonId = `${props.id}-button`;
const panelId = `${props.id}-panel`;
</script>

<template>
    <div :id="id" class="scroll-mt-24 rounded-lg border border-slate-200 bg-white shadow-sm">
        <component :is="level === 2 ? 'h2' : 'h3'" class="m-0">
            <button
                :id="buttonId"
                type="button"
                class="flex min-h-[48px] w-full items-center justify-between gap-3 rounded-lg px-4 py-3 text-left text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 sm:px-5"
                :aria-expanded="open"
                :aria-controls="panelId"
                @click="$emit('toggle')"
            >
                <span>{{ title }}</span>
                <AppIcon
                    name="chevron-down"
                    class="h-5 w-5 shrink-0 text-slate-500 transition-transform duration-200 motion-reduce:transition-none"
                    :class="{ 'rotate-180': open }"
                />
            </button>
        </component>
        <div
            v-show="open"
            :id="panelId"
            role="region"
            :aria-labelledby="buttonId"
            class="border-t border-slate-100 px-4 pb-4 pt-3 sm:px-5"
        >
            <slot />
        </div>
    </div>
</template>
