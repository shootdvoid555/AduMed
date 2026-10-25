/**
 * Standard look of the dashboard line charts.
 *
 * This file is the single source of truth for how a dashboard line chart
 * looks and behaves visually: fonts, sizes, colours, line width, markers, data
 * labels, grid, axes, tooltip, reference lines, legend classes, responsive
 * rules. The chart component (EpidemicLineChart.vue) only supplies data and
 * handles clicks. To change the look of the chart, change it HERE and nowhere
 * else. A future line chart must call buildOptions() and reuse these
 * constants instead of inventing a new style. The page is light mode only, so
 * there are no dark colours.
 *
 * Third-party: charts are drawn by ApexCharts (community license, free
 * features only). Keep its attribution and do not use pro features.
 */
import type { ApexOptions } from 'apexcharts';

// ─── Look ────────────────────────────────────────────────────────────────

export const CHART = {
    fontFamily: 'inherit', // the page font
    fontSize: '11px',
    fontWeight: 600,
    labelFontSize: '10px',
    axisColor: '#64748b', // slate-500
    gridColor: '#f1f5f9', // slate-100
    gridDash: 4,
    heightDesktop: 280,
    heightSmall: 240,
    lineWidth: 2.5,
    lineWidthIsolated: 3,
    markerSize: 4,
    markerSizeSmall: 3,
    markerStroke: '#ffffff',
    markerStrokeWidth: 2,
} as const;

/** Stable colours: a symptom always gets palette[key % length]. */
export const SYMPTOM_PALETTE = [
    '#ee4444',
    '#f59e0b',
    '#8b5cf6',
    '#0ea5e9',
    '#22c55e',
    '#ec4899',
    '#14b8a6',
    '#a16207',
    '#4f46e5',
    '#84cc16',
    '#ea580c',
    '#0891b2',
] as const;
export const OTHER_COLOR = '#64748b';
/** Key used for the grouped "Other" series. Real symptom keys are positive. */
export const OTHER_KEY = -1;

export const symptomColor = (symptomKey: number): string =>
    symptomKey === OTHER_KEY
        ? OTHER_COLOR
        : SYMPTOM_PALETTE[symptomKey % SYMPTOM_PALETTE.length];

/** Seven-day mean and Outbreak threshold: thin dashed lines drawn as annotations. */
export const REFERENCE_LINES = {
    width: 1,
    dash: 5,
    mean: { color: '#475569', label: 'Seven-day mean' },
    threshold: { color: '#dc2626', label: 'Outbreak threshold' },
    labelFontSize: '10px',
} as const;

// ─── Responsive and density rules ────────────────────────────────────────

export const BREAKPOINTS = { small: 640 } as const;

/** Data labels are shown only while they stay readable. */
export const LABEL_RULES = {
    maxPoints: 14, // hide labels on long ranges (30 days): rely on the tooltip
    maxPointsSmall: 7,
    maxVisibleSeries: 4, // with more lines, labels show only when one is isolated
} as const;

export const TICK_RULES = {
    allTicksUpTo: 14, // one tick per day for 3, 7 and 14 days
    maxTicks: 10, // thinned out for 30 days
    maxTicksSmall: 5,
    rotateAbove: 14,
} as const;

export const Y_AXIS = { targetTicks: 5 } as const;

// ─── Tailwind classes for the parts around the canvas ───────────────────
// Kept here so the wrapper contains no styling decisions.

export const CHART_UI = {
    legendList: 'mt-3 flex flex-wrap items-center gap-x-1 gap-y-1',
    legendItem:
        'inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
    legendItemMuted: 'opacity-40',
    legendDot: 'h-2.5 w-2.5 shrink-0 rounded-full',
    toolbar: 'mb-2 flex min-h-[1.75rem] items-center justify-between gap-2',
    toolbarNote: 'text-xs text-slate-500',
    showAll:
        'rounded-lg border border-slate-200 bg-white px-3 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
    // Same segmented-control look as the dashboard's date-range buttons
    // (AnalyticsFilterBar.vue), reused here for the Top N symptom selector.
    topNGroup: 'flex items-center gap-1.5',
    topNButton:
        'rounded-lg border px-2.5 py-1 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
    topNButtonIdle:
        'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
    topNButtonOn: 'border-slate-900 bg-slate-900 text-white',
    skeleton: 'h-[280px] w-full animate-pulse rounded-md bg-slate-100',
    empty: 'flex h-[280px] flex-col items-center justify-center gap-2 px-4 text-center',
    emptyIcon: 'h-8 w-8 text-slate-300',
    emptyText: 'text-sm font-medium text-slate-500',
} as const;

/**
 * How close (in pixels) a click must be to count. A click near a point selects
 * the point (opens the records); a click near a line, but not near a point,
 * isolates that symptom. Points win, so the two actions never overlap.
 */
export const CLICK_TARGETS = { pointRadius: 10, lineDistance: 8 } as const;

// ─── Building the options ────────────────────────────────────────────────

export type ChartSeries = {
    symptomKey: number;
    label: string;
    color: string;
    /**
     * One value per date. A day with zero cases is `null`, not `0`, so it
     * draws no marker and no line segment into or out of it: zero days no
     * longer flatten the line along the bottom of the chart.
     */
    counts: (number | null)[];
};

/** Distinct, ApexCharts-supported marker shapes cycled across series. */
export const MARKER_SHAPES = ['circle', 'square'] as const;

export type BuildInput = {
    dates: string[];
    /** Only the series that should be drawn (the caller removes hidden ones). */
    series: ChartSeries[];
    isolated: boolean;
    meanLine?: number | null;
    thresholdLine?: number | null;
    isSmall: boolean;
    formatDate: (iso: string) => string;
    /** Called after every render so the caller can attach click handling. */
    onRendered?: (chartElement: HTMLElement) => void;
};

export type BuiltChart = {
    options: ApexOptions;
    series: { name: string; data: (number | null)[] }[];
    yMax: number;
};

/** The DOM element of a rendered chart (ApexCharts exposes it as `el`). */
const chartElement = (ctx: unknown): HTMLElement =>
    (ctx as { el: HTMLElement }).el;

const escapeHtml = (value: string): string =>
    value.replace(
        /[&<>"']/g,
        (c) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            })[c] as string,
    );

/** Whole-number scale starting at 0 that also fits the reference lines. */
export function yScale(values: (number | null)[]): {
    max: number;
    tickAmount: number;
} {
    const real = values.filter((v): v is number => v !== null);
    const top = Math.max(1, Math.ceil(Math.max(0, ...real)));
    if (top <= Y_AXIS.targetTicks) return { max: top, tickAmount: top };
    const step = Math.ceil(top / Y_AXIS.targetTicks);

    return { max: step * Y_AXIS.targetTicks, tickAmount: Y_AXIS.targetTicks };
}

export function showDataLabels(input: BuildInput): boolean {
    const limit = input.isSmall
        ? LABEL_RULES.maxPointsSmall
        : LABEL_RULES.maxPoints;
    if (input.dates.length > limit) return false;

    return (
        input.isolated || input.series.length <= LABEL_RULES.maxVisibleSeries
    );
}

export function tickCount(
    points: number,
    isSmall: boolean,
): number | undefined {
    if (!isSmall && points <= TICK_RULES.allTicksUpTo) return undefined;
    const cap = isSmall ? TICK_RULES.maxTicksSmall : TICK_RULES.maxTicks;

    return points <= cap ? undefined : cap;
}

export function tooltipHtml(input: BuildInput, dataPointIndex: number): string {
    const date = input.dates[dataPointIndex];
    // Overlapping lines with similar counts are easiest to read when the
    // highest counts are listed first instead of in series-rank order.
    const rows = [...input.series]
        .sort(
            (a, b) =>
                (b.counts[dataPointIndex] ?? 0) -
                (a.counts[dataPointIndex] ?? 0),
        )
        .map(
            (s) =>
                `<div style="display:flex;align-items:center;gap:8px;margin-top:4px">` +
                `<span style="width:8px;height:8px;border-radius:9999px;background:${s.color}"></span>` +
                `<span style="flex:1">${escapeHtml(s.label)}</span>` +
                `<strong>${s.counts[dataPointIndex] ?? 0}</strong></div>`,
        )
        .join('');

    return (
        `<div style="padding:8px 10px;font-size:12px;min-width:150px;color:#334155">` +
        `<div style="font-weight:600">${escapeHtml(date ? input.formatDate(date) : '')}</div>` +
        rows +
        `<div style="margin-top:6px;font-size:11px;color:#64748b">Select a point to see the records</div></div>`
    );
}

/**
 * The one place that turns data into ApexCharts options. Everything about the
 * look comes from the constants above.
 */
export function buildOptions(input: BuildInput): BuiltChart {
    const showReference = !input.isolated;
    const mean = showReference ? (input.meanLine ?? null) : null;
    const threshold = showReference ? (input.thresholdLine ?? null) : null;

    const scale = yScale([
        ...input.series.flatMap((s) => s.counts),
        ...(mean !== null ? [mean] : []),
        ...(threshold !== null ? [threshold] : []),
    ]);

    const yAnnotations = [
        mean !== null ? { y: mean, ...REFERENCE_LINES.mean } : null,
        threshold !== null
            ? { y: threshold, ...REFERENCE_LINES.threshold }
            : null,
    ]
        .filter((a): a is NonNullable<typeof a> => a !== null)
        .map((a) => ({
            y: a.y,
            borderColor: a.color,
            strokeDashArray: REFERENCE_LINES.dash,
            borderWidth: REFERENCE_LINES.width,
            label: {
                text: `${a.label} ${Number.isInteger(a.y) ? a.y : a.y.toFixed(1)}`,
                position: 'left' as const,
                textAnchor: 'start' as const,
                offsetX: 4,
                offsetY: -2,
                borderWidth: 0,
                style: {
                    color: a.color,
                    background: 'transparent',
                    fontSize: REFERENCE_LINES.labelFontSize,
                    fontWeight: CHART.fontWeight,
                },
            },
        }));

    const lineWidth = input.isolated
        ? CHART.lineWidthIsolated
        : CHART.lineWidth;
    const ticks = tickCount(input.dates.length, input.isSmall);

    const options: ApexOptions = {
        chart: {
            type: 'line',
            height: input.isSmall ? CHART.heightSmall : CHART.heightDesktop,
            fontFamily: CHART.fontFamily,
            foreColor: CHART.axisColor,
            toolbar: {
                show: true,
                tools: {
                    zoom: true,
                    zoomin: true,
                    zoomout: true,
                    pan: true,
                    reset: true,
                    download: false,
                },
            },
            zoom: { enabled: true, type: 'x' },
            animations: { enabled: false },
            events: {
                mounted: (ctx) => input.onRendered?.(chartElement(ctx)),
                updated: (ctx) => input.onRendered?.(chartElement(ctx)),
            },
        },
        colors: input.series.map((s) => s.color),
        stroke: {
            curve: 'straight', // real daily counts, no smoothing
            width: input.series.map(() => lineWidth),
        },
        markers: {
            size: input.isSmall ? CHART.markerSizeSmall : CHART.markerSize,
            shape: input.series.map(
                (_, i) => MARKER_SHAPES[i % MARKER_SHAPES.length],
            ),
            strokeColors: CHART.markerStroke,
            strokeWidth: CHART.markerStrokeWidth,
            hover: { sizeOffset: 2 },
        },
        dataLabels: {
            enabled: showDataLabels(input),
            offsetY: -8,
            background: { enabled: false },
            style: {
                fontSize: CHART.labelFontSize,
                fontWeight: CHART.fontWeight,
                colors: input.series.map((s) => s.color),
            },
            // Zero counts and a count already shown by an earlier line at the same
            // day are hidden, so labels never stack on top of each other.
            formatter: (value, opts) => {
                const n = Number(value);
                if (!n || !opts) return '';
                for (let i = 0; i < opts.seriesIndex; i++) {
                    if (input.series[i]?.counts[opts.dataPointIndex] === n)
                        return '';
                }

                return String(n);
            },
        },
        xaxis: {
            // One category per day, so the axis covers exactly the selected range.
            categories: input.dates.map(input.formatDate),
            tickAmount: ticks,
            tickPlacement: 'on',
            labels: {
                style: {
                    fontSize: CHART.fontSize,
                    fontWeight: CHART.fontWeight,
                    colors: CHART.axisColor,
                },
                rotate: input.dates.length > TICK_RULES.rotateAbove ? -45 : 0,
                hideOverlappingLabels: true,
            },
            axisBorder: { show: false },
            axisTicks: { show: false },
        },
        yaxis: {
            min: 0,
            max: scale.max,
            tickAmount: scale.tickAmount,
            forceNiceScale: false,
            labels: {
                style: {
                    fontSize: CHART.fontSize,
                    fontWeight: CHART.fontWeight,
                    colors: CHART.axisColor,
                },
                formatter: (v: number) => String(Math.round(v)),
            },
        },
        grid: {
            borderColor: CHART.gridColor,
            strokeDashArray: CHART.gridDash,
            xaxis: { lines: { show: false } },
            yaxis: { lines: { show: true } },
        },
        annotations: { yaxis: yAnnotations },
        tooltip: {
            shared: true,
            intersect: false,
            custom: ({ dataPointIndex }) => tooltipHtml(input, dataPointIndex),
        },
        // The legend is a real, focusable HTML list drawn by the component.
        legend: { show: false },
        states: {
            hover: { filter: { type: 'none' } },
            active: { filter: { type: 'none' } },
        },
    };

    return {
        options,
        series: input.series.map((s) => ({ name: s.label, data: s.counts })),
        yMax: scale.max,
    };
}

// ─── Clicks on points and lines ──────────────────────────────────────────

export type ChartClickHandlers = {
    /** A click on a line (not near a point): isolate that series. */
    onLine: (seriesIndex: number) => void;
    /** A click on a data point: open the records for that day and series. */
    onPoint: (seriesIndex: number, dataPointIndex: number) => void;
};

type Point = { x: number; y: number };

const distance = (a: Point, b: Point) => Math.hypot(a.x - b.x, a.y - b.y);

function distanceToSegment(p: Point, a: Point, b: Point): number {
    const dx = b.x - a.x;
    const dy = b.y - a.y;
    const lengthSquared = dx * dx + dy * dy;
    if (lengthSquared === 0) return distance(p, a);
    const t = Math.max(
        0,
        Math.min(1, ((p.x - a.x) * dx + (p.y - a.y) * dy) / lengthSquared),
    );

    return distance(p, { x: a.x + t * dx, y: a.y + t * dy });
}

/**
 * Screen positions of every marker, grouped by series index and indexed by
 * day (not by render order): a `null` count draws no marker, so the day
 * index must come from ApexCharts' own `j`/`rel` attribute. Indexing by
 * render order instead would shift every later day onto the wrong marker
 * as soon as one day in between has no data.
 */
export function readSeriesPoints(chartElement: HTMLElement): Point[][] {
    const series: Point[][] = [];

    chartElement
        .querySelectorAll('.apexcharts-series-markers-wrap')
        .forEach((group) => {
            const index = Number(group.getAttribute('data:realIndex'));
            if (!Number.isFinite(index)) return;
            const points: Point[] = [];
            group.querySelectorAll('.apexcharts-marker').forEach((m) => {
                const j = Number(m.getAttribute('j') ?? m.getAttribute('rel'));
                if (!Number.isFinite(j)) return;
                const r = m.getBoundingClientRect();
                points[j] = {
                    x: r.left + r.width / 2,
                    y: r.top + r.height / 2,
                };
            });
            series[index] = points;
        });

    return series;
}

/**
 * Decides what a click at (x, y) means, from the marker positions:
 * a point if one is within CLICK_TARGETS.pointRadius, else a line if one is
 * within CLICK_TARGETS.lineDistance, else nothing.
 */
export function resolveClick(
    points: Point[][],
    at: Point,
):
    | { kind: 'point'; seriesIndex: number; dataPointIndex: number }
    | { kind: 'line'; seriesIndex: number }
    | null {
    let bestPoint: {
        seriesIndex: number;
        dataPointIndex: number;
        d: number;
    } | null = null;
    let bestLine: { seriesIndex: number; d: number } | null = null;

    points.forEach((list, seriesIndex) => {
        if (!list) return;
        list.forEach((pt, dataPointIndex) => {
            const d = distance(at, pt);
            if (
                d <= CLICK_TARGETS.pointRadius &&
                (!bestPoint || d < bestPoint.d)
            ) {
                bestPoint = { seriesIndex, dataPointIndex, d };
            }
        });
        for (let i = 1; i < list.length; i++) {
            // A null count leaves a hole in the sparse array (no marker was
            // drawn there), and the line itself has no segment across it, so
            // there is nothing to hit-test between two non-adjacent points.
            const a = list[i - 1];
            const b = list[i];
            if (!a || !b) continue;
            const d = distanceToSegment(at, a, b);
            if (
                d <= CLICK_TARGETS.lineDistance &&
                (!bestLine || d < bestLine.d)
            ) {
                bestLine = { seriesIndex, d };
            }
        }
    });

    if (bestPoint) {
        const b = bestPoint as { seriesIndex: number; dataPointIndex: number };

        return {
            kind: 'point',
            seriesIndex: b.seriesIndex,
            dataPointIndex: b.dataPointIndex,
        };
    }
    if (bestLine)
        return {
            kind: 'line',
            seriesIndex: (bestLine as { seriesIndex: number }).seriesIndex,
        };

    return null;
}

type ListenerHost = HTMLElement & {
    __epidemicClick?: (e: MouseEvent) => void;
    __epidemicMove?: (e: MouseEvent) => void;
};

/**
 * One click listener on the chart (no overlay elements, so ApexCharts' own
 * hover and tooltip are untouched). Replaces any listener from a previous render.
 */
export function attachChartClicks(
    chartElement: HTMLElement,
    handlers: ChartClickHandlers,
): void {
    const host = chartElement as ListenerHost;
    if (host.__epidemicClick)
        host.removeEventListener('click', host.__epidemicClick);
    if (host.__epidemicMove)
        host.removeEventListener('mousemove', host.__epidemicMove);

    host.__epidemicClick = (event: MouseEvent) => {
        const hit = resolveClick(readSeriesPoints(host), {
            x: event.clientX,
            y: event.clientY,
        });
        if (!hit) return;
        if (hit.kind === 'point')
            handlers.onPoint(hit.seriesIndex, hit.dataPointIndex);
        else handlers.onLine(hit.seriesIndex);
    };
    // A pointer cursor wherever a click would do something.
    host.__epidemicMove = (event: MouseEvent) => {
        host.style.cursor = resolveClick(readSeriesPoints(host), {
            x: event.clientX,
            y: event.clientY,
        })
            ? 'pointer'
            : '';
    };

    host.addEventListener('click', host.__epidemicClick);
    host.addEventListener('mousemove', host.__epidemicMove);
}
