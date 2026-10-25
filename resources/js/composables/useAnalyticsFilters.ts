import {
    OTHER_COLOR,
    OTHER_KEY,
    symptomColor,
    type ChartSeries,
} from '@/Components/Analytics/chartOptions';
import { router } from '@inertiajs/vue3';

export type AnalyticsFilterState = {
    days?: number;
    shift?: number;
    type?: 'student' | 'employee';
    /** Affiliation keys: only used by drill links for units that have no live id. */
    unit?: number[];
    college?: number[];
    department?: number[];
    symptom?: string[];
    branch?: number[];
    source?: ('online' | 'walk_in')[];
};

export type FilterOptions = {
    colleges: { id: number; name: string }[];
    departments: { id: number; name: string }[];
    symptoms: { key: number; name: string; tracked: boolean }[];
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
    for (const key of [
        'unit',
        'college',
        'department',
        'symptom',
        'branch',
        'source',
    ] as const) {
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
    // Never pass `only: undefined`: Inertia spreads the options over its defaults
    // (`only: []`), so an explicit undefined replaces the default and the visit
    // throws on `only.length`, which made every filter and date control a no-op.
    router.get(
        withQuery(url, toSearchParams(filters, extras)),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            ...(only ? { only } : {}),
        },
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

/** Names of the active filters, for the info popover. */
export function describeFilters(
    filters: AnalyticsFilterState,
    options: FilterOptions,
): string {
    const parts: string[] = [];
    if (filters.type) parts.push(TYPE_LABELS[filters.type]);
    for (const id of filters.college ?? [])
        parts.push(
            options.colleges.find((c) => c.id === id)?.name ?? `College ${id}`,
        );
    for (const id of filters.department ?? [])
        parts.push(
            options.departments.find((d) => d.id === id)?.name ??
                `Department ${id}`,
        );
    for (const name of filters.symptom ?? []) parts.push(name);
    for (const source of filters.source ?? [])
        parts.push(SOURCE_LABELS[source]);
    return parts.join(', ');
}

/**
 * The provenance text shown inside a widget's info icon:
 * "Source: completed consultations, all branches, Oct 12 to Oct 18. Population:
 * registered accounts. Updated 7:02 PM." plus any active filters.
 */
export function sourceLine(opts: {
    branchNames: string[];
    start: string;
    end: string;
    updatedAt: string | null;
    population?: string;
    today?: boolean;
    filterText?: string;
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
    const filters = opts.filterText ? ` Filters: ${opts.filterText}.` : '';
    const updated = opts.updatedAt
        ? ` Updated ${formatTime(opts.updatedAt)}.`
        : ' Not updated yet.';
    return `Source: completed consultations, ${branches}, ${range}.${population}${filters}${updated}`;
}

// The palette and symptomColor() live in the chart options file (the single
// source of the look). Re-exported so the cluster table and drill-through use the
// same colour for the same symptom.
export {
    OTHER_COLOR,
    OTHER_KEY,
    SYMPTOM_PALETTE,
    symptomColor,
} from '@/Components/Analytics/chartOptions';

export function emptyMessage(
    lastConsultationAt: string | null,
    what = 'No completed consultations in this window.',
): string {
    const last = formatDateTime(lastConsultationAt);
    return last
        ? `${what} Last consultation recorded ${last}.`
        : `${what} No consultation has been recorded yet.`;
}

// ─── Epidemic curve data and isolation ─────────────────────────────────────

export type CurveDay = {
    date: string;
    total: number;
    mean: number;
    threshold: number;
    counts: Record<string, number>;
    other: number;
};

export type CurveSymptom = { key: number; name: string; cases: number };

/** Same normalisation as the server: trimmed, lower case, single spaces. */
export const normalizeSymptom = (name: string): string =>
    name.trim().replace(/\s+/g, ' ').toLowerCase();

/** The isolate value in the URL for the grouped Other series. */
export const OTHER_ISOLATE = '~other';

export const isolateParamFor = (symptomKey: number, name: string): string =>
    symptomKey === OTHER_KEY ? OTHER_ISOLATE : normalizeSymptom(name);

/**
 * Turns the query layer's curve payload into the chart's data contract:
 * one series per shown symptom (colour stable by key), plus "Other" when the
 * least frequent symptoms were grouped by the server, or when the caller
 * folds some of the already-fetched symptoms into Other itself (the Top N
 * selector). A day with zero cases is `null`, not `0`, so the chart draws no
 * point and no connecting line through it.
 */
export function toChartSeries(
    days: CurveDay[],
    symptoms: CurveSymptom[],
    hasOther: boolean,
    /** Shown-symptom-shaped entries to fold into Other using their real per-day counts. */
    extraForOther: CurveSymptom[] = [],
): ChartSeries[] {
    const toPoint = (n: number): number | null => (n > 0 ? n : null);

    const series: ChartSeries[] = symptoms.map((s) => ({
        symptomKey: s.key,
        label: s.name,
        color: symptomColor(s.key),
        counts: days.map((d) => toPoint(d.counts[s.key] ?? 0)),
    }));

    if (hasOther) {
        series.push({
            symptomKey: OTHER_KEY,
            label: 'Other',
            color: OTHER_COLOR,
            counts: days.map((d) =>
                toPoint(
                    d.other +
                        extraForOther.reduce(
                            (sum, s) => sum + (d.counts[s.key] ?? 0),
                            0,
                        ),
                ),
            ),
        });
    }

    return series;
}

/** Finds the series an isolate URL value refers to, or null when it is not in the data. */
export function findIsolated(
    param: string | null | undefined,
    series: ChartSeries[],
): ChartSeries | null {
    if (!param) return null;

    return (
        series.find((s) => isolateParamFor(s.symptomKey, s.label) === param) ??
        null
    );
}

/** Reads ?isolate= from a URL or query string. */
export function readIsolate(search: string): string | null {
    const value = new URLSearchParams(
        search.includes('?') ? search.slice(search.indexOf('?')) : search,
    ).get('isolate');

    return value && value.length <= 100 ? value : null;
}

/** The address with ?isolate= set or removed; every other parameter is kept. */
export function withIsolate(href: string, isolate: string | null): string {
    const url = new URL(href, 'http://local.invalid');
    if (isolate) url.searchParams.set('isolate', isolate);
    else url.searchParams.delete('isolate');

    return `${url.pathname}${url.search}${url.hash}`;
}

/**
 * Updates ?isolate= without a request. Uses Inertia's client-side replace so the
 * page URL Inertia tracks stays in step with the address bar (a raw
 * history.replaceState would be undone by Inertia on the next navigation).
 */
export function replaceIsolateInUrl(isolate: string | null): void {
    const next = withIsolate(
        `${window.location.pathname}${window.location.search}${window.location.hash}`,
        isolate,
    );
    router.replace({ url: next, preserveScroll: true, preserveState: true });
}
