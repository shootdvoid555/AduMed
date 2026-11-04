// Maps the ?status= value a dashboard card links with onto the exact label
// the Items Record status filter already uses. Unknown values fall back to
// 'All' so a stale or hand-edited link never hides items.
const PRESETS: Record<string, string> = {
    critical: 'Critical',
    critical_or_out: 'Critical or Out of Stock',
    low_stock: 'Low Stock',
    out_of_stock: 'Out of Stock',
    in_or_low: 'In Stock or Low Stock',
};

export function statusFromQuery(search: string): string {
    const value = new URLSearchParams(search).get('status');

    return value !== null && Object.hasOwn(PRESETS, value)
        ? PRESETS[value]
        : 'All';
}
