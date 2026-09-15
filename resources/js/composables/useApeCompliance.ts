import { ref } from 'vue';

/**
 * Fetch helpers shared by the clinic-staff and patient sides of APE
 * Compliance. Mirrors the fetch()+CSRF-header pattern used throughout
 * useClinicalTriage.ts rather than introducing axios into a page that
 * doesn't otherwise need it.
 */
export function useApeCompliance() {
    const isSubmitting = ref(false);
    const error = ref<string | null>(null);

    const getCsrfToken = (): string =>
        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    const jsonHeaders = (): Record<string, string> => ({
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': getCsrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
    });

    async function request<T>(url: string, options: RequestInit = {}): Promise<T | null> {
        isSubmitting.value = true;
        error.value = null;

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                ...options,
            });

            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                error.value = data.message || 'Something went wrong.';
                return null;
            }

            return (await response.json()) as T;
        } catch {
            error.value = 'Network error. Please try again.';
            return null;
        } finally {
            isSubmitting.value = false;
        }
    }

    const getJson = <T>(url: string) =>
        request<T>(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });

    const postJson = <T>(url: string, payload: Record<string, unknown> = {}) =>
        request<T>(url, { method: 'POST', headers: jsonHeaders(), body: JSON.stringify(payload) });

    const patchJson = <T>(url: string, payload: Record<string, unknown> = {}) =>
        request<T>(url, { method: 'PATCH', headers: jsonHeaders(), body: JSON.stringify(payload) });

    const uploadFile = <T>(url: string, file: File) => {
        const formData = new FormData();
        formData.append('file', file);

        return request<T>(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: formData,
        });
    };

    return { isSubmitting, error, getJson, postJson, patchJson, uploadFile };
}
