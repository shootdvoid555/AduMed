import { onBeforeUnmount, ref, watch, type Ref } from 'vue';

// Whether the current unread state has already been announced. Module-level so
// the layout remounting on each page navigation does not replay the pulse.
let announced = false;

/**
 * `pulsing` is true for a short time when unread state first appears, then
 * false again while unread items still exist. It resets once none remain.
 */
export function useUnreadIndicator(hasUnread: Ref<boolean>, durationMs = 2000) {
    const pulsing = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;

    watch(
        hasUnread,
        (unread) => {
            if (!unread) {
                announced = false;
                pulsing.value = false;
            } else if (!announced) {
                announced = true;
                pulsing.value = true;
                clearTimeout(timer);
                timer = setTimeout(() => (pulsing.value = false), durationMs);
            }
        },
        { immediate: true },
    );

    onBeforeUnmount(() => clearTimeout(timer));

    return { pulsing };
}
