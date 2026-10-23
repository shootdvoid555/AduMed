import { ref } from 'vue';
import type { CatalogSymptom } from '@/types/clinical';

/**
 * Shared symptom-catalog search/create, used both by the triage symptom
 * selector and the System Settings symptom management section. `searchUrl`
 * lets callers point at either the triage-side or settings-side endpoint —
 * same shape, different authorization.
 */
export function useSymptomCatalog(searchUrl: string, createUrl: string) {
    const results = ref<CatalogSymptom[]>([]);
    const isSearching = ref(false);
    const isCreating = ref(false);
    const createError = ref('');

    const getCsrfToken = (): string =>
        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    const jsonHeaders = (): Record<string, string> => ({
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': getCsrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
    });

    let searchTimer: ReturnType<typeof setTimeout> | null = null;
    let searchAbort: AbortController | null = null;

    const search = (bodyRegionId: number | null, query: string): void => {
        if (searchTimer) clearTimeout(searchTimer);

        searchTimer = setTimeout(async () => {
            if (searchAbort) searchAbort.abort();
            searchAbort = new AbortController();
            isSearching.value = true;
            try {
                const params = new URLSearchParams();
                if (bodyRegionId !== null) params.set('body_region_id', String(bodyRegionId));
                if (query.trim()) params.set('q', query.trim());

                const response = await fetch(`${searchUrl}?${params.toString()}`, {
                    signal: searchAbort.signal,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });

                results.value = response.ok ? await response.json() : [];
            } catch (error: any) {
                if (error?.name !== 'AbortError') {
                    console.error('Error searching symptoms:', error);
                    results.value = [];
                }
            } finally {
                isSearching.value = false;
            }
        }, 250);
    };

    const createSymptom = async (payload: {
        name: string;
        is_systemic: boolean;
        body_region_ids: number[];
    }): Promise<CatalogSymptom | null> => {
        isCreating.value = true;
        createError.value = '';

        try {
            const response = await fetch(createUrl, {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            const data = await response.json();

            if (!response.ok) {
                const firstError = data.errors ? Object.values(data.errors)[0] : null;
                createError.value = (Array.isArray(firstError) ? firstError[0] : null)
                    ?? data.message
                    ?? 'Failed to create symptom.';
                return null;
            }

            return data as CatalogSymptom;
        } catch (error) {
            console.error('Error creating symptom:', error);
            createError.value = 'Failed to create symptom.';
            return null;
        } finally {
            isCreating.value = false;
        }
    };

    return {
        results,
        isSearching,
        isCreating,
        createError,
        search,
        createSymptom,
        jsonHeaders,
    };
}
