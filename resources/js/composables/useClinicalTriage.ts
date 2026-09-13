import { ref, computed, reactive } from 'vue';
import type {
    PatientSearchResult,
    ConsultationFormData,
    InventoryItem,
    DispensedItem,
    PatientSuggestion,
} from '@/types/clinical';

export function useClinicalTriage() {
    // Search & Patient State
    const searchQuery = ref<string>('');
    const isLoadingSearch = ref<boolean>(false);
    const currentPatient = ref<PatientSearchResult | null>(null);
    const searchError = ref<string>('');

    // Patient Typeahead State
    const patientSuggestions = ref<PatientSuggestion[]>([]);
    const isSuggestingPatients = ref<boolean>(false);

    // Inline Quick-Registration State (walk-in patients not yet on file)
    const isRegistering = ref<boolean>(false);
    const registerError = ref<string>('');
    const registeredPassword = ref<string>('');

    // Medical History State
    const medicalHistory = ref<any[]>([]);
    const isLoadingHistory = ref<boolean>(false);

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

    // Suggest patients as the user types (name or student / employee number)
    let patientSuggestTimer: ReturnType<typeof setTimeout> | null = null;
    let patientSuggestAbort: AbortController | null = null;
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
                const response = await fetch(route('clinical.patient.suggest', { q }), {
                    signal: patientSuggestAbort.signal,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });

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

    // Load the picked suggestion through the existing exact-number lookup
    const selectPatientSuggestion = async (suggestion: PatientSuggestion): Promise<boolean> => {
        searchQuery.value = String(suggestion.id);
        patientSuggestions.value = [];
        return await fetchPatientRecord(suggestion.id);
    };

    // Quick-register a walk-in patient not yet on file, then load them straight into triage
    const registerPatient = async (payload: {
        student_number: string | number;
        first_name: string;
        last_name: string;
        middle_initial?: string;
    }): Promise<boolean> => {
        isRegistering.value = true;
        registerError.value = '';
        registeredPassword.value = '';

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

            const { initial_password, ...patient } = data;
            currentPatient.value = patient as PatientSearchResult;
            registeredPassword.value = initial_password;
            searchError.value = '';
            searchQuery.value = String(patient.id);

            await fetchMedicalHistory(patient.id);

            isRegistering.value = false;
            return true;
        } catch (error) {
            console.error('Error registering patient:', error);
            registerError.value = 'Failed to register patient.';
            isRegistering.value = false;
            return false;
        }
    };

    // Fetch medical history for current patient
    const fetchMedicalHistory = async (patientId: string | number): Promise<void> => {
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

    // Submit consultation record (also handles follow-up visits when parentAppointmentId is provided)
    const submitConsultation = async (parentAppointmentId?: number): Promise<boolean> => {
        if (!hasValidPatient.value) {
            submitError.value = 'No patient selected.';
            return false;
        }

        const isFollowUp = parentAppointmentId !== undefined;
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
            const filteredSymptoms = formData.symptom_assessments.filter(
                (a) => a.body_region && a.symptoms.length > 0,
            );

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

            const dispenseList = isFollowUp ? followUpDispenseItems.value : formData.dispense.dispensed_items;
            const dispenseEnabled = isFollowUp ? dispenseList.length > 0 : formData.dispense.enabled && dispenseList.length > 0;
            if (dispenseEnabled) {
                payload.dispensed_items = dispenseList.map((item) => ({ id: item.id, quantity: item.quantity }));
            }

            const response = await fetch(route('clinical.consultation.store'), {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                const errorData = await response.json();
                const msg = errorData.message || 'Failed to submit consultation.';
                if (isFollowUp) { followUpError.value = msg; isSubmittingFollowUp.value = false; }
                else { submitError.value = msg; isSubmitting.value = false; }
                return false;
            }

            if (isFollowUp) {
                followUpSuccess.value = true;
                resetFollowUpForm();
                isSubmittingFollowUp.value = false;
            } else {
                submitSuccess.value = true;
                resetForm();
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
        patientSuggestions.value = [];
        searchError.value = '';
        registerError.value = '';
        registeredPassword.value = '';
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
        registeredPassword,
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
