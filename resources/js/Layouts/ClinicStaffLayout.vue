<script setup lang="ts">
import ClinicPortalLayout, {
    type NavigationChild,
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
    () => page.props.auth.staff?.role_label ?? 'Clinic Staff',
);

/**
 * Appointments waiting on a staff decision. This is the staff equivalent of the
 * patients' unread count: it marks the one nav item that has work sitting
 * behind it, and clears itself once the queue is empty.
 */
const pendingAppointments = computed(
    () => page.props.staffPendingAppointments ?? 0,
);

const permissions = computed(() => page.props.auth.permissions ?? []);

const canReceiveStock = computed(() => page.props.auth.staff?.can_receive_stock ?? false);

const has = (permission: string | string[]): boolean => {
    const granted = permissions.value;
    return Array.isArray(permission)
        ? permission.some((p) => granted.includes(p))
        : granted.includes(permission);
};

type RawNavigationChild = NavigationChild & { permission: string | string[]; mainBranchOnly?: boolean };

type RawNavigationItem = Omit<NavigationItem, 'children'> & {
    permission: string | string[];
    mainBranchOnly?: boolean;
    children?: RawNavigationChild[];
};

const rawNavigationItems = computed<RawNavigationItem[]>(() => {
    void page.url;
    return [
        {
            label: 'Overview',
            section: 'Menu',
            href: route('dashboard'),
            active: route().current('dashboard'),
            icon: 'activity',
            permission: 'overview',
        },
        {
            label: 'Master Schedule',
            section: 'Clinical',
            href: route('clinic.master.schedule'),
            active: route().current('clinic.master.schedule'),
            icon: 'calendar',
            count: pendingAppointments.value,
            permission: 'clinic_master_schedule',
            children: [
                {
                    label: 'Physician Schedule',
                    href: route('physician.schedule'),
                    active: route().current('physician.schedule'),
                    icon: 'stethoscope',
                    permission: 'physician_schedule',
                },
                {
                    label: 'Dentist Schedule',
                    href: route('dentist.schedule'),
                    active: route().current('dentist.schedule'),
                    icon: 'tooth',
                    permission: 'dentist_schedule',
                },
            ],
        },
        {
            label: 'Clinical Triage',
            section: 'Clinical',
            href: route('clinical.triage.index'),
            active: route().current('clinical.triage.index'),
            icon: 'stethoscope',
            permission: ['clinical_triage', 'consultation_dispensing'],
        },
        {
            label: 'Odontogram',
            section: 'Clinical',
            href: route('clinic-staff.odontogram'),
            active: route().current('clinic-staff.odontogram'),
            icon: 'tooth',
            permission: 'odontogram',
        },
        {
            label: 'APE Compliance',
            section: 'Clinical',
            href: route('ape.compliance.index'),
            active: route().current('ape.compliance.*'),
            icon: 'check-circle',
            permission: 'ape_compliance',
        },
        {
            label: 'Reports',
            section: 'Clinical',
            href: route('reports.index'),
            active: route().current('reports.*'),
            icon: 'chart-bar',
            permission: 'reports',
        },
        {
            label: 'Register Patient',
            section: 'Patients',
            href: route('clinical.patients.register'),
            active: route().current('clinical.patients.register'),
            icon: 'users',
            permission: 'register_patient',
        },
        {
            label: 'Patient Management',
            section: 'Patients',
            href: route('patient.management.index'),
            active: route().current('patient.management.*'),
            icon: 'users',
            permission: 'patient_management',
        },
        {
            label: 'Inventory',
            section: 'Inventory',
            hideParent: true,
            href: route('inventory.dashboard'),
            active: route().current('inventory.*'),
            icon: 'box',
            permission: 'inventory',
            children: [
                {
                    label: 'Dashboard',
                    href: route('inventory.dashboard'),
                    active: route().current('inventory.dashboard'),
                    icon: 'activity',
                    permission: 'inventory',
                },
                {
                    label: 'Items Record',
                    href: route('inventory.items.index'),
                    active: route().current('inventory.items.*'),
                    icon: 'information-circle',
                    permission: 'inventory',
                },
                {
                    label: 'Receive Stocks',
                    href: route('inventory.receive.index'),
                    active: route().current('inventory.receive.*'),
                    icon: 'inbox-arrow-down',
                    permission: 'inventory',
                    mainBranchOnly: true,
                },
                {
                    label: 'Distribute Items',
                    href: route('inventory.distribute.index'),
                    active: route().current('inventory.distribute.*'),
                    icon: 'truck',
                    permission: 'inventory',
                },
            ],
        },
        {
            label: 'Staff Management',
            section: 'Administration',
            href: route('staff.management.index'),
            active: route().current('staff.management.*'),
            icon: 'users',
            permission: 'staff_management',
        },
        {
            label: 'System Settings',
            section: 'Administration',
            href: route('system.settings.edit'),
            active: route().current('system.settings.*'),
            icon: 'information-circle',
            permission: 'system_settings',
        },
        {
            label: 'Notification Test',
            section: 'Administration',
            href: route('clinical.notifications.test'),
            active: route().current('clinical.notifications.test'),
            icon: 'bell',
            permission: 'api_testing',
        },
    ];
});

// A role that lacks the parent's own permission (e.g. physician has no
// clinic_master_schedule) but does have a child's (physician_schedule) would
// otherwise lose that child entirely, since it's nested under a page it
// can't reach. Promote reachable children to the top level in that case,
// instead of nesting them only when the parent itself is also visible.
const navigationItems = computed<NavigationItem[]>(() => {
    const items: NavigationItem[] = [];

    for (const item of rawNavigationItems.value) {
        const parentAllowed = has(item.permission) && (!item.mainBranchOnly || canReceiveStock.value);
        const visibleChildren = (item.children ?? []).filter(
            (child) => has(child.permission) && (!child.mainBranchOnly || canReceiveStock.value),
        );

        if (parentAllowed) {
            items.push(item.children ? { ...item, children: visibleChildren } : item);
        } else {
            items.push(...visibleChildren.map((child) => ({ ...child, section: item.section })));
        }
    }

    return items;
});

const homeHref = computed(() => {
    const landingRoute = page.props.auth.landingRoute;
    return landingRoute ? route(landingRoute) : route('dashboard');
});
</script>

<template>
    <ClinicPortalLayout
        brand-title="AdU CMS"
        brand-tagline="Medical Personnel"
        :static-sections="['Menu']"
        :home-href="homeHref"
        :navigation-items="navigationItems"
        :user-name="userName"
        :user-meta="userMeta"
        :logout-href="route('logout')"
        :role-label="roleLabel"
    >
        <slot />
    </ClinicPortalLayout>
</template>
