<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import SidebarNavList from '@/Components/SidebarNavList.vue';
import { useUnreadIndicator } from '@/composables/useUnreadIndicator';
import { Link, router, usePage } from '@inertiajs/vue3';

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

const collapsed = ref(false);

// Shared by HandleInertiaRequests for whichever portal is signed in, so the
// staff and patient shells both get the right Help Center without a prop.
const page = usePage();
const helpHref = computed(() => {
    const name = page.props.helpRoute;
    return name ? route(name) : null;
});
const helpActive = computed(() => {
    void page.url;
    return route().current('help.index') || route().current('student.help') || route().current('employee.help');
});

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

// The unread marker that already sits on nav items (`count`) also shows on the
// menu button, so unread items stay visible while the drawer is closed.
const hasUnread = computed(() =>
    props.navigationItems.some((item) => (item.count ?? 0) > 0),
);

const { pulsing } = useUnreadIndicator(hasUnread);

// Mobile navigation drawer (below `lg`). It slides in from the right over the
// page, with a backdrop that closes it, and locks page scroll while open.
const drawerOpen = ref(false);
const drawerCloseRef = ref<HTMLButtonElement | null>(null);
const drawerToggleRef = ref<HTMLButtonElement | null>(null);

function closeDrawer() {
    drawerOpen.value = false;
}

watch(drawerOpen, async (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
    if (open) {
        await nextTick();
        drawerCloseRef.value?.focus();
    } else {
        drawerToggleRef.value?.focus();
    }
});

function handleEscape(event: KeyboardEvent) {
    if (event.key === 'Escape' && drawerOpen.value) closeDrawer();
}

// Leaving mobile width with the drawer open would strand the scroll lock.
const desktopQuery = typeof window !== 'undefined' ? window.matchMedia('(min-width: 1024px)') : null;
const handleDesktopChange = (event: MediaQueryListEvent) => {
    if (event.matches) closeDrawer();
};

onMounted(() => {
    document.addEventListener('keydown', handleEscape);
    desktopQuery?.addEventListener('change', handleDesktopChange);
});
const stopNavigate = router.on('navigate', closeDrawer);
onBeforeUnmount(() => {
    document.removeEventListener('keydown', handleEscape);
    desktopQuery?.removeEventListener('change', handleDesktopChange);
    stopNavigate();
    document.body.style.overflow = '';
});
</script>

<template>
    <div>
        <div class="min-h-screen bg-slate-50 lg:flex">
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
                    <SidebarNavList
                        :navigation-items="navigationItems"
                        :static-sections="staticSections"
                        :collapsed="collapsed"
                        :class="{ 'pointer-events-none opacity-60': isNavigating }"
                    />
                </div>

            </aside>

            <div class="min-w-0 flex-1">
                <div class="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-slate-100 bg-white px-4 py-4 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 items-center gap-3">
                        <div id="layout-topbar-title" class="flex min-w-0 items-center"></div>
                    </div>

                    <div class="flex shrink-0 items-center gap-3">
                        <div id="layout-topbar-extra" class="flex items-center gap-3"></div>

                        <div v-if="helpHref" class="group relative flex shrink-0">
                            <Link
                                :href="helpHref"
                                class="flex h-10 w-10 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                :class="{ 'bg-brand-50 text-brand-700': helpActive }"
                                aria-label="Help Center"
                                aria-describedby="help-center-tooltip"
                                :aria-current="helpActive ? 'page' : undefined"
                            >
                                <AppIcon name="question-mark-circle" class="h-6 w-6" />
                            </Link>
                            <span
                                id="help-center-tooltip"
                                role="tooltip"
                                class="pointer-events-none absolute right-0 top-full z-40 mt-2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-white opacity-0 shadow-lg transition-opacity duration-150 group-hover:opacity-100 group-hover:delay-500 group-has-[:focus-visible]:opacity-100"
                            >
                                Help Center
                            </span>
                        </div>

                        <button
                            ref="drawerToggleRef"
                            type="button"
                            class="relative -mr-2 flex h-11 w-11 shrink-0 items-center justify-center rounded-md text-slate-600 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 lg:hidden"
                            :aria-label="hasUnread ? 'Open navigation menu, you have unread notifications' : 'Open navigation menu'"
                            aria-controls="mobile-navigation"
                            :aria-expanded="drawerOpen"
                            @click="drawerOpen = true"
                        >
                            <AppIcon name="bars-3" class="h-6 w-6" />
                            <span v-if="hasUnread" class="absolute right-1 top-1 flex h-2.5 w-2.5" aria-hidden="true">
                                <span v-if="pulsing" class="absolute inline-flex h-full w-full animate-ping rounded-full bg-rose-400" />
                                <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-rose-500 ring-2 ring-white" />
                            </span>
                        </button>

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

        <!-- Mobile navigation drawer -->
        <Transition
            enter-active-class="transition-opacity duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition-opacity duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div v-if="drawerOpen" class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden" aria-hidden="true" @click="closeDrawer" />
        </Transition>
        <Transition
            enter-active-class="transition-transform duration-200 ease-out"
            enter-from-class="translate-x-full"
            leave-active-class="transition-transform duration-150 ease-in"
            leave-to-class="translate-x-full"
        >
            <aside
                v-if="drawerOpen"
                id="mobile-navigation"
                class="fixed inset-y-0 right-0 z-50 flex w-[85vw] max-w-sm flex-col bg-white shadow-xl lg:hidden"
                role="dialog"
                aria-modal="true"
                aria-label="Navigation menu"
            >
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                    <Link :href="homeHref" class="flex min-w-0 items-center gap-3">
                        <ApplicationLogo class="block h-9 w-9 shrink-0 fill-current text-brand-700" />
                        <div class="min-w-0">
                            <p class="truncate text-base font-semibold leading-tight text-slate-900">{{ brandTitle }}</p>
                            <p class="truncate text-xs uppercase leading-snug tracking-[0.15em] text-brand-700">{{ brandTagline }}</p>
                        </div>
                    </Link>
                    <button
                        ref="drawerCloseRef"
                        type="button"
                        class="-mr-2 flex h-11 w-11 shrink-0 items-center justify-center rounded-md text-slate-600 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                        aria-label="Close navigation menu"
                        @click="closeDrawer"
                    >
                        <AppIcon name="x-mark" class="h-6 w-6" />
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-5">
                    <SidebarNavList
                        :navigation-items="navigationItems"
                        :static-sections="staticSections"
                        :class="{ 'pointer-events-none opacity-60': isNavigating }"
                    />
                </div>

                <div class="border-t border-slate-100 px-4 py-3">
                    <p class="truncate text-sm font-semibold text-slate-800">{{ userName }}</p>
                    <p v-if="userMeta" class="mt-0.5 truncate text-xs text-slate-500">{{ userMeta }}</p>
                    <div class="-mx-4 mt-2">
                        <DropdownLink v-if="profileHref" :href="profileHref">Profile</DropdownLink>
                        <DropdownLink :href="logoutHref" method="post" as="button">Log out</DropdownLink>
                    </div>
                </div>
            </aside>
        </Transition>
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
