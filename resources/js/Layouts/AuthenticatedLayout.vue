<script setup lang="ts">
import { computed } from 'vue';
import ClinicPortalLayout, { type NavigationItem } from '@/Layouts/ClinicPortalLayout.vue';
import { usePage } from '@inertiajs/vue3';
import type { PageProps } from '@/types';

const page = usePage<PageProps>();

const navigationItems = computed<NavigationItem[]>(() => [
    {
        label: 'Dashboard',
        href: route('dashboard'),
        active: route().current('dashboard'),
        icon: 'activity',
    },
    {
        label: 'Clinical Triage',
        href: route('clinical.triage.index'),
        active: route().current('clinical.triage.index'),
        icon: 'stethoscope',
    },
    {
        label: 'Odontogram',
        href: route('clinic-staff.odontogram'),
        active: route().current('clinic-staff.odontogram'),
        icon: 'tooth',
    },
]);

const userName = computed(() => page.props.auth.user.name);
const userMeta = computed(() => page.props.auth.user.email);
const roleLabel = computed(() => page.props.auth.staff?.position ?? 'Account');
</script>

<template>
    <ClinicPortalLayout
        brand-title="ADU Dental Clinic"
        brand-tagline="Clinic Staff"
        :home-href="route('dashboard')"
        :navigation-items="navigationItems"
        :user-name="userName"
        :user-meta="userMeta"
        :profile-href="route('profile.edit')"
        :logout-href="route('logout')"
        :role-label="roleLabel"
    >
        <template #header>
            <slot name="header" />
        </template>

        <slot />
    </ClinicPortalLayout>
</template>
