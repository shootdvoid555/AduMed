<script setup lang="ts">
import { ref } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { Link } from '@inertiajs/vue3';

type NavigationItem = {
    label: string;
    href: string;
    active: boolean;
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
        accessLabel?: string;
    }>(),
    {
        userMeta: null,
        profileHref: undefined,
        accessLabel: 'Access',
    },
);

const showingNavigationDropdown = ref(false);
</script>

<template>
    <div>
        <div class="min-h-screen bg-gray-100 lg:flex">
            <aside class="sticky top-0 hidden h-screen w-64 shrink-0 flex-col bg-gradient-to-b from-slate-900 via-slate-900 to-sky-950 text-slate-100 lg:flex">
                <div class="border-b border-white/10 px-5 py-6">
                    <Link :href="homeHref" class="flex items-center gap-3">
                        <ApplicationLogo class="block h-10 w-10 fill-current text-slate-100" />
                        <div>
                            <p class="text-xl font-semibold leading-tight">{{ brandTitle }}</p>
                            <p class="text-xs uppercase tracking-[0.2em] text-sky-300">{{ brandTagline }}</p>
                        </div>
                    </Link>
                </div>

                <div class="flex-1 px-4 py-6">
                    <p class="mb-3 text-xs uppercase tracking-[0.18em] text-slate-400">Menu</p>
                    <div class="space-y-2">
                        <Link
                            v-for="item in navigationItems"
                            :key="item.href"
                            :href="item.href"
                            class="flex items-center justify-between rounded-lg px-4 py-3 text-sm font-semibold ring-1 transition"
                            :class="item.active
                                ? 'bg-sky-400/20 text-sky-200 ring-sky-300/30'
                                : 'border border-transparent bg-white/0 text-slate-200 ring-transparent hover:bg-white/5 hover:text-white hover:ring-white/10'"
                        >
                            <span>{{ item.label }}</span>
                            <span v-if="item.active" class="text-xs uppercase tracking-[0.16em] text-sky-300">Active</span>
                        </Link>
                    </div>
                </div>

                <div class="border-t border-white/10 px-4 py-4">
                    <p class="text-xs uppercase tracking-[0.15em] text-slate-400">{{ accessLabel }}</p>
                    <p class="mt-2 text-sm font-medium text-slate-200">{{ userName }}</p>
                    <p v-if="userMeta" class="mt-1 text-xs text-slate-400">{{ userMeta }}</p>
                    <Link
                        :href="logoutHref"
                        method="post"
                        as="button"
                        class="mt-3 w-full rounded-md border border-slate-600 px-3 py-2 text-sm hover:bg-slate-800"
                    >
                        Log out
                    </Link>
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
                                    <p class="text-xs uppercase tracking-[0.18em] text-sky-700">{{ brandTagline }}</p>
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

                    <div
                        :class="{
                            block: showingNavigationDropdown,
                            hidden: !showingNavigationDropdown,
                        }"
                        class="sm:hidden"
                    >
                        <div class="space-y-1 pb-3 pt-2">
                            <ResponsiveNavLink
                                v-for="item in navigationItems"
                                :key="item.href"
                                :href="item.href"
                                :active="item.active"
                            >
                                {{ item.label }}
                            </ResponsiveNavLink>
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

                <nav class="hidden border-b border-gray-100 bg-white lg:block">
                    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div class="flex h-16 justify-between">
                            <div class="flex items-center">
                                <p class="text-sm font-semibold text-gray-700">{{ brandTitle }}</p>
                                <div class="ms-10 flex space-x-8">
                                    <Link
                                        v-for="item in navigationItems"
                                        :key="item.href"
                                        :href="item.href"
                                        class="inline-flex items-center border-b-2 px-1 pt-1 text-sm font-medium transition"
                                        :class="item.active
                                            ? 'border-slate-900 text-slate-900'
                                            : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700'"
                                    >
                                        {{ item.label }}
                                    </Link>
                                </div>
                            </div>

                            <div class="hidden sm:ms-6 sm:flex sm:items-center">
                                <div class="relative ms-3">
                                    <Dropdown align="right" width="48">
                                        <template #trigger>
                                            <span class="inline-flex rounded-md">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center rounded-md border border-transparent bg-white px-3 py-2 text-sm font-medium leading-4 text-gray-500 transition duration-150 ease-in-out hover:text-gray-700 focus:outline-none"
                                                >
                                                    {{ userName }}

                                                    <svg
                                                        class="-me-0.5 ms-2 h-4 w-4"
                                                        xmlns="http://www.w3.org/2000/svg"
                                                        viewBox="0 0 20 20"
                                                        fill="currentColor"
                                                    >
                                                        <path
                                                            fill-rule="evenodd"
                                                            d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                            clip-rule="evenodd"
                                                        />
                                                    </svg>
                                                </button>
                                            </span>
                                        </template>

                                        <template #content>
                                            <DropdownLink v-if="profileHref" :href="profileHref">
                                                Profile
                                            </DropdownLink>
                                            <DropdownLink :href="logoutHref" method="post" as="button">
                                                Log Out
                                            </DropdownLink>
                                        </template>
                                    </Dropdown>
                                </div>
                            </div>
                        </div>
                    </div>
                </nav>

                <header
                    class="bg-white shadow"
                    v-if="$slots.header"
                >
                    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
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
