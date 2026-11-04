export const HISTORY_PAGE_SIZE = 10;

export function pageCountFor(total: number, pageSize = HISTORY_PAGE_SIZE) {
    return Math.max(1, Math.ceil(total / pageSize));
}

export function paginate<T>(
    rows: T[],
    page: number,
    pageSize = HISTORY_PAGE_SIZE,
): T[] {
    const start = (Math.max(1, page) - 1) * pageSize;
    return rows.slice(start, start + pageSize);
}
