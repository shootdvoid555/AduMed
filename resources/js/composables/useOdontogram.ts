import { ref, computed, reactive, watch } from 'vue';
import type { PatientSearchResult, PatientSuggestion } from '@/types/clinical';
import { usePatientSuggestions } from '@/composables/usePatientSuggestions';
import { appointmentTypeLabel } from '@/appointmentTypeLabels';

export type ToothCategory = 'Cleaning' | 'Pasta';
export type ToothSurface = 'top' | 'left' | 'right' | 'front' | 'back';
export type SurfaceState = Record<ToothSurface, ToothCategory | null>;
export type ToothShape = 'incisor' | 'canine' | 'premolar' | 'molar';
export type ToothDefinition = { number: number; label: string; shape: ToothShape };

/** FDI numbering: the last digit of the tooth number is its position (1-8) in the quadrant. */
function shapeForPosition(toothNumber: number): ToothShape {
    const position = toothNumber % 10;
    if (position <= 2) return 'incisor';
    if (position === 3) return 'canine';
    if (position <= 5) return 'premolar';
    return 'molar';
}

/**
 * One crown-and-root silhouette per tooth type, sized within a 70x95 viewBox.
 * Each shares the same curve family (proportions only differ) so they read as
 * a consistent set rather than mismatched clip-art.
 */
export const toothPaths: Record<ToothShape, string> = {
    // Sharp single point, narrowest crown.
    canine:
        'M35 1 C26 1 20 10 19 21 C18 33 22 44 25 54 C27 63 28 80 30 89 C32 91 38 91 40 89 C42 80 43 63 45 54 C48 44 52 33 51 21 C50 10 44 1 35 1 Z',
    // Flat cutting edge instead of a curved crown.
    incisor:
        'M24 14 L46 14 C50 14 52 21 50 29 C49 39 46 47 43 55 C41 63 40 80 40 89 C38 91 32 91 30 89 C30 80 29 63 27 55 C24 47 21 39 20 29 C18 21 20 14 24 14 Z',
    // Medium rounded dome, between incisor and molar.
    premolar:
        'M35 8 C24 8 15 18 15 30 C15 40 19 48 23 56 C25 64 27 80 30 89 C32 91 38 91 40 89 C43 80 45 64 47 56 C51 48 55 40 55 30 C55 18 46 8 35 8 Z',
    // Widest, bulkiest crown with a broad flattened dome.
    molar:
        'M35 12 C18 12 8 22 8 34 C8 43 13 50 18 58 C21 66 24 80 29 89 C32 91 38 91 41 89 C46 80 49 66 52 58 C57 50 62 43 62 34 C62 22 52 12 35 12 Z',
};

export const categories: ToothCategory[] = ['Cleaning', 'Pasta'];
export const surfaces: ToothSurface[] = ['top', 'left', 'right', 'front', 'back'];

const toothLabels: Array<[number, string]> = [
    [18, 'UR8'], [17, 'UR7'], [16, 'UR6'], [15, 'UR5'], [14, 'UR4'], [13, 'UR3'], [12, 'UR2'], [11, 'UR1'],
    [21, 'UL1'], [22, 'UL2'], [23, 'UL3'], [24, 'UL4'], [25, 'UL5'], [26, 'UL6'], [27, 'UL7'], [28, 'UL8'],
    [48, 'LR8'], [47, 'LR7'], [46, 'LR6'], [45, 'LR5'], [44, 'LR4'], [43, 'LR3'], [42, 'LR2'], [41, 'LR1'],
    [31, 'LL1'], [32, 'LL2'], [33, 'LL3'], [34, 'LL4'], [35, 'LL5'], [36, 'LL6'], [37, 'LL7'], [38, 'LL8'],
];

export const teeth: ToothDefinition[] = toothLabels.map(([number, label]) => ({
    number,
    label,
    shape: shapeForPosition(number),
}));

const toothNumbers = teeth.map((tooth) => tooth.number);

// Cleaning is a whole-mouth service, so a fresh chart (or an explicit reset)
// starts every tooth already marked Cleaning on every surface. This is a real
// entry in `odontogram`, not just a rendering hint, so it already satisfies
// "at least one surface marked" without the user touching anything. Staff can
// deselect individual teeth/surfaces (click toggles a Cleaning surface back to
// null — see assignSurface), or switch to Pasta and mark the one tooth that
// needs a filling, which overwrites the Cleaning default on that tooth only.
function cleaningDefaultSurfaceState(): SurfaceState {
    return { top: 'Cleaning', left: 'Cleaning', right: 'Cleaning', front: 'Cleaning', back: 'Cleaning' };
}

/** Pasta is a single-tooth service, so it has no default selection — the user must pick one. */
function emptySurfaceState(): SurfaceState {
    return { top: null, left: null, right: null, front: null, back: null };
}

/** Each service has its own default chart state; switching services must not carry the other's over. */
function defaultStateForCategory(category: ToothCategory): SurfaceState {
    return category === 'Cleaning' ? cleaningDefaultSurfaceState() : emptySurfaceState();
}

function defaultChart(): Record<number, SurfaceState> {
    return Object.fromEntries(toothNumbers.map((number) => [number, cleaningDefaultSurfaceState()]));
}

export function useOdontogram() {
    // Search & Patient State
    const searchQuery = ref<string>('');
    const isLoadingSearch = ref<boolean>(false);
    const currentPatient = ref<PatientSearchResult | null>(null);
    const searchError = ref<string>('');

    // Patient Typeahead State
    const { patientSuggestions, isSuggestingPatients, suggestPatients, clearSuggestions } =
        usePatientSuggestions();

    // Chart State
    const odontogram = reactive<Record<number, SurfaceState>>(defaultChart());
    const selectedCategory = ref<ToothCategory>('Cleaning');
    const assignmentMessage = ref<string>('');
    const lastSavedAt = ref<string | null>(null);
    const remarks = ref<string>('');

    const isSubmitting = ref<boolean>(false);
    const submitError = ref<string>('');
    const submitSuccess = ref<boolean>(false);

    // Approved appointment (if any) being fulfilled by this chart — set when arriving
    // from the Provider Schedule page, sent along on submit so the backend can mark it completed.
    const incomingAppointmentId = ref<number | null>(null);

    const hasValidPatient = computed(() => currentPatient.value !== null);

    /** With no patient loaded the chart is a read-only preview, not an editable record. */
    const isChartLocked = computed(() => !hasValidPatient.value);

    // Helper: Get CSRF Token
    const getCsrfToken = (): string => {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    };

    // Helper: JSON headers with CSRF
    const jsonHeaders = (): Record<string, string> => ({
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': getCsrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
    });

    // Helper: Normalize patient identifier
    const normalizePatientIdentifier = (value: string | number): string => String(value).trim();

    const resetChart = (): void => {
        toothNumbers.forEach((number) => {
            odontogram[number] = defaultStateForCategory(selectedCategory.value);
        });
        assignmentMessage.value = '';
        lastSavedAt.value = null;
    };

    // Switching services must not reuse the previous service's state: Cleaning's
    // all-teeth default and Pasta's single-tooth selection are mutually exclusive.
    watch(selectedCategory, (category) => {
        toothNumbers.forEach((number) => {
            odontogram[number] = defaultStateForCategory(category);
        });
        assignmentMessage.value = '';
    });

    // Fetch patient (reuses the same lookup as Clinical Triage) and its chart
    const fetchPatientRecord = async (patientId: string | number): Promise<boolean> => {
        isLoadingSearch.value = true;
        searchError.value = '';

        try {
            const normalizedPatientId = normalizePatientIdentifier(patientId);

            const response = await fetch(
                route('clinical.patient.search', { patient_id: normalizedPatientId }),
                {
                    credentials: 'same-origin',
                    headers: jsonHeaders(),
                },
            );

            if (!response.ok) {
                searchError.value = 'Patient not found or error fetching record.';
                currentPatient.value = null;
                isLoadingSearch.value = false;
                return false;
            }

            const data: PatientSearchResult = await response.json();
            currentPatient.value = data;

            resetChart();
            remarks.value = '';

            isLoadingSearch.value = false;
            return true;
        } catch (error) {
            console.error('Error fetching patient record:', error);
            searchError.value = 'Failed to fetch patient record.';
            currentPatient.value = null;
            isLoadingSearch.value = false;
            return false;
        }
    };

    // Load the picked suggestion through the existing exact-number lookup
    const selectPatientSuggestion = async (suggestion: PatientSuggestion): Promise<boolean> => {
        searchQuery.value = String(suggestion.id);
        clearSuggestions();
        return await fetchPatientRecord(suggestion.id);
    };

    const clearSearch = (): void => {
        searchQuery.value = '';
        clearSuggestions();
        currentPatient.value = null;
        searchError.value = '';
        submitError.value = '';
        submitSuccess.value = false;
        resetChart();
        remarks.value = '';
    };

    const pastaToothNumber = computed<number | null>(() => {
        for (const number of toothNumbers) {
            const hasPasta = Object.values(odontogram[number]).some((value) => value === 'Pasta');
            if (hasPasta) {
                return number;
            }
        }
        return null;
    });

    function assignSurface(toothNumber: number, surface: ToothSurface) {
        if (isChartLocked.value) {
            return;
        }

        const currentValue = odontogram[toothNumber][surface];

        if (currentValue === selectedCategory.value) {
            odontogram[toothNumber][surface] = null;
            assignmentMessage.value = '';
            return;
        }

        if (selectedCategory.value === 'Pasta') {
            const existingPastaTooth = pastaToothNumber.value;

            if (existingPastaTooth !== null && existingPastaTooth !== toothNumber) {
                const lockedTooth = teeth.find((tooth) => tooth.number === existingPastaTooth);
                const pastaLabel = appointmentTypeLabel('Pasta');
                assignmentMessage.value = `Only one tooth can be tagged as ${pastaLabel} per semester. Current ${pastaLabel} tooth: ${lockedTooth?.label ?? existingPastaTooth}.`;
                return;
            }
        }

        odontogram[toothNumber][surface] = selectedCategory.value;
        assignmentMessage.value = '';
    }

    // Save the chart to the current patient's record
    const submitChart = async (): Promise<boolean> => {
        if (!hasValidPatient.value) {
            submitError.value = 'No patient selected.';
            return false;
        }

        // Only the surfaces marked in this session are saved, so each visit records what was done that day.
        const visitChart = Object.fromEntries(
            toothNumbers
                .map((number) => [
                    number,
                    Object.fromEntries(
                        Object.entries(odontogram[number]).filter(([, value]) => value !== null),
                    ),
                ])
                .filter(([, surfaces]) => Object.keys(surfaces as object).length > 0),
        );

        if (Object.keys(visitChart).length === 0) {
            submitError.value = 'Mark at least one surface before saving.';
            return false;
        }

        isSubmitting.value = true;
        submitError.value = '';
        submitSuccess.value = false;

        try {
            const response = await fetch(route('odontogram.record.store'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({
                    student_number: currentPatient.value!.id,
                    chart: visitChart,
                    remarks: remarks.value.trim() || null,
                    appointment_id: incomingAppointmentId.value ?? undefined,
                }),
            });

            if (!response.ok) {
                const errorData = await response.json();
                submitError.value = errorData.message || 'Failed to save odontogram.';
                isSubmitting.value = false;
                return false;
            }

            const data = await response.json();
            lastSavedAt.value = data.updated_at ?? null;
            submitSuccess.value = true;
            isSubmitting.value = false;
            return true;
        } catch (error) {
            console.error('Error saving odontogram:', error);
            submitError.value = 'An error occurred while saving the odontogram.';
            isSubmitting.value = false;
            return false;
        }
    };

    return {
        // Search State
        searchQuery,
        isLoadingSearch,
        currentPatient,
        searchError,
        hasValidPatient,
        patientSuggestions,
        isSuggestingPatients,
        suggestPatients,
        selectPatientSuggestion,

        // Chart State
        odontogram,
        selectedCategory,
        assignmentMessage,
        lastSavedAt,
        remarks,
        pastaToothNumber,
        isChartLocked,

        // Submit State
        isSubmitting,
        submitError,
        submitSuccess,
        incomingAppointmentId,

        // Methods
        fetchPatientRecord,
        clearSearch,
        assignSurface,
        resetChart,
        submitChart,
    };
}
