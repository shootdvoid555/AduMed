import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import type { ScheduledAppointment, Specialty } from '@/types/schedule';

const SLOT_TIMES = ['09:00', '11:00', '13:00', '15:00'] as const;
const POLL_MS = 30_000;

function formatDateKey(date: Date): string {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function parseScheduledAt(iso: string): Date {
    const normalized = iso.includes('T') ? iso.replace('T', ' ').slice(0, 19) : iso.slice(0, 19);
    const [datePart, timePart = '00:00:00'] = normalized.split(' ');
    const [year, month, day] = datePart.split('-').map(Number);
    const [hour, minute, second] = timePart.split(':').map(Number);
    return new Date(year, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0, second ?? 0);
}

export function useProviderSchedule(specialty: Specialty) {
    const currentMonth = ref<Date>(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
    const selectedDate = ref<string>(formatDateKey(new Date()));
    const appointments = ref<ScheduledAppointment[]>([]);
    const isLoading = ref(false);

    let pollTimer: ReturnType<typeof setInterval> | null = null;
    let abortController: AbortController | null = null;

    const calendarDays = computed<Date[]>(() => {
        const start = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth(), 1);
        const offset = start.getDay();
        const gridStart = new Date(start);
        gridStart.setDate(start.getDate() - offset);
        return Array.from({ length: 42 }, (_, i) => {
            const d = new Date(gridStart);
            d.setDate(gridStart.getDate() + i);
            return d;
        });
    });

    const appointmentsByDate = computed<Record<string, number>>(() => {
        const map: Record<string, number> = {};
        for (const appt of appointments.value) {
            const key = formatDateKey(parseScheduledAt(appt.scheduled_at));
            map[key] = (map[key] ?? 0) + 1;
        }
        return map;
    });

    const appointmentsOnSelectedDay = computed<ScheduledAppointment[]>(() => {
        if (!selectedDate.value) return [];
        return appointments.value.filter(
            (a) => formatDateKey(parseScheduledAt(a.scheduled_at)) === selectedDate.value,
        );
    });

    const appointmentAtSlot = computed(() => {
        return (slot: string): ScheduledAppointment | undefined => {
            const [slotHour, slotMin] = slot.split(':').map(Number);
            return appointmentsOnSelectedDay.value.find((a) => {
                const d = parseScheduledAt(a.scheduled_at);
                return d.getHours() === slotHour && d.getMinutes() === slotMin;
            });
        };
    });

    const bookedCount = computed<number>(() => {
        return SLOT_TIMES.filter((s) => !!appointmentAtSlot.value(s)).length;
    });

    async function loadMonth(month: Date): Promise<void> {
        const days = (() => {
            const start = new Date(month.getFullYear(), month.getMonth(), 1);
            const offset = start.getDay();
            const gridStart = new Date(start);
            gridStart.setDate(start.getDate() - offset);
            return Array.from({ length: 42 }, (_, i) => {
                const d = new Date(gridStart);
                d.setDate(gridStart.getDate() + i);
                return d;
            });
        })();

        const startKey = formatDateKey(days[0]);
        const endKey = formatDateKey(days[days.length - 1]);

        abortController?.abort();
        abortController = new AbortController();
        isLoading.value = true;

        try {
            const routeName = specialty === 'physician'
                ? 'physician.schedule.appointments'
                : 'dentist.schedule.appointments';

            const url = route(routeName) + `?start=${startKey}&end=${endKey}`;
            const res = await fetch(url, {
                signal: abortController.signal,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            appointments.value = await res.json();
        } catch (e: unknown) {
            if (e instanceof Error && e.name === 'AbortError') return;
        } finally {
            isLoading.value = false;
        }
    }

    async function refresh(): Promise<void> {
        if (document.visibilityState !== 'visible') return;
        await loadMonth(currentMonth.value);
    }

    watch(currentMonth, (month) => void loadMonth(month), { immediate: true });

    onMounted(() => {
        pollTimer = setInterval(() => void refresh(), POLL_MS);
        document.addEventListener('visibilitychange', refresh);
    });

    onUnmounted(() => {
        if (pollTimer !== null) clearInterval(pollTimer);
        document.removeEventListener('visibilitychange', refresh);
        abortController?.abort();
    });

    return {
        currentMonth,
        selectedDate,
        calendarDays,
        appointments,
        appointmentsByDate,
        appointmentsOnSelectedDay,
        appointmentAtSlot,
        bookedCount,
        isLoading,
        slotTimes: SLOT_TIMES,
        formatDateKey,
        parseScheduledAt,
    };
}
