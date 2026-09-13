<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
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
    children?: NavigationChild[];
};

withDefaults(
    defineProps<{
        brandTitle: string;
        brandTagline: string;
        homeHref: string;
        navigationItems: NavigationItem[];
        userName: string;
        userMeta?: string | null;
        logoutHref: string;
        profileHref?: string;
        roleLabel?: string;
    }>(),
    {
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

const openGroups = ref<Record<string, boolean>>({});

function isGroupOpen(item: NavigationItem) {
    if (item.label in openGroups.value) return openGroups.value[item.label];
    return item.children?.some((child) => child.active) ?? false;
}

function toggleGroup(item: NavigationItem) {
    openGroups.value[item.label] = !isGroupOpen(item);
}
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

                <div class="flex-1 px-4 py-5">
                    <p v-show="!collapsed" class="mb-3 text-xs uppercase tracking-[0.18em] text-slate-400">Menu</p>
                    <div class="space-y-2" :class="{ 'pointer-events-none opacity-60': isNavigating }">
                        <template v-for="item in navigationItems" :key="item.href">
                            <div
                                v-if="item.children && item.children.length"
                                class="relative"
                                :class="collapsed ? 'group' : 'space-y-1'"
                            >
                                <div
                                    class="flex items-center border-b-2 transition"
                                    :class="item.active
                                        ? 'border-brand-700 text-brand-700'
                                        : 'border-transparent text-slate-600 hover:border-slate-200 hover:text-slate-900'"
                                >
                                    <Link
                                        :href="item.href"
                                        :title="collapsed ? item.label : undefined"
                                        class="flex flex-1 items-center px-4 py-3 text-sm font-semibold"
                                        :class="collapsed ? 'justify-center' : 'justify-between'"
                                    >
                                        <span class="flex items-center gap-2">
                                            <AppIcon v-if="item.icon" :name="item.icon" class="h-4 w-4 shrink-0" />
                                            <span v-show="!collapsed">{{ item.label }}</span>
                                        </span>
                                        <span v-if="item.count && item.count > 0 && !collapsed" class="rounded-full bg-rose-500 px-1.5 py-0.5 text-xs font-bold text-white">{{ item.count }}</span>
                                    </Link>
                                    <button
                                        v-show="!collapsed"
                                        type="button"
                                        class="px-3 py-3 text-slate-400 hover:text-slate-700"
                                        :aria-expanded="isGroupOpen(item)"
                                        @click="toggleGroup(item)"
                                    >
                                        <svg
                                            class="h-4 w-4 transition-transform"
                                            :class="{ 'rotate-180': isGroupOpen(item) }"
                                            viewBox="0 0 20 20"
                                            fill="currentColor"
                                        >
                                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </div>
                                <div v-show="!collapsed && isGroupOpen(item)" class="ml-4 space-y-1 border-l border-slate-100 pl-3">
                                    <Link
                                        v-for="child in item.children"
                                        :key="child.href"
                                        :href="child.href"
                                        class="flex items-center gap-2 rounded px-3 py-2 text-sm font-medium transition"
                                        :class="child.active
                                            ? 'text-brand-700'
                                            : 'text-slate-500 hover:text-slate-900'"
                                    >
                                        <AppIcon v-if="child.icon" :name="child.icon" class="h-4 w-4 shrink-0" />
                                        <span>{{ child.label }}</span>
                                    </Link>
                                </div>

                                <div
                                    v-if="collapsed"
                                    class="invisible absolute left-full top-0 z-20 ml-2 w-52 rounded-lg border border-slate-200 bg-white py-2 opacity-0 shadow-lg transition group-hover:visible group-hover:opacity-100"
                                >
                                    <p class="px-4 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ item.label }}</p>
                                    <Link
                                        v-for="child in item.children"
                                        :key="child.href"
                                        :href="child.href"
                                        class="flex items-center gap-2 px-4 py-2 text-sm font-medium transition"
                                        :class="child.active
                                            ? 'text-brand-700'
                                            : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                                    >
                                        <AppIcon v-if="child.icon" :name="child.icon" class="h-4 w-4 shrink-0" />
                                        <span>{{ child.label }}</span>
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
                                    <AppIcon v-if="item.icon" :name="item.icon" class="h-4 w-4 shrink-0" />
                                    <span v-show="!collapsed">{{ item.label }}</span>
                                </span>
                                <span v-if="item.count && item.count > 0 && !collapsed" class="rounded-full bg-rose-500 px-1.5 py-0.5 text-xs font-bold text-white">{{ item.count }}</span>
                            </Link>
                        </template>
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
                                    :href="item.href"
                                    :active="item.active"
                                >
                                    <span class="flex items-center justify-between">
                                        <span class="flex items-center gap-2">
                                            <AppIcon v-if="item.icon" :name="item.icon" class="h-4 w-4 shrink-0" />
                                            <span>{{ item.label }}</span>
                                        </span>
                                        <span v-if="item.count && item.count > 0" class="rounded-full bg-rose-500 px-1.5 py-0.5 text-xs font-bold text-white">{{ item.count }}</span>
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

                <div class="flex items-center justify-between gap-3 border-b border-slate-100 bg-white px-4 py-4 sm:px-6 lg:px-8">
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
