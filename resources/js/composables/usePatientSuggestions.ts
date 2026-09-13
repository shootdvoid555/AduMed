import type { PatientSuggestion } from '@/types/clinical';
import { ref } from 'vue';

/**
 * Typeahead over the shared clinical patient roster (students + employees).
 * Shared by Clinical Triage and Odontogram, which both look patients up
 * through the same `clinical.patient.*` endpoints.
 */
export function usePatientSuggestions() {
    const patientSuggestions = ref<PatientSuggestion[]>([]);
    const isSuggestingPatients = ref<boolean>(false);

    let patientSuggestTimer: ReturnType<typeof setTimeout> | null = null;
    let patientSuggestAbort: AbortController | null = null;

    // Suggest patients as the user types (name or student / employee number)
    const suggestPatients = async (q: string): Promise<void> => {
        if (patientSuggestTimer) {
            clearTimeout(patientSuggestTimer);
        }

        if (!q.trim()) {
            patientSuggestions.value = [];
            return;
        }

        patientSuggestTimer = setTimeout(async () => {
            if (patientSuggestAbort) patientSuggestAbort.abort();
            patientSuggestAbort = new AbortController();
            isSuggestingPatients.value = true;
            try {
                const response = await fetch(
                    route('clinical.patient.suggest', { q }),
                    {
                        signal: patientSuggestAbort.signal,
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    },
                );

                if (response.ok) {
                    patientSuggestions.value = await response.json();
                }
            } catch (error: any) {
                if (error?.name !== 'AbortError') {
                    console.error('Error suggesting patients:', error);
                    patientSuggestions.value = [];
                }
            } finally {
                isSuggestingPatients.value = false;
            }
        }, 300);
    };

    const clearSuggestions = (): void => {
        patientSuggestions.value = [];
    };

    return {
        patientSuggestions,
        isSuggestingPatients,
        suggestPatients,
        clearSuggestions,
    };
}
