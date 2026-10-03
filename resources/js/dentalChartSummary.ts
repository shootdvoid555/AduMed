import { teeth, type SurfaceState, type ToothCategory } from '@/composables/useOdontogram';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';

/**
 * A dental record has no "service performed" or "teeth involved" column of
 * its own — both only exist as the categories saved on each tooth's surfaces
 * in `dental_chart`. This is the one place that's derived from the chart, so
 * the patient-history card preview, the Odontogram history modal, and the
 * Clinical Triage history detail view can't disagree with each other.
 */
export interface DentalChartSummary {
    /** Categories with at least one marked tooth, in a stable display order. */
    servicesPerformed: ToothCategory[];
    /** Tooth numbers carrying each category, ascending. */
    teethByCategory: Record<ToothCategory, number[]>;
}

const CATEGORY_ORDER: ToothCategory[] = ['Cleaning', 'Pasta'];

export function summarizeDentalChart(chart: Record<number, SurfaceState> | null | undefined): DentalChartSummary {
    const teethByCategory: Record<ToothCategory, number[]> = { Cleaning: [], Pasta: [] };

    if (chart) {
        Object.entries(chart).forEach(([toothNumber, surfaceState]) => {
            const categoriesOnTooth = new Set(
                Object.values(surfaceState ?? {}).filter((value): value is ToothCategory => value !== null),
            );
            categoriesOnTooth.forEach((category) => teethByCategory[category].push(Number(toothNumber)));
        });

        CATEGORY_ORDER.forEach((category) => teethByCategory[category].sort((a, b) => a - b));
    }

    return {
        servicesPerformed: CATEGORY_ORDER.filter((category) => teethByCategory[category].length > 0),
        teethByCategory,
    };
}

const toothLabel = (number: number): string => teeth.find((tooth) => tooth.number === number)?.label ?? String(number);

/**
 * "All teeth" when every tooth carries the category, the specific teeth when
 * only some do, or "None" when the category wasn't used on this visit.
 * Concise by design — Cleaning covers all 32 teeth by default, and spelling
 * every tooth out would bury the one thing worth reading.
 */
export function teethSummaryLabel(category: ToothCategory, teethByCategory: Record<ToothCategory, number[]>): string {
    const numbers = teethByCategory[category];
    if (numbers.length === 0) return 'None';
    if (numbers.length === teeth.length) return 'All teeth';
    return numbers.map((number) => `${toothLabel(number)} (${number})`).join(', ');
}

/** "Cleaning + Pasta" style label for a visit's title; falls back when the chart has no recognizable category. */
export function servicesPerformedLabel(servicesPerformed: ToothCategory[], fallback: string): string {
    return servicesPerformed.length > 0 ? servicesPerformed.map(appointmentTypeLabel).join(' + ') : fallback;
}

/** One-line teeth summary for compact UI: a single category's label alone, or each category called out when more than one was used. */
export function compactTeethSummaryLine(summary: DentalChartSummary): string {
    if (summary.servicesPerformed.length === 0) return 'No teeth recorded';
    if (summary.servicesPerformed.length === 1) {
        return teethSummaryLabel(summary.servicesPerformed[0], summary.teethByCategory);
    }
    return summary.servicesPerformed
        .map((category) => `${appointmentTypeLabel(category)}: ${teethSummaryLabel(category, summary.teethByCategory)}`)
        .join(' · ');
}
