import { router } from '@inertiajs/vue3';

export type AnalyticsFilterState = {
    days?: number;
    shift?: number;
    type?: 'student' | 'employee';
    unit?: number[];
    symptom?: string[];
    branch?: number[];
    source?: ('online' | 'walk_in')[];
};

export type FilterOptions = {
    units: { key: number; name: string; type: 'student' | 'employee' }[];
    symptoms: string[];
    branches: { key: number; name: string }[];
};

export type WindowInfo = {
    start: string;
    end: string;
    days: number;
    shift: number;
    label: string;
    today: string;
};

export type Provenance = {
    updated_at: string | null;
    last_consultation_at: string | null;
    population_source?: string;
};

export type DrillExtras = { metric?: 'today'; day?: string };

export const SOURCE_LABELS: Record<string, string> = {
    online: 'Online',
    walk_in: 'Walk-in',
};
export const TYPE_LABELS: Record<string, string> = {
    student: 'Students',
    employee: 'Employees',
};

/** Serialises filters the way the Laravel side reads them: arrays as key[]=value. */
export function toSearchParams(
    filters: AnalyticsFilterState,
    extras: Record<string, string | undefined> = {},
): URLSearchParams {
    const params = new URLSearchParams();
    if (filters.days) params.set('days', String(filters.days));
    if (filters.shift) params.set('shift', String(filters.shift));
    if (filters.type) params.set('type', filters.type);
    for (const key of ['unit', 'symptom', 'branch', 'source'] as const) {
        for (const value of filters[key] ?? [])
            params.append(`${key}[]`, String(value));
    }
    for (const [key, value] of Object.entries(extras)) {
        if (value !== undefined && value !== '') params.set(key, value);
    }
    return params;
}

export function withQuery(url: string, params: URLSearchParams): string {
    const query = params.toString();
    return query ? `${url}?${query}` : url;
}

export function visit(
    url: string,
    filters: AnalyticsFilterState,
    extras: Record<string, string | undefined> = {},
    only?: string[],
): void {
    router.get(
        withQuery(url, toSearchParams(filters, extras)),
        {},
        { preserveScroll: true, preserveState: true, only },
    );
}

export function parseDbDate(value: string | null | undefined): Date | null {
    if (!value) return null;
    const date = new Date(
        value.includes('T') ? value : value.replace(' ', 'T'),
    );
    return Number.isNaN(date.getTime()) ? null : date;
}

export function formatDay(value: string): string {
    const [y, m, d] = value.split('-').map(Number);
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
    }).format(new Date(y, m - 1, d));
}

export function formatDateTime(value: string | null | undefined): string {
    const date = parseDbDate(value);
    if (!date) return '';
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(date);
}

export function formatTime(value: string | null | undefined): string {
    const date = parseDbDate(value);
    return date
        ? new Intl.DateTimeFormat('en-US', {
              hour: 'numeric',
              minute: '2-digit',
          }).format(date)
        : '';
}

/** "Source: completed consultations, all branches, Oct 12 to Oct 18. Updated 7:02 PM." */
export function sourceLine(opts: {
    branchNames: string[];
    start: string;
    end: string;
    updatedAt: string | null;
    population?: string;
    today?: boolean;
}): string {
    const branches = opts.branchNames.length
        ? opts.branchNames.join(', ')
        : 'all branches';
    const range = opts.today
        ? 'today'
        : `${formatDay(opts.start)} to ${formatDay(opts.end)}`;
    const population = opts.population
        ? ` Population: ${opts.population}.`
        : '';
    const updated = opts.updatedAt
        ? ` Updated ${formatTime(opts.updatedAt)}.`
        : '';
    return `Source: completed consultations, ${branches}, ${range}.${population}${updated}`;
}

export function emptyMessage(
    lastConsultationAt: string | null,
    what = 'No completed consultations in this window.',
): string {
    const last = formatDateTime(lastConsultationAt);
    return last
        ? `${what} Last consultation recorded ${last}.`
        : `${what} No consultation has been recorded yet.`;
}
