<?php

namespace App\Support\Rbac;

final class Role
{
    public const SUPER_ADMIN = 'super_admin';

    public const DIRECTOR = 'director';

    public const NURSE = 'nurse';

    public const PHYSICIAN = 'physician';

    public const DENTIST = 'dentist';

    public const ALL = [
        self::SUPER_ADMIN,
        self::DIRECTOR,
        self::NURSE,
        self::PHYSICIAN,
        self::DENTIST,
    ];

    public const LABELS = [
        self::SUPER_ADMIN => 'Super Admin',
        self::DIRECTOR => 'Director',
        self::NURSE => 'Nurse',
        self::PHYSICIAN => 'Physician',
        self::DENTIST => 'Dentist',
    ];

    /** Role => list of Permission::* keys granted by default. */
    public const DEFAULT_PERMISSIONS = [
        self::SUPER_ADMIN => [
            Permission::OVERVIEW,
            Permission::CLINICAL_TRIAGE,
            Permission::CONSULTATION_DISPENSING,
            Permission::REGISTER_PATIENT,
            Permission::CLINIC_MASTER_SCHEDULE,
            Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER,
            Permission::CLINIC_TRAFFIC_STATUS,
            Permission::CLINIC_TRAFFIC_STATUS_MANAGE,
            Permission::PHYSICIAN_SCHEDULE,
            Permission::DENTIST_SCHEDULE,
            Permission::ODONTOGRAM,
            Permission::INVENTORY,
            Permission::STAFF_MANAGEMENT,
            Permission::PATIENT_MANAGEMENT,
            Permission::PATIENT_ACCOUNT_ADMIN,
            Permission::SYSTEM_SETTINGS,
            Permission::CLINIC_MANAGEMENT,
            Permission::APE_COMPLIANCE,
            Permission::REPORTS,
            Permission::AUDIT_LOG,
        ],
        self::DIRECTOR => [
            Permission::OVERVIEW,
            Permission::CLINICAL_TRIAGE,
            Permission::CONSULTATION_DISPENSING,
            Permission::REGISTER_PATIENT,
            Permission::CLINIC_MASTER_SCHEDULE,
            Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER,
            Permission::CLINIC_TRAFFIC_STATUS,
            Permission::CLINIC_TRAFFIC_STATUS_MANAGE,
            Permission::PHYSICIAN_SCHEDULE,
            Permission::DENTIST_SCHEDULE,
            Permission::ODONTOGRAM,
            Permission::INVENTORY,
            Permission::STAFF_MANAGEMENT,
            Permission::PATIENT_MANAGEMENT,
            Permission::PATIENT_ACCOUNT_ADMIN,
            Permission::SYSTEM_SETTINGS,
            Permission::APE_COMPLIANCE,
            Permission::REPORTS,
            Permission::AUDIT_LOG,
        ],
        self::NURSE => [
            Permission::INVENTORY,
            Permission::CLINICAL_TRIAGE,
            Permission::DISPENSING,
            Permission::OVERVIEW,
            Permission::REGISTER_PATIENT,
            Permission::CLINIC_MASTER_SCHEDULE,
            // Nurses are the on-site staff actually present at a branch, so
            // (unlike CLINIC_MASTER_SCHEDULE_BRANCH_FILTER, which nurses don't
            // get) they're the right default holder of the elevated tier here.
            Permission::CLINIC_TRAFFIC_STATUS,
            Permission::CLINIC_TRAFFIC_STATUS_MANAGE,
            Permission::PHYSICIAN_SCHEDULE,
            Permission::DENTIST_SCHEDULE,
            Permission::REPORTS,
        ],
        self::PHYSICIAN => [
            Permission::CONSULTATION_DISPENSING,
            Permission::PHYSICIAN_SCHEDULE,
            Permission::APE_COMPLIANCE,
            Permission::PATIENT_MANAGEMENT,
            Permission::REPORTS,
        ],
        self::DENTIST => [
            Permission::ODONTOGRAM,
            Permission::DENTIST_SCHEDULE,
            Permission::PATIENT_MANAGEMENT,
            Permission::REPORTS,
        ],
    ];
}
