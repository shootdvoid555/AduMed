import { ref, computed, reactive } from 'vue';
import type {
    PatientSearchResult,
    ConsultationFormData,
    InventoryItem,
    DispensedItem,
    PatientSuggestion,
    CatalogSymptom,
    BodyRegion,
} from '@/types/clinical';
import { usePatientHistory } from '@/composables/usePatientHistory';
import { usePatientSuggestions } from '@/composables/usePatientSuggestions';

/**
 * Laravel's 422 JSON body carries the useful, field-specific message (e.g.
 * "the symptom X is not applicable to region Y") under `errors`, not under
 * the generic top-level `message` — prefer that so the user sees the actual
 * reason instead of a boilerplate "The given data was invalid." Falls back
 * to `message`, then a generic string, so unrelated/non-validation failures
 * (500s, network errors) still surface something.
 */
function extractErrorMessage(errorData: any): string {
    const fieldErrors = errorData?.errors as Record<string, string[]> | undefined;
    if (fieldErrors) {
        const symptomError = fieldErrors.symptom_assessments?.[0];
        if (symptomError) return symptomError;

        const firstField = Object.values(fieldErrors)[0];
        if (Array.isArray(firstField) && firstField.length > 0) return firstField[0];
    }

    return errorData?.message || 'Failed to submit consultation.';
}

export function useClinicalTriage(bodyRegions: BodyRegion[] = []) {
    // Search & Patient State
    const searchQuery = ref<string>('');
    const isLoadingSearch = ref<boolean>(false);
    const currentPatient = ref<PatientSearchResult | null>(null);
    const searchError = ref<string>('');

    // Patient Typeahead State
    const { patientSuggestions, isSuggestingPatients, suggestPatients, clearSuggestions } =
        usePatientSuggestions();

    // Inline Quick-Registration State (walk-in patients not yet on file)
    const isRegistering = ref<boolean>(false);
    const registerError = ref<string>('');
    const justRegistered = ref<boolean>(false);

    // Medical History State
    const { medicalHistory, isLoadingHistory, fetchMedicalHistory } = usePatientHistory();

    // Consultation Form State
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
        dispense: {
            enabled: false,
            dispensed_items: [],
            notes: '',
        },
    });

    const isSubmitting = ref<boolean>(false);
    const submitError = ref<string>('');
    const submitSuccess = ref<boolean>(false);

    // Inventory / Dispense State
    const inventorySearchQuery = ref<string>('');
    const inventoryResults = ref<InventoryItem[]>([]);
    const isSearchingInventory = ref<boolean>(false);

    const dispenseItems = ref<DispensedItem[]>([]);
    const dispenseNotes = ref<string>('');
    const isDispensing = ref<boolean>(false);
    const dispenseError = ref<string>('');
    const dispenseSuccess = ref<boolean>(false);

    // Computed Properties
    const hasValidPatient = computed(() => currentPatient.value !== null);

    // A selected symptom is invalid once it no longer applies to its region's
    // current value (not systemic, not linked) — e.g. after the region was
    // changed without clearing the selection. Flagged chips must be resolved
    // (removed, or the region changed back) before the form can submit.
    const isSymptomValidForAssessment = (symptom: CatalogSymptom, bodyRegionName: string): boolean => {
        if (symptom.is_systemic) return true;
        const bodyRegion = bodyRegions.find((r) => r.name === bodyRegionName);
        return bodyRegion !== undefined && symptom.body_region_ids.includes(bodyRegion.id);
    };

    const hasInvalidSymptomSelections = computed(() =>
        formData.symptom_assessments.some((assessment) =>
            assessment.symptoms.some((symptom) => !isSymptomValidForAssessment(symptom, assessment.body_region)),
        ),
    );

    const canSubmitForm = computed(() => {
        return (
            hasValidPatient.value &&
            formData.symptom_assessments.some((a) => a.body_region && a.symptoms.length > 0) &&
            formData.nurse_remarks.trim().length > 0 &&
            !hasInvalidSymptomSelections.value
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

    // Load the picked suggestion through the existing exact-number lookup
    const selectPatientSuggestion = async (suggestion: PatientSuggestion): Promise<boolean> => {
        searchQuery.value = String(suggestion.id);
        clearSuggestions();
        return await fetchPatientRecord(suggestion.id);
    };

    // Quick-register a walk-in patient not yet on file, then load them straight into triage
    const registerPatient = async (payload: {
        student_number: string | number;
        first_name: string;
        last_name: string;
        middle_initial?: string;
        email?: string;
        phone?: string;
    }): Promise<boolean> => {
        isRegistering.value = true;
        registerError.value = '';
        justRegistered.value = false;

        try {
            const response = await fetch(route('clinical.patients.quick'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            const data = await response.json();

            if (!response.ok) {
                const firstError = data.errors ? Object.values(data.errors)[0] : null;
                registerError.value = (Array.isArray(firstError) ? firstError[0] : null)
                    ?? data.message
                    ?? 'Failed to register patient.';
                isRegistering.value = false;
                return false;
            }

            currentPatient.value = data as PatientSearchResult;
            justRegistered.value = true;
            searchError.value = '';
            searchQuery.value = String(data.id);

            await fetchMedicalHistory(data.id);

            isRegistering.value = false;
            return true;
        } catch (error) {
            console.error('Error registering patient:', error);
            registerError.value = 'Failed to register patient.';
            isRegistering.value = false;
            return false;
        }
    };

    // Add symptom to a specific region
    const addSymptomToRegion = (regionIndex: number, symptom: CatalogSymptom): void => {
        if (regionIndex >= 0 && regionIndex < formData.symptom_assessments.length) {
            const region = formData.symptom_assessments[regionIndex];
            if (!region.symptoms.some((s) => s.id === symptom.id)) {
                region.symptoms.push(symptom);
            }
        }
    };

    // Remove symptom from a specific region
    const removeSymptomFromRegion = (regionIndex: number, symptomId: number): void => {
        if (regionIndex >= 0 && regionIndex < formData.symptom_assessments.length) {
            const region = formData.symptom_assessments[regionIndex];
            region.symptoms = region.symptoms.filter((s) => s.id !== symptomId);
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

    // Follow-up visit dispense state (separate from main consultation/standalone lists)
    const followUpDispenseItems = ref<DispensedItem[]>([]);
    const isSubmittingFollowUp = ref<boolean>(false);
    const followUpError = ref<string>('');
    const followUpSuccess = ref<boolean>(false);

    const addFollowUpItem = (item: InventoryItem): void => {
        const existing = followUpDispenseItems.value.find((d) => d.id === item.id);
        if (!existing) {
            followUpDispenseItems.value.push({ id: item.id, name: item.name, unit: item.unit, quantity: 1, stock: item.quantity });
        }
        inventoryResults.value = [];
        inventorySearchQuery.value = '';
    };

    const removeFollowUpItem = (id: number): void => {
        const idx = followUpDispenseItems.value.findIndex((d) => d.id === id);
        if (idx !== -1) followUpDispenseItems.value.splice(idx, 1);
    };

    const updateFollowUpQuantity = (id: number, qty: number): void => {
        const item = followUpDispenseItems.value.find((d) => d.id === id);
        if (item) item.quantity = Math.max(1, Math.min(qty, item.stock));
    };

    const resetFollowUpForm = (): void => {
        followUpDispenseItems.value = [];
        followUpError.value = '';
        followUpSuccess.value = false;
        inventoryResults.value = [];
        inventorySearchQuery.value = '';
    };

    // Submit consultation record (also handles follow-up visits when parentAppointmentId is provided).
    // appointmentId, when provided, is the Approved appointment being fulfilled by this
    // consultation (came from the Provider Schedule card) — the backend marks it completed.
    const submitConsultation = async (parentAppointmentId?: number, appointmentId?: number): Promise<boolean> => {
        if (!hasValidPatient.value) {
            submitError.value = 'No patient selected.';
            return false;
        }

        const isFollowUp = parentAppointmentId !== undefined;

        // Handler-level re-check: the submit buttons in ConsultationForm.vue
        // and HistoryDetailPanel.vue already disable themselves while a
        // symptom selection is invalid for its region, but this is the one
        // place both of those forms' data ultimately funnel through before
        // hitting the network — so it's enforced again here rather than
        // trusted to the UI, in case of a keyboard submit or another caller.
        if (hasInvalidSymptomSelections.value) {
            const msg = 'Resolve the symptom selections that no longer apply to their selected body region before submitting.';
            if (isFollowUp) { followUpError.value = msg; }
            else { submitError.value = msg; }
            return false;
        }

        if (isFollowUp) {
            isSubmittingFollowUp.value = true;
            followUpError.value = '';
            followUpSuccess.value = false;
        } else {
            isSubmitting.value = true;
            submitError.value = '';
            submitSuccess.value = false;
        }

        try {
            const filteredSymptoms = formData.symptom_assessments
                .filter((a) => a.body_region && a.symptoms.length > 0)
                .map((a) => ({ body_region: a.body_region, symptoms: a.symptoms.map((s) => s.id) }));

            const payload: Record<string, unknown> = {
                student_id: currentPatient.value!.id,
                vitals: formData.vitals,
                symptom_assessments: filteredSymptoms.length > 0 ? filteredSymptoms : undefined,
                nurse_remarks: formData.nurse_remarks,
                follow_up_plan: formData.follow_up_plan,
            };

            if (parentAppointmentId !== undefined) {
                payload.parent_appointment_id = parentAppointmentId;
            }

            if (appointmentId !== undefined) {
                payload.appointment_id = appointmentId;
            }

            const dispenseList = isFollowUp ? followUpDispenseItems.value : formData.dispense.dispensed_items;
            const dispenseEnabled = isFollowUp ? dispenseList.length > 0 : formData.dispense.enabled && dispenseList.length > 0;
            if (dispenseEnabled) {
                payload.dispensed_items = dispenseList.map((item) => ({ id: item.id, quantity: item.quantity }));
                payload.dispensed_notes = isFollowUp ? undefined : formData.dispense.notes || undefined;
            }

            const response = await fetch(route('clinical.consultation.store'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                const errorData = await response.json();
                const msg = extractErrorMessage(errorData);
                if (isFollowUp) { followUpError.value = msg; isSubmittingFollowUp.value = false; }
                else { submitError.value = msg; isSubmitting.value = false; }
                return false;
            }

            if (isFollowUp) {
                followUpSuccess.value = true;
                resetFollowUpForm();
                isSubmittingFollowUp.value = false;
            } else {
                resetForm();
                submitSuccess.value = true;
                isSubmitting.value = false;
            }
            return true;
        } catch (error) {
            console.error('Error submitting consultation:', error);
            const msg = 'An error occurred while submitting the consultation.';
            if (isFollowUp) { followUpError.value = msg; isSubmittingFollowUp.value = false; }
            else { submitError.value = msg; isSubmitting.value = false; }
            return false;
        }
    };

    // Search inventory items
    let inventorySearchTimer: ReturnType<typeof setTimeout> | null = null;
    let inventorySearchAbort: AbortController | null = null;
    const searchInventory = async (q: string): Promise<void> => {
        inventorySearchQuery.value = q;

        if (inventorySearchTimer) {
            clearTimeout(inventorySearchTimer);
        }

        if (!q.trim()) {
            inventoryResults.value = [];
            return;
        }

        inventorySearchTimer = setTimeout(async () => {
            if (inventorySearchAbort) inventorySearchAbort.abort();
            inventorySearchAbort = new AbortController();
            isSearchingInventory.value = true;
            try {
                const response = await fetch(route('clinical.inventory.search', { q }), {
                    signal: inventorySearchAbort.signal,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (response.ok) {
                    inventoryResults.value = await response.json();
                }
            } catch (error: any) {
                if (error?.name !== 'AbortError') {
                    console.error('Error searching inventory:', error);
                    inventoryResults.value = [];
                }
            } finally {
                isSearchingInventory.value = false;
            }
        }, 300);
    };

    // Add inventory item to the active dispense list (shared between standalone and consultation)
    const addInventoryItem = (item: InventoryItem, target: 'standalone' | 'consultation' = 'standalone'): void => {
        const list = target === 'consultation' ? formData.dispense.dispensed_items : dispenseItems.value;
        const existing = list.find((d) => d.id === item.id);
        if (!existing) {
            list.push({
                id: item.id,
                name: item.name,
                unit: item.unit,
                quantity: 1,
                stock: item.quantity,
            });
        }
        inventoryResults.value = [];
        inventorySearchQuery.value = '';
    };

    // Remove item from standalone dispense list
    const removeDispensedItem = (id: number): void => {
        const idx = dispenseItems.value.findIndex((d) => d.id === id);
        if (idx !== -1) dispenseItems.value.splice(idx, 1);
    };

    // Update quantity in standalone dispense list
    const updateDispensedQuantity = (id: number, qty: number): void => {
        const item = dispenseItems.value.find((d) => d.id === id);
        if (item) {
            item.quantity = Math.max(1, Math.min(qty, item.stock));
        }
    };

    // Remove item from consultation dispense list
    const removeConsultationDispensedItem = (id: number): void => {
        const idx = formData.dispense.dispensed_items.findIndex((d) => d.id === id);
        if (idx !== -1) formData.dispense.dispensed_items.splice(idx, 1);
    };

    // Update quantity in consultation dispense list
    const updateConsultationDispensedQuantity = (id: number, qty: number): void => {
        const item = formData.dispense.dispensed_items.find((d) => d.id === id);
        if (item) {
            item.quantity = Math.max(1, Math.min(qty, item.stock));
        }
    };

    // Submit standalone dispense
    const submitDispenseOnly = async (): Promise<boolean> => {
        if (!hasValidPatient.value) {
            dispenseError.value = 'No patient selected.';
            return false;
        }

        if (dispenseItems.value.length === 0) {
            dispenseError.value = 'Please add at least one item to dispense.';
            return false;
        }

        isDispensing.value = true;
        dispenseError.value = '';
        dispenseSuccess.value = false;

        try {
            const response = await fetch(route('clinical.dispense'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({
                    student_number: currentPatient.value!.id,
                    items: dispenseItems.value.map((item) => ({
                        id: item.id,
                        quantity: item.quantity,
                    })),
                    notes: dispenseNotes.value || null,
                }),
            });

            if (!response.ok) {
                const errorData = await response.json();
                dispenseError.value = errorData.message || 'Failed to dispense items.';
                isDispensing.value = false;
                return false;
            }

            dispenseSuccess.value = true;
            resetDispenseForm();
            isDispensing.value = false;
            return true;
        } catch (error) {
            console.error('Error dispensing items:', error);
            dispenseError.value = 'An error occurred while dispensing.';
            isDispensing.value = false;
            return false;
        }
    };

    // Reset standalone dispense form
    const resetDispenseForm = (): void => {
        dispenseItems.value = [];
        dispenseNotes.value = '';
        dispenseSuccess.value = false;
        dispenseError.value = '';
        inventoryResults.value = [];
        inventorySearchQuery.value = '';
    };

    // Reset full consultation form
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
        formData.dispense = { enabled: false, dispensed_items: [], notes: '' };
        submitSuccess.value = false;
        resetDispenseForm();
    };

    // Clear search
    const clearSearch = (): void => {
        searchQuery.value = '';
        currentPatient.value = null;
        medicalHistory.value = [];
        clearSuggestions();
        searchError.value = '';
        registerError.value = '';
        justRegistered.value = false;
        resetForm();
        resetDispenseForm();
    };

    // Helper: Normalize patient identifier
    const normalizePatientIdentifier = (value: string | number): string => String(value).trim();

    return {
        // Search State
        searchQuery,
        isLoadingSearch,
        currentPatient,
        searchError,
        patientSuggestions,
        isSuggestingPatients,
        suggestPatients,
        selectPatientSuggestion,

        // Inline Quick-Registration State
        isRegistering,
        registerError,
        justRegistered,
        registerPatient,

        // History State
        medicalHistory,
        isLoadingHistory,

        // Consultation Form State
        formData,
        isSubmitting,
        submitError,
        submitSuccess,

        // Inventory / Dispense State
        inventorySearchQuery,
        inventoryResults,
        isSearchingInventory,
        dispenseItems,
        dispenseNotes,
        isDispensing,
        dispenseError,
        dispenseSuccess,

        // Computed
        hasValidPatient,
        canSubmitForm,
        hasInvalidSymptomSelections,

        // Consultation Methods
        fetchPatientRecord,
        fetchMedicalHistory,
        addSymptomToRegion,
        removeSymptomFromRegion,
        addSymptomRegion,
        removeSymptomRegion,
        submitConsultation,
        resetForm,
        clearSearch,

        // Inventory / Dispense Methods
        searchInventory,
        addInventoryItem,
        removeDispensedItem,
        updateDispensedQuantity,
        removeConsultationDispensedItem,
        updateConsultationDispensedQuantity,
        submitDispenseOnly,
        resetDispenseForm,

        // Follow-up visit state & methods
        followUpDispenseItems,
        isSubmittingFollowUp,
        followUpError,
        followUpSuccess,
        addFollowUpItem,
        removeFollowUpItem,
        updateFollowUpQuantity,
        resetFollowUpForm,
    };
}
