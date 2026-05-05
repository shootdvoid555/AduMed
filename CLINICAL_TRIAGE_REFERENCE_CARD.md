# Clinical Triage - Developer Reference Card

## 📁 File Structure at a Glance

```
FRONTEND (Vue 3 + TypeScript)
├── types/clinical.ts                          [Interfaces & Types]
├── composables/useClinicalTriage.ts          [State Management]
└── Components/Clinical/
    ├── PatientProfileCard.vue                 [Patient display]
    ├── PastRecordCard.vue                     [History item]
    ├── ConsultationForm.vue                   [Main form]
    └── ../Pages/ClinicStaff/ClinicalTriage.vue [Main page]

BACKEND (Laravel)
├── Http/Controllers/ClinicStaff/ClinicalTriageController.php
└── Models/StudentAppointment.php              [Updated]

DATABASE
└── migrations/2026_05_04_000000_add_consultation_fields_*

ROUTES
└── routes/web.php                             [Updated with /clinical routes]

DOCUMENTATION
├── CLINICAL_TRIAGE_DOCUMENTATION.md           [Full guide]
├── CLINICAL_TRIAGE_IMPLEMENTATION_SUMMARY.md  [What was built]
├── CLINICAL_TRIAGE_QUICKSTART.md              [Getting started]
└── CLINICAL_TRIAGE_REFERENCE_CARD.md          [This file]
```

---

## 🔌 API Endpoints

```typescript
// All routes use auth middleware, prefix: /clinical

// Display the page
GET    /clinical/triage
       Route: clinical.triage.index
       Returns: Vue component via Inertia

// Search patient
GET    /clinical/patient/search?id={id}
       Route: clinical.patient.search
       Returns: { user, program, total_visits, active_cases, ... }

// Get patient history
GET    /clinical/patient/{patientId}/history
       Route: clinical.patient.history
       Returns: [ { id, condition_name, status, date, doctor_name, notes }, ... ]

// Submit consultation
POST   /clinical/consultation
       Route: clinical.consultation.store
       Body: { patient_id, vitals, symptom_assessments, nurse_remarks, follow_up_plan }
       Returns: { message, data: { id, patient_id, ... } }
```

---

## 🎯 Component Props & Events

### PatientProfileCard
```typescript
// Props
<PatientProfileCard :patient="patientSearchResult" />

interface PatientSearchResult {
    id: number
    user: { name, email, student_id, avatar_url }
    program: string
    role: string
    year_level: string
    college: string
    total_visits: number
    active_cases: number
}
```

### PastRecordCard
```typescript
// Props
<PastRecordCard :record="medicalRecord" />

interface MedicalHistoryRecord {
    id: number
    condition_name: string
    status: 'active' | 'resolved' | 'pending'
    date: string
    doctor_name: string
    notes: string
}
```

### ConsultationForm
```typescript
// Props
<ConsultationForm
    :form-data="consultationFormData"
    :is-submitting="boolean"
    :error="string"
    :success="boolean"
    @add-symptom="(regionIdx, symptom) => {}"
    @remove-symptom="(regionIdx, symptomIdx) => {}"
    @add-region="() => {}"
    @remove-region="(regionIdx) => {}"
    @submit="() => {}"
/>

interface ConsultationFormData {
    vitals: { blood_pressure?, temperature? }
    symptom_assessments: [
        { body_region: string, symptoms: string[] },
        ...
    ]
    nurse_remarks: string
    follow_up_plan: {
        requires_follow_up: boolean
        preferred_date?: string
        preferred_time?: string
        reason?: string
    }
}
```

---

## 🪝 Composable API: useClinicalTriage()

```typescript
// Import
import { useClinicalTriage } from '@/composables/useClinicalTriage'

// Destructure what you need
const {
    // Search state
    searchQuery,                    // ref<string>
    isLoadingSearch,               // ref<boolean>
    currentPatient,                // ref<PatientSearchResult | null>
    searchError,                   // ref<string>
    
    // History state
    medicalHistory,                // ref<MedicalHistoryRecord[]>
    isLoadingHistory,              // ref<boolean>
    
    // Form state
    formData,                       // reactive<ConsultationFormData>
    isSubmitting,                  // ref<boolean>
    submitError,                   // ref<string>
    submitSuccess,                 // ref<boolean>
    
    // Computed
    hasValidPatient,               // computed<boolean>
    canSubmitForm,                 // computed<boolean>
    
    // Methods
    fetchPatientRecord,            // async (id) => boolean
    fetchMedicalHistory,           // async (patientId) => void
    addSymptomToRegion,            // (regionIdx, symptom) => void
    removeSymptomFromRegion,       // (regionIdx, symptomIdx) => void
    addSymptomRegion,              // () => void
    removeSymptomRegion,           // (regionIdx) => void
    submitConsultation,            // async () => boolean
    resetForm,                     // () => void
    clearSearch,                   // () => void
} = useClinicalTriage()

// Usage examples
await fetchPatientRecord('2022-12345')
addSymptomToRegion(0, 'Headache')
const success = await submitConsultation()
```

---

## 📊 Database Schema (New Fields)

```sql
ALTER TABLE student_appointments ADD (
    appointment_date         DATETIME NULL,
    chief_complaint          VARCHAR(500) NULL,
    additional_notes         TEXT NULL,
    consultation_vitals      JSON NULL,        -- {"blood_pressure": "120/80", "temperature": 37.2}
    consultation_symptoms    JSON NULL,        -- [{"body_region": "Head", "symptoms": ["Headache"]}]
    follow_up_plan          JSON NULL         -- {"requires_follow_up": true, "preferred_date": "...", ...}
);
```

Sample stored data:
```json
// consultation_vitals
{ "blood_pressure": "120/80", "temperature": 37.2 }

// consultation_symptoms
[
    { "body_region": "Head", "symptoms": ["Headache", "Dizziness"] },
    { "body_region": "Chest", "symptoms": ["Chest pain"] }
]

// follow_up_plan
{
    "requires_follow_up": true,
    "preferred_date": "2026-05-11",
    "preferred_time": "10:00",
    "reason": "Monitor recovery from viral infection"
}
```

---

## ⚙️ Key Configuration

### Body Region Options (ConsultationForm.vue)
```typescript
const bodyRegionOptions = [
    'Head', 'Neck', 'Chest', 'Back',
    'Left Arm', 'Right Arm', 'Left Hand', 'Right Hand',
    'Abdomen', 'Left Leg', 'Right Leg', 'Left Foot', 'Right Foot',
    'Other'
]
```

### Follow-up Time Slots (ConsultationForm.vue)
```typescript
const timeOptions = [
    '08:00', '09:00', '10:00', '11:00', '12:00',
    '14:00', '15:00', '16:00', '17:00'
]
```

### CSRF & Headers (useClinicalTriage.ts)
```typescript
const getCsrfToken = () => 
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''

const jsonHeaders = () => ({
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    'X-CSRF-TOKEN': getCsrfToken(),
    'X-Requested-With': 'XMLHttpRequest'
})
```

---

## 🎨 CSS Classes Used

```
Spacing:      px-3 py-2 gap-4 mt-2 mb-4 ml-3
Sizing:       h-16 w-16 w-full flex-1 
Font:         text-sm font-semibold text-gray-900 uppercase
Color:        text-gray-800 bg-white border-gray-300 text-indigo-500
Radius:       rounded-md rounded-lg rounded-full
Shadow:       shadow-sm shadow-md
Display:      flex inline-flex flex-col gap-4
States:       hover:bg-gray-50 focus:ring-indigo-500 disabled:opacity-25
Animation:    transition duration-200 ease-in-out
Responsive:   sm: lg: grid-cols-1 lg:grid-cols-3
```

---

## 🚨 Error Codes & Messages

```
404: Patient not found
    message: "Patient not found."

404: User not found  
    message: "User not found for this student."

422: Validation failed
    message: "Error submitting consultation" (with details)

500: Server error
    message: "Error searching patient: {error}"
    message: "Error fetching medical history: {error}"
    message: "Error submitting consultation: {error}"

Frontend validation:
    canSubmitForm == false        → "Submit button disabled"
    searchQuery empty            → "Please enter a student/employee ID"
    No symptoms selected         → "At least one symptom required"
    No remarks                   → "Nurse remarks required"
    Follow-up ON but no date     → "Preferred date required"
```

---

## 🧪 Quick Testing Commands

```bash
# Check routes
php artisan route:list | grep clinical

# Run migration
php artisan migrate

# View table schema
php artisan schema:show --table=student_appointments

# Clear route cache
php artisan route:cache

# Run tests
php artisan test tests/Feature/ClinicalTriageTest.php

# Tinker REPL
php artisan tinker
> $user = User::find(1);
> $patient = $user->student;
> $appointments = StudentAppointment::where('student_id', $patient->id)->get();
```

---

## 🔗 Navigation Integration

To add to main navigation:

```typescript
// AuthenticatedLayout.vue or navigation component
const navigationItems = computed(() => [
    // ... other items
    {
        label: 'Clinical Triage',
        href: route('clinical.triage.index'),
        active: route().current('clinical.triage.index'),
    },
])
```

---

## ✅ Quick Validation Checklist

- [x] Patient search works (valid & invalid IDs)
- [x] Medical history loads
- [x] Add/remove symptoms dynamically
- [x] Add/remove body regions
- [x] Follow-up toggle shows/hides fields
- [x] Form validates before submission
- [x] Database record created on submit
- [x] Phase 2 alert shows on Dispense button
- [x] Responsive on mobile
- [x] No console errors
- [x] CSRF token handled
- [x] Auth middleware enforced

---

## 🐛 Debugging Tips

```typescript
// View current form state
console.log(clinicalTriage.formData)

// Check patient data
console.log(clinicalTriage.currentPatient.value)

// Monitor API calls
// Net tab in DevTools → filter by "clinical"

// Check if patient valid
if (clinicalTriage.hasValidPatient.value) { /* ... */ }

// Inspect validation
console.log(clinicalTriage.canSubmitForm.value) // true/false

// Error tracking
if (clinicalTriage.submitError.value) {
    console.error('Submission failed:', clinicalTriage.submitError.value)
}
```

---

## 📱 Responsive Breakpoints

```
Mobile (< 640px):
  - Single column layout
  - Full-width buttons
  
Tablet (≥ 640px):
  - 2 columns may start stacking
  - Good spacing

Desktop (≥ 1024px):
  - 3-column grid (1 left, 2 right)
  - Optimal spacing
```

---

## 🎓 Learning Resources

Located in project root:
1. `CLINICAL_TRIAGE_DOCUMENTATION.md` - Full architectural guide
2. `CLINICAL_TRIAGE_IMPLEMENTATION_SUMMARY.md` - What was built
3. `CLINICAL_TRIAGE_QUICKSTART.md` - Getting started guide
4. `CLINICAL_TRIAGE_REFERENCE_CARD.md` - This file

Code comments in:
- `resources/js/types/clinical.ts` - Type definitions
- `resources/js/composables/useClinicalTriage.ts` - Composable logic
- `app/Http/Controllers/ClinicStaff/ClinicalTriageController.php` - Backend

---

## 🚀 Common Tasks

**Add route to navigation**:
Edit navigation list in layout, add item with `route('clinical.triage.index')`

**Change symptom regions**:
Edit `bodyRegionOptions` array in `ConsultationForm.vue`

**Add new API endpoint**:
Add method in `ClinicalTriageController`, register route in `routes/web.php`

**Modify validation**:
Edit `canSubmitForm` computed or `submitConsultation()` method

**Update form styling**:
Modify Tailwind classes in component `.vue` files (no hardcoded colors)

---

**Last Updated**: May 4, 2026 | **Version**: 1.0 | **Status**: Ready for Testing ✅
