<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue';

/**
 * A card that shows a short preview and expands in place to show everything.
 * Same card shell the patient pages already use, so it adds no new look.
 * The panel animates its height while the extra content is revealed, and
 * skips the animation when the user prefers reduced motion.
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
const panel = ref<HTMLElement | null>(null);
const DURATION_MS = 250;
let settleTimer: ReturnType<typeof setTimeout> | undefined;

const prefersReducedMotion = () =>
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const settle = () => {
    clearTimeout(settleTimer);
    const el = panel.value;
    if (!el) return;
    el.style.height = '';
    el.style.overflow = '';
    el.style.transition = '';
};

const toggle = async () => {
    const el = panel.value;
    const from = el ? el.offsetHeight : 0;
    settle();
    expanded.value = !expanded.value;
    emit('toggle', expanded.value);

    if (!el || prefersReducedMotion()) return;

    await nextTick();
    const to = el.offsetHeight;
    if (from === to) return;

    // Start from the old height, then let the browser animate to the new one.
    el.style.overflow = 'hidden';
    el.style.height = `${from}px`;
    void el.offsetHeight;
    el.style.transition = `height ${DURATION_MS}ms cubic-bezier(0.4, 0, 0.2, 1)`;
    el.style.height = `${to}px`;
    settleTimer = setTimeout(settle, DURATION_MS + 50);
};
const panelId = `expandable-${Math.random().toString(36).slice(2, 9)}`;

onBeforeUnmount(() => clearTimeout(settleTimer));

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
                        class="h-5 w-5"
                        viewBox="0 0 24 24"
                        fill="currentColor"
                        aria-hidden="true"
                    >
                        <path
                            v-if="expanded"
                            d="M16.293 14.707 12 10.414l-4.293 4.293-1.414-1.414L12 7.586l5.707 5.707z"
                        />
                        <path
                            v-else
                            d="M16.293 9.293 12 13.586 7.707 9.293l-1.414 1.414L12 16.414l5.707-5.707z"
                        />
                    </svg>
                </button>
            </div>
        </div>

        <div :id="panelId" ref="panel" class="min-w-0 break-words">
            <slot :expanded="expanded" />
            <slot v-if="expanded" name="expanded-footer" />
        </div>
    </section>
</template>
