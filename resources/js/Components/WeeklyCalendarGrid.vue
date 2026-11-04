<script setup lang="ts">
import { computed } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';

type SlotInfo = { open: boolean; booked: number };
type Availability = { is_open: boolean; id?: number; reason?: string; slots?: Record<string, SlotInfo> };

const props = defineProps<{
    weekDays: Date[];
    availabilities: Record<string, Availability>;
    manageMode: boolean;
    selectedSlots: Record<string, Record<string, 'open' | 'close'>>;
    isSaving?: boolean;
    canToggleBranch?: boolean;
    availableBranches?: string[];
    selectedBranch?: string;
    // False when the branch in view is visible but not manageable.
    canManage?: boolean;
}>();

const emit = defineEmits<{
    'toggle-slot': [dateKey: string, time: string];
    'save-manage-selections': [];
    'cancel-manage': [];
    'change-week': [delta: number];
    'toggle-manage-mode': [];
    'select-branch': [branch: string];
}>();

const slotKeys = ['09:00', '11:00', '13:00', '15:00'];

const dateKeyFromDate = (d: Date) => {
    const year = d.getFullYear();
    const month = `${d.getMonth() + 1}`.padStart(2, '0');
    const day = `${d.getDate()}`.padStart(2, '0');
    return `${year}-${month}-${day}`;
};

const formatTime = (time: string) => {
    const [hours, minutes] = time.split(':').map(Number);
    const period = hours >= 12 ? 'PM' : 'AM';
    const hour12 = hours % 12 || 12;
    return `${hour12.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')} ${period}`;
};

const getSlotStatus = (dateKey: string, time: string) => {
    const isOpen = props.availabilities[dateKey]?.slots?.[time]?.open;
    const booked = props.availabilities[dateKey]?.slots?.[time]?.booked ?? 0;

    if (!isOpen) return 'closed';
    return booked > 0 ? 'booked' : 'open';
};

const isPastDate = (date: Date) => {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const value = new Date(date);
    value.setHours(0, 0, 0, 0);
    return value < today;
};

const canOpenSlots = computed(() => !!props.selectedBranch && props.canManage !== false);
const VIEW_ONLY_HINT = 'View only: you can\'t manage this branch\'s availability.';
const SELECT_SATELLITE_HINT = computed(() =>
    props.canManage === false ? VIEW_ONLY_HINT : 'Select a Clinic Satellite first',
);

/** A closed, future cell that can't be opened because no satellite is selected. */
const isOpenBlocked = (dateKey: string, time: string, day: Date) =>
    !canOpenSlots.value && !isPastDate(day) && !props.availabilities[dateKey]?.slots?.[time]?.open;

const getSlotClasses = (dateKey: string, time: string, day: Date) => {
    if (isPastDate(day)) return 'border-slate-100 bg-slate-50 text-slate-500';
    if (isOpenBlocked(dateKey, time, day)) return 'border-slate-200 bg-slate-50 text-slate-500';

    const status = getSlotStatus(dateKey, time);

    if (status === 'booked') return 'border-transparent bg-brand text-white shadow-sm';
    if (status === 'open') return 'border-brand bg-brand-tint text-brand-dark';
    return 'border-slate-300 bg-white text-slate-600';
};

/** Presentation helpers for assistive tech; they do not change what a cell does. */
const isActionable = (dateKey: string, time: string, day: Date) =>
    !isPastDate(day) && props.manageMode && !isOpenBlocked(dateKey, time, day);

const isSlotPressed = (dateKey: string, time: string) => {
    const staged = props.selectedSlots[dateKey]?.[time];
    if (staged) return staged === 'open';
    return !!props.availabilities[dateKey]?.slots?.[time]?.open;
};

const slotAriaLabel = (dateKey: string, time: string, day: Date) => {
    const when = `${day.toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' })}, ${formatTime(time)}`;
    const slot = props.availabilities[dateKey]?.slots?.[time];
    const state = slot?.open ? `open, ${slot.booked ?? 0} booked` : 'closed';
    const staged = props.selectedSlots[dateKey]?.[time];
    const change = staged === 'open' ? ', will open' : staged === 'close' ? ', will close' : '';
    return `${when}, ${state}${change}`;
};
</script>

<template>
    <div class="mt-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-sm font-bold text-slate-900">Master Schedule: Week View</p>
                <p class="text-xs text-slate-600">Closed by default. Open slots first before bookings can be accepted.</p>
            </div>
            <button
                type="button"
                :disabled="!canOpenSlots"
                :title="canOpenSlots ? undefined : SELECT_SATELLITE_HINT"
                class="min-h-[44px] rounded-lg bg-brand px-4 py-1.5 text-xs font-bold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                @click="emit('toggle-manage-mode')"
            >
                {{ manageMode ? 'Exit Manage' : 'Manage Availability' }}
            </button>
        </div>

        <div v-if="canToggleBranch" class="mt-3 flex items-center gap-2">
            <span class="text-xs font-bold uppercase tracking-widest text-slate-600">Clinic Satellite:</span>
            <button
                v-for="branch in availableBranches"
                :key="branch"
                type="button"
                :disabled="manageMode"
                class="min-h-[44px] rounded-lg border px-4 py-1.5 text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-50"
                :class="selectedBranch === branch ? 'border-brand bg-brand text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                @click="emit('select-branch', branch)"
            >
                {{ branch }}
            </button>
            <span v-if="canManage === false" class="text-xs text-slate-600">{{ VIEW_ONLY_HINT }}</span>
            <span v-else-if="!canOpenSlots" class="text-xs text-slate-600">Select a satellite to open slots.</span>
        </div>

        <div class="mt-3 overflow-x-auto overflow-y-hidden rounded-lg border border-slate-200 bg-white">
            <table class="w-full min-w-[880px] table-fixed border-collapse" aria-label="Master Schedule: week view">
                <thead>
                    <tr>
                        <th scope="col" class="w-[90px] border-b border-r border-slate-200 bg-slate-50 px-3 py-3 text-center text-xs font-bold uppercase tracking-widest text-slate-600">
                            Time
                        </th>
                        <th
                            v-for="day in weekDays"
                            scope="col"
                            :key="`head-${dateKeyFromDate(day)}`"
                            class="border-b border-slate-200 px-2 py-3 text-center"
                            :class="isPastDate(day) ? 'bg-slate-50' : 'bg-white'"
                        >
                            <p class="text-xs font-bold uppercase tracking-widest" :class="isPastDate(day) ? 'text-slate-600' : 'text-slate-700'">
                                {{ day.toLocaleDateString('en-US', { weekday: 'short' }) }}
                            </p>
                            <p class="mt-0.5 text-sm font-black" :class="isPastDate(day) ? 'text-slate-500' : 'text-slate-900'">
                                {{ day.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) }}
                            </p>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(time, idx) in slotKeys" :key="time">
                        <th scope="row" class="border-r border-slate-200 bg-slate-50 px-3 py-3 text-center align-middle font-normal">
                            <p class="text-xs font-black text-slate-800">{{ formatTime(time) }}</p>
                            <p class="text-xs font-semibold uppercase tracking-widest text-slate-600">Slot {{ idx + 1 }}</p>
                        </th>
                        <td
                            v-for="day in weekDays"
                            :key="dateKeyFromDate(day) + time"
                            class="border-slate-200 p-1.5 align-middle"
                            :class="idx < slotKeys.length - 1 ? 'border-b' : ''"
                        >
                            <div class="relative">
                            <div
                                :class="[
                                    'relative flex min-h-[66px] items-center justify-center rounded-md border-2 border-dashed p-2.5 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2',
                                    getSlotClasses(dateKeyFromDate(day), time, day),
                                    isPastDate(day) || !manageMode || isOpenBlocked(dateKeyFromDate(day), time, day) ? 'cursor-not-allowed' : 'cursor-pointer',
                                ]"
                                :role="isActionable(dateKeyFromDate(day), time, day) ? 'button' : undefined"
                                :tabindex="isActionable(dateKeyFromDate(day), time, day) ? 0 : undefined"
                                :aria-label="isActionable(dateKeyFromDate(day), time, day) ? slotAriaLabel(dateKeyFromDate(day), time, day) : undefined"
                                :aria-pressed="isActionable(dateKeyFromDate(day), time, day) ? isSlotPressed(dateKeyFromDate(day), time) : undefined"
                                :title="isOpenBlocked(dateKeyFromDate(day), time, day) ? SELECT_SATELLITE_HINT : undefined"
                                @click="!isPastDate(day) && manageMode && !isOpenBlocked(dateKeyFromDate(day), time, day) && emit('toggle-slot', dateKeyFromDate(day), time)"
                                @keydown.enter.prevent="!isPastDate(day) && manageMode && !isOpenBlocked(dateKeyFromDate(day), time, day) && emit('toggle-slot', dateKeyFromDate(day), time)"
                                @keydown.space.prevent="!isPastDate(day) && manageMode && !isOpenBlocked(dateKeyFromDate(day), time, day) && emit('toggle-slot', dateKeyFromDate(day), time)"
                                @mouseover="!isPastDate(day) && manageMode && $event && $event.currentTarget && ($event.currentTarget as HTMLElement).classList.add('shadow-sm')"
                                @mouseleave="!isPastDate(day) && manageMode && $event && $event.currentTarget && ($event.currentTarget as HTMLElement).classList.remove('shadow-sm')"
                            >
                                <div class="pointer-events-none text-sm">
                                    <template v-if="isPastDate(day)">
                                        <div class="text-xs font-bold text-slate-500">Past</div>
                                    </template>
                                    <template v-else-if="availabilities[dateKeyFromDate(day)]?.slots?.[time]?.open">
                                        <div class="text-xs font-bold uppercase tracking-wide">Open</div>
                                        <div class="text-xs">
                                            {{ availabilities[dateKeyFromDate(day)]?.slots?.[time]?.booked ?? 0 }}
                                            booked
                                        </div>
                                    </template>
                                    <template v-else>
                                        <div class="text-xs font-semibold text-slate-600">+ Open Slot</div>
                                    </template>
                                </div>

                                <div
                                    v-if="!isPastDate(day) && manageMode && selectedSlots[dateKeyFromDate(day)]?.[time] === 'open'"
                                    class="pointer-events-none absolute inset-0 flex items-end justify-center rounded-md bg-sky-100/60 pb-1 ring-2 ring-inset ring-brand"
                                >
                                    <span class="text-xs font-bold text-brand-dark">Will open</span>
                                </div>
                                <div
                                    v-if="!isPastDate(day) && manageMode && selectedSlots[dateKeyFromDate(day)]?.[time] === 'close'"
                                    class="pointer-events-none absolute inset-0 flex items-end justify-center rounded-md bg-rose-500/30 pb-1 ring-2 ring-inset ring-rose-500"
                                >
                                    <span class="text-xs font-bold text-rose-900">Will close</span>
                                </div>
                            </div>

                            <button
                                v-if="!isPastDate(day) && manageMode && availabilities[dateKeyFromDate(day)]?.slots?.[time]?.open"
                                @click.stop="emit('toggle-slot', dateKeyFromDate(day), time)"
                                class="absolute right-0 top-0 flex h-11 w-11 items-center justify-center rounded-full text-slate-700 hover:bg-white/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                type="button"
                                :aria-label="`Remove ${slotAriaLabel(dateKeyFromDate(day), time, day)}`"
                            >
                                <AppIcon name="x-mark" class="h-4 w-4" aria-hidden="true" />
                            </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="mt-3 flex items-center justify-end gap-2">
                <button
                    v-if="manageMode"
                    type="button"
                    class="min-h-[44px] rounded-md bg-[#047857] px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-[#065F46] focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 disabled:opacity-70 disabled:cursor-not-allowed"
                    :disabled="props.isSaving"
                    @click="emit('save-manage-selections')"
                >
                    <span v-if="props.isSaving" class="inline-flex items-center gap-2">
                        <span class="h-4 w-4 animate-spin rounded-full border-2 border-white/70 border-t-transparent"></span>
                        Saving...
                    </span>
                    <span v-else>Save changes</span>
                </button>

                <button
                    v-if="manageMode"
                    type="button"
                    class="min-h-[44px] rounded-md border border-[#CBD5E1] bg-white px-4 py-1.5 text-sm font-semibold text-[#334155] transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 disabled:opacity-70 disabled:cursor-not-allowed"
                    :disabled="props.isSaving"
                    @click="emit('cancel-manage')"
                >
                    Cancel
                </button>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-4 rounded-lg border border-slate-100 bg-slate-50 px-4 py-2.5">
            <div class="flex flex-wrap items-center gap-4">
                <span class="text-xs font-bold uppercase tracking-widest text-slate-600">Legend</span>
                <div class="flex items-center gap-1.5">
                    <div class="flex h-3.5 w-3.5 items-center justify-center rounded-sm border border-dashed border-slate-300 bg-white">
                        +
                    </div>
                    <span class="text-xs font-medium text-slate-600">Closed</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <div class="h-3.5 w-3.5 rounded-sm border-2 border-dashed border-brand bg-brand-tint"></div>
                    <span class="text-xs font-medium text-slate-600">Open, no bookings</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <div class="h-3.5 w-3.5 rounded-sm bg-brand"></div>
                    <span class="text-xs font-medium text-slate-600">Booked</span>
                </div>
                <template v-if="manageMode">
                    <div class="flex items-center gap-1.5">
                        <div class="h-3.5 w-3.5 rounded-sm bg-sky-100 ring-2 ring-inset ring-brand"></div>
                        <span class="text-xs font-medium text-slate-600">Will open (unsaved)</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <div class="h-3.5 w-3.5 rounded-sm bg-rose-500/30 ring-2 ring-inset ring-rose-500"></div>
                        <span class="text-xs font-medium text-slate-600">Will close (unsaved)</span>
                    </div>
                </template>
            </div>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="min-h-[44px] flex items-center gap-1.5 rounded-lg border border-slate-200 px-4 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                    @click="emit('change-week', -1)"
                >
                    Prev
                </button>
                <button
                    type="button"
                    class="min-h-[44px] rounded-lg border border-slate-200 px-4 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                    @click="emit('change-week', 0)"
                >
                    This Week
                </button>
                <button
                    type="button"
                    class="min-h-[44px] flex items-center gap-1.5 rounded-lg border border-slate-200 px-4 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                    @click="emit('change-week', 1)"
                >
                    Next
                </button>
            </div>
        </div>
    </div>
</template>
