<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import MonthCalendar from '@/Components/MonthCalendar.vue';
import AppointmentDetailModal from '@/Components/AppointmentDetailModal.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { useProviderSchedule } from '@/composables/useProviderSchedule';
import type { ProviderSummary, ScheduledAppointment, Specialty } from '@/types/schedule';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    specialty: Specialty;
    summary: ProviderSummary;
    clinicBranch: string | null;
}>();

const {
    currentMonth,
    selectedDate,
    appointmentsByDate,
    appointmentAtSlot,
    bookedCount,
    isLoading,
    slotTimes,
    parseScheduledAt,
} = useProviderSchedule(props.specialty);

const selectedAppointment = ref<ScheduledAppointment | null>(null);
const isModalOpen = ref(false);

const specialtyLabel = computed(() =>
    props.specialty === 'physician' ? 'Physician Schedule' : 'Dentist Schedule',
);

const specialtyIcon = computed(() =>
    props.specialty === 'physician' ? 'stethoscope' : 'tooth',
);

const selectedDayLabel = computed(() => {
    if (!selectedDate.value) return { weekday: '—', date: '—' };
    const [year, month, day] = selectedDate.value.split('-').map(Number);
    const d = new Date(year, (month ?? 1) - 1, day ?? 1);
    return {
        weekday: d.toLocaleDateString('en-US', { weekday: 'long' }),
        date: d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }),
    };
});

function formatSlotTime(slot: string): string {
    const [h, m] = slot.split(':').map(Number);
    const d = new Date(2000, 0, 1, h ?? 0, m ?? 0);
    return d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
}

function openModal(appointment: ScheduledAppointment): void {
    selectedAppointment.value = appointment;
    isModalOpen.value = true;
}

function closeModal(): void {
    isModalOpen.value = false;
    selectedAppointment.value = null;
}
</script>

<template>
    <Head :title="specialtyLabel" />

    <div class="min-w-0 flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8">
        <!-- Header card (Clinic Master Schedule style) -->
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-4">
                    <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-600 text-white shadow">
                        <AppIcon :name="specialtyIcon" class="h-7 w-7" />
                    </div>
                    <div>
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-500">Adamson University Health Services</p>
                        <h1 class="mt-1 text-[28px] font-black tracking-tight text-[#18181B]">{{ specialtyLabel }}</h1>
                        <p v-if="props.clinicBranch" class="mt-1 text-xs font-semibold text-slate-500">Viewing: {{ props.clinicBranch }} Clinic</p>
                    </div>
                </div>

                <!-- Stats chips -->
                <div class="flex items-center gap-3">
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-center shadow-sm">
                        <p class="text-2xl font-bold text-slate-800">{{ summary.thisMonth }}</p>
                        <p class="mt-0.5 text-xs font-semibold uppercase tracking-wider text-slate-400">This Month</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-center shadow-sm">
                        <p class="text-2xl font-bold text-blue-600">{{ summary.today }}</p>
                        <p class="mt-0.5 text-xs font-semibold uppercase tracking-wider text-slate-400">Today</p>
                    </div>
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-center shadow-sm">
                        <p class="text-2xl font-bold text-amber-600">{{ summary.pending }}</p>
                        <p class="mt-0.5 text-xs font-semibold uppercase tracking-wider text-amber-500">Pending</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Calendar + Day Schedule grid -->
        <div class="mt-6 gap-6 lg:grid lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start">
            <!-- Left: Calendar -->
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <MonthCalendar
                    v-model="selectedDate"
                    :current-month="currentMonth"
                    :appointments-by-date="appointmentsByDate"
                    :is-loading="isLoading"
                    @update:current-month="(m) => (currentMonth = m)"
                />
            </section>

            <!-- Right: Day schedule (scrolls internally) -->
            <section class="mt-6 max-h-[calc(100vh-16rem)] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:mt-0">
                <!-- Panel header -->
                <div class="mb-5 flex items-center gap-2">
                    <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round" />
                        <line x1="16" y1="2" x2="16" y2="6" stroke-linecap="round" />
                        <line x1="8" y1="2" x2="8" y2="6" stroke-linecap="round" />
                        <line x1="3" y1="10" x2="21" y2="10" stroke-linecap="round" />
                    </svg>
                    <span class="text-xs font-semibold uppercase tracking-widest text-slate-400">Day Schedule</span>
                </div>

                <h2 class="text-2xl font-bold text-slate-900">{{ selectedDayLabel.weekday }}</h2>
                <p class="mb-5 text-sm text-slate-500">{{ selectedDayLabel.date }}</p>

                <!-- Time slots -->
                <div class="space-y-3">
                    <div
                        v-for="slot in slotTimes"
                        :key="slot"
                    >
                        <p class="mb-1.5 text-xs font-semibold text-slate-500">{{ formatSlotTime(slot) }}</p>

                        <!-- Appointment card -->
                        <button
                            v-if="appointmentAtSlot(slot)"
                            type="button"
                            class="w-full rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-left transition hover:border-blue-300 hover:bg-blue-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                            @click="openModal(appointmentAtSlot(slot)!)"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">
                                        {{ appointmentAtSlot(slot)!.full_name }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ appointmentAtSlot(slot)!.id_number }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ appointmentAtSlot(slot)!.clinic_branch }} ·
                                        {{ appointmentAtSlot(slot)!.appointment_type }}
                                    </p>
                                    <p v-if="appointmentAtSlot(slot)!.reason" class="mt-1 truncate text-xs text-slate-400 italic">
                                        {{ appointmentAtSlot(slot)!.reason }}
                                    </p>
                                </div>
                                <span class="shrink-0 rounded-full bg-blue-600 px-2.5 py-0.5 text-xs font-semibold text-white">
                                    Approved
                                </span>
                            </div>
                        </button>

                        <!-- Empty slot -->
                        <div
                            v-else
                            class="rounded-xl border border-slate-100 bg-slate-50 px-4 py-3 text-sm text-slate-400"
                        >
                            — No appointment —
                        </div>
                    </div>
                </div>

                <!-- Footer: slots booked -->
                <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
                    <span class="text-xs text-slate-500">Slots booked</span>
                    <div class="flex items-center gap-1.5">
                        <span
                            v-for="slot in slotTimes"
                            :key="slot"
                            class="h-2 w-8 rounded-full"
                            :class="appointmentAtSlot(slot) ? 'bg-blue-500' : 'bg-slate-200'"
                            :title="appointmentAtSlot(slot) ? `${formatSlotTime(slot)} booked` : `${formatSlotTime(slot)} free`"
                        />
                        <span class="ml-2 text-xs font-semibold text-slate-600">{{ bookedCount }}/{{ slotTimes.length }}</span>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <!-- Appointment Detail Modal -->
    <AppointmentDetailModal
        :is-open="isModalOpen"
        :appointment="selectedAppointment"
        :specialty="props.specialty"
        @close="closeModal"
    />
</template>
