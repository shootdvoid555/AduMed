<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { Link } from '@inertiajs/vue3';
import { nextTick, ref, watch } from 'vue';

// The floating Help Center button. It can be tucked away into a small tab on
// the right edge, and that choice lasts for the browser session: every page
// renders its own layout, so the state is read back from sessionStorage when
// this mounts instead of living in component state.
defineProps<{ href: string; active?: boolean }>();

const STORAGE_KEY = 'adumed.helpLauncher.minimized';

const readMinimized = (): boolean => {
    try {
        return window.sessionStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
};

const minimized = ref(readMinimized());
const launcherRef = ref<{ $el: HTMLElement } | null>(null);
const restoreRef = ref<HTMLButtonElement | null>(null);

watch(minimized, async (value, previous) => {
    try {
        if (value) window.sessionStorage.setItem(STORAGE_KEY, '1');
        else window.sessionStorage.removeItem(STORAGE_KEY);
    } catch {
        // Storage can be unavailable (private mode); the toggle still works for this page.
    }

    // Keep keyboard focus on the control that replaced the one just used.
    if (previous === undefined) return;
    await nextTick();
    if (value) restoreRef.value?.focus();
    else launcherRef.value?.$el.focus();
});
</script>

<template>
    <div
        class="pointer-events-none fixed bottom-[max(1.25rem,env(safe-area-inset-bottom))] right-[max(1.25rem,env(safe-area-inset-right))] z-30 print:hidden"
    >
        <Transition
            enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
            enter-from-class="translate-x-4 scale-90 opacity-0"
            leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
            leave-to-class="translate-x-4 scale-90 opacity-0"
        >
            <div v-if="!minimized" class="group pointer-events-auto relative">
                <Link
                    ref="launcherRef"
                    :href="href"
                    class="flex h-14 w-14 items-center justify-center rounded-full bg-brand-700 text-white shadow-lg ring-1 ring-black/5 transition hover:bg-brand-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300"
                    :class="{ 'ring-2 ring-brand-300': active }"
                    aria-label="Help Center"
                    aria-describedby="help-launcher-tooltip"
                    :aria-current="active ? 'page' : undefined"
                >
                    <AppIcon name="question-mark-circle" class="h-7 w-7" />
                </Link>

                <!-- A sibling of the link, never inside it, so minimizing can't navigate. -->
                <button
                    type="button"
                    class="absolute -left-2 -top-2 flex h-6 w-6 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 shadow-sm transition hover:bg-slate-100 hover:text-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 before:absolute before:-inset-2 before:content-['']"
                    aria-label="Minimize Help Center button"
                    title="Minimize"
                    @click="minimized = true"
                >
                    <AppIcon name="chevron-right" class="h-3.5 w-3.5" />
                </button>

                <span
                    id="help-launcher-tooltip"
                    role="tooltip"
                    class="pointer-events-none absolute right-full top-1/2 mr-3 -translate-y-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-white opacity-0 shadow-lg transition-opacity duration-150 group-has-[a:hover]:opacity-100 group-has-[a:hover]:delay-500 group-has-[a:focus-visible]:opacity-100"
                >
                    Help Center
                </span>
            </div>
        </Transition>
    </div>

    <Transition
        enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
        enter-from-class="translate-x-full"
        leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
        leave-to-class="translate-x-full"
    >
        <div
            v-if="minimized"
            class="group fixed bottom-[max(1.75rem,calc(env(safe-area-inset-bottom)+0.5rem))] right-0 z-30 print:hidden"
        >
            <button
                ref="restoreRef"
                type="button"
                class="flex h-11 w-8 items-center justify-center rounded-l-lg bg-brand-700 pr-[env(safe-area-inset-right)] text-white shadow-md transition-[width] hover:w-10 hover:bg-brand-800 focus:outline-none focus-visible:w-10 focus-visible:ring-4 focus-visible:ring-brand-300 motion-reduce:transition-none"
                aria-label="Show Help Center"
                aria-describedby="help-restore-tooltip"
                @click="minimized = false"
            >
                <AppIcon name="question-mark-circle" class="h-5 w-5" />
            </button>
            <span
                id="help-restore-tooltip"
                role="tooltip"
                class="pointer-events-none absolute right-full top-1/2 mr-3 -translate-y-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-white opacity-0 shadow-lg transition-opacity duration-150 group-hover:opacity-100 group-hover:delay-500 group-has-[:focus-visible]:opacity-100"
            >
                Show Help Center
            </span>
        </div>
    </Transition>
</template>
