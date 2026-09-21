<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import NavItemIcon from '@/Components/NavItemIcon.vue';
import AppIcon from '@/Components/AppIcon.vue';
import type { NavigationItem } from '@/Layouts/ClinicPortalLayout.vue';
import { Link } from '@inertiajs/vue3';

/**
 * The grouped, collapsible navigation shared by the desktop sidebar and the
 * mobile drawer, so both always render the same items in the same style.
 */
const props = withDefaults(
    defineProps<{
        navigationItems: NavigationItem[];
        staticSections?: string[];
        // Icon-only mode of the desktop sidebar: no labels, no section headers.
        collapsed?: boolean;
    }>(),
    { staticSections: () => [], collapsed: false },
);

const idPrefix = useId();

type NavEntry = { label: string; href: string; active: boolean; icon?: NavigationItem['icon']; count?: number };

// A parent with children renders as the parent (unless hidden) followed by its children.
function entriesFor(item: NavigationItem): NavEntry[] {
    if (!item.children?.length) return [item];
    return [...(item.hideParent ? [] : [item]), ...item.children];
}

// Consecutive items sharing a `section` render under one heading. Items
// without a section fall into an unlabeled group.
const navigationSections = computed(() => {
    const groups: { name?: string; items: NavigationItem[] }[] = [];
    for (const item of props.navigationItems) {
        const last = groups[groups.length - 1];
        if (last && last.name === item.section) last.items.push(item);
        else groups.push({ name: item.section, items: [item] });
    }
    return groups;
});

// Named sections collapse from their header, except the ones listed in
// `staticSections`. The state is remembered across navigations and reloads.
const SECTIONS_STORAGE_KEY = 'clinic-sidebar-collapsed-sections';

function loadCollapsedSections(): Record<string, boolean> {
    try {
        return JSON.parse(localStorage.getItem(SECTIONS_STORAGE_KEY) ?? '{}') ?? {};
    } catch {
        return {};
    }
}

const collapsedSections = ref<Record<string, boolean>>(loadCollapsedSections());

function setSectionCollapsed(name: string, value: boolean) {
    collapsedSections.value = { ...collapsedSections.value, [name]: value };
    try {
        localStorage.setItem(SECTIONS_STORAGE_KEY, JSON.stringify(collapsedSections.value));
    } catch {
        // Storage unavailable; the state still holds for this page session.
    }
}

const isSectionCollapsible = (name?: string) => !!name && !props.staticSections.includes(name);

// The icon-only sidebar has no headings to toggle, so it always shows every item.
const isSectionOpen = (name?: string) =>
    props.collapsed || !isSectionCollapsible(name) || !collapsedSections.value[name!];

// Landing on a page inside a collapsed section expands it so the active item
// stays visible.
const activeSection = computed(
    () =>
        navigationSections.value.find((group) =>
            group.items.some((item) => item.active || item.children?.some((child) => child.active)),
        )?.name,
);

watch(
    activeSection,
    (name) => {
        if (name && collapsedSections.value[name]) setSectionCollapsed(name, false);
    },
    { immediate: true },
);
</script>

<template>
    <div>
        <div v-for="(group, index) in navigationSections" :key="group.name ?? index" :class="{ 'mt-5': index > 0 }">
            <button
                v-if="isSectionCollapsible(group.name)"
                v-show="!collapsed"
                type="button"
                class="-mt-2 mb-1 flex min-h-[44px] w-full items-center justify-between rounded text-xs uppercase tracking-[0.18em] text-slate-400 transition hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 lg:min-h-0 lg:py-2"
                :aria-expanded="isSectionOpen(group.name)"
                :aria-controls="`${idPrefix}-section-${index}`"
                @click="setSectionCollapsed(group.name!, isSectionOpen(group.name))"
            >
                <span>{{ group.name }}</span>
                <AppIcon
                    name="chevron-right"
                    class="h-3.5 w-3.5 transition-transform duration-200"
                    :class="{ 'rotate-90': isSectionOpen(group.name) }"
                />
            </button>
            <p v-else-if="group.name" v-show="!collapsed" class="mb-3 text-xs uppercase tracking-[0.18em] text-slate-400">
                {{ group.name }}
            </p>
            <hr v-if="collapsed && index > 0" class="mb-3 border-slate-100" />
            <div
                :id="`${idPrefix}-section-${index}`"
                class="grid transition-[grid-template-rows] duration-200 ease-in-out"
                :class="isSectionOpen(group.name) ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
                :inert="!isSectionOpen(group.name)"
            >
                <div class="min-h-0 space-y-2 overflow-hidden">
                    <template v-for="item in group.items" :key="item.href">
                        <Link
                            v-for="entry in entriesFor(item)"
                            :key="entry.href"
                            :href="entry.href"
                            :title="collapsed ? entry.label : undefined"
                            class="flex items-center border-b-2 px-4 py-3 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-500"
                            :class="[
                                entry.active
                                    ? 'border-brand-700 text-brand-700'
                                    : 'border-transparent text-slate-600 hover:border-slate-200 hover:text-slate-900',
                                collapsed ? 'justify-center' : 'justify-between',
                            ]"
                        >
                            <span class="flex items-center gap-2">
                                <NavItemIcon :name="entry.icon" :count="entry.count" :label="entry.label" />
                                <span v-show="!collapsed">{{ entry.label }}</span>
                            </span>
                        </Link>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
