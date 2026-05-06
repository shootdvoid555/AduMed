import { ref, computed, reactive } from 'vue';
import type { PatientSearchResult, ConsultationRecord, ConsultationFormData, FollowUpPlan } from '@/types/clinical';

export function useClinicalTriage() {
    // Search & Patient State
    const searchQuery = ref<string>('');
    const isLoadingSearch = ref<boolean>(false);
    const currentPatient = ref<PatientSearchResult | null>(null);
    const searchError = ref<string>('');

    // Medical History State
    const medicalHistory = ref<any[]>([]);
    const isLoadingHistory = ref<boolean>(false);

    // Form State
    const formData = reactive<ConsultationFormData>({
        vitals: {
            blood_pressure: '',
            temperature: undefined,
        },
        symptom_assessments: [
            {
                body_region: '',
                symptoms: [],
            },
        ],
        nurse_remarks: '',
        follow_up_plan: {
            requires_follow_up: false,
            preferred_date: undefined,
            preferred_time: undefined,
            reason: undefined,
        },
    });

    const isSubmitting = ref<boolean>(false);
    const submitError = ref<string>('');
    const submitSuccess = ref<boolean>(false);

    // Computed Properties
    const hasValidPatient = computed(() => currentPatient.value !== null);
    const canSubmitForm = computed(() => {
        return (
            hasValidPatient.value &&
            formData.symptom_assessments.some((a) => a.body_region && a.symptoms.length > 0) &&
            formData.nurse_remarks.trim().length > 0
        );
    });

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

    // Fetch patient record by ID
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

            // Load medical history (data.id is now student_number, a string)
            await fetchMedicalHistory(data.id);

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

    // Fetch medical history for current patient
    const fetchMedicalHistory = async (patientId: string): Promise<void> => {
        isLoadingHistory.value = true;

        try {
            const response = await fetch(route('clinical.patient.history', { patientId }), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (response.ok) {
                medicalHistory.value = await response.json();
            }
        } catch (error) {
            console.error('Error fetching medical history:', error);
            medicalHistory.value = [];
        } finally {
            isLoadingHistory.value = false;
        }
    };

    // Add symptom to a specific region
    const addSymptomToRegion = (regionIndex: number, symptom: string): void => {
        if (regionIndex >= 0 && regionIndex < formData.symptom_assessments.length) {
            const region = formData.symptom_assessments[regionIndex];
            if (symptom.trim() && !region.symptoms.includes(symptom.trim())) {
                region.symptoms.push(symptom.trim());
            }
        }
    };

    // Remove symptom from a specific region
    const removeSymptomFromRegion = (regionIndex: number, symptomIndex: number): void => {
        if (regionIndex >= 0 && regionIndex < formData.symptom_assessments.length) {
            formData.symptom_assessments[regionIndex].symptoms.splice(symptomIndex, 1);
        }
    };

    // Add a new body region block
    const addSymptomRegion = (): void => {
        formData.symptom_assessments.push({
            body_region: '',
            symptoms: [],
        });
    };

    // Remove a body region block
    const removeSymptomRegion = (regionIndex: number): void => {
        if (formData.symptom_assessments.length > 1) {
            formData.symptom_assessments.splice(regionIndex, 1);
        }
    };

    // Submit consultation record
    const submitConsultation = async (): Promise<boolean> => {
        if (!hasValidPatient.value) {
            submitError.value = 'No patient selected.';
            return false;
        }

        isSubmitting.value = true;
        submitError.value = '';
        submitSuccess.value = false;

        try {
            const payload: ConsultationRecord = {
                student_id: currentPatient.value!.id,
                vitals: formData.vitals,
                symptom_assessments: formData.symptom_assessments.filter((a) => a.body_region && a.symptoms.length > 0),
                nurse_remarks: formData.nurse_remarks,
                follow_up_plan: formData.follow_up_plan,
            };

            const response = await fetch(route('clinical.consultation.store'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                const errorData = await response.json();
                submitError.value = errorData.message || 'Failed to submit consultation.';
                isSubmitting.value = false;
                return false;
            }

            submitSuccess.value = true;
            resetForm();
            isSubmitting.value = false;
            return true;
        } catch (error) {
            console.error('Error submitting consultation:', error);
            submitError.value = 'An error occurred while submitting the consultation.';
            isSubmitting.value = false;
            return false;
        }
    };

    // Reset form to initial state
    const resetForm = (): void => {
        formData.vitals = { blood_pressure: '', temperature: undefined };
        formData.symptom_assessments = [{ body_region: '', symptoms: [] }];
        formData.nurse_remarks = '';
        formData.follow_up_plan = {
            requires_follow_up: false,
            preferred_date: undefined,
            preferred_time: undefined,
            reason: undefined,
        };
        submitSuccess.value = false;
    };

    // Clear search
    const clearSearch = (): void => {
        searchQuery.value = '';
        currentPatient.value = null;
        medicalHistory.value = [];
        searchError.value = '';
        resetForm();
    };

    // Helper: Normalize patient identifier
    const normalizePatientIdentifier = (value: string | number): string => {
        const raw = String(value).trim();
        return /^\d{8}$/.test(raw) ? `${raw.slice(0, 4)}-${raw.slice(4)}` : raw;
    };

    return {
        // Search State
        searchQuery,
        isLoadingSearch,
        currentPatient,
        searchError,

        // History State
        medicalHistory,
        isLoadingHistory,

        // Form State
        formData,
        isSubmitting,
        submitError,
        submitSuccess,

        // Computed
        hasValidPatient,
        canSubmitForm,

        // Methods
        fetchPatientRecord,
        fetchMedicalHistory,
        addSymptomToRegion,
        removeSymptomFromRegion,
        addSymptomRegion,
        removeSymptomRegion,
        submitConsultation,
        resetForm,
        clearSearch,
    };
}
