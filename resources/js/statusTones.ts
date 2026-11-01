import type { StatusTone } from '@/Components/StatusBadge.vue';

// One place that decides how a status looks, so the same status is the same colour everywhere.
const tones: Record<string, StatusTone> = {
    // Inventory
    in_stock: 'success',
    low_stock: 'warning',
    critical: 'danger',
    out_of_stock: 'danger',
    // APE compliance
    cleared: 'success',
    pending: 'warning',
    incomplete: 'warning',
    not_started: 'neutral',
    // Inventory transfers
    received: 'success',
    // Appointments
    approved: 'success',
    completed: 'success',
    missed: 'danger',
    rescheduled: 'warning',
    rejected: 'danger',
    cancelled: 'danger',
    // Clinic traffic status
    low: 'success',
    moderate: 'warning',
    slightly_crowded: 'orange',
    overcrowded: 'danger',
};

export const statusTone = (status: string | null | undefined): StatusTone =>
    tones[(status ?? '').toLowerCase()] ?? 'neutral';

// For presentations that need a readable colored label without the pill
// badge shell — same color families as StatusBadge, text-only.
const toneTextClasses: Record<StatusTone, string> = {
    success: 'text-emerald-700',
    warning: 'text-amber-700',
    orange: 'text-orange-700',
    danger: 'text-red-700',
    info: 'text-blue-700',
    neutral: 'text-slate-600',
};

export const statusTextClass = (status: string | null | undefined): string =>
    toneTextClasses[statusTone(status)];
