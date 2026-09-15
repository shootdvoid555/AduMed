import type { NavigationItem } from '@/Layouts/ClinicPortalLayout.vue';
import {
    computed,
    toValue,
    type ComputedRef,
    type MaybeRefOrGetter,
} from 'vue';

export type PatientType = 'student' | 'employee';

/**
 * The patient sidebar, in one place.
 *
 * Students and employees get the identical portal; only the route-name prefix
 * differs, which is why every href goes through `routeName()`. This used to be
 * copy-pasted into each page, and a page added later would silently ship a
 * stale menu.
 */
export function usePatientNavigation(
    patientType: MaybeRefOrGetter<PatientType>,
    notificationCount: MaybeRefOrGetter<number>,
    apeEligible: MaybeRefOrGetter<boolean> = false,
): ComputedRef<NavigationItem[]> {
    return computed<NavigationItem[]>(() => {
        const routeName = (name: string) => `${toValue(patientType)}.${name}`;
        const item = (
            label: string,
            name: string,
            icon: NavigationItem['icon'],
            count?: number,
        ) => ({
            label,
            href: route(routeName(name)),
            active: route().current(routeName(name)),
            icon,
            ...(count === undefined ? {} : { count }),
        });

        return [
            item('Home', 'home', 'home'),
            item('Book Appointment', 'appointments.index', 'calendar'),
            item('Appointment History', 'appointments.history', 'hourglass'),
            item(
                'Notifications',
                'appointments.notifications',
                'bell',
                toValue(notificationCount),
            ),
            // Regular students have no APE requirement — only employees and
            // student assistants do — so this entry hides itself for them.
            ...(toValue(apeEligible)
                ? [item('APE Compliance', 'ape.compliance.index', 'check-circle')]
                : []),
            item('Account', 'account.edit', 'user-circle'),
        ];
    });
}

/**
 * Where the portal's logo and the layout's account menu should point. Both
 * shells need it, and both used to hardcode the booking page.
 */
export function usePatientLinks(patientType: MaybeRefOrGetter<PatientType>) {
    return {
        homeHref: computed(() => route(`${toValue(patientType)}.home`)),
        profileHref: computed(() =>
            route(`${toValue(patientType)}.account.edit`),
        ),
    };
}
