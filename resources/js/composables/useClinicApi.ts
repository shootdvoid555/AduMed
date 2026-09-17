import { ref } from 'vue';

type Availability = { is_open: boolean; id?: number; reason?: string; slots?: Record<string, { open: boolean; booked: number }> };

export function useClinicApi(branchSource?: () => string | null) {
    const currentBranch = () => branchSource?.() ?? null;
    const availabilities = ref<Record<string, Availability>>({});
    let availabilitiesAbortController: AbortController | null = null;

    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    const jsonHeaders = (): Record<string, string> => ({
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
    });

    const loadAvailabilities = async (start?: string, end?: string): Promise<boolean> => {
        const params: Record<string, string> = {};
        if (start) params.start = start;
        if (end) params.end = end;
        const branch = currentBranch();
        if (branch) params.branch = branch;

        // Cancel any in-flight request for a previous branch/range so its response
        // can never land after this one and overwrite fresher data (see bug: stale
        // slots from a previously selected satellite reappearing after switching back).
        availabilitiesAbortController?.abort();
        const controller = new AbortController();
        availabilitiesAbortController = controller;

        try {
            const res = await fetch(route('clinic.availabilities.index', params), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });

            if (!res.ok) {
                console.error('Failed to load availabilities:', res.status);
                return false;
            }

            const json = (await res.json()) as Array<{
                date: string;
                is_open: boolean;
                id?: number;
                reason?: string;
                slots: Record<string, { open: boolean; booked: number }>;
            }>;

            // Guard against the (unabortable) case where the branch changed again
            // between the fetch resolving and this line running.
            if (currentBranch() !== branch) {
                return false;
            }

            const next = { ...availabilities.value };
            json.forEach((a) => {
                next[a.date] = { is_open: !!a.is_open, id: a.id, reason: a.reason, slots: a.slots };
            });
            availabilities.value = next;
            return true;
        } catch (e) {
            if (e instanceof DOMException && e.name === 'AbortError') {
                return false;
            }
            console.error('Failed to load availabilities:', e);
            return false;
        }
    };

    const saveAvailabilityForDate = async (dateKey: string, slots: string[], reason: string | null = null) => {
        try {
            const branch = currentBranch();
            const payload = { date: dateKey, is_open: slots.length > 0, slots, reason, ...(branch ? { clinic_branch: branch } : {}) };
            const res = await fetch(route('clinic.availabilities.store'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            if (!res.ok) {
                console.error('Failed to save availability for date:', dateKey);
                return null;
            }

            return await res.json();
        } catch (e) {
            console.error('Error saving availability:', e);
            return null;
        }
    };

    const updateSlotAvailability = async (dateKey: string, time: string, currentWeekStart: Date, slotKeys: string[]) => {
        const avail = availabilities.value[dateKey];
        const currentOpen = !!(avail && avail.slots && avail.slots[time] && avail.slots[time].open);
        const booked = avail?.slots?.[time]?.booked ?? 0;

        if (currentOpen && booked > 0) {
            const ok = window.confirm(`This slot has ${booked} booking(s). Close it and notify patient(s)?`);
            if (!ok) return;
        }

        const newSlots: string[] = [];
        const existingSlots = avail?.slots ? Object.keys(avail.slots).filter((k) => avail.slots![k].open) : [];

        if (!currentOpen) {
            newSlots.push(...existingSlots, time);
        } else {
            newSlots.push(...existingSlots.filter((s) => s !== time));
        }

        const saved = await saveAvailabilityForDate(dateKey, newSlots, booked > 0 ? 'Closed by staff (notify)' : '');
        if (!saved) return;

        const start = new Date(currentWeekStart);
        const end = new Date(start);
        end.setDate(start.getDate() + 4);
        const toYmd = (d: Date) => {
            const year = d.getFullYear();
            const month = `${d.getMonth() + 1}`.padStart(2, '0');
            const day = `${d.getDate()}`.padStart(2, '0');
            return `${year}-${month}-${day}`;
        };

        await loadAvailabilities(toYmd(start), toYmd(end));
    };

    const toggleAvailability = async (date: Date, currentMonth: Date) => {
        const dateKey = date.toISOString().slice(0, 10);
        const existing = availabilities.value[dateKey];
        const branch = currentBranch();
        const payload = {
            date: dateKey,
            is_open: existing ? !existing.is_open : false,
            reason: existing?.reason ?? null,
            slots: existing && existing.slots ? Object.keys(existing.slots) : [],
            ...(branch ? { clinic_branch: branch } : {}),
        };

        try {
            const res = await fetch(route('clinic.availabilities.store'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            if (!res.ok) {
                return;
            }

            const start = new Date(currentMonth.getFullYear(), currentMonth.getMonth(), 1);
            const end = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1, 0);
            const toYmd = (d: Date) => {
                const y = d.getFullYear();
                const m = `${d.getMonth() + 1}`.padStart(2, '0');
                const day = `${d.getDate()}`.padStart(2, '0');
                return `${y}-${m}-${day}`;
            };
            await loadAvailabilities(toYmd(start), toYmd(end));
        } catch (error) {
            console.error('Error toggling availability:', error);
        }
    };

    const approveAppointment = async (id: number) => {
        try {
            const res = await fetch(route('clinic.appointments.approve', id), {
                method: 'PATCH',
                headers: jsonHeaders(),
                credentials: 'same-origin',
            });

            if (!res.ok) {
                console.error('Failed to approve appointment:', id);
                return false;
            }

            return true;
        } catch (error) {
            console.error('Error approving appointment:', error);
            return false;
        }
    };

    const rejectAppointment = async (id: number, remark: string) => {
        try {
            const res = await fetch(route('clinic.appointments.reject', id), {
                method: 'PATCH',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ remark }),
            });

            if (!res.ok) {
                console.error('Failed to reject appointment:', id);
                return false;
            }

            return true;
        } catch (error) {
            console.error('Error rejecting appointment:', error);
            return false;
        }
    };

    /**
     * Offer the patient a specific replacement slot.
     *
     * Returns the server's message rather than a bare boolean: the two ways
     * this fails that staff can act on — the slot was taken a moment ago, or
     * it is not open on the calendar — are worth showing verbatim instead of
     * flattening into "failed".
     */
    const rescheduleAppointment = async (
        id: number,
        remark: string,
        proposedScheduledAt: string,
    ): Promise<{ ok: boolean; message?: string }> => {
        try {
            const res = await fetch(route('clinic.appointments.reschedule', id), {
                method: 'PATCH',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ remark, proposed_scheduled_at: proposedScheduledAt }),
            });

            if (!res.ok) {
                console.error('Failed to reschedule appointment:', id, res.status);

                const body = await res.json().catch(() => null);

                return {
                    ok: false,
                    message:
                        body?.message ??
                        body?.errors?.proposed_scheduled_at?.[0] ??
                        'Failed to offer a new slot.',
                };
            }

            return { ok: true };
        } catch (error) {
            console.error('Error rescheduling appointment:', error);
            return { ok: false };
        }
    };

    const saveSlots = async (dateKey: string, selected: string[]) => {
        const branch = currentBranch();
        const payload = { date: dateKey, is_open: selected.length > 0, slots: selected, reason: '', ...(branch ? { clinic_branch: branch } : {}) };

        try {
            const res = await fetch(route('clinic.availabilities.store'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            if (!res.ok) {
                console.error('Failed to save slots for date:', dateKey);
                return false;
            }

            return true;
        } catch (e) {
            console.error('Error saving slots:', e);
            return false;
        }
    };

    const saveManageSelections = async (selectedSlots: Record<string, Record<string, 'open' | 'close'>>, remark?: string) => {
        const dates = Object.keys(selectedSlots);
        if (dates.length === 0) {
            return;
        }

        const updates = dates.map((date) => {
            const dateMap = selectedSlots[date] || {};
            const avail = availabilities.value[date];
            const existing = avail?.slots ? Object.keys(avail.slots).filter((k) => avail.slots![k].open) : [];
            const targetSet = new Set(existing);

            for (const [time, val] of Object.entries(dateMap)) {
                if (val === 'open') targetSet.add(time);
                else targetSet.delete(time);
            }

            const slots = Array.from(targetSet);
            return { date, is_open: slots.length > 0, slots, reason: null as string | null };
        });

        const branch = currentBranch();
        const res = await fetch(route('clinic.availabilities.bulk'), {
            method: 'POST',
            headers: jsonHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify({ updates, remark: remark ?? null, ...(branch ? { clinic_branch: branch } : {}) }),
        });

        if (!res.ok) {
            throw new Error('Bulk save failed');
        }

        const body = await res.json();
        if (body && typeof body === 'object' && 'ok' in body && body.ok !== true) {
            throw new Error('Bulk save failed');
        }
    };

    return {
        availabilities,
        loadAvailabilities,
        saveAvailabilityForDate,
        updateSlotAvailability,
        toggleAvailability,
        approveAppointment,
        rejectAppointment,
        rescheduleAppointment,
        saveSlots,
        saveManageSelections,
    };
}
