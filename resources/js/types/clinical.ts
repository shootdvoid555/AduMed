/**
 * Clinical Triage Domain Types & Interfaces
 */

import type { SurfaceState } from '@/composables/useOdontogram';

export interface User {
    id: number;  // student_number
    name: string;
    email: string;
    avatar_url?: string;
    student_id?: number;  // Alias for student_number
}

export interface PatientSearchResult {
    id: number;  // student_number or employee_number
    user: User;
    basic_info?: BasicInfo;
    program?: string;
    department?: string | null;
    role?: string;
    year_level?: string;
    college?: string;
    age?: number | null;
    total_visits?: number;
    active_cases?: number;
}

export interface PatientSuggestion {
    id: number;  // student_number or employee_number
    name: string;
    role: 'Student' | 'Employee';
    department?: string | null;
    program?: string | null;
    college?: string | null;
}

export interface BasicInfo {
    date_of_birth?: string;
    blood_type?: string;
    emergency_contact?: string;
}

export interface MedicalHistoryRecord {
    id: number;
    parent_id?: number;
    category?: 'dental' | 'general';
    dental_chart?: Record<number, SurfaceState>;
    /** Clinic satellite the dental visit was recorded at (dental records only). */
    clinic_branch?: string | null;
    condition_name: string;
    status: 'active' | 'resolved' | 'pending' | 'follow-up' | 'no-show';
    date: string;
    doctor_name: string;
    notes?: string;
    additional_notes?: string;
    vitals?: { blood_pressure?: string; temperature?: number };
    symptoms?: Array<{ body_region: string; symptoms: string[] }>;
    follow_up?: { requires_follow_up: boolean; preferred_date?: string; preferred_time?: string; reason?: string };
    dispensed_medicines?: Array<{ name: string; quantity: number; unit: string }>;
    children?: MedicalHistoryRecord[];
}

export interface CatalogSymptom {
    id: number;
    name: string;
    is_systemic: boolean;
    body_region_ids: number[];
    /** Present only from the System Settings management endpoint, not triage search/create. */
    is_active?: boolean;
    body_regions?: Array<{ id: number; name: string }>;
}

export interface BodyRegion {
    id: number;
    key: string;
    name: string;
}

export interface SymptomAssessment {
    body_region: string;
    /** Selected catalog symptoms for this region block. */
    symptoms: CatalogSymptom[];
}

export interface VitalSigns {
    blood_pressure?: string; // e.g., "120/80"
    temperature?: number; // in Celsius
}

export interface FollowUpPlan {
    requires_follow_up: boolean;
    preferred_date?: string;
    preferred_time?: string;
    reason?: string;
}

export interface ConsultationRecord {
    student_id: number;  // student_number
    vitals: VitalSigns;
    symptom_assessments: SymptomAssessment[];
    nurse_remarks: string;
    follow_up_plan: FollowUpPlan;
    created_at?: string;
}

export interface InventoryItem {
    id: number;
    name: string;
    category: string;
    unit: string;
    quantity: number;
}

export interface DispensedItem {
    id: number;
    name: string;
    unit: string;
    quantity: number;
    stock: number; // available stock at time of selection
}

export interface DispenseFormData {
    enabled: boolean;
    dispensed_items: DispensedItem[];
    notes: string;
}

export interface ConsultationFormData {
    vitals: VitalSigns;
    symptom_assessments: SymptomAssessment[];
    nurse_remarks: string;
    follow_up_plan: FollowUpPlan;
    dispense: DispenseFormData;
}

export interface DynamicSymptomInput {
    body_region: string;
    current_symptom_input: string;
    symptoms_list: string[];
}
