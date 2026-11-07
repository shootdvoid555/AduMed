<script setup lang="ts">
import { nextTick, ref } from 'vue';
import HelpAccordion from './HelpAccordion.vue';
import HelpBlocks from './HelpBlocks.vue';
import type { FaqCategory, ManualSection } from './types';

type Tab = 'faq' | 'manual';

const props = defineProps<{
    faq: FaqCategory[];
    manual: ManualSection[];
}>();

const TABS: { key: Tab; label: string }[] = [
    { key: 'faq', label: 'FAQ' },
    { key: 'manual', label: 'User Manual' },
];

// FAQ by default; ?tab=manual opens the manual so a link can point at it.
const initialTab = (): Tab =>
    typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('tab') === 'manual'
        ? 'manual'
        : 'faq';

const active = ref<Tab>(initialTab());
const tabButtons = ref<HTMLButtonElement[]>([]);
const openIds = ref(new Set<string>());

const faqKey = (id: string) => `faq-${id}`;
const manualKey = (id: string) => `manual-${id}`;

function selectTab(tab: Tab) {
    active.value = tab;
    const url = new URL(window.location.href);
    if (tab === 'manual') url.searchParams.set('tab', 'manual');
    else url.searchParams.delete('tab');
    // Keep Inertia's own history state; only the query string changes.
    window.history.replaceState(window.history.state, '', url);
}

function onTabKeydown(event: KeyboardEvent, index: number) {
    const targets: Record<string, number> = {
        ArrowRight: (index + 1) % TABS.length,
        ArrowLeft: (index - 1 + TABS.length) % TABS.length,
        Home: 0,
        End: TABS.length - 1,
    };
    const next = targets[event.key];
    if (next === undefined) return;
    event.preventDefault();
    selectTab(TABS[next].key);
    tabButtons.value[next]?.focus();
}

function toggle(key: string) {
    const next = new Set(openIds.value);
    if (next.has(key)) next.delete(key);
    else next.add(key);
    openIds.value = next;
}

async function jumpTo(key: string) {
    const next = new Set(openIds.value);
    next.add(key);
    openIds.value = next;
    await nextTick();
    const target = document.getElementById(key);
    target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.getElementById(`${key}-button`)?.focus({ preventScroll: true });
}

async function goToManualSection(section: string) {
    selectTab('manual');
    await nextTick();
    jumpTo(manualKey(section));
}

function expandAll(open: boolean) {
    const keys =
        active.value === 'faq'
            ? props.faq.flatMap((category) => category.items.map((item) => faqKey(item.id)))
            : props.manual.map((section) => manualKey(section.id));
    const next = new Set(openIds.value);
    keys.forEach((key) => (open ? next.add(key) : next.delete(key)));
    openIds.value = next;
}
</script>

<template>
    <div class="space-y-6 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div
                role="tablist"
                aria-label="Help Center"
                class="grid w-full grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1 sm:w-80"
            >
                <button
                    v-for="(tab, index) in TABS"
                    :id="`help-tab-${tab.key}`"
                    :key="tab.key"
                    :ref="(el) => (tabButtons[index] = el as HTMLButtonElement)"
                    type="button"
                    role="tab"
                    :aria-selected="active === tab.key"
                    :aria-controls="`help-panel-${tab.key}`"
                    :tabindex="active === tab.key ? 0 : -1"
                    :class="[
                        'inline-flex min-h-[44px] items-center justify-center rounded-md px-3 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
                        active === tab.key ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900',
                    ]"
                    @click="selectTab(tab.key)"
                    @keydown="onTabKeydown($event, index)"
                >
                    {{ tab.label }}
                </button>
            </div>

            <div class="flex gap-2 text-sm">
                <button
                    type="button"
                    class="rounded-md px-2 py-1 font-semibold text-brand-700 hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    @click="expandAll(true)"
                >
                    Expand all
                </button>
                <button
                    type="button"
                    class="rounded-md px-2 py-1 font-semibold text-slate-600 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    @click="expandAll(false)"
                >
                    Collapse all
                </button>
            </div>
        </div>

        <!-- FAQ -->
        <div
            v-show="active === 'faq'"
            id="help-panel-faq"
            role="tabpanel"
            aria-labelledby="help-tab-faq"
            tabindex="0"
            class="grid gap-6 focus:outline-none lg:grid-cols-[14rem_minmax(0,1fr)]"
        >
            <nav aria-label="FAQ categories" class="hidden lg:block">
                <ul class="sticky top-24 space-y-1 text-sm">
                    <li v-for="category in faq" :key="category.id">
                        <a
                            :href="`#faq-category-${category.id}`"
                            class="block rounded-md px-3 py-2 font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                        >
                            {{ category.title }}
                        </a>
                    </li>
                </ul>
            </nav>

            <div class="min-w-0 space-y-8">
                <section
                    v-for="category in faq"
                    :id="`faq-category-${category.id}`"
                    :key="category.id"
                    class="scroll-mt-24 space-y-3"
                    :aria-labelledby="`faq-category-${category.id}-title`"
                >
                    <h2 :id="`faq-category-${category.id}-title`" class="text-base font-bold text-slate-900">
                        {{ category.title }}
                    </h2>
                    <HelpAccordion
                        v-for="item in category.items"
                        :id="faqKey(item.id)"
                        :key="item.id"
                        :title="item.q"
                        :level="3"
                        :open="openIds.has(faqKey(item.id))"
                        @toggle="toggle(faqKey(item.id))"
                    >
                        <HelpBlocks :blocks="item.blocks" @navigate="goToManualSection" />
                    </HelpAccordion>
                </section>
            </div>
        </div>

        <!-- User Manual -->
        <div
            v-show="active === 'manual'"
            id="help-panel-manual"
            role="tabpanel"
            aria-labelledby="help-tab-manual"
            tabindex="0"
            class="grid gap-6 focus:outline-none lg:grid-cols-[14rem_minmax(0,1fr)]"
        >
            <nav aria-label="User Manual sections" class="hidden lg:block">
                <ul class="sticky top-24 space-y-1 text-sm">
                    <li v-for="section in manual" :key="section.id">
                        <button
                            type="button"
                            class="block w-full rounded-md px-3 py-2 text-left font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                            @click="jumpTo(manualKey(section.id))"
                        >
                            {{ section.title }}
                        </button>
                    </li>
                </ul>
            </nav>

            <div class="min-w-0 space-y-3">
                <p class="text-sm text-slate-600">
                    These guides cover the parts of ACMS your account can use. If you get access to more pages, their guides appear here too.
                </p>
                <HelpAccordion
                    v-for="section in manual"
                    :id="manualKey(section.id)"
                    :key="section.id"
                    :title="section.title"
                    :level="2"
                    :open="openIds.has(manualKey(section.id))"
                    @toggle="toggle(manualKey(section.id))"
                >
                    <HelpBlocks :blocks="section.blocks" @navigate="goToManualSection" />
                </HelpAccordion>
            </div>
        </div>
    </div>
</template>
