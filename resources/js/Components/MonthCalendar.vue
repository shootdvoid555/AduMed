<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    modelValue: string;
    currentMonth: Date;
    appointmentsByDate: Record<string, number>;
    isLoading?: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', date: string): void;
    (e: 'update:currentMonth', month: Date): void;
}>();

const DAY_LABELS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

const monthLabel = computed(() =>
    props.currentMonth.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }),
);

const calendarDays = computed<Date[]>(() => {
    const start = new Date(props.currentMonth.getFullYear(), props.currentMonth.getMonth(), 1);
    const offset = start.getDay();
    const gridStart = new Date(start);
    gridStart.setDate(start.getDate() - offset);
    return Array.from({ length: 42 }, (_, i) => {
        const d = new Date(gridStart);
        d.setDate(gridStart.getDate() + i);
        return d;
    });
});

function formatDateKey(date: Date): string {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function isCurrentMonth(date: Date): boolean {
    return (
        date.getMonth() === props.currentMonth.getMonth() &&
        date.getFullYear() === props.currentMonth.getFullYear()
    );
}

function isToday(date: Date): boolean {
    const now = new Date();
    return (
        date.getDate() === now.getDate() &&
        date.getMonth() === now.getMonth() &&
        date.getFullYear() === now.getFullYear()
    );
}

function isSelected(date: Date): boolean {
    return formatDateKey(date) === props.modelValue;
}

function hasAppointments(date: Date): boolean {
    return (props.appointmentsByDate[formatDateKey(date)] ?? 0) > 0;
}

function dayAriaLabel(date: Date): string {
    const label = date.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
    const count = props.appointmentsByDate[formatDateKey(date)] ?? 0;
    if (!isCurrentMonth(date)) return `${label}, outside this month`;
    if (count === 0) return `${label}, no appointments`;
    return `${label}, ${count} approved ${count === 1 ? 'appointment' : 'appointments'}`;
}

function selectDate(date: Date): void {
    if (!isCurrentMonth(date)) return;
    emit('update:modelValue', formatDateKey(date));
}

function changeMonth(delta: number): void {
    emit(
        'update:currentMonth',
        new Date(props.currentMonth.getFullYear(), props.currentMonth.getMonth() + delta, 1),
    );
}
</script>

<template>
    <div class="select-none">
        <!-- Month navigation -->
        <div class="mb-3 flex items-center justify-between">
            <button
                type="button"
                class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:opacity-40"
                aria-label="Previous month"
                @click="changeMonth(-1)"
            >
                <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </button>

            <span class="text-sm font-semibold text-slate-800">{{ monthLabel }}</span>

            <button
                type="button"
                class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand disabled:opacity-40"
                aria-label="Next month"
                @click="changeMonth(1)"
            >
                <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </button>
        </div>

        <!-- Day-of-week headers -->
        <div class="grid grid-cols-7 mb-1">
            <span
                v-for="label in DAY_LABELS"
                :key="label"
                class="text-center text-xs font-semibold uppercase tracking-wide text-slate-600"
            >
                {{ label }}
            </span>
        </div>

        <!-- Calendar grid -->
        <div
            class="relative grid grid-cols-7 overflow-hidden rounded-lg border border-slate-200"
            :aria-busy="isLoading ? 'true' : 'false'"
        >

            <button
                v-for="day in calendarDays"
                :key="day.toISOString()"
                type="button"
                class="relative flex min-h-[4.5rem] flex-col items-center justify-start border-b border-r border-slate-200 p-1 pt-2 text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset"
                :class="[
                    isSelected(day)
                        ? 'bg-brand text-white focus-visible:ring-white'
                        : isToday(day)
                        ? 'bg-white focus-visible:ring-brand'
                        : isCurrentMonth(day)
                        ? 'bg-white hover:bg-slate-50 focus-visible:ring-brand'
                        : 'bg-slate-50 text-slate-500',
                ]"
                :disabled="!isCurrentMonth(day)"
                :aria-label="dayAriaLabel(day)"
                :aria-pressed="isSelected(day)"
                :aria-current="isToday(day) ? 'date' : undefined"
                @click="selectDate(day)"
            >
                <!-- Date number -->
                <span
                    class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold"
                    :class="[
                        isSelected(day)
                            ? 'bg-white/20 text-white ring-1 ring-white/50'
                            : isToday(day) && !isSelected(day)
                            ? 'ring-2 ring-brand text-brand-dark'
                            : isCurrentMonth(day)
                            ? 'text-slate-700'
                            : 'text-slate-500',
                    ]"
                >
                    {{ day.getDate() }}
                </span>

                <!-- Appointment indicator dashes -->
                <div class="mt-1.5 flex gap-0.5">
                    <template v-if="isCurrentMonth(day) && hasAppointments(day)">
                        <span
                            v-for="i in Math.min(appointmentsByDate[formatDateKey(day)] ?? 0, 4)"
                            :key="i"
                            class="h-1 w-4 rounded-full"
                            :class="isSelected(day) ? 'bg-white/70' : 'bg-brand'"
                        />
                    </template>
                    <template v-else-if="isCurrentMonth(day)">
                        <span
                            class="h-1 w-4 rounded-full"
                            :class="isSelected(day) ? 'bg-white/30' : 'bg-slate-200'"
                        />
                    </template>
                </div>
            </button>
        </div>

        <!-- Legend -->
        <div class="mt-3 flex items-center gap-4 px-1">
            <span class="text-xs font-semibold uppercase tracking-wide text-slate-600">Legend</span>
            <div class="flex items-center gap-1.5">
                <span aria-hidden="true" class="h-1.5 w-4 rounded-full bg-brand" />
                <span class="text-xs text-slate-600">Approved</span>
            </div>
            <div class="flex items-center gap-1.5">
                <span aria-hidden="true" class="h-1.5 w-4 rounded-full bg-slate-200" />
                <span class="text-xs text-slate-600">No Appointment</span>
            </div>
            <!-- Non-blocking refresh indicator: the calendar stays usable while it updates. -->
            <span role="status" aria-live="polite" class="ml-auto flex min-h-[1.125rem] items-center gap-1.5 text-xs text-slate-600">
                <template v-if="isLoading">
                    <svg aria-hidden="true" class="h-3.5 w-3.5 text-brand motion-safe:animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                    </svg>
                    Updating…
                </template>
            </span>
        </div>
    </div>
</template>
