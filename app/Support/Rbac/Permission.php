<?php

namespace App\Support\Rbac;

final class Permission
{
    public const INVENTORY = 'inventory';

    public const CLINICAL_TRIAGE = 'clinical_triage';

    public const CONSULTATION_DISPENSING = 'consultation_dispensing';

    public const DISPENSING = 'dispensing';

    public const OVERVIEW = 'overview';

    public const REGISTER_PATIENT = 'register_patient';

    public const CLINIC_MASTER_SCHEDULE = 'clinic_master_schedule';

    /**
     * Lets global-access staff (clinic_branch = null) switch the Master
     * Schedule view between clinic branches. Meaningless without
     * CLINIC_MASTER_SCHEDULE itself, and irrelevant to branch-scoped staff,
     * who are always locked to their own branch regardless of this permission.
     */
    public const CLINIC_MASTER_SCHEDULE_BRANCH_FILTER = 'clinic_master_schedule_branch_filter';

    /** Base/view tier for the Master Schedule's clinic traffic status card. */
    public const CLINIC_TRAFFIC_STATUS = 'clinic_traffic_status';

    /**
     * Elevated tier: lets a branch-scoped staff member set their own branch's
     * traffic status. Effective view access is VIEW OR MANAGE — holding this
     * key alone is enough to both see and change the status, an admin does
     * not need to grant both keys. Global staff never get write access
     * through this key regardless of whether they hold it (see
     * ClinicTrafficStatusController), mirroring how CLINIC_MASTER_SCHEDULE_
     * BRANCH_FILTER is a capability that only makes sense for a staff member
     * who actually has one concrete branch to act on.
     */
    public const CLINIC_TRAFFIC_STATUS_MANAGE = 'clinic_traffic_status_manage';

    public const PHYSICIAN_SCHEDULE = 'physician_schedule';

    public const DENTIST_SCHEDULE = 'dentist_schedule';

    public const ODONTOGRAM = 'odontogram';

    public const STAFF_MANAGEMENT = 'staff_management';

    public const PATIENT_MANAGEMENT = 'patient_management';

    public const SYSTEM_SETTINGS = 'system_settings';

    public const API_TESTING = 'api_testing';

    public const APE_COMPLIANCE = 'ape_compliance';

    public const CLINIC_MANAGEMENT = 'clinic_management';

    public const REPORTS = 'reports';

    public const ALL = [
        self::INVENTORY,
        self::CLINICAL_TRIAGE,
        self::CONSULTATION_DISPENSING,
        self::DISPENSING,
        self::OVERVIEW,
        self::REGISTER_PATIENT,
        self::CLINIC_MASTER_SCHEDULE,
        self::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER,
        self::CLINIC_TRAFFIC_STATUS,
        self::CLINIC_TRAFFIC_STATUS_MANAGE,
        self::PHYSICIAN_SCHEDULE,
        self::DENTIST_SCHEDULE,
        self::ODONTOGRAM,
        self::STAFF_MANAGEMENT,
        self::PATIENT_MANAGEMENT,
        self::SYSTEM_SETTINGS,
        self::API_TESTING,
        self::CLINIC_MANAGEMENT,
        self::APE_COMPLIANCE,
        self::REPORTS,
    ];

    /**
     * Where a staff member should land — after login, and via the navbar
     * logo — if they hold the given permission. Checked in this order, so
     * put the most "home page"-like permission first; the first key the
     * viewer actually has wins. Centralised here instead of hardcoding a
     * route in the login controller / navbar, since not every role has
     * "overview" (physicians and dentists don't).
     */
    public const LANDING_ROUTES = [
        self::OVERVIEW => 'dashboard',
        self::CONSULTATION_DISPENSING => 'clinical.triage.index',
        self::CLINICAL_TRIAGE => 'clinical.triage.index',
        self::ODONTOGRAM => 'clinic-staff.odontogram',
        self::CLINIC_MASTER_SCHEDULE => 'clinic.master.schedule',
        self::PHYSICIAN_SCHEDULE => 'physician.schedule',
        self::DENTIST_SCHEDULE => 'dentist.schedule',
        self::INVENTORY => 'inventory.dashboard',
        self::REGISTER_PATIENT => 'clinical.patients.register',
        self::STAFF_MANAGEMENT => 'staff.management.index',
        self::PATIENT_MANAGEMENT => 'patient.management.index',
        self::SYSTEM_SETTINGS => 'system.settings.edit',
        self::API_TESTING => 'clinical.notifications.test',
        self::REPORTS => 'reports.index',
    ];

    /** Fallback when a staff member holds none of the above — always reachable. */
    public const FALLBACK_ROUTE = 'profile.edit';

    /** Human-readable label per key, for the staff management override UI. */
    public const LABELS = [
        self::INVENTORY => 'Inventory',
        self::CLINICAL_TRIAGE => 'Clinical Triage',
        self::CONSULTATION_DISPENSING => 'Consultation / Dispensing',
        self::DISPENSING => 'Dispensing',
        self::OVERVIEW => 'Overview',
        self::REGISTER_PATIENT => 'Register Patient',
        self::CLINIC_MASTER_SCHEDULE => 'Master Schedule',
        self::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER => 'Master Schedule — Branch Filter',
        self::CLINIC_TRAFFIC_STATUS => 'Clinic Traffic Status',
        self::CLINIC_TRAFFIC_STATUS_MANAGE => 'Clinic Traffic Status — Manage',
        self::PHYSICIAN_SCHEDULE => 'Physician Schedule',
        self::DENTIST_SCHEDULE => 'Dentist Schedule',
        self::ODONTOGRAM => 'Odontogram',
        self::STAFF_MANAGEMENT => 'Staff Management',
        self::PATIENT_MANAGEMENT => 'Patient Management',
        self::SYSTEM_SETTINGS => 'System Settings',
        self::API_TESTING => 'API Testing Tools',
        self::CLINIC_MANAGEMENT => 'Clinic Branches',
        self::APE_COMPLIANCE => 'APE Compliance',
        self::REPORTS => 'Reports',
    ];
}
