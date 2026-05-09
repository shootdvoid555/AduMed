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
                :disabled="isLoading"
                class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-40"
                @click="changeMonth(-1)"
            >
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </button>

            <span class="text-sm font-semibold text-slate-800">{{ monthLabel }}</span>

            <button
                type="button"
                :disabled="isLoading"
                class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-40"
                @click="changeMonth(1)"
            >
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </button>
        </div>

        <!-- Day-of-week headers -->
        <div class="grid grid-cols-7 mb-1">
            <span
                v-for="label in DAY_LABELS"
                :key="label"
                class="text-center text-[11px] font-semibold uppercase tracking-wide text-slate-400"
            >
                {{ label }}
            </span>
        </div>

        <!-- Calendar grid -->
        <div
            class="relative grid grid-cols-7 overflow-hidden rounded-xl border border-slate-200"
            :class="isLoading ? 'pointer-events-none opacity-60' : ''"
        >
            <!-- Loading overlay -->
            <div
                v-if="isLoading"
                class="absolute inset-0 z-10 flex items-center justify-center bg-white/70"
            >
                <svg class="h-5 w-5 animate-spin text-blue-600" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                    <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                    />
                </svg>
            </div>

            <button
                v-for="day in calendarDays"
                :key="day.toISOString()"
                type="button"
                class="relative flex min-h-[4.5rem] flex-col items-center justify-start border-b border-r border-slate-200 p-1 pt-2 text-sm transition"
                :class="[
                    isSelected(day)
                        ? 'bg-blue-600 text-white'
                        : isToday(day)
                        ? 'bg-white'
                        : isCurrentMonth(day)
                        ? 'bg-white hover:bg-slate-50'
                        : 'bg-slate-50 text-slate-300',
                ]"
                :disabled="!isCurrentMonth(day)"
                @click="selectDate(day)"
            >
                <!-- Date number -->
                <span
                    class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold"
                    :class="[
                        isSelected(day)
                            ? 'bg-white/20 text-white ring-1 ring-white/50'
                            : isToday(day) && !isSelected(day)
                            ? 'ring-2 ring-blue-500 text-blue-600'
                            : isCurrentMonth(day)
                            ? 'text-slate-700'
                            : 'text-slate-300',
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
                            :class="isSelected(day) ? 'bg-white/70' : 'bg-blue-500'"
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
            <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Legend</span>
            <div class="flex items-center gap-1.5">
                <span class="h-1.5 w-4 rounded-full bg-blue-500" />
                <span class="text-xs text-slate-600">Approved</span>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="h-1.5 w-4 rounded-full bg-slate-200" />
                <span class="text-xs text-slate-600">No Appointment</span>
            </div>
        </div>
    </div>
</template>
