<script setup lang="ts">
import { ref } from 'vue';

/**
 * A card that shows a short preview and expands in place to show everything.
 * Same card shell the patient pages already use, so it adds no new look.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        // Hide the toggle when there is nothing more to show.
        expandable?: boolean;
        // "h2" on the dashboard, "h3" on the booking page.
        headingLevel?: 'h2' | 'h3';
        expandLabel?: string;
    }>(),
    { expandable: true, headingLevel: 'h2', expandLabel: 'View all' },
);

const emit = defineEmits<{ toggle: [expanded: boolean] }>();

const expanded = ref(false);
const toggle = () => {
    expanded.value = !expanded.value;
    emit('toggle', expanded.value);
};
const panelId = `expandable-${Math.random().toString(36).slice(2, 9)}`;

defineExpose({ expanded });
</script>

<template>
    <section class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <component :is="props.headingLevel" class="text-base font-semibold text-slate-900">
                {{ title }}
            </component>
            <div class="flex items-center gap-3">
                <slot name="header-extra" :expanded="expanded" />
                <button
                    v-if="expandable"
                    type="button"
                    class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:text-brand-800"
                    :aria-expanded="expanded"
                    :aria-controls="panelId"
                    @click="toggle"
                >
                    {{ expanded ? 'Show less' : expandLabel }}
                    <svg
                        class="h-4 w-4 transition-transform"
                        :class="expanded ? 'rotate-180' : ''"
                        viewBox="0 0 20 20"
                        fill="currentColor"
                        aria-hidden="true"
                    >
                        <path
                            fill-rule="evenodd"
                            d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z"
                            clip-rule="evenodd"
                        />
                    </svg>
                </button>
            </div>
        </div>

        <div :id="panelId" class="min-w-0 break-words">
            <slot :expanded="expanded" />
            <slot v-if="expanded" name="expanded-footer" />
        </div>
    </section>
</template>
