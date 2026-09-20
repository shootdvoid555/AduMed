export interface Report {
    key: string;
    name: string;
    category: 'clinical' | 'inventory' | 'operations';
    routeName: string;
    built: boolean;
}

export const reportsCatalog: Report[] = [
    // Clinical & Triage
    {
        key: 'disease-trend',
        name: 'Annual Disease Trend Summary',
        category: 'clinical',
        routeName: 'reports.disease-trend',
        built: true,
    },
    {
        key: 'outbreak-monitoring',
        name: 'Outbreak Monitoring & Threshold Alerts',
        category: 'clinical',
        routeName: 'reports.outbreak-monitoring',
        built: true,
    },
    {
        key: 'patient-demographics',
        name: 'Patient Demographics by College',
        category: 'clinical',
        routeName: 'reports.patient-demographics',
        built: true,
    },
    // Inventory & Pharmacy
    {
        key: 'inventory-status',
        name: 'Inventory Status Report',
        category: 'inventory',
        routeName: 'reports.inventory-status',
        built: true,
    },
    {
        key: 'dispensation-summary',
        name: 'Clinic Dispensation Summary',
        category: 'inventory',
        routeName: 'reports.dispensation-summary',
        built: true,
    },
    {
        key: 'expiring-medicines',
        name: 'Expiring Medicines List (Batches)',
        category: 'inventory',
        routeName: 'reports.expiring-medicines',
        built: true,
    },
    // Appointments & Operations
    {
        key: 'foot-traffic',
        name: 'Daily Clinic Foot Traffic',
        category: 'operations',
        routeName: 'reports.foot-traffic',
        built: true,
    },
    {
        key: 'provider-utilization',
        name: 'Provider Schedule Utilization',
        category: 'operations',
        routeName: 'reports.provider-utilization',
        built: true,
    },
    {
        key: 'ape-compliance',
        name: 'APE (Annual Physical Exam) Compliance Report',
        category: 'operations',
        routeName: 'reports.ape-compliance',
        built: true,
    },
];

export const reportCategories = [
    { key: 'clinical', label: 'Clinical & Triage' },
    { key: 'inventory', label: 'Inventory & Pharmacy' },
    { key: 'operations', label: 'Appointments & Operations' },
];
