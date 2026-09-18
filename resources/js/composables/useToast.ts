import { ref } from 'vue';

// Shared, app-wide toast feedback. Use this for any create/edit/delete/status-change
// action: call success()/error() from a mutation's onSuccess/onError (or try/catch).
// State lives at module scope so every import shares the same instance and a single
// <ToastContainer /> (mounted once in app.ts) renders it everywhere.

export type ToastItem = {
    id: string;
    type: 'success' | 'error' | 'warning' | 'info';
    message: string;
    duration?: number;
};

const toasts = ref<ToastItem[]>([]);

let toastId = 0;

const addToast = (
    type: ToastItem['type'],
    message: string,
    duration: number = 4000,
) => {
    const id = `toast-${++toastId}`;
    toasts.value.push({ id, type, message, duration });
    return id;
};

const removeToast = (id: string) => {
    toasts.value = toasts.value.filter((t) => t.id !== id);
};

const success = (message: string, duration?: number) =>
    addToast('success', message, duration);
const error = (message: string, duration?: number) =>
    addToast('error', message, duration);
const warning = (message: string, duration?: number) =>
    addToast('warning', message, duration);
const info = (message: string, duration?: number) =>
    addToast('info', message, duration);

export function useToast() {
    return { success, error, warning, info };
}

export { removeToast, toasts };
