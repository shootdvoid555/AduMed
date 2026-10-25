import {
    attachChartClicks,
    buildOptions,
    CLICK_TARGETS,
    LABEL_RULES,
    MARKER_SHAPES,
    OTHER_COLOR,
    OTHER_KEY,
    readSeriesPoints,
    resolveClick,
    showDataLabels,
    SYMPTOM_PALETTE,
    symptomColor,
    tickCount,
    tooltipHtml,
    yScale,
    type BuildInput,
    type ChartSeries,
} from '@/Components/Analytics/chartOptions';
import { describe, expect, it, vi } from 'vitest';

const dates = ['2026-10-13', '2026-10-14', '2026-10-15'];

const series = (
    key: number,
    label: string,
    counts: (number | null)[],
): ChartSeries => ({
    symptomKey: key,
    label,
    color: symptomColor(key),
    counts,
});

const input = (over: Partial<BuildInput> = {}): BuildInput => ({
    dates,
    series: [series(1, 'Fever', [1, 4, 2]), series(2, 'Cough', [0, 1, 7])],
    isolated: false,
    meanLine: 2.5,
    thresholdLine: 9,
    isSmall: false,
    formatDate: (d) => d,
    ...over,
});

describe('symptom colours', () => {
    it('are stable: the same key always gets the same colour', () => {
        expect(symptomColor(3)).toBe(symptomColor(3));
        expect(symptomColor(3)).toBe(SYMPTOM_PALETTE[3]);
        expect(symptomColor(3 + SYMPTOM_PALETTE.length)).toBe(symptomColor(3));
    });

    it('differ for neighbouring keys and Other has its own colour', () => {
        const colours = Array.from({ length: SYMPTOM_PALETTE.length }, (_, i) =>
            symptomColor(i),
        );
        expect(new Set(colours).size).toBe(SYMPTOM_PALETTE.length);
        expect(symptomColor(OTHER_KEY)).toBe(OTHER_COLOR);
        expect(colours).not.toContain(OTHER_COLOR);
    });
});

describe('y axis', () => {
    it('uses whole numbers starting at 0', () => {
        expect(yScale([0])).toEqual({ max: 1, tickAmount: 1 });
        expect(yScale([3.2])).toEqual({ max: 4, tickAmount: 4 });
        expect(yScale([7])).toEqual({ max: 10, tickAmount: 5 });
        expect(yScale([23])).toEqual({ max: 25, tickAmount: 5 });
    });

    it('ignores null (zero-case) days when computing the max', () => {
        expect(yScale([3, null, 7, null])).toEqual({ max: 10, tickAmount: 5 });
        expect(yScale([null, null])).toEqual({ max: 1, tickAmount: 1 });
    });

    it('fits the reference lines when they are drawn', () => {
        const withLines = buildOptions(input());
        const isolated = buildOptions(
            input({ isolated: true, series: [series(1, 'Fever', [1, 4, 2])] }),
        );

        expect(withLines.yMax).toBeGreaterThanOrEqual(9);
        // Isolating one symptom rescales to just that line.
        expect(isolated.yMax).toBe(4);
        expect(isolated.options.yaxis).toMatchObject({ min: 0, max: 4 });
    });
});

describe('data labels and ticks', () => {
    it('hide on long ranges and when too many lines would overlap', () => {
        expect(showDataLabels(input())).toBe(true);
        expect(
            showDataLabels(input({ dates: Array(30).fill('2026-10-01') })),
        ).toBe(false);
        expect(
            showDataLabels(input({ isSmall: true, dates: Array(8).fill('x') })),
        ).toBe(false);

        const many = Array.from(
            { length: LABEL_RULES.maxVisibleSeries + 1 },
            (_, i) => series(i + 1, `S${i}`, [1, 2, 3]),
        );
        expect(showDataLabels(input({ series: many }))).toBe(false);
        // Isolating one line brings the labels back.
        expect(
            showDataLabels(input({ series: [many[0]], isolated: true })),
        ).toBe(true);
    });

    it('hide zero counts and counts already shown by an earlier line', () => {
        const built = buildOptions(
            input({
                series: [series(1, 'A', [2, 0, 3]), series(2, 'B', [2, 1, 3])],
            }),
        );
        const formatter = (
            built.options.dataLabels as {
                formatter: (
                    v: number,
                    o: { seriesIndex: number; dataPointIndex: number },
                ) => string;
            }
        ).formatter;

        expect(formatter(2, { seriesIndex: 0, dataPointIndex: 0 })).toBe('2');
        expect(formatter(2, { seriesIndex: 1, dataPointIndex: 0 })).toBe('');
        expect(formatter(0, { seriesIndex: 0, dataPointIndex: 1 })).toBe('');
        expect(formatter(1, { seriesIndex: 1, dataPointIndex: 1 })).toBe('1');
    });

    it('keeps one tick per day up to 14 days and thins 30 days', () => {
        expect(tickCount(3, false)).toBeUndefined();
        expect(tickCount(14, false)).toBeUndefined();
        expect(tickCount(30, false)).toBeLessThan(30);
        expect(tickCount(3, true)).toBeUndefined();
        expect(tickCount(7, true)).toBe(5);
        expect(tickCount(14, true)).toBe(5);
    });
});

describe('buildOptions', () => {
    it('draws straight lines with a marker on every day and no built-in legend', () => {
        const { options } = buildOptions(input());

        expect(options.chart?.type).toBe('line');
        expect((options.stroke as { curve: string }).curve).toBe('straight');
        expect((options.markers as { size: number }).size).toBeGreaterThan(0);
        expect(options.legend?.show).toBe(false);
        expect(options.xaxis?.categories).toEqual(dates);
    });

    it('draws the mean and threshold as annotations, never as series', () => {
        const { options, series: apexSeries } = buildOptions(input());
        const annotations = options.annotations?.yaxis ?? [];

        expect(apexSeries.map((s) => s.name)).toEqual(['Fever', 'Cough']);
        expect(annotations).toHaveLength(2);
        expect(annotations.every((a) => a.strokeDashArray)).toBe(true);
    });

    it('removes the reference lines while a symptom is isolated', () => {
        const isolated = buildOptions(
            input({ isolated: true, series: [series(1, 'Fever', [1, 4, 2])] }),
        );

        expect(isolated.options.annotations?.yaxis).toHaveLength(0);
    });

    it('draws no reference lines when none are given', () => {
        const none = buildOptions(
            input({ meanLine: null, thresholdLine: undefined }),
        );

        expect(none.options.annotations?.yaxis).toHaveLength(0);
    });

    it('takes the line colours from the series', () => {
        const { options } = buildOptions(input());

        expect(options.colors).toEqual([symptomColor(1), symptomColor(2)]);
    });

    it('builds a tooltip with the date, coloured symptoms and a hint, and escapes names', () => {
        const html = tooltipHtml(
            input({
                series: [series(1, '<img src=x onerror=alert(1)>', [3, 1, 2])],
            }),
            0,
        );

        expect(html).toContain('2026-10-13');
        expect(html).toContain(symptomColor(1));
        expect(html).toContain('Select a point to see the records');
        expect(html).not.toContain('<img');
        expect(html).toContain('&lt;img');
    });

    it('lists tooltip rows highest count first, so overlapping lines stay readable', () => {
        const html = tooltipHtml(
            input({
                series: [
                    series(1, 'Fever', [2]),
                    series(2, 'Cough', [9]),
                    series(3, 'Rash', [null]),
                ],
            }),
            0,
        );

        const order = ['Cough', 'Fever', 'Rash'].map((name) =>
            html.indexOf(name),
        );
        expect(order).toEqual([...order].sort((a, b) => a - b));
    });

    it('enables zoom and a toolbar instead of the previous static chart', () => {
        const { options } = buildOptions(input());

        expect(options.chart?.zoom).toMatchObject({ enabled: true, type: 'x' });
        expect(options.chart?.toolbar).toMatchObject({
            show: true,
            tools: expect.objectContaining({
                zoom: true,
                pan: true,
                reset: true,
            }),
        });
    });

    it('gives each series a distinct marker shape so overlapping lines stay distinguishable', () => {
        const many = Array.from({ length: 4 }, (_, i) =>
            series(i + 1, `S${i}`, [1, 2, 3]),
        );
        const { options } = buildOptions(input({ series: many }));
        const shapes = (options.markers as { shape: string[] }).shape;

        expect(shapes).toHaveLength(4);
        expect(new Set(shapes).size).toBeGreaterThan(1);
        shapes.forEach((s) => expect(MARKER_SHAPES).toContain(s));
    });

    it('passes null counts straight through to the series the chart library draws', () => {
        const { series: apexSeries } = buildOptions(
            input({ series: [series(1, 'Fever', [1, null, 2])] }),
        );

        expect(apexSeries[0].data).toEqual([1, null, 2]);
    });
});

describe('click handling: points win over lines', () => {
    // Series 0 runs left to right at y = 100; points 100px apart.
    const points = [
        [
            { x: 0, y: 100 },
            { x: 100, y: 100 },
            { x: 200, y: 100 },
        ],
    ];

    it('selects the nearest point when the click is near a marker', () => {
        expect(resolveClick(points, { x: 104, y: 103 })).toEqual({
            kind: 'point',
            seriesIndex: 0,
            dataPointIndex: 1,
        });
    });

    it('isolates the line when the click is on the line away from any point', () => {
        expect(resolveClick(points, { x: 150, y: 104 })).toEqual({
            kind: 'line',
            seriesIndex: 0,
        });
    });

    it('does nothing for a click far from every line and point', () => {
        expect(
            resolveClick(points, {
                x: 150,
                y: 100 + CLICK_TARGETS.lineDistance + 5,
            }),
        ).toBeNull();
    });

    it('never reports both a point and a line for the same click', () => {
        const result = resolveClick(points, { x: 100, y: 100 });
        expect(result?.kind).toBe('point');
    });

    it('reads marker positions from the rendered chart and reports clicks', () => {
        const el = document.createElement('div');
        el.innerHTML =
            '<div class="apexcharts-series-markers-wrap" data:realIndex="0">' +
            [0, 1, 2]
                .map((j) => `<span class="apexcharts-marker" j="${j}"></span>`)
                .join('') +
            '</div>';
        const markers = [...el.querySelectorAll('.apexcharts-marker')];
        markers.forEach((m, i) => {
            m.getBoundingClientRect = () =>
                ({
                    left: i * 100 - 2,
                    top: 98,
                    width: 4,
                    height: 4,
                }) as DOMRect;
        });

        expect(readSeriesPoints(el)).toEqual([
            [
                { x: 0, y: 100 },
                { x: 100, y: 100 },
                { x: 200, y: 100 },
            ],
        ]);

        const onLine = vi.fn();
        const onPoint = vi.fn();
        attachChartClicks(el, { onLine, onPoint });
        el.dispatchEvent(
            new MouseEvent('click', { clientX: 101, clientY: 100 }),
        );
        el.dispatchEvent(
            new MouseEvent('click', { clientX: 150, clientY: 101 }),
        );

        expect(onPoint).toHaveBeenCalledTimes(1);
        expect(onPoint).toHaveBeenCalledWith(0, 1);
        expect(onLine).toHaveBeenCalledTimes(1);
        expect(onLine).toHaveBeenCalledWith(0);

        // Rendering again replaces the old listener instead of doubling it.
        attachChartClicks(el, { onLine, onPoint });
        el.dispatchEvent(
            new MouseEvent('click', { clientX: 101, clientY: 100 }),
        );
        expect(onPoint).toHaveBeenCalledTimes(2);
    });

    it('keeps a point at its real day index when an earlier day has no marker (null count)', () => {
        // Day 1 (j=1) has a null count, so ApexCharts draws no marker for it.
        // readSeriesPoints must still place day 2's marker at index 2, not
        // slide it down to index 1, or a click on it would open the wrong day.
        const el = document.createElement('div');
        el.innerHTML =
            '<div class="apexcharts-series-markers-wrap" data:realIndex="0">' +
            [0, 2]
                .map((j) => `<span class="apexcharts-marker" j="${j}"></span>`)
                .join('') +
            '</div>';
        const markers = [...el.querySelectorAll('.apexcharts-marker')];
        markers.forEach((m, i) => {
            m.getBoundingClientRect = () =>
                ({
                    left: (i === 0 ? 0 : 200) - 2,
                    top: 98,
                    width: 4,
                    height: 4,
                }) as DOMRect;
        });

        const points = readSeriesPoints(el);
        expect(points[0][0]).toEqual({ x: 0, y: 100 });
        expect(points[0][1]).toBeUndefined();
        expect(points[0][2]).toEqual({ x: 200, y: 100 });

        const onLine = vi.fn();
        const onPoint = vi.fn();
        attachChartClicks(el, { onLine, onPoint });
        el.dispatchEvent(
            new MouseEvent('click', { clientX: 200, clientY: 100 }),
        );
        expect(onPoint).toHaveBeenCalledWith(0, 2);

        // No line segment is drawn across the missing day: a click midway
        // between the two real points must not isolate the line.
        el.dispatchEvent(
            new MouseEvent('click', { clientX: 100, clientY: 100 }),
        );
        expect(onLine).not.toHaveBeenCalled();
    });
});
