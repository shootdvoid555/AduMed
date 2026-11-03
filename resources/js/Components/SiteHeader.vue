<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage();

const isHome = computed(() => page.url === '/');

const navItems = computed(() => [
    { label: 'Home', href: '/', active: isHome.value },
    {
        label: 'Patient Login',
        href: route('patient.login'),
        active: route().current('patient.login*'),
    },
    {
        label: 'Staff Login',
        href: route('login'),
        active: route().current('login'),
    },
]);

const mobileMenuOpen = ref(false);
</script>

<template>
    <header
        class="sticky top-0 z-50 border-b border-slate-200 bg-white"
    >
        <div
            class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3 sm:px-6"
        >
            <Link href="/" class="flex min-h-11 items-center gap-3">
                <ApplicationLogo class="h-10 w-10" />
                <span class="text-left">
                    <span
                        class="block text-base font-semibold leading-tight text-ink"
                        >AdU CMS</span
                    >
                    <span
                        class="block text-xs uppercase tracking-[0.15em] text-slate"
                    >
                        Clinic Management System
                    </span>
                </span>
            </Link>

            <nav class="hidden items-center gap-1 sm:flex" aria-label="Primary">
                <Link
                    v-for="item in navItems"
                    :key="item.label"
                    :href="item.href"
                    class="inline-flex min-h-11 items-center rounded-md px-3 py-2 text-base font-medium transition"
                    :class="
                        item.active
                            ? 'bg-brand-tint text-brand'
                            : 'text-slate hover:bg-slate-100 hover:text-ink'
                    "
                    :aria-current="item.active ? 'page' : undefined"
                >
                    {{ item.label }}
                </Link>
            </nav>

            <button
                type="button"
                class="inline-flex h-11 w-11 items-center justify-center rounded-md text-slate hover:bg-slate-100 sm:hidden"
                aria-controls="site-header-mobile-nav"
                :aria-expanded="mobileMenuOpen"
                aria-label="Toggle navigation menu"
                @click="mobileMenuOpen = !mobileMenuOpen"
            >
                <AppIcon
                    :name="mobileMenuOpen ? 'x-mark' : 'bars-3'"
                    class="h-6 w-6"
                />
            </button>
        </div>

        <nav
            v-if="mobileMenuOpen"
            id="site-header-mobile-nav"
            class="border-t border-slate-200 bg-white px-4 py-2 sm:hidden"
            aria-label="Primary"
        >
            <Link
                v-for="item in navItems"
                :key="item.label"
                :href="item.href"
                class="flex min-h-11 items-center rounded-md px-3 py-2 text-base font-medium transition"
                :class="
                    item.active
                        ? 'bg-brand-tint text-brand'
                        : 'text-slate hover:bg-slate-100 hover:text-ink'
                "
                :aria-current="item.active ? 'page' : undefined"
                @click="mobileMenuOpen = false"
            >
                {{ item.label }}
            </Link>
        </nav>
    </header>
</template>
