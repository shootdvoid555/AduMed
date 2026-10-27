export function formatReportDate(value: string): string {
    const [y, m, d] = value.slice(0, 10).split('-').map(Number);
    return new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric' }).format(new Date(y, m - 1, d));
}

export function formatReportRange(start?: string, end?: string): string | undefined {
    return start && end ? `${formatReportDate(start)} to ${formatReportDate(end)}` : undefined;
}
