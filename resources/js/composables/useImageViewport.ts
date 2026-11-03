import { computed, ref } from 'vue';

export type Size = { w: number; h: number };
export type Point = { x: number; y: number };
export type Rotation = 0 | 90 | 180 | 270;

/** Zoom is relative to the fitted size, so 1 always means "fit to screen". */
export const MIN_ZOOM = 1;
export const MAX_ZOOM = 5;
/** Even a small image may be enlarged to at least this absolute scale. */
const MIN_ABSOLUTE_MAX_SCALE = 3;
export const ZOOM_STEP = 1.25;
export const DOUBLE_TAP_ZOOM = 2;

const rotatedSize = (natural: Size, rotation: Rotation): Size =>
    rotation === 90 || rotation === 270
        ? { w: natural.h, h: natural.w }
        : natural;

/**
 * The scale at which the whole (rotated) image fits the stage. Never above 1,
 * so a small image is shown at its own size instead of being blown up.
 */
export function fitScale(
    stage: Size,
    natural: Size,
    rotation: Rotation,
): number {
    const rotated = rotatedSize(natural, rotation);
    if (!stage.w || !stage.h || !rotated.w || !rotated.h) return 1;
    return Math.min(stage.w / rotated.w, stage.h / rotated.h, 1);
}

export const clampZoom = (zoom: number, fit: number): number => {
    const max = Math.max(MAX_ZOOM, MIN_ABSOLUTE_MAX_SCALE / (fit || 1));
    return Math.min(max, Math.max(MIN_ZOOM, zoom));
};

/** Keeps the image from being dragged off the stage; centred when it fits. */
export function clampPan(
    pan: Point,
    stage: Size,
    natural: Size,
    rotation: Rotation,
    scale: number,
): Point {
    const rotated = rotatedSize(natural, rotation);
    const limitX = Math.max(0, (rotated.w * scale - stage.w) / 2);
    const limitY = Math.max(0, (rotated.h * scale - stage.h) / 2);
    return {
        // `|| 0` turns a negative zero into a plain zero.
        x: Math.min(limitX, Math.max(-limitX, pan.x)) || 0,
        y: Math.min(limitY, Math.max(-limitY, pan.y)) || 0,
    };
}

/**
 * Pan that keeps the image point under `anchor` (relative to the stage centre)
 * fixed while the scale changes from `from` to `to`.
 */
export function panForZoom(
    pan: Point,
    anchor: Point,
    from: number,
    to: number,
): Point {
    if (!from) return pan;
    const ratio = to / from;
    return {
        x: anchor.x - (anchor.x - pan.x) * ratio,
        y: anchor.y - (anchor.y - pan.y) * ratio,
    };
}

export function useImageViewport() {
    const stage = ref<Size>({ w: 0, h: 0 });
    const natural = ref<Size>({ w: 0, h: 0 });
    const rotation = ref<Rotation>(0);
    const zoom = ref(1);
    const pan = ref<Point>({ x: 0, y: 0 });

    const fit = computed(() =>
        fitScale(stage.value, natural.value, rotation.value),
    );
    const scale = computed(() => fit.value * zoom.value);
    const isZoomed = computed(() => zoom.value > MIN_ZOOM + 0.001);
    const zoomPercent = computed(() => Math.round(zoom.value * 100));

    const clampedPan = computed(() =>
        clampPan(
            pan.value,
            stage.value,
            natural.value,
            rotation.value,
            scale.value,
        ),
    );

    const transform = computed(
        () =>
            `translate(${clampedPan.value.x}px, ${clampedPan.value.y}px) rotate(${rotation.value}deg) scale(${scale.value})`,
    );

    const setStage = (size: Size) => {
        stage.value = size;
        pan.value = clampedPan.value;
    };

    const setNatural = (size: Size) => {
        natural.value = size;
    };

    const reset = () => {
        zoom.value = 1;
        pan.value = { x: 0, y: 0 };
    };

    /** New file: forget the old image completely. */
    const resetAll = () => {
        reset();
        rotation.value = 0;
        natural.value = { w: 0, h: 0 };
    };

    /** Zoom to an absolute factor, keeping `anchor` (stage-centre relative) still. */
    const zoomTo = (next: number, anchor: Point = { x: 0, y: 0 }) => {
        const target = clampZoom(next, fit.value);
        const from = scale.value;
        const startPan = clampedPan.value;
        const to = fit.value * target;
        zoom.value = target;
        pan.value = clampPan(
            panForZoom(startPan, anchor, from, to),
            stage.value,
            natural.value,
            rotation.value,
            to,
        );
        if (target <= MIN_ZOOM + 0.001) pan.value = { x: 0, y: 0 };
    };

    const zoomBy = (factor: number, anchor?: Point) =>
        zoomTo(zoom.value * factor, anchor);

    const zoomIn = () => zoomBy(ZOOM_STEP);
    const zoomOut = () => zoomBy(1 / ZOOM_STEP);

    const panBy = (dx: number, dy: number) => {
        if (!isZoomed.value) return;
        pan.value = clampPan(
            { x: clampedPan.value.x + dx, y: clampedPan.value.y + dy },
            stage.value,
            natural.value,
            rotation.value,
            scale.value,
        );
    };

    /** View-only 90 degree turn. The view is re-fitted every time. */
    const rotate = (direction: 1 | -1) => {
        rotation.value = ((rotation.value + direction * 90 + 360) %
            360) as Rotation;
        reset();
    };

    const toggleZoom = (anchor?: Point) => {
        if (isZoomed.value) reset();
        else zoomTo(DOUBLE_TAP_ZOOM, anchor);
    };

    return {
        stage,
        natural,
        rotation,
        zoom,
        fit,
        scale,
        isZoomed,
        zoomPercent,
        transform,
        setStage,
        setNatural,
        reset,
        resetAll,
        zoomTo,
        zoomBy,
        zoomIn,
        zoomOut,
        panBy,
        rotate,
        toggleZoom,
    };
}
