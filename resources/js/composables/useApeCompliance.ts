import axios from 'axios';
import { reactive, ref } from 'vue';
import { checkFile, type FileRule } from '@/fileValidation';

export type UploadProgress = { loaded: number; total: number };

// Mirrors the server rule in ApeComplianceController / ClinicStaff ApeComplianceController (max:10240 KB).
const APE_DOCUMENT_RULE: FileRule = {
    extensions: ['pdf', 'jpg', 'jpeg', 'png'],
    maxBytes: 10 * 1024 * 1024,
};

/**
 * Fetch helpers shared by the clinic-staff and patient sides of APE
 * Compliance. Mirrors the fetch()+CSRF-header pattern used throughout
 * useClinicalTriage.ts rather than introducing axios into a page that
 * doesn't otherwise need it, except for uploadFile(), which needs axios's
 * onUploadProgress to report per-file byte counts (fetch has no equivalent).
 */
export function useApeCompliance() {
    const isSubmitting = ref(false);
    const error = ref<string | null>(null);
    const uploadProgress = reactive<Record<number, UploadProgress>>({});
    const uploadControllers = new Map<number, AbortController>();

    const getCsrfToken = (): string =>
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? '';

    const jsonHeaders = (): Record<string, string> => ({
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': getCsrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
    });

    async function request<T>(
        url: string,
        options: RequestInit = {},
    ): Promise<T | null> {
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
        request<T>(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

    const postJson = <T>(url: string, payload: Record<string, unknown> = {}) =>
        request<T>(url, {
            method: 'POST',
            headers: jsonHeaders(),
            body: JSON.stringify(payload),
        });

    const patchJson = <T>(url: string, payload: Record<string, unknown> = {}) =>
        request<T>(url, {
            method: 'PATCH',
            headers: jsonHeaders(),
            body: JSON.stringify(payload),
        });

    const deleteJson = <T>(url: string) =>
        request<T>(url, { method: 'DELETE', headers: jsonHeaders() });

    /**
     * Tracked per required-test id so concurrent uploads to different lab
     * tests each get their own progress and can be cancelled independently.
     */
    const uploadFile = async <T>(
        url: string,
        file: File,
        requiredTestId: number,
    ): Promise<T | null> => {
        const check = checkFile(file, APE_DOCUMENT_RULE);
        if (!check.ok) {
            error.value = check.message;
            return null;
        }

        isSubmitting.value = true;
        error.value = null;
        uploadProgress[requiredTestId] = { loaded: 0, total: file.size };

        const controller = new AbortController();
        uploadControllers.set(requiredTestId, controller);

        const formData = new FormData();
        formData.append('file', file);

        try {
            const response = await axios.post<T>(url, formData, {
                signal: controller.signal,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                onUploadProgress: (event) => {
                    uploadProgress[requiredTestId] = {
                        loaded: event.loaded,
                        total: event.total ?? file.size,
                    };
                },
            });

            return response.data;
        } catch (err: any) {
            if (!axios.isCancel(err)) {
                error.value =
                    err?.response?.status === 413
                        ? 'File is too large. Maximum size is 10.0 MB.'
                        : (err?.response?.data?.message ??
                          'Upload failed. Please try again.');
            }
            return null;
        } finally {
            delete uploadProgress[requiredTestId];
            uploadControllers.delete(requiredTestId);
            isSubmitting.value = false;
        }
    };

    const cancelUpload = (requiredTestId: number) => {
        uploadControllers.get(requiredTestId)?.abort();
    };

    return {
        isSubmitting,
        error,
        uploadProgress,
        getJson,
        postJson,
        patchJson,
        deleteJson,
        uploadFile,
        cancelUpload,
    };
}
