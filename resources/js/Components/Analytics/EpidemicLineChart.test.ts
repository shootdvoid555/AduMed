import EpidemicLineChart from '@/Components/Analytics/EpidemicLineChart.vue';
import wrapperSource from '@/Components/Analytics/EpidemicLineChart.vue?raw';
import {
    buildOptions,
    OTHER_COLOR,
    OTHER_KEY,
    symptomColor,
    type ChartSeries,
} from '@/Components/Analytics/chartOptions';
import { flushPromises, mount } from '@vue/test-utils';
import type { ApexOptions } from 'apexcharts';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

// ApexCharts is replaced by a stub that records what it was given, so these
// tests check the wrapper's behaviour, not the library.
const received: { options: ApexOptions | null; series: { name: string }[] } = {
    options: null,
    series: [],
};
vi.mock('vue3-apexcharts', () => ({
    // Vue's async loader unwraps ES modules by this marker.
    __esModule: true,
    default: defineComponent({
        props: {
            options: Object,
            series: Array,
            type: String,
            width: String,
            height: [String, Number],
        },
        setup(props) {
            return () => {
                received.options = props.options as ApexOptions;
                received.series = props.series as { name: string }[];
                return h('div', { 'data-apex-stub': '' });
            };
        },
    }),
}));

const dates = ['2026-10-13', '2026-10-14', '2026-10-15'];
const mk = (key: number, label: string, counts: number[]): ChartSeries => ({
    symptomKey: key,
    label,
    color: key === OTHER_KEY ? OTHER_COLOR : symptomColor(key),
    counts,
});
const baseSeries = [
    mk(1, 'Fever', [1, 4, 2]),
    mk(2, 'Cough', [0, 1, 7]),
    mk(OTHER_KEY, 'Other', [1, 0, 1]),
];

async function mountChart(props: Record<string, unknown> = {}) {
    const wrapper = mount(EpidemicLineChart, {
        props: {
            dates,
            series: baseSeries,
            meanLine: 2.5,
            thresholdLine: 9,
            isolatedSymptomKey: null,
            emptyText: 'No completed consultations in this window.',
            ...props,
        },
        attachTo: document.body,
    });
    await flushPromises();

    return wrapper;
}

const legend = (w: Awaited<ReturnType<typeof mountChart>>) =>
    w.findAll('[data-legend-item]');

describe('EpidemicLineChart: isolate and restore', () => {
    it('shows one legend button per symptom with the symptom colour', async () => {
        const w = await mountChart();

        expect(legend(w).map((b) => b.text())).toEqual([
            'Fever',
            'Cough',
            'Other',
        ]);
        expect(received.series.map((s) => s.name)).toEqual([
            'Fever',
            'Cough',
            'Other',
        ]);
        expect(w.find('[data-show-all]').exists()).toBe(false);
    });

    it('a legend click asks to isolate that symptom', async () => {
        const w = await mountChart();

        await legend(w)[1].trigger('click');

        expect(w.emitted('isolate')).toEqual([[2]]);
    });

    it('draws only the isolated symptom, mutes the rest and shows Show all', async () => {
        const w = await mountChart({ isolatedSymptomKey: 2 });

        expect(received.series.map((s) => s.name)).toEqual(['Cough']);
        const buttons = legend(w);
        expect(buttons.map((b) => b.attributes('aria-pressed'))).toEqual([
            'false',
            'true',
            'false',
        ]);
        expect(buttons[0].classes()).toContain('opacity-40');
        expect(buttons[1].classes()).not.toContain('opacity-40');
        expect(w.find('[data-show-all]').exists()).toBe(true);
    });

    it('a second click on the isolated item restores all', async () => {
        const w = await mountChart({ isolatedSymptomKey: 2 });

        await legend(w)[1].trigger('click');

        expect(w.emitted('isolate')).toEqual([[null]]);
    });

    it('the Show all button restores all', async () => {
        const w = await mountChart({ isolatedSymptomKey: 2 });

        await w.find('[data-show-all]').trigger('click');

        expect(w.emitted('isolate')).toEqual([[null]]);
    });

    it('Escape restores all, but only while a symptom is isolated', async () => {
        const free = await mountChart();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(free.emitted('isolate')).toBeUndefined();
        free.unmount();

        const w = await mountChart({ isolatedSymptomKey: 1 });
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(w.emitted('isolate')).toEqual([[null]]);
    });

    it('legend items are real buttons, so Enter and Space work', async () => {
        const w = await mountChart();

        expect(legend(w).every((b) => b.element.tagName === 'BUTTON')).toBe(
            true,
        );
        expect(legend(w).every((b) => b.attributes('type') === 'button')).toBe(
            true,
        );
    });

    it('works on the grouped Other series too', async () => {
        const w = await mountChart();
        await legend(w)[2].trigger('click');
        expect(w.emitted('isolate')).toEqual([[OTHER_KEY]]);

        await w.setProps({ isolatedSymptomKey: OTHER_KEY });
        expect(received.series.map((s) => s.name)).toEqual(['Other']);
    });

    it('ignores an isolation that is not in the data', async () => {
        const w = await mountChart({ isolatedSymptomKey: 999 });

        expect(received.series).toHaveLength(3);
        expect(w.find('[data-show-all]').exists()).toBe(false);
    });

    it('announces the change to screen readers', async () => {
        const w = await mountChart();

        await w.setProps({ isolatedSymptomKey: 1 });
        expect(w.find('[role=status]').text()).toBe(
            'Showing only Fever. Select again to show all.',
        );

        await w.setProps({ isolatedSymptomKey: null });
        expect(w.find('[role=status]').text()).toBe('Showing all symptoms.');
    });
});

describe('EpidemicLineChart: reference lines and scale', () => {
    it('hides the mean and threshold while isolated and rescales the y axis', async () => {
        await mountChart();
        const all = received.options;
        expect(all?.annotations?.yaxis).toHaveLength(2);
        expect((all?.yaxis as { max: number }).max).toBeGreaterThanOrEqual(9);

        await mountChart({ isolatedSymptomKey: 1 });
        const one = received.options;
        expect(one?.annotations?.yaxis).toHaveLength(0);
        expect((one?.yaxis as { max: number }).max).toBe(4);
    });
});

describe('EpidemicLineChart: states', () => {
    it('shows the empty message when there is no data', async () => {
        const w = await mountChart({
            series: [mk(1, 'Fever', [0, 0, 0])],
            emptyText:
                'No completed consultations in this window. Last consultation recorded Oct 10.',
        });

        expect(w.text()).toContain('No completed consultations in this window');
        expect(w.find('[data-legend-item]').exists()).toBe(false);
    });

    it('shows a loading skeleton instead of the chart while loading', async () => {
        const w = await mountChart({ loading: true });

        expect(w.find('[aria-label="Loading chart"]').exists()).toBe(true);
        expect(w.find('[data-legend-item]').exists()).toBe(false);
    });
});

describe('EpidemicLineChart: clicks on the chart', () => {
    function fakeChart() {
        const el = document.createElement('div');
        el.innerHTML =
            '<div class="apexcharts-series-markers-wrap" data:realIndex="0">' +
            [0, 1, 2]
                .map((j) => `<span class="apexcharts-marker" j="${j}"></span>`)
                .join('') +
            '</div>';
        [...el.querySelectorAll('.apexcharts-marker')].forEach((m, i) => {
            m.getBoundingClientRect = () =>
                ({
                    left: i * 100 - 2,
                    top: 98,
                    width: 4,
                    height: 4,
                }) as DOMRect;
        });

        return el;
    }

    it('a click on a point opens the records for that day and symptom, not an isolation', async () => {
        const w = await mountChart();
        const el = fakeChart();
        (
            received.options?.chart?.events as { mounted: (c: unknown) => void }
        ).mounted({ el });

        el.dispatchEvent(
            new MouseEvent('click', { clientX: 100, clientY: 100 }),
        );

        expect(w.emitted('point-select')).toEqual([
            [{ date: '2026-10-14', symptomKey: 1 }],
        ]);
        expect(w.emitted('isolate')).toBeUndefined();
    });

    it('a click on the line between points isolates, and does not open the records', async () => {
        const w = await mountChart();
        const el = fakeChart();
        (
            received.options?.chart?.events as { mounted: (c: unknown) => void }
        ).mounted({ el });

        el.dispatchEvent(
            new MouseEvent('click', { clientX: 50, clientY: 101 }),
        );

        expect(w.emitted('isolate')).toEqual([[1]]);
        expect(w.emitted('point-select')).toBeUndefined();
    });
});

describe('EpidemicLineChart: shared options', () => {
    it('gets every option from chartOptions.buildOptions', async () => {
        await mountChart();
        const expected = buildOptions({
            dates,
            series: baseSeries,
            isolated: false,
            meanLine: 2.5,
            thresholdLine: 9,
            isSmall: false,
            formatDate: () => '',
        });

        expect(received.options?.colors).toEqual(expected.options.colors);
        expect(received.options?.stroke).toEqual(expected.options.stroke);
        expect(received.options?.grid).toEqual(expected.options.grid);
        // Formatter functions never compare equal, so compare the serialised settings.
        expect(JSON.stringify(received.options?.yaxis)).toBe(
            JSON.stringify(expected.options.yaxis),
        );
    });

    it('contains no chart styling of its own', () => {
        // Design belongs in chartOptions.ts. The wrapper must not define colours,
        // fonts, strokes, grid or axis settings itself.
        expect(wrapperSource).not.toMatch(
            /fontFamily|strokeDashArray|borderColor|#[0-9a-f]{6}/i,
        );
        expect(wrapperSource).not.toMatch(
            /stroke\s*:|grid\s*:|xaxis\s*:|yaxis\s*:|dataLabels\s*:/,
        );
        expect(wrapperSource).toContain(
            "from '@/Components/Analytics/chartOptions'",
        );
    });
});
