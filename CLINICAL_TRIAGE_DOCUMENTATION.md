# Clinical Triage Module - Architecture & Implementation Guide

## Overview

The Clinical Triage module is a comprehensive Vue 3 + TypeScript + Laravel system that enables clinic staff to:
- Search for and retrieve patient records by ID
- View complete medical history
- Log new clinical consultations with vital signs
- Document symptom assessments for multiple body regions
- Create follow-up appointment plans

## Architecture & Design System

### Design Principles

1. **Design System Consistency**: All components use Tailwind CSS utility classes that align with the existing application theme (gray-800 primary, indigo-500 focus rings, etc.)
2. **Reusable Components**: Modular Vue components prevent duplication and ensure consistency
3. **OOP & Composition**: TypeScript interfaces, custom composables, and class-like structures encapsulate logic
4. **Reactive State Management**: Vue 3 `ref()` and `reactive()` for predictable state updates
5. **Phase 2 Constraint**: "Dispense Medicine Only" is stubbed with a placeholder alert

## File Structure

```
resources/
├── js/
│   ├── types/
│   │   └── clinical.ts                 # Domain types & interfaces
│   ├── composables/
│   │   └── useClinicalTriage.ts       # State management hook
│   ├── Components/
│   │   └── Clinical/
│   │       ├── PatientProfileCard.vue # Patient info display
│   │       ├── PastRecordCard.vue     # Historical record item
│   │       └── ConsultationForm.vue   # Main form with vitals, symptoms, follow-up
│   └── Pages/
│       └── ClinicStaff/
│           └── ClinicalTriage.vue    # Main page layout
│
app/
├── Http/
│   └── Controllers/
│       └── ClinicStaff/
│           └── ClinicalTriageController.php
│
database/
└── migrations/
    └── 2026_05_04_000000_add_consultation_fields_to_student_appointments_table.php

routes/
└── web.php                             # API routes for clinical triage
```

## Component Breakdown

### 1. **Types & Interfaces** (`types/clinical.ts`)

Core domain models defining the shape of data:

```typescript
interface PatientSearchResult {
    id: number;
    user: User;
    basic_info?: BasicInfo;
    program?: string;
    role?: string;
    year_level?: string;
    college?: string;
    total_visits?: number;
    active_cases?: number;
}

interface ConsultationFormData {
    vitals: VitalSigns;
    symptom_assessments: SymptomAssessment[];
    nurse_remarks: string;
    follow_up_plan: FollowUpPlan;
}
```

### 2. **Composable Hook** (`composables/useClinicalTriage.ts`)

Encapsulates all state and logic for clinical triage operations. Provides:

**State**:
- `searchQuery` - Patient ID search input
- `currentPatient` - Currently selected patient
- `formData` - Consultation form state
- `medicalHistory` - Patient's appointment history
- Various loading/error states

**Methods**:
- `fetchPatientRecord(id)` - Search and retrieve patient data
- `fetchMedicalHistory(patientId)` - Load past appointments
- `addSymptomToRegion(regionIndex, symptom)` - Add symptom to body region
- `removeSymptomFromRegion(regionIndex, symptomIndex)` - Remove specific symptom
- `addSymptomRegion()` - Add new body region block
- `removeSymptomRegion(regionIndex)` - Remove body region block
- `submitConsultation()` - Submit form to backend
- `clearSearch()` - Reset entire state

**Example Usage**:
```typescript
const { 
    searchQuery, 
    currentPatient, 
    formData, 
    fetchPatientRecord,
    addSymptomToRegion,
    submitConsultation 
} = useClinicalTriage();
```

### 3. **PatientProfileCard Component**

Displays comprehensive patient information with:
- Avatar image or initials placeholder
- Full name and ID
- Status badges (Basic Info, Program, Role)
- Year level and college
- Summary stats (total visits, active cases)

**Props**:
```typescript
interface Props {
    patient: PatientSearchResult;
}
```

### 4. **PastRecordCard Component**

Represents a single past medical record with:
- Condition name and dynamic status badge (active/resolved/pending)
- Doctor name and appointment date
- Notes preview (clamped to 2 lines)

**Props**:
```typescript
interface Props {
    record: MedicalHistoryRecord;
}
```

### 5. **ConsultationForm Component**

Complete form for logging consultations featuring:

**Vitals Section**:
- Blood Pressure (optional, with mmHg unit adornment)
- Temperature (optional, with °C unit adornment)

**Symptom Assessment** (Dynamic Array):
- Multiple body region blocks
- Dropdown to select body region
- Text input for specific symptoms
- "Add (+)" button to append symptom
- Display of added symptoms as removable pills
- "+ Add Another Body Region" button
- Remove region button (when multiple regions exist)

**Nurse Remarks**:
- Multi-line textarea for additional notes

**Disposition & Follow-up** (Section 03):
- Toggle switch for "Requires Follow-up?"
- Conditional rendering of follow-up fields (when toggled ON):
  - Preferred Date (date picker)
  - Preferred Time (time dropdown)
  - Reason for Follow-up (text input)

**Submit & Error Handling**:
- Full-width "Submit Patient Record" button
- Error message display
- Success message display

**Props**:
```typescript
interface Props {
    formData: ConsultationFormData;
    isSubmitting?: boolean;
    error?: string;
    success?: boolean;
}

interface Emits {
    (e: 'add-symptom', regionIndex: number, symptom: string): void;
    (e: 'remove-symptom', regionIndex: number, symptomIndex: number): void;
    (e: 'add-region'): void;
    (e: 'remove-region', regionIndex: number): void;
    (e: 'submit'): void;
}
```

### 6. **ClinicalTriagePage Main Component**

Orchestrates the entire workflow:

**Sections**:
1. Success/Error message banner
2. Patient search section (01 ENTER ADAMSON ID)
   - Search input with icon
   - Clear button
   - Fetch Record button
3. Patient profile card (conditionally rendered)
4. Two-column layout:
   - **Left**: Action buttons and medical history
     - "Start New Consultation" button (active state)
     - "Dispense Medicine Only" button (Phase 2 stub)
     - Patient History card list
   - **Right**: Consultation form
5. Empty state message (when no patient selected)

**Flow**:
```
Search Input → Fetch Record → Display Patient Profile → Fill Consultation Form → Submit
```

## API Routes & Endpoints

All routes are prefixed with `/clinical` and require authentication:

### GET `/clinical/triage`
Returns the Clinical Triage page view.

### GET `/clinical/patient/search?id={id}`
Searches for patient by Adamson ID or user ID.

**Response**:
```json
{
    "id": 1,
    "user": {
        "id": 1,
        "name": "John Doe",
        "email": "john@example.com",
        "student_id": "2022-12345"
    },
    "program": "Computer Science",
    "role": "Student",
    "year_level": "3rd Year",
    "college": "Engineering",
    "total_visits": 5,
    "active_cases": 1
}
```

### GET `/clinical/patient/{patientId}/history`
Retrieves patient's appointment/consultation history (limited to 10 recent records).

**Response**:
```json
[
    {
        "id": 1,
        "condition_name": "Head, Neck, Chest",
        "status": "resolved",
        "date": "2026-05-03T14:30:00Z",
        "doctor_name": "Staff",
        "notes": "Mild fever, taken paracetamol"
    }
]
```

### POST `/clinical/consultation`
Submits a new consultation record.

**Request Body**:
```json
{
    "patient_id": 1,
    "vitals": {
        "blood_pressure": "120/80",
        "temperature": 37.2
    },
    "symptom_assessments": [
        {
            "body_region": "Head",
            "symptoms": ["Headache", "Dizziness"]
        },
        {
            "body_region": "Chest",
            "symptoms": ["Chest pain"]
        }
    ],
    "nurse_remarks": "Patient reports recent viral infection. Recommended rest.",
    "follow_up_plan": {
        "requires_follow_up": true,
        "preferred_date": "2026-05-11",
        "preferred_time": "10:00",
        "reason": "Monitor recovery from viral infection"
    }
}
```

**Response** (201 Created):
```json
{
    "message": "Consultation record submitted successfully.",
    "data": {
        "id": 42,
        "patient_id": 1,
        "appointment_date": "2026-05-04T10:15:00Z",
        "status": "completed"
    }
}
```

## Database Schema

### student_appointments table (extended)

Fields added for clinical triage:
- `appointment_date` (datetime) - When consultation occurred
- `chief_complaint` (string) - Primary complaint/regions
- `additional_notes` (text) - Nurse remarks
- `consultation_vitals` (json) - Blood pressure, temperature
- `consultation_symptoms` (json) - Body region + symptoms array
- `follow_up_plan` (json) - Follow-up details

## Usage Examples

### Basic Usage Flow

```vue
<script setup lang="ts">
import { useClinicalTriage } from '@/composables/useClinicalTriage';

const triage = useClinicalTriage();

// Step 1: Search for patient
const searchPatient = async () => {
    await triage.fetchPatientRecord('2022-12345');
};

// Step 2: Add symptoms (auto-called by form)
const addSymptom = () => {
    triage.addSymptomToRegion(0, 'Headache');
};

// Step 3: Submit consultation
const submitForm = async () => {
    const success = await triage.submitConsultation();
    if (success) {
        console.log('Consultation saved!');
    }
};
</script>
```

### Form Validation

The composable provides computed properties to help with validation:

```typescript
// Only enable submit if patient is selected and form is valid
const canSubmit = computed(() => {
    return clinicalTriage.hasValidPatient.value &&
           clinicalTriage.formData.symptom_assessments.some(
               a => a.body_region && a.symptoms.length > 0
           );
});
```

## Tailwind CSS Classes Used

All components respect the existing design system:

- **Colors**: `gray-800`, `gray-600`, `gray-500`, `indigo-500`, `blue-600`, `green-100`, `red-600`, etc.
- **Spacing**: `px-3`, `py-2`, `gap-4`, `mt-2`, etc. (standard increments)
- **Borders**: `border-gray-300`, `border-2`, `rounded-md`, `rounded-lg`
- **Shadows**: `shadow-sm`, `shadow-md`
- **Typography**: `text-sm`, `text-lg`, `font-semibold`, `font-medium`

No hardcoded hex codes; all colors come from Tailwind's default palette.

## Phase 2 Features (Stubbed)

The "Dispense Medicine Only" button currently shows an alert:
```typescript
const handleDispenseMedicineOnly = (): void => {
    alert('Dispense Medicine Only functionality coming in Phase 2');
};
```

Future implementation will:
- Integrate with inventory management system
- Track medicine deduction
- Generate dispensing records
- Manage stock levels

## Error Handling

### Frontend

All composable methods handle errors gracefully:
- Network errors → `searchError`, `submitError` ref
- Validation errors → Form-level error messages
- Missing fields → Computed property validation (`canSubmitForm`)

### Backend

Controller returns appropriate HTTP status codes:
- 200/201 - Success
- 404 - Patient not found
- 422 - Validation error
- 500 - Server error

Each error includes a `message` field for client-side display.

## Future Enhancements

1. **Export/Print** - Generate PDF consultation records
2. **Photo Documentation** - Attach photos to symptom regions
3. **Template Presets** - Save common symptom combinations
4. **Appointment Auto-booking** - Generate availability slots for follow-ups
5. **Notifications** - Alert patients of follow-up appointments
6. **Analytics** - Dashboard showing consultation trends by symptom
7. **Integration** - HL7 FHIR export for external systems

## Testing

Example test cases (to be implemented):

```typescript
describe('useClinicalTriage', () => {
    it('should fetch patient record', async () => {
        // Test searchPatient method
    });

    it('should add/remove symptoms dynamically', () => {
        // Test symptom array manipulation
    });

    it('should validate form before submission', () => {
        // Test canSubmitForm computed property
    });

    it('should submit consultation with all data', async () => {
        // Test submitConsultation method
    });
});
```

## Troubleshooting

### Patient not found error
- Verify the Adamson ID or user ID exists in database
- Check student record is linked to user account

### Form won't submit
- Ensure at least one body region with symptoms is filled
- Verify nurse remarks field has content
- Check follow-up validation if toggle is ON

### Medical history not loading
- Check StudentAppointment records exist for the patient
- Verify database query permissions

## Migration & Deployment

1. **Run migration**:
   ```bash
   php artisan migrate
   ```

2. **Add route** (already done in `routes/web.php`):
   ```php
   Route::get('/clinical/triage', [ClinicalTriageController::class, 'index'])
       ->name('clinical.triage.index');
   ```

3. **Add to navigation** (update layout/sidebar):
   ```vue
   { label: 'Clinical Triage', href: route('clinical.triage.index') }
   ```

4. **Test comprehensive flow**:
   - Search patient
   - View history
   - Fill consultation form
   - Submit and verify database update

---

**Last Updated**: May 4, 2026  
**Version**: 1.0 - Phase 1 MVP
