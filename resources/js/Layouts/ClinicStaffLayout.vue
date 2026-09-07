<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';

const page = usePage();

const userName = computed(() => {
    return page.props.auth.staff?.name
        ?? page.props.auth.user?.name
        ?? 'Clinic Staff';
});

const userMeta = computed(() => {
    const employeeId = page.props.auth.staff?.employee_id;
    if (employeeId) return `ID ${employeeId}`;
    return page.props.auth.user?.email ?? null;
});

const navigationItems = computed(() => {
    const currentRoute = page.url;
    return [
        {
            label: 'Overview',
            href: route('dashboard'),
            active: route().current('dashboard'),
        },
        {
            label: 'Clinical Triage',
            href: route('clinical.triage.index'),
            active: route().current('clinical.triage.index'),
        },
        {
            label: 'Clinic Master Schedule',
            href: route('clinic.master.schedule'),
            active: route().current('clinic.master.schedule'),
        },
        {
            label: 'Physician Schedule',
            href: route('physician.schedule'),
            active: route().current('physician.schedule'),
        },
        {
            label: 'Dentist Schedule',
            href: route('dentist.schedule'),
            active: route().current('dentist.schedule'),
        },
        {
            label: 'Odontogram',
            href: route('clinic-staff.odontogram'),
            active: route().current('clinic-staff.odontogram'),
        },
    ];
    void currentRoute;
});
</script>

<template>
    <ClinicPortalLayout
        brand-title="ADU Dental Clinic"
        brand-tagline="Medical Personnel"
        :home-href="route('dashboard')"
        :navigation-items="navigationItems"
        :user-name="userName"
        :user-meta="userMeta"
        :logout-href="route('logout')"
        access-label="Staff Access"
    >
        <slot />
    </ClinicPortalLayout>
</template>
