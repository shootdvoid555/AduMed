# Layout Modularity & Reusability

## Overview
A shared `ClinicPortalLayout` component now powers both student and staff portal interfaces, enabling consistent chrome while allowing role-specific navigation and access labels.

## Components

### `ClinicPortalLayout.vue`
**Location**: `resources/js/Layouts/ClinicPortalLayout.vue`

Reusable portal wrapper with:
- **Desktop sidebar** (sticky, 264px width, dark gradient)
- **Mobile responsive nav** (hamburger menu, responsive links)
- **Configurable branding**: `brandTitle`, `brandTagline`
- **Dynamic navigation**: accepts array of nav items with `label`, `href`, `active` state
- **User metadata**: displays `userName`, optional `userMeta` (email, ID, etc.)
- **Customizable access label**: "Staff Access", "Student Access", etc.
- **Logout & profile links**: optional profile href

**Props**:
```typescript
{
  brandTitle: string;
  brandTagline: string;
  homeHref: string;
  navigationItems: { label: string; href: string; active: boolean }[];
  userName: string;
  userMeta?: string | null;
  logoutHref: string;
  profileHref?: string;
  accessLabel?: string; // defaults to 'Access'
}
```

## Consumers

### Staff Portal (`AuthenticatedLayout.vue`)
Uses `ClinicPortalLayout` with:
- Branding: "ADU Dental Clinic" / "Clinic Staff"
- Nav items: Dashboard, Odontogram Test
- Access label: "Staff Access"
- Profile link: enabled

### Student Portal (`SchedulingScaffold.vue`)
Uses `ClinicPortalLayout` with:
- Branding: "ADU Dental Clinic" / "Student Portal"
- Nav items: Book Appointment
- Access label: "Student Access"
- User meta: displays student ID
- Profile link: not applicable (students don't have profile pages)

## RBAC Implementation Pattern

To add new role-specific pages or restrict menu items by role:

1. **Create a layout wrapper** that computes `navigationItems` based on user permissions/role
2. **Pass only permitted nav items** to `ClinicPortalLayout`
3. **Backend can restrict page access** via middleware (e.g., `can:view-staff-pages`)

Example:
```vue
<script setup lang="ts">
const navigationItems = computed(() => {
  const items = [
    { label: 'Dashboard', href: route('dashboard'), active: ... },
  ];
  
  if (can('view.reports')) {
    items.push({ label: 'Reports', href: route('reports.index'), active: ... });
  }
  
  return items;
});
</script>
```

## Future Expansion

- **Clinic staff pages**: create `ClinicStaffLayout` wrapper or extend `AuthenticatedLayout` with additional nav items
- **Admin pages**: reuse `ClinicPortalLayout` with admin-specific branding and nav
- **Role-based nav**: compute menu visibility server-side (in controller) or client-side (from user permissions/role)

## Files Modified
- ✅ Created: `resources/js/Layouts/ClinicPortalLayout.vue`
- ✅ Refactored: `resources/js/Layouts/AuthenticatedLayout.vue`
- ✅ Refactored: `resources/js/Pages/StudentAppointments/SchedulingScaffold.vue`

## Build Status
Frontend build successful (exit code 0). New layout included in production bundle.
