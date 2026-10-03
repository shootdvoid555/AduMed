import { reactive } from 'vue';

export type CardFeedback = { type: 'success' | 'error'; message: string };

const DISMISS_AFTER_MS = 6000;

/**
 * Per-lab-test feedback shown inline on the card that was acted on, instead of a
 * global toast (which renders behind the APE modal's backdrop).
 */
export function useApeFeedback() {
    const feedbackByTest = reactive<Record<number, CardFeedback>>({});
    const timers = new Map<number, ReturnType<typeof setTimeout>>();

    const setFeedback = (testId: number, type: CardFeedback['type'], message: string) => {
        clearTimeout(timers.get(testId));
        feedbackByTest[testId] = { type, message };
        timers.set(
            testId,
            setTimeout(() => {
                delete feedbackByTest[testId];
                timers.delete(testId);
            }, DISMISS_AFTER_MS),
        );
    };

    return { feedbackByTest, setFeedback };
}
