<script setup lang="ts">
import { computed } from 'vue';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { usePage } from '@inertiajs/vue3';
import type { PageProps } from '@/types';

const page = usePage<PageProps>();

const navigationItems = computed(() => [
    {
        label: 'Dashboard',
        href: route('dashboard'),
        active: route().current('dashboard'),
    },
    {
        label: 'Clinical Triage',
        href: route('clinical.triage.index'),
        active: route().current('clinical.triage.index'),
    },
    {
        label: 'Odontogram',
        href: route('clinic-staff.odontogram'),
        active: route().current('clinic-staff.odontogram'),
    },
]);

const userName = computed(() => page.props.auth.user.name);
const userMeta = computed(() => page.props.auth.user.email);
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
        access-label="Staff Access"
    >
        <template #header>
            <slot name="header" />
        </template>

        <slot />
    </ClinicPortalLayout>
</template>
