// Confirm, dismiss or undo a decision on one episode of a tripped
// outbreak-detection rule. Shared by every place a cluster row can be acted
// on (the Symptom Clusters modal, the Active Outbreaks detail modal), so the
// request shape and error handling live in exactly one place.

export type ReviewableCluster = {
    symptom: string;
    unit_type: string;
    unit_name: string;
    patient_type: string;
    episode_start: string;
    episode_end: string | null;
};

export type ReviewResult = {
    id: number;
    status: 'confirmed' | 'dismissed';
    by: string;
    at: string;
    note: string | null;
};

async function request<T>(
    url: string,
    method: 'POST' | 'DELETE',
    body?: Record<string, unknown>,
): Promise<T> {
    const csrf = document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content');
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
        },
        credentials: 'same-origin',
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) {
        throw new Error(`Request to ${url} failed with ${response.status}`);
    }

    return response.status === 204
        ? (undefined as T)
        : ((await response.json()) as T);
}

function review(
    decision: 'confirmed' | 'dismissed',
    cluster: ReviewableCluster,
    note?: string,
): Promise<ReviewResult> {
    return request<ReviewResult>(
        route('dashboard.outbreak-reviews.store'),
        'POST',
        {
            symptom: cluster.symptom,
            unit_type: cluster.unit_type,
            unit_name: cluster.unit_name,
            patient_type: cluster.patient_type,
            episode_start: cluster.episode_start,
            episode_end: cluster.episode_end,
            decision,
            note: note || undefined,
        },
    );
}

export const confirmOutbreak = (cluster: ReviewableCluster, note?: string) =>
    review('confirmed', cluster, note);

export const dismissOutbreak = (cluster: ReviewableCluster, note?: string) =>
    review('dismissed', cluster, note);

export const undoReview = (reviewId: number) =>
    request<void>(
        route('dashboard.outbreak-reviews.destroy', {
            outbreak_review: reviewId,
        }),
        'DELETE',
    );
