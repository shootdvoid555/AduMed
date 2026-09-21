<script setup lang="ts">
import { computed } from 'vue';
import ClinicPortalLayout, { type NavigationItem } from '@/Layouts/ClinicPortalLayout.vue';
import { usePage } from '@inertiajs/vue3';
import type { PageProps } from '@/types';

const page = usePage<PageProps>();

const permissions = computed(() => page.props.auth.permissions ?? []);
const has = (permission: string | string[]): boolean => {
    const granted = permissions.value;
    return Array.isArray(permission)
        ? permission.some((p) => granted.includes(p))
        : granted.includes(permission);
};

type RawNavigationItem = NavigationItem & { permission: string | string[] };

const rawNavigationItems: RawNavigationItem[] = [
    {
        label: 'Dashboard',
        href: route('dashboard'),
        active: route().current('dashboard'),
        icon: 'activity',
        permission: 'overview',
    },
    {
        label: 'Clinical Triage',
        href: route('clinical.triage.index'),
        active: route().current('clinical.triage.index'),
        icon: 'stethoscope',
        permission: ['clinical_triage', 'consultation_dispensing'],
    },
    {
        label: 'Odontogram',
        href: route('clinic-staff.odontogram'),
        active: route().current('clinic-staff.odontogram'),
        icon: 'tooth',
        permission: 'odontogram',
    },
];

const navigationItems = computed<NavigationItem[]>(() =>
    rawNavigationItems.filter((item) => has(item.permission)),
);

const homeHref = computed(() => {
    const landingRoute = page.props.auth.landingRoute;
    return landingRoute ? route(landingRoute) : route('dashboard');
});

const userName = computed(() => page.props.auth.user.name);
const userMeta = computed(() => page.props.auth.user.email);
const roleLabel = computed(() => page.props.auth.staff?.role_label ?? 'Account');
</script>

<template>
    <ClinicPortalLayout
        brand-title="AdU CMS"
        brand-tagline="Clinic Staff"
        :home-href="homeHref"
        :navigation-items="navigationItems"
        :user-name="userName"
        :user-meta="userMeta"
        :profile-href="route('profile.edit')"
        :logout-href="route('logout')"
        :role-label="roleLabel"
    >
        <template v-if="$slots.header" #header>
            <slot name="header" />
        </template>

        <slot />
    </ClinicPortalLayout>
</template>
