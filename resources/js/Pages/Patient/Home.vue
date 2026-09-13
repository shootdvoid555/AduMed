<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import {
    usePatientLinks,
    usePatientNavigation,
} from '@/composables/usePatientNavigation';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

type Appointment = {
    id: number;
    full_name: string | null;
    id_number: string | null;
    scheduled_at: string | null;
    reason: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    status: string;
    rejection_note: string | null;
};

type CareNoteItem = {
    name: string;
    quantity: number | null;
    unit: string | null;
};

type CareNote = {
    id: string;
    kind: 'medication' | 'follow_up';
    date: string | null;
    source: string | null;
    body: string | null;
    items: CareNoteItem[];
};

type ActivityItem = {
    id: string;
    title: string;
    message: string;
    status: string;
    updated_at: string | null;
};

const props = defineProps<{
    patientType: 'student' | 'employee';
    studentName: string | null;
    studentNumber: string | number;
    notificationCount: number;
    upcomingAppointments: Appointment[];
    nextAppointment: Appointment | null;
    careNotes: CareNote[];
    recentActivity: ActivityItem[];
    status?: string;
}>();

const routeName = (name: string) => `${props.patientType}.${name}`;

const navigationItems = usePatientNavigation(
    () => props.patientType,
    () => props.notificationCount,
);
const { homeHref, profileHref } = usePatientLinks(() => props.patientType);

const greeting = computed(() => {
    const hour = new Date().getHours();
    const partOfDay =
        hour < 12
            ? 'Good morning'
            : hour < 18
              ? 'Good afternoon'
              : 'Good evening';
    const firstName = props.studentName?.split(' ')[0];

    return firstName ? `${partOfDay}, ${firstName}.` : `${partOfDay}.`;
});

// Everything after the hero card, so the next appointment is never listed twice.
const laterAppointments = computed(() => props.upcomingAppointments.slice(1));

function formatLongDate(value: string | null): string {
    if (!value) return 'Date to be confirmed';

    return new Date(value.replace(' ', 'T')).toLocaleDateString(undefined, {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}

function formatTime(value: string | null): string {
    if (!value) return '';

    return new Date(value.replace(' ', 'T')).toLocaleTimeString(undefined, {
        hour: 'numeric',
        minute: '2-digit',
    });
}

function formatShortDate(value: string | null): string {
    if (!value) return '';

    return new Date(value).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

function countdown(value: string | null): string {
    if (!value) return '';

    const target = new Date(value.replace(' ', 'T'));
    const days = Math.ceil((target.getTime() - Date.now()) / 86_400_000);

    if (days <= 0) return 'Today';
    if (days === 1) return 'Tomorrow';

    return `In ${days} days`;
}

function describeItem(item: CareNoteItem): string {
    const amount = [item.quantity, item.unit].filter(Boolean).join(' ');

    return amount ? `${item.name} — ${amount}` : item.name;
}
</script>

<template>
    <Head title="Home" />

    <ClinicPortalLayout
        brand-title="ADU Dental Clinic"
        brand-tagline="Patient Portal"
        :home-href="homeHref"
        :profile-href="profileHref"
        :navigation-items="navigationItems"
        :user-name="
            studentName || (patientType === 'employee' ? 'Employee' : 'Student')
        "
        :user-meta="`ID ${studentNumber}`"
        :logout-href="route('patient.logout')"
        role-label="Patient Access"
    >
        <main class="min-w-0 flex-1">
            <header
                class="border-b border-slate-200 bg-white px-4 py-4 shadow-sm sm:px-6 lg:px-8"
            >
                <div class="flex items-center justify-between gap-4">
                    <p class="text-sm text-slate-500">
                        Patient Portal <span class="mx-2">></span>
                        <span class="font-semibold text-slate-700">Home</span>
                    </p>
                    <div class="text-sm text-slate-600">
                        ID {{ studentNumber }}
                    </div>
                </div>
                <p class="mt-2 text-lg font-semibold text-slate-800">
                    {{ greeting }}
                </p>
            </header>

            <div class="space-y-6 p-4 sm:p-6 lg:p-8">
                <div
                    v-if="status"
                    class="rounded-2xl bg-green-50 px-4 py-3 text-sm font-medium text-green-800 ring-1 ring-green-200"
                >
                    {{ status }}
                </div>

                <!-- Next appointment -->
                <section
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <h2 class="text-base font-semibold text-slate-900">
                        Your next appointment
                    </h2>

                    <div
                        v-if="nextAppointment"
                        class="mt-4 rounded-xl bg-brand-50 p-4 ring-1 ring-brand-100 sm:p-5"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-3"
                        >
                            <div>
                                <p
                                    class="text-xs font-semibold uppercase tracking-wide text-brand-700"
                                >
                                    {{
                                        countdown(nextAppointment.scheduled_at)
                                    }}
                                </p>
                                <p
                                    class="mt-1 text-lg font-semibold text-slate-900"
                                >
                                    {{
                                        formatLongDate(
                                            nextAppointment.scheduled_at,
                                        )
                                    }}
                                </p>
                                <p class="mt-1 text-sm text-slate-600">
                                    {{
                                        formatTime(nextAppointment.scheduled_at)
                                    }}
                                    ·
                                    {{
                                        nextAppointment.appointment_type ||
                                        'General'
                                    }}
                                    ·
                                    {{
                                        nextAppointment.clinic_branch ||
                                        'Clinic'
                                    }}
                                </p>
                            </div>
                            <span
                                class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                :class="{
                                    'bg-amber-100 text-amber-700':
                                        nextAppointment.status === 'pending' ||
                                        nextAppointment.status ===
                                            'rescheduled',
                                    'bg-green-100 text-green-700':
                                        nextAppointment.status === 'approved',
                                }"
                            >
                                {{ nextAppointment.status }}
                            </span>
                        </div>

                        <p
                            v-if="nextAppointment.status === 'pending'"
                            class="mt-3 text-xs text-slate-600"
                        >
                            The clinic has not confirmed this yet. You will be
                            notified once it is reviewed.
                        </p>
                    </div>

                    <div
                        v-else
                        class="mt-4 rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center"
                    >
                        <p class="text-sm text-slate-600">
                            You have no upcoming appointments.
                        </p>
                        <Link
                            :href="route(routeName('appointments.index'))"
                            class="mt-3 inline-flex items-center gap-2 rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
                        >
                            <AppIcon name="calendar" class="h-4 w-4" />
                            Book an appointment
                        </Link>
                    </div>

                    <div v-if="laterAppointments.length" class="mt-5">
                        <h3
                            class="text-xs font-semibold uppercase tracking-wide text-slate-500"
                        >
                            Also scheduled
                        </h3>
                        <ul class="mt-2 space-y-2">
                            <li
                                v-for="appointment in laterAppointments"
                                :key="appointment.id"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-4 py-3"
                            >
                                <div>
                                    <p
                                        class="text-sm font-semibold text-slate-800"
                                    >
                                        {{
                                            formatLongDate(
                                                appointment.scheduled_at,
                                            )
                                        }}
                                        at
                                        {{
                                            formatTime(appointment.scheduled_at)
                                        }}
                                    </p>
                                    <p class="text-xs text-slate-600">
                                        {{
                                            appointment.appointment_type ||
                                            'General'
                                        }}
                                        ·
                                        {{
                                            appointment.clinic_branch ||
                                            'Clinic'
                                        }}
                                    </p>
                                </div>
                                <span
                                    class="text-xs font-medium text-slate-500"
                                    >{{
                                        countdown(appointment.scheduled_at)
                                    }}</span
                                >
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- Notes from the clinic: medication and aftercare -->
                <section
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <h2 class="text-base font-semibold text-slate-900">
                        Notes from your clinic
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Medicine given to you and instructions recorded by the
                        doctor or nurse during your visits.
                    </p>

                    <div
                        v-if="careNotes.length === 0"
                        class="mt-4 rounded-md border border-dashed border-slate-300 px-3 py-4 text-sm text-slate-500"
                    >
                        No medication or aftercare instructions on record.
                    </div>

                    <ul v-else class="mt-4 space-y-3">
                        <li
                            v-for="note in careNotes"
                            :key="note.id"
                            class="rounded-lg border border-slate-200 px-4 py-3"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span
                                    class="inline-flex items-center gap-2 text-sm font-semibold text-slate-800"
                                >
                                    <AppIcon
                                        :name="
                                            note.kind === 'medication'
                                                ? 'pill'
                                                : 'corner-down-right'
                                        "
                                        class="h-4 w-4 text-slate-500"
                                    />
                                    {{
                                        note.kind === 'medication'
                                            ? 'Medicine dispensed'
                                            : 'Follow-up instructions'
                                    }}
                                </span>
                                <span class="text-xs text-slate-500">{{
                                    formatShortDate(note.date)
                                }}</span>
                            </div>

                            <ul v-if="note.items.length" class="mt-2 space-y-1">
                                <li
                                    v-for="item in note.items"
                                    :key="item.name"
                                    class="text-sm text-slate-700"
                                >
                                    {{ describeItem(item) }}
                                </li>
                            </ul>

                            <p
                                v-if="note.body"
                                class="mt-2 whitespace-pre-line text-sm text-slate-700"
                            >
                                {{ note.body }}
                            </p>

                            <p
                                v-if="note.source"
                                class="mt-2 text-xs text-slate-500"
                            >
                                Recorded by {{ note.source }}
                            </p>
                        </li>
                    </ul>

                    <p class="mt-4 text-xs text-slate-500">
                        Follow these exactly as written. If anything is unclear,
                        contact the clinic rather than guessing.
                    </p>
                </section>

                <!-- Recent notifications -->
                <section
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-base font-semibold text-slate-900">
                            Recent updates
                        </h2>
                        <Link
                            :href="
                                route(routeName('appointments.notifications'))
                            "
                            class="text-sm font-semibold text-brand-700 hover:text-brand-800"
                        >
                            View all
                        </Link>
                    </div>

                    <div
                        v-if="recentActivity.length === 0"
                        class="mt-4 rounded-md border border-dashed border-slate-300 px-3 py-4 text-sm text-slate-500"
                    >
                        Nothing new from the clinic.
                    </div>

                    <ul v-else class="mt-4 space-y-2">
                        <li
                            v-for="item in recentActivity"
                            :key="item.id"
                            class="rounded-lg border border-slate-200 px-4 py-3"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <p class="text-sm font-semibold text-slate-800">
                                    {{ item.title }}
                                </p>
                                <span class="text-xs text-slate-500">{{
                                    formatShortDate(item.updated_at)
                                }}</span>
                            </div>
                            <p
                                v-if="item.message"
                                class="mt-1 text-sm text-slate-600"
                            >
                                {{ item.message }}
                            </p>
                        </li>
                    </ul>
                </section>
            </div>
        </main>
    </ClinicPortalLayout>
</template>
