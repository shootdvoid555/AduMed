import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue';

/**
 * Tracks whether an element has scrolled into the viewport, so expensive
 * work (like autoplaying a video) can wait until the section is actually
 * seen rather than running on page load.
 */
export function useInView(target: Ref<HTMLElement | null>) {
    const isInView = ref(false);
    let observer: IntersectionObserver | undefined;

    onMounted(() => {
        if (!target.value || typeof IntersectionObserver === 'undefined') {
            isInView.value = true;
            return;
        }

        observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    isInView.value = true;
                    observer?.disconnect();
                }
            },
            { threshold: 0.3 },
        );
        observer.observe(target.value);
    });

    onBeforeUnmount(() => observer?.disconnect());

    return { isInView };
}

export function prefersReducedMotion(): boolean {
    return (
        typeof window !== 'undefined' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}
