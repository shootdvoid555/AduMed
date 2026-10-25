import {
    OTHER_COLOR,
    OTHER_KEY,
    symptomColor,
} from '@/Components/Analytics/chartOptions';
import {
    findIsolated,
    isolateParamFor,
    normalizeSymptom,
    OTHER_ISOLATE,
    readIsolate,
    toChartSeries,
    toSearchParams,
    withIsolate,
    type CurveDay,
    type CurveSymptom,
} from '@/composables/useAnalyticsFilters';
import { describe, expect, it } from 'vitest';

const days: CurveDay[] = [
    {
        date: '2026-10-18',
        total: 3,
        mean: 1,
        threshold: 3,
        counts: { 1: 2, 2: 1 },
        other: 1,
    },
    {
        date: '2026-10-19',
        total: 4,
        mean: 1,
        threshold: 3,
        counts: { 1: 3, 2: 0 },
        other: 2,
    },
];
const symptoms: CurveSymptom[] = [
    { key: 1, name: 'Fever', cases: 5 },
    { key: 2, name: 'Skin Rash', cases: 1 },
];

describe('isolate in the URL', () => {
    it('uses the normalized symptom name, and a reserved value for Other', () => {
        expect(normalizeSymptom('  COUGH   ')).toBe('cough');
        expect(isolateParamFor(2, 'Skin  Rash')).toBe('skin rash');
        expect(isolateParamFor(OTHER_KEY, 'Other')).toBe(OTHER_ISOLATE);
    });

    it('reads it from a url or query string', () => {
        expect(readIsolate('/dashboard?days=7&isolate=cough')).toBe('cough');
        expect(readIsolate('?isolate=skin%20rash')).toBe('skin rash');
        expect(readIsolate('/dashboard?days=7')).toBeNull();
        expect(readIsolate(`/dashboard?isolate=${'x'.repeat(200)}`)).toBeNull();
    });

    it('sets and removes it without touching the other parameters', () => {
        expect(withIsolate('/dashboard?days=14&shift=-1', 'cough')).toBe(
            '/dashboard?days=14&shift=-1&isolate=cough',
        );
        expect(withIsolate('/dashboard?days=14&isolate=cough', 'fever')).toBe(
            '/dashboard?days=14&isolate=fever',
        );
        expect(withIsolate('/dashboard?days=14&isolate=cough', null)).toBe(
            '/dashboard?days=14',
        );
    });

    it('is kept when other filters or the date window change', () => {
        const params = toSearchParams(
            { days: 30, shift: -1, symptom: ['Fever'] },
            { isolate: 'fever' },
        );

        expect(params.get('isolate')).toBe('fever');
        expect(params.get('days')).toBe('30');
        expect(params.getAll('symptom[]')).toEqual(['Fever']);
    });

    it('is not added when nothing is isolated', () => {
        expect(
            toSearchParams({ days: 7 }, { isolate: undefined }).has('isolate'),
        ).toBe(false);
    });
});

describe('chart data contract', () => {
    it('builds one series per symptom with a stable colour and one count per date', () => {
        const series = toChartSeries(days, symptoms, false);

        expect(series).toEqual([
            {
                symptomKey: 1,
                label: 'Fever',
                color: symptomColor(1),
                counts: [2, 3],
            },
            {
                symptomKey: 2,
                label: 'Skin Rash',
                color: symptomColor(2),
                counts: [1, null],
            },
        ]);
    });

    it('folds extra already-fetched symptoms into Other using their real per-day counts', () => {
        // Simulates the Top N selector: a symptom normally shown on its own
        // gets folded into Other, summed day by day with whatever the server
        // already grouped there, not just replaced by it.
        const series = toChartSeries(days, [symptoms[0]], true, [symptoms[1]]);
        const other = series[series.length - 1];

        expect(other).toEqual({
            symptomKey: OTHER_KEY,
            label: 'Other',
            color: OTHER_COLOR,
            // day 1: other(1) + Skin Rash(1) = 2; day 2: other(2) + Skin Rash(0) = 2
            counts: [2, 2],
        });
    });

    it('groups the least frequent symptoms as Other, with its own colour', () => {
        const series = toChartSeries(days, symptoms, true);
        const other = series[series.length - 1];

        expect(other).toEqual({
            symptomKey: OTHER_KEY,
            label: 'Other',
            color: OTHER_COLOR,
            counts: [1, 2],
        });
    });

    it('finds the isolated series, and returns nothing when it is not in the data', () => {
        const series = toChartSeries(days, symptoms, true);

        expect(findIsolated('fever', series)?.symptomKey).toBe(1);
        expect(findIsolated('skin rash', series)?.symptomKey).toBe(2);
        expect(findIsolated(OTHER_ISOLATE, series)?.symptomKey).toBe(OTHER_KEY);
        expect(findIsolated('cough', series)).toBeNull();
        expect(findIsolated(null, series)).toBeNull();
        // Without grouping there is no Other series to isolate.
        expect(
            findIsolated(OTHER_ISOLATE, toChartSeries(days, symptoms, false)),
        ).toBeNull();
    });

    it('picks up a symptom that is new to the data with no code change', () => {
        const withNew = [
            ...symptoms,
            { key: 41, name: 'Conjunctivitis', cases: 2 },
        ];
        const series = toChartSeries(
            days.map((d) => ({ ...d, counts: { ...d.counts, 41: 1 } })),
            withNew,
            false,
        );

        expect(series.map((s) => s.label)).toContain('Conjunctivitis');
        expect(series.find((s) => s.symptomKey === 41)?.color).toBe(
            symptomColor(41),
        );
    });
});
