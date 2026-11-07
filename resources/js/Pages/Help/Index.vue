<script setup lang="ts">
import HelpCenterBody from '@/Components/Help/HelpCenterBody.vue';
import type { FaqCategory, ManualSection } from '@/Components/Help/types';
import PortalPageTitle from '@/Components/PortalPageTitle.vue';
import { usePatientLinks, usePatientNavigation } from '@/composables/usePatientNavigation';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import { Head } from '@inertiajs/vue3';

// Staff and patients share this page; the server has already filtered the
// content, and only the surrounding shell differs.
const props = defineProps<{
    audience: 'staff' | 'patient';
    faq: FaqCategory[];
    manual: ManualSection[];
    patientType?: 'student' | 'employee';
    studentName?: string | null;
    studentNumber?: string | number;
    notificationCount?: number;
    apeEligible?: boolean;
}>();

const navigationItems = usePatientNavigation(
    () => props.patientType ?? 'student',
    () => props.notificationCount ?? 0,
    () => props.apeEligible ?? false,
);
const { homeHref, profileHref } = usePatientLinks(() => props.patientType ?? 'student');
</script>

<template>
    <Head title="Help Center" />

    <ClinicStaffLayout v-if="audience === 'staff'">
        <PortalPageTitle icon="question-mark-circle" title="Help Center" />
        <HelpCenterBody :faq="faq" :manual="manual" />
    </ClinicStaffLayout>

    <ClinicPortalLayout
        v-else
        brand-title="AdU CMS"
        brand-tagline="Patient Portal"
        :home-href="homeHref"
        :profile-href="profileHref"
        :navigation-items="navigationItems"
        :user-name="studentName || (patientType === 'employee' ? 'Employee' : 'Student')"
        :user-meta="`ID ${studentNumber}`"
        :logout-href="route('patient.logout')"
        role-label="Patient Access"
    >
        <PortalPageTitle icon="question-mark-circle" title="Help Center" />
        <HelpCenterBody :faq="faq" :manual="manual" />
    </ClinicPortalLayout>
</template>
