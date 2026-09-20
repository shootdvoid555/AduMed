import { ref } from 'vue';

/** Medical history for the current patient, shared by Clinical Triage and the Odontogram. */
export function usePatientHistory() {
    const medicalHistory = ref<any[]>([]);
    const isLoadingHistory = ref<boolean>(false);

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

    return { medicalHistory, isLoadingHistory, fetchMedicalHistory };
}
