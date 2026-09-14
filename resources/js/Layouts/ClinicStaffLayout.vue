<script setup lang="ts">
import ClinicPortalLayout, {
    type NavigationItem,
} from '@/Layouts/ClinicPortalLayout.vue';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();

const userName = computed(() => {
    return (
        page.props.auth.staff?.name ??
        page.props.auth.user?.name ??
        'Clinic Staff'
    );
});

const userMeta = computed(() => {
    const employeeId = page.props.auth.staff?.employee_id;
    if (employeeId) return `ID ${employeeId}`;
    return page.props.auth.user?.email ?? null;
});

const roleLabel = computed(
    () => page.props.auth.staff?.position ?? 'Clinic Staff',
);

/**
 * Appointments waiting on a staff decision. This is the staff equivalent of the
 * patients' unread count: it marks the one nav item that has work sitting
 * behind it, and clears itself once the queue is empty.
 */
const pendingAppointments = computed(
    () => page.props.staffPendingAppointments ?? 0,
);

const navigationItems = computed<NavigationItem[]>(() => {
    void page.url;
    return [
        {
            label: 'Overview',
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
            label: 'Register Patient',
            href: route('clinical.patients.register'),
            active: route().current('clinical.patients.register'),
            icon: 'users',
        },
        {
            label: 'Clinic Master Schedule',
            href: route('clinic.master.schedule'),
            active: route().current('clinic.master.schedule'),
            icon: 'calendar',
            count: pendingAppointments.value,
            children: [
                {
                    label: 'Physician Schedule',
                    href: route('physician.schedule'),
                    active: route().current('physician.schedule'),
                    icon: 'stethoscope',
                },
                {
                    label: 'Dentist Schedule',
                    href: route('dentist.schedule'),
                    active: route().current('dentist.schedule'),
                    icon: 'tooth',
                },
            ],
        },
        {
            label: 'Odontogram',
            href: route('clinic-staff.odontogram'),
            active: route().current('clinic-staff.odontogram'),
            icon: 'tooth',
        },
        {
            label: 'Inventory',
            href: route('inventory.dashboard'),
            active: route().current('inventory.*'),
            icon: 'box',
            children: [
                {
                    label: 'Dashboard',
                    href: route('inventory.dashboard'),
                    active: route().current('inventory.dashboard'),
                    icon: 'activity',
                },
                {
                    label: 'Items Record',
                    href: route('inventory.items.index'),
                    active: route().current('inventory.items.*'),
                    icon: 'information-circle',
                },
                {
                    label: 'Receive Stocks',
                    href: route('inventory.receive.index'),
                    active: route().current('inventory.receive.*'),
                    icon: 'inbox-arrow-down',
                },
                {
                    label: 'Distribute Items',
                    href: route('inventory.distribute.index'),
                    active: route().current('inventory.distribute.*'),
                    icon: 'truck',
                },
            ],
        },
        // Gate this behind the super-admin role once one exists — it reveals
        // delivery config and every send spends real SMS credits.
        {
            label: 'Notification Test',
            href: route('clinical.notifications.test'),
            active: route().current('clinical.notifications.test'),
            icon: 'bell',
        },
    ];
});
</script>

<template>
    <ClinicPortalLayout
        brand-title="AdU CMS"
        brand-tagline="Medical Personnel"
        :home-href="route('dashboard')"
        :navigation-items="navigationItems"
        :user-name="userName"
        :user-meta="userMeta"
        :logout-href="route('logout')"
        :role-label="roleLabel"
    >
        <slot />
    </ClinicPortalLayout>
</template>
