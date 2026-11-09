<script setup lang="ts">
import ClinicTrafficList, {
    type ClinicTrafficBranch,
} from '@/Components/ClinicTrafficList.vue';
import PortalPageTitle from '@/Components/PortalPageTitle.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { statusTone } from '@/statusTones';
import AppIcon from '@/Components/AppIcon.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ExpandableCard from '@/Components/ExpandableCard.vue';
import {
    usePatientLinks,
    usePatientNavigation,
} from '@/composables/usePatientNavigation';
import ClinicPortalLayout from '@/Layouts/ClinicPortalLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';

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
    kind: 'medication';
    date: string | null;
    source: string | null;
    body: string | null;
    items: CareNoteItem[];
};

type RescheduleOffer = {
    id: number;
    original_scheduled_at: string | null;
    proposed_scheduled_at: string;
    expires_at: string | null;
    appointment_type: string | null;
    clinic_branch: string | null;
    remark: string | null;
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
    rescheduleOffer: RescheduleOffer | null;
    recentActivity: ActivityItem[];
    clinicTraffic: ClinicTrafficBranch[];
    status?: string;
    apeEligible?: boolean;
}>();

const routeName = (name: string) => `${props.patientType}.${name}`;

const navigationItems = usePatientNavigation(
    () => props.patientType,
    () => props.notificationCount,
    () => props.apeEligible ?? false,
);
const { homeHref, profileHref } = usePatientLinks(() => props.patientType);

/** Live copy of the clinicTraffic prop, refreshed by polling so a status a
 *  staff member sets elsewhere shows up here without a reload. */
const clinicTrafficLive = ref<ClinicTrafficBranch[]>([...props.clinicTraffic]);
watch(
    () => props.clinicTraffic,
    (branches) => {
        clinicTrafficLive.value = [...branches];
    },
    { deep: true },
);

const TRAFFIC_STATUS_POLL_MS = 15000;

let trafficPollTimer: ReturnType<typeof setInterval> | null = null;
let trafficAbortController: AbortController | null = null;

async function refreshClinicTraffic() {
    trafficAbortController?.abort();
    trafficAbortController = new AbortController();

    try {
        const res = await fetch(route(routeName('clinic-traffic')), {
            signal: trafficAbortController.signal,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) return;

        const data = (await res.json()) as { branches: ClinicTrafficBranch[] };
        clinicTrafficLive.value = data.branches;
    } catch (e: unknown) {
        if (e instanceof Error && e.name === 'AbortError') return;
        /* keep last good data */
    }
}

function onTrafficVisibilityChange() {
    if (document.visibilityState === 'visible') void refreshClinicTraffic();
}

onMounted(() => {
    trafficPollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') void refreshClinicTraffic();
    }, TRAFFIC_STATUS_POLL_MS);
    document.addEventListener('visibilitychange', onTrafficVisibilityChange);
});

onUnmounted(() => {
    if (trafficPollTimer !== null) clearInterval(trafficPollTimer);
    document.removeEventListener('visibilitychange', onTrafficVisibilityChange);
    trafficAbortController?.abort();
});

const greeting = computed(() => {
    const firstName = props.studentName?.split(' ')[0];

    return firstName ? `Hello, ${firstName}.` : 'Hello.';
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

const offerForm = useForm({});
const confirmingDecline = ref(false);

function acceptOffer() {
    if (!props.rescheduleOffer) return;
    offerForm.patch(route(routeName('appointments.accept-reschedule'), props.rescheduleOffer.id));
}

function declineOffer() {
    if (!props.rescheduleOffer) return;
    confirmingDecline.value = false;
    offerForm.patch(route(routeName('appointments.decline-reschedule'), props.rescheduleOffer.id));
}

function describeItem(item: CareNoteItem): string {
    const amount = [item.quantity, item.unit].filter(Boolean).join(' ');

    return amount ? `${item.name} — ${amount}` : item.name;
}
</script>

<template>
    <Head title="Home" />

    <ClinicPortalLayout
        brand-title="AdU CMS"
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
        <PortalPageTitle icon="home" title="Home" />
        <div class="min-w-0 flex-1">

            <p class="px-4 pt-4 text-lg font-semibold text-slate-800 sm:px-6 sm:pt-6 lg:px-8 lg:pt-8">{{ greeting }}</p>

            <div class="space-y-6 p-4 sm:p-6 lg:p-8">
                <div
                    v-if="status"
                    class="rounded-lg bg-green-50 px-4 py-3 text-sm font-medium text-green-800 ring-1 ring-green-200"
                >
                    {{ status }}
                </div>

                <!-- Reschedule offer: the one thing on this page that needs an answer -->
                <section
                    v-if="rescheduleOffer"
                    class="rounded-lg border border-amber-300 bg-amber-50 p-4 shadow-sm sm:p-6"
                >
                    <div class="flex items-start gap-3">
                        <AppIcon name="exclamation-triangle" class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-slate-900">The clinic needs to move your appointment</h2>
                            <p v-if="rescheduleOffer.original_scheduled_at" class="mt-1 text-sm text-slate-700">
                                Your original time was
                                {{ formatLongDate(rescheduleOffer.original_scheduled_at) }} at
                                {{ formatTime(rescheduleOffer.original_scheduled_at) }}.
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 rounded-lg bg-white p-4 ring-1 ring-amber-200">
                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Offered instead</p>
                        <p class="mt-1 text-lg font-semibold text-slate-900">
                            {{ formatLongDate(rescheduleOffer.proposed_scheduled_at) }}
                        </p>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ formatTime(rescheduleOffer.proposed_scheduled_at) }} ·
                            {{ appointmentTypeLabel(rescheduleOffer.appointment_type || 'General') }} ·
                            {{ rescheduleOffer.clinic_branch || 'Clinic' }}
                        </p>
                    </div>

                    <p v-if="rescheduleOffer.remark" class="mt-3 text-sm text-slate-700">
                        <span class="font-semibold">Note from the clinic:</span> {{ rescheduleOffer.remark }}
                    </p>

                    <p v-if="rescheduleOffer.expires_at" class="mt-3 text-xs text-slate-600">
                        This slot is held for you until {{ formatLongDate(rescheduleOffer.expires_at) }}. If you do
                        not answer by then it is released and your request is closed.
                    </p>

                    <div class="mt-4 flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                            :disabled="offerForm.processing"
                            @click="acceptOffer"
                        >
                            <AppIcon name="check-circle" class="h-4 w-4" />
                            Accept this time
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
                            :disabled="offerForm.processing"
                            @click="confirmingDecline = true"
                        >
                            Decline
                        </button>
                    </div>
                </section>

                <ConfirmDialog
                    :show="confirmingDecline"
                    title="Decline this time?"
                    message="Declining closes this request and releases the slot. You can book a new appointment whenever you are ready."
                    confirm-label="Decline"
                    danger
                    @confirm="declineOffer"
                    @cancel="confirmingDecline = false"
                />

                <!-- Next appointment -->
                <ExpandableCard
                    title="Your next appointment"
                    expand-label="Details"
                    :expandable="nextAppointment !== null"
                >
                  <template #default="{ expanded }">
                    <div
                        v-if="nextAppointment"
                        class="mt-4 rounded-lg bg-brand-50 p-4 ring-1 ring-brand-100 sm:p-5"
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
                                        appointmentTypeLabel(
                                            nextAppointment.appointment_type ||
                                            'General'
                                        )
                                    }}
                                    ·
                                    {{
                                        nextAppointment.clinic_branch ||
                                        'Clinic'
                                    }}
                                </p>
                            </div>
                            <StatusBadge class="capitalize" :tone="statusTone(nextAppointment.status)">{{ nextAppointment.status }}</StatusBadge>
                        </div>

                        <p
                            v-if="nextAppointment.status === 'pending'"
                            class="mt-3 text-xs text-slate-600"
                        >
                            The clinic has not confirmed this yet. You will be
                            notified once it is reviewed.
                        </p>

                        <dl
                            v-if="expanded"
                            class="mt-4 space-y-1 border-t border-brand-100 pt-3 text-sm text-slate-700"
                        >
                            <div class="flex flex-wrap gap-x-2">
                                <dt class="font-semibold">Date:</dt>
                                <dd>
                                    {{ formatLongDate(nextAppointment.scheduled_at) }}
                                    at {{ formatTime(nextAppointment.scheduled_at) }}
                                </dd>
                            </div>
                            <div class="flex flex-wrap gap-x-2">
                                <dt class="font-semibold">Service:</dt>
                                <dd>
                                    {{ appointmentTypeLabel(nextAppointment.appointment_type || 'General') }}
                                </dd>
                            </div>
                            <div class="flex flex-wrap gap-x-2">
                                <dt class="font-semibold">Clinic:</dt>
                                <dd>{{ nextAppointment.clinic_branch || 'Clinic' }}</dd>
                            </div>
                            <div class="flex flex-wrap gap-x-2">
                                <dt class="font-semibold">Status:</dt>
                                <dd class="capitalize">{{ nextAppointment.status }}</dd>
                            </div>
                            <div v-if="nextAppointment.reason" class="flex flex-wrap gap-x-2">
                                <dt class="font-semibold">Reason:</dt>
                                <dd class="min-w-0 break-words">{{ nextAppointment.reason }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div
                        v-else
                        class="mt-4 rounded-lg border border-dashed border-slate-300 px-4 py-6 text-center"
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
                                            appointmentTypeLabel(
                                                appointment.appointment_type ||
                                                'General'
                                            )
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
                  </template>
                </ExpandableCard>

                <ClinicTrafficList :branches="clinicTrafficLive" />

                <!-- Notes from the clinic: medication and aftercare -->
                <ExpandableCard
                    title="Notes from your clinic"
                    :expandable="careNotes.length > 2"
                >
                  <template #default="{ expanded }">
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
                            v-for="note in expanded ? careNotes : careNotes.slice(0, 2)"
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
                                        name="pill"
                                        class="h-4 w-4 text-slate-500"
                                    />
                                    Medicine dispensed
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
                  </template>
                </ExpandableCard>

                <!-- Recent notifications -->
                <ExpandableCard
                    title="Recent updates"
                    :expandable="recentActivity.length > 3"
                >
                  <template #header-extra>
                    <Link
                        :href="route(routeName('appointments.notifications'))"
                        class="text-sm font-semibold text-slate-600 hover:text-slate-800"
                    >
                        Notifications
                    </Link>
                  </template>
                  <template #default="{ expanded }">

                    <div
                        v-if="recentActivity.length === 0"
                        class="mt-4 rounded-md border border-dashed border-slate-300 px-3 py-4 text-sm text-slate-500"
                    >
                        Nothing new from the clinic.
                    </div>

                    <ul v-else class="mt-4 space-y-2">
                        <li
                            v-for="item in expanded ? recentActivity : recentActivity.slice(0, 3)"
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
                  </template>
                </ExpandableCard>
            </div>
        </div>
    </ClinicPortalLayout>
</template>
