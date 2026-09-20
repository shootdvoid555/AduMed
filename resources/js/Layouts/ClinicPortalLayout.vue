<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import NavItemIcon from '@/Components/NavItemIcon.vue';
import { Link, router } from '@inertiajs/vue3';

export type NavigationChild = {
    label: string;
    href: string;
    active: boolean;
    icon?: IconName;
};

export type NavigationItem = {
    label: string;
    href: string;
    active: boolean;
    count?: number;
    icon?: IconName;
    section?: string;
    hideParent?: boolean;
    children?: NavigationChild[];
};

const props = withDefaults(
    defineProps<{
        brandTitle: string;
        brandTagline: string;
        homeHref: string;
        navigationItems: NavigationItem[];
        staticSections?: string[];
        userName: string;
        userMeta?: string | null;
        logoutHref: string;
        profileHref?: string;
        roleLabel?: string;
    }>(),
    {
        staticSections: () => [],
        userMeta: null,
        profileHref: undefined,
        roleLabel: 'Account',
    },
);

const showingNavigationDropdown = ref(false);

const collapsed = ref(false);

const accountMenuOpen = ref(false);
const accountMenuRef = ref<HTMLElement | null>(null);

function handleOutsideClick(event: MouseEvent) {
    if (accountMenuRef.value && !accountMenuRef.value.contains(event.target as Node)) {
        accountMenuOpen.value = false;
    }
}

onMounted(() => document.addEventListener('click', handleOutsideClick));
onBeforeUnmount(() => document.removeEventListener('click', handleOutsideClick));

// Guards against overlapping Inertia visits: navigating away again before a
// lazily-loaded page chunk finishes swapping in can race two unmount/mount
// cycles over the same <Teleport> topbar targets and crash Vue's Teleport
// removal (null parentNode). Blocking nav clicks mid-visit prevents that.
const isNavigating = ref(false);
const stopNavigationStart = router.on('start', () => { isNavigating.value = true; });
const stopNavigationFinish = router.on('finish', () => { isNavigating.value = false; });
onBeforeUnmount(() => {
    stopNavigationStart();
    stopNavigationFinish();
});

// The sidebar scrollbar is transparent until the menu is scrolled, then fades
// out again shortly after scrolling stops.
const navScrolling = ref(false);
let navScrollTimer: ReturnType<typeof setTimeout> | undefined;

function handleNavScroll() {
    navScrolling.value = true;
    clearTimeout(navScrollTimer);
    navScrollTimer = setTimeout(() => (navScrolling.value = false), 800);
}

onBeforeUnmount(() => clearTimeout(navScrollTimer));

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
    collapsed.value || !isSectionCollapsible(name) || !collapsedSections.value[name!];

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
        <div class="min-h-screen bg-gray-100 lg:flex">
            <aside
                class="sticky top-0 hidden h-screen shrink-0 flex-col border-r border-slate-200 bg-white text-slate-700 transition-all duration-200 ease-in-out lg:flex"
                :class="collapsed ? 'w-20' : 'w-64'"
            >
                <button
                    type="button"
                    class="absolute -right-3.5 top-20 z-10 flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-400 shadow-md transition hover:text-brand-700"
                    :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    @click="collapsed = !collapsed"
                >
                    <AppIcon :name="collapsed ? 'chevron-right' : 'chevron-left'" class="h-3.5 w-3.5" />
                </button>

                <div class="border-b border-slate-100 px-4 py-5">
                    <Link :href="homeHref" class="flex min-w-0 items-center gap-3">
                        <ApplicationLogo class="block h-10 w-10 shrink-0 fill-current text-brand-700" />
                        <div v-show="!collapsed" class="min-w-0">
                            <p class="text-lg font-semibold leading-tight text-slate-900">{{ brandTitle }}</p>
                            <p class="text-xs uppercase leading-snug tracking-[0.15em] text-brand-700">{{ brandTagline }}</p>
                        </div>
                    </Link>
                </div>

                <div
                    class="sidebar-scroll min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-5"
                    :class="{ 'is-scrolling': navScrolling }"
                    @scroll.passive="handleNavScroll"
                >
                    <div :class="{ 'pointer-events-none opacity-60': isNavigating }">
                        <div v-for="(group, index) in navigationSections" :key="group.name ?? index" :class="{ 'mt-5': index > 0 }">
                            <button
                                v-if="isSectionCollapsible(group.name)"
                                v-show="!collapsed"
                                type="button"
                                class="-mt-2 mb-1 flex w-full items-center justify-between rounded py-2 text-xs uppercase tracking-[0.18em] text-slate-400 transition hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-200"
                                :aria-expanded="isSectionOpen(group.name)"
                                :aria-controls="`sidebar-section-${index}`"
                                @click="setSectionCollapsed(group.name!, isSectionOpen(group.name))"
                            >
                                <span>{{ group.name }}</span>
                                <AppIcon
                                    name="chevron-right"
                                    class="h-3.5 w-3.5 transition-transform duration-200"
                                    :class="{ 'rotate-90': isSectionOpen(group.name) }"
                                />
                            </button>
                            <p v-else-if="group.name" v-show="!collapsed" class="mb-3 text-xs uppercase tracking-[0.18em] text-slate-400">{{ group.name }}</p>
                            <hr v-if="collapsed && index > 0" class="mb-3 border-slate-100" />
                            <div
                                :id="`sidebar-section-${index}`"
                                class="grid transition-[grid-template-rows] duration-200 ease-in-out"
                                :class="isSectionOpen(group.name) ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
                                :inert="!isSectionOpen(group.name)"
                            >
                            <div class="min-h-0 space-y-2 overflow-hidden">
                                <template v-for="item in group.items" :key="item.href">
                                    <div v-if="item.children && item.children.length" :class="{ 'space-y-1': !collapsed }">
                                        <Link
                                            v-if="!item.hideParent"
                                            :href="item.href"
                                            :title="collapsed ? item.label : undefined"
                                            class="flex items-center border-b-2 px-4 py-3 text-sm font-semibold transition"
                                            :class="[
                                                item.active
                                                    ? 'border-brand-700 text-brand-700'
                                                    : 'border-transparent text-slate-600 hover:border-slate-200 hover:text-slate-900',
                                                collapsed ? 'justify-center' : 'justify-between',
                                            ]"
                                        >
                                            <span class="flex items-center gap-2">
                                                <NavItemIcon :name="item.icon" :count="item.count" :label="item.label" />
                                                <span v-show="!collapsed">{{ item.label }}</span>
                                            </span>
                                        </Link>
                                        <div
                                            :class="collapsed ? 'mt-1 space-y-1' : 'ml-4 space-y-1 border-l border-slate-100 pl-3'"
                                        >
                                            <Link
                                                v-for="child in item.children"
                                                :key="child.href"
                                                :href="child.href"
                                                :title="collapsed ? child.label : undefined"
                                                class="flex items-center gap-2 rounded px-3 py-2 text-sm font-medium transition"
                                                :class="[
                                                    child.active
                                                        ? 'text-brand-700'
                                                        : 'text-slate-500 hover:text-slate-900',
                                                    { 'justify-center': collapsed },
                                                ]"
                                            >
                                                <AppIcon v-if="child.icon" :name="child.icon" class="h-4 w-4 shrink-0" />
                                                <span v-show="!collapsed">{{ child.label }}</span>
                                            </Link>
                                        </div>
                                    </div>
                                    <Link
                                        v-else
                                        :href="item.href"
                                        :title="collapsed ? item.label : undefined"
                                        class="flex items-center border-b-2 px-4 py-3 text-sm font-semibold transition"
                                        :class="[
                                            item.active
                                                ? 'border-brand-700 text-brand-700'
                                                : 'border-transparent text-slate-600 hover:border-slate-200 hover:text-slate-900',
                                            collapsed ? 'justify-center' : 'justify-between',
                                        ]"
                                    >
                                        <span class="flex items-center gap-2">
                                            <NavItemIcon :name="item.icon" :count="item.count" :label="item.label" />
                                            <span v-show="!collapsed">{{ item.label }}</span>
                                        </span>
                                    </Link>
                                </template>
                            </div>
                            </div>
                        </div>
                    </div>
                </div>

            </aside>

            <div class="min-w-0 flex-1">
                <nav class="border-b border-gray-100 bg-white lg:hidden">
                    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div class="flex h-16 justify-between">
                            <div class="flex items-center gap-3">
                                <Link :href="homeHref">
                                    <ApplicationLogo class="block h-9 w-9 fill-current text-gray-800" />
                                </Link>
                                <div>
                                    <p class="text-sm font-semibold text-gray-800">{{ brandTitle }}</p>
                                    <p class="text-xs uppercase tracking-[0.18em] text-brand-700">{{ brandTagline }}</p>
                                </div>
                            </div>

                            <div class="flex items-center">
                                <button
                                    @click="showingNavigationDropdown = !showingNavigationDropdown"
                                    class="inline-flex items-center justify-center rounded-md p-2 text-gray-400 transition duration-150 ease-in-out hover:bg-gray-100 hover:text-gray-500 focus:bg-gray-100 focus:text-gray-500 focus:outline-none"
                                >
                                    <svg
                                        class="h-6 w-6"
                                        stroke="currentColor"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            :class="{
                                                hidden: showingNavigationDropdown,
                                                'inline-flex': !showingNavigationDropdown,
                                            }"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M4 6h16M4 12h16M4 18h16"
                                        />
                                        <path
                                            :class="{
                                                hidden: !showingNavigationDropdown,
                                                'inline-flex': showingNavigationDropdown,
                                            }"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M6 18L18 6M6 6l12 12"
                                        />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-show="showingNavigationDropdown">
                        <div class="space-y-1 pb-3 pt-2" :class="{ 'pointer-events-none opacity-60': isNavigating }">
                            <template v-for="item in navigationItems" :key="item.href">
                                <ResponsiveNavLink
                                    v-if="!item.hideParent"
                                    :href="item.href"
                                    :active="item.active"
                                >
                                    <span class="flex items-center gap-2">
                                        <NavItemIcon :name="item.icon" :count="item.count" :label="item.label" />
                                        <span>{{ item.label }}</span>
                                    </span>
                                </ResponsiveNavLink>
                                <ResponsiveNavLink
                                    v-for="child in item.children"
                                    :key="child.href"
                                    :href="child.href"
                                    :active="child.active"
                                    class="pl-8"
                                >
                                    <span class="flex items-center gap-2">
                                        <AppIcon v-if="child.icon" :name="child.icon" class="h-4 w-4 shrink-0" />
                                        <span>{{ child.label }}</span>
                                    </span>
                                </ResponsiveNavLink>
                            </template>
                        </div>

                        <div class="border-t border-gray-200 pb-1 pt-4">
                            <div class="px-4">
                                <div class="text-base font-medium text-gray-800">
                                    {{ userName }}
                                </div>
                                <div v-if="userMeta" class="text-sm font-medium text-gray-500">
                                    {{ userMeta }}
                                </div>
                            </div>

                            <div class="mt-3 space-y-1">
                                <DropdownLink v-if="profileHref" :href="profileHref">
                                    Profile
                                </DropdownLink>
                                <DropdownLink :href="logoutHref" method="post" as="button">
                                    Log Out
                                </DropdownLink>
                            </div>
                        </div>
                    </div>
                </nav>

                <div class="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-slate-100 bg-white px-4 py-4 sm:px-6 lg:px-8">
                    <div id="layout-topbar-title" class="flex min-w-0 items-center"></div>

                    <div class="flex shrink-0 items-center gap-3">
                        <div id="layout-topbar-extra" class="flex items-center gap-3"></div>

                        <div ref="accountMenuRef" class="relative hidden shrink-0 lg:block">
                            <button
                                type="button"
                                class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm hover:bg-slate-50"
                                @click="accountMenuOpen = !accountMenuOpen"
                            >
                                {{ roleLabel }}
                            </button>

                            <div
                                v-show="accountMenuOpen"
                                class="absolute right-0 z-20 mt-2 w-56 rounded-lg border border-slate-200 bg-white py-2 shadow-lg"
                            >
                                <div class="px-4 py-2">
                                    <p class="truncate text-sm font-semibold text-slate-800">{{ userName }}</p>
                                    <p v-if="userMeta" class="mt-1 truncate text-xs text-slate-500">{{ userMeta }}</p>
                                </div>
                                <div class="mt-1 border-t border-slate-100 pt-1">
                                    <DropdownLink v-if="profileHref" :href="profileHref">
                                        Profile
                                    </DropdownLink>
                                    <DropdownLink :href="logoutHref" method="post" as="button">
                                        Log out
                                    </DropdownLink>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <header
                    class="bg-white shadow"
                    v-if="$slots.header"
                >
                    <div class="px-4 py-6 sm:px-6 lg:px-8">
                        <slot name="header" />
                    </div>
                </header>

                <main>
                    <slot />
                </main>
            </div>
        </div>
    </div>
</template>

<style scoped>
.sidebar-scroll {
    scrollbar-width: thin;
    scrollbar-color: transparent transparent;
    transition: scrollbar-color 0.3s ease;
}

.sidebar-scroll.is-scrolling {
    scrollbar-color: rgb(100 116 139 / 0.4) transparent;
}

.sidebar-scroll::-webkit-scrollbar {
    width: 6px;
}

.sidebar-scroll::-webkit-scrollbar-track {
    background: transparent;
}

.sidebar-scroll::-webkit-scrollbar-thumb {
    border-radius: 9999px;
    background-color: transparent;
    transition: background-color 0.3s ease;
}

.sidebar-scroll.is-scrolling::-webkit-scrollbar-thumb {
    background-color: rgb(100 116 139 / 0.4);
}
</style>
