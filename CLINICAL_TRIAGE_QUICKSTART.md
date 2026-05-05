# Clinical Triage - Quick Start Guide for Developers

## 📋 What Was Built?

A complete clinical triage system allowing clinic staff to:
- Search for patients by ID
- View medical history  
- Log new clinical consultations with vitals, symptoms, and follow-up plans
- Dynamic symptom regions with multi-region support

---

## 🚀 Getting Started

### 1️⃣ Database Setup

```bash
# Run migration to add consultation fields to student_appointments
php artisan migrate
```

**Migration adds**:
- `appointment_date` - When consultation occurred
- `chief_complaint` - Primary complaint/regions
- `additional_notes` - Nurse remarks  
- `consultation_vitals` - Vital signs (JSON)
- `consultation_symptoms` - Symptom assessments (JSON)
- `follow_up_plan` - Follow-up details (JSON)

### 2️⃣ Routes Available

All routes automatically added to `routes/web.php`:

| Method | Route | Name | Purpose |
|--------|-------|------|---------|
| GET | `/clinical/triage` | `clinical.triage.index` | Display page |
| GET | `/clinical/patient/search?id=...` | `clinical.patient.search` | Search patient |
| GET | `/clinical/patient/{id}/history` | `clinical.patient.history` | Get history |
| POST | `/clinical/consultation` | `clinical.consultation.store` | Submit consultation |

### 3️⃣ File Locations

```
Frontend:
  resources/js/types/clinical.ts
  resources/js/composables/useClinicalTriage.ts
  resources/js/Components/Clinical/PatientProfileCard.vue
  resources/js/Components/Clinical/PastRecordCard.vue
  resources/js/Components/Clinical/ConsultationForm.vue
  resources/js/Pages/ClinicStaff/ClinicalTriage.vue

Backend:
  app/Http/Controllers/ClinicStaff/ClinicalTriageController.php
  
Database:
  database/migrations/2026_05_04_000000_add_consultation_fields_to_student_appointments_table.php
  
Documentation:
  CLINICAL_TRIAGE_DOCUMENTATION.md
  CLINICAL_TRIAGE_IMPLEMENTATION_SUMMARY.md
```

---

## 🎮 Usage Patterns

### Using the Composable

```typescript
import { useClinicalTriage } from '@/composables/useClinicalTriage';

const { 
    searchQuery,
    currentPatient,
    formData,
    fetchPatientRecord,
    addSymptomToRegion,
    submitConsultation
} = useClinicalTriage();

// Search
await fetchPatientRecord('2022-12345');

// Add symptoms
addSymptomToRegion(0, 'Headache');
addSymptomToRegion(0, 'Dizziness');

// Submit
await submitConsultation();
```

### Accessing Routes

```typescript
// Navigate to triage page
route('clinical.triage.index')

// Search API
route('clinical.patient.search', { id: '2022-12345' })

// History API
route('clinical.patient.history', { patientId: 1 })

// Submission endpoint
route('clinical.consultation.store')
```

---

## 🧩 Component Props & Emits

### PatientProfileCard
```typescript
// Props
interface Props {
    patient: PatientSearchResult;
}
```

### PastRecordCard
```typescript
// Props
interface Props {
    record: MedicalHistoryRecord;
}
```

### ConsultationForm
```typescript
// Props
interface Props {
    formData: ConsultationFormData;
    isSubmitting?: boolean;
    error?: string;
    success?: boolean;
}

// Emits
@add-symptom(regionIndex, symptom)
@remove-symptom(regionIndex, symptomIndex)
@add-region()
@remove-region(regionIndex)
@submit()
```

---

## 🔌 API Examples

### Search Patient
```bash
curl "http://localhost:8000/clinical/patient/search?id=2022-12345" \
  -H "Authorization: Bearer YOUR_TOKEN"
```

**Response** (200):
```json
{
    "id": 1,
    "user": {
        "name": "John Doe",
        "student_id": "2022-12345"
    },
    "program": "Computer Science",
    "total_visits": 5,
    "active_cases": 1
}
```

### Submit Consultation
```bash
curl -X POST "http://localhost:8000/clinical/consultation" \
  -H "Content-Type: application/json" \
  -H "X-CSRF-TOKEN: YOUR_CSRF_TOKEN" \
  -d '{
    "patient_id": 1,
    "vitals": {
        "blood_pressure": "120/80",
        "temperature": 37.2
    },
    "symptom_assessments": [
        {
            "body_region": "Head",
            "symptoms": ["Headache"]
        }
    ],
    "nurse_remarks": "Patient reports mild fever",
    "follow_up_plan": {
        "requires_follow_up": true,
        "preferred_date": "2026-05-11",
        "preferred_time": "10:00",
        "reason": "Monitor fever"
    }
  }'
```

**Response** (201):
```json
{
    "message": "Consultation record submitted successfully.",
    "data": {
        "id": 42,
        "patient_id": 1
    }
}
```

---

## 📱 UI Structure

```
ClinicalTriagePage
├── Search Section (01 ENTER ADAMSON ID)
│   ├── Search Input
│   ├── Clear Button
│   └── Fetch Record Button
│
├── PatientProfileCard (when patient selected)
│   ├── Avatar
│   ├── Name & ID
│   ├── Status Badges
│   └── Stats (Visits, Cases)
│
└── Two-Column Layout
    ├── LEFT: Actions & History
    │   ├── Action Buttons
    │   │   ├── Start New Consultation (Active)
    │   │   └── Dispense Medicine Only (Phase 2)
    │   └── Patient History
    │       └── PastRecordCard (list)
    │
    └── RIGHT: Consultation Form
        ├── 02 CLINICAL DATA ENTRY
        │   ├── Vitals (BP, Temp)
        │   └── Symptoms (Dynamic Regions)
        ├── Nurse Remarks
        ├── 03 DISPOSITION & FOLLOW-UP
        │   ├── Follow-up Toggle
        │   ├── Follow-up Fields (conditional)
        │   └── Reason Input
        └── Submit Button
```

---

## 🎨 Styling Notes

- All components use existing Tailwind CSS utilities
- No custom hex colors - uses Tailwind palette
- Primary: `bg-gray-800`, `text-gray-900`
- Accent: `bg-indigo-500`, `bg-blue-600`
- Interactive states: `hover:`, `focus:`, `disabled:`
- Spacing: Standard increments (`px-3`, `py-2`, `gap-4`)
- Responsive: Mobile-first, breakpoints at `sm:` and `lg:`

---

## 🐛 Common Issues & Solutions

### Issue: Patient not found
**Solution**: Ensure user has an attached Student record and correct ID format

### Issue: Symptoms won't add
**Solution**: Symptom text must be non-empty and not already in list

### Issue: Form won't submit
**Solution**: 
- At least one symptom region must be filled
- Nurse remarks must have content
- If follow-up is ON, date/time/reason must be filled

### Issue: Migration fails
**Solution**: Check field doesn't already exist - migration has safety checks

### Issue: Route not found
**Solution**: Ensure routes/web.php was updated and clear route cache:
```bash
php artisan route:cache
```

---

## ✅ Testing the Implementation

### Manual Testing Flow

1. **Search Patient**
   - Navigate to `/clinical/triage`
   - Enter valid Adamson ID
   - Click "Fetch Record"
   - ✅ Patient profile should display

2. **View History**
   - Patient selected → Left panel shows history
   - ✅ Past appointments display with status, doctor, date

3. **Fill Form**
   - Fill vitals (optional)
   - Add body region
   - Add symptoms to region
   - ✅ Symptoms display as removable pills

4. **Dynamic Arrays**
   - Click "+ Add Another Body Region"
   - ✅ New region block appears
   - Remove region
   - ✅ Region removed (must have > 1)

5. **Follow-up Toggle**
   - Toggle "Requires Follow-up?"
   - ✅ Conditional fields appear
   - Fill date, time, reason
   - ✅ All fields required when toggle ON

6. **Submit Form**
   - Fill all required fields
   - Click "Submit Patient Record"
   - ✅ Success message appears
   - ✅ New StudentAppointment record created
   - ✅ Form can be cleared for next patient

### Database Verification

```sql
-- Check consultation was stored
SELECT id, patient_id, chief_complaint, consultation_vitals, consultation_symptoms 
FROM student_appointments 
WHERE status = 'completed' 
ORDER BY created_at DESC 
LIMIT 1;

-- Verify JSON data
SELECT JSON_EXTRACT(consultation_symptoms, '$[0].body_region') as region FROM student_appointments LIMIT 1;
```

---

## 🔄 Integration Checklist

- [ ] Run migration with `php artisan migrate`
- [ ] Verify StudentAppointment model has new fillable fields
- [ ] Check routes in routes/web.php include clinical namespace
- [ ] Add navigation link to ClinicalTriagePage in sidebar/menu
- [ ] Test with valid patient ID
- [ ] Test form validation
- [ ] Verify database records created
- [ ] Test responsive on mobile
- [ ] Check console for errors
- [ ] Review medical history loading

---

## 📚 Documentation References

- **Full Architecture**: `CLINICAL_TRIAGE_DOCUMENTATION.md`
- **Implementation Details**: `CLINICAL_TRIAGE_IMPLEMENTATION_SUMMARY.md`
- **Type Definitions**: `resources/js/types/clinical.ts` (inline comments)
- **Composable Methods**: `resources/js/composables/useClinicalTriage.ts` (JSDoc)

---

## 🚀 Future Enhancements

Phase 2 & Beyond:

1. **Inventory Integration**
   - Medicine dispensing logic
   - Stock tracking  
   - Implement "Dispense Medicine Only" button

2. **Appointment Auto-Booking**
   - Create follow-up appointments from form
   - Auto-populate based on preferred date/time

3. **Notifications**
   - Email patients of upcoming follow-ups
   - SMS reminders

4. **Export**
   - PDF generation for records
   - Print-friendly layout

5. **Advanced Search**
   - Filter by date range
   - Search by symptoms
   - Analytics dashboard

---

## 💡 Development Tips

### Adding New Symptoms to Dropdown
Edit `ConsultationForm.vue`:
```typescript
const bodyRegionOptions = [
    'Head',
    'Neck',
    // ... add new region here
];
```

### Changing Time Slots
Edit `ConsultationForm.vue`:
```typescript
const timeOptions = [
    '08:00',
    '09:00',
    // ... modify slots here
];
```

### Customizing Validation
Edit `useClinicalTriage.ts`:
```typescript
const submitConsultation = async (): Promise<boolean> => {
    // Add custom validation here
    if (!myCustomCheck()) {
        submitError.value = 'Custom error message';
        return false;
    }
    // ... rest of logic
};
```

### Adding New Computed Properties
Edit `useClinicalTriage.ts`:
```typescript
const myCoolProperty = computed(() => {
    return formData.symptom_assessments.filter(/* ... */);
});
```

---

## 📞 Support & Questions

For detailed information on:
- **Architecture decisions** → See `CLINICAL_TRIAGE_DOCUMENTATION.md`
- **Component APIs** → See individual `.vue` files (inline JSDoc)
- **Type definitions** → See `types/clinical.ts`
- **Composable methods** → See `composables/useClinicalTriage.ts`
- **Backend logic** → See `ClinicalTriageController.php`

---

**Status**: Ready for Testing  
**Version**: 1.0  
**Date**: May 4, 2026
