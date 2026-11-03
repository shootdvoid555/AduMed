<script lang="ts">
export type ViewerItem = {
    url: string;
    filename: string | null;
    mimeType: string | null;
    fileSize?: number | null;
};
</script>

<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import {
    useImageViewport,
    type Point,
} from '@/composables/useImageViewport';
import { formatBytes, typeLabel, viewerKind } from '@/fileViewer';
import {
    computed,
    onBeforeUnmount,
    nextTick,
    onMounted,
    ref,
    useId,
    watch,
} from 'vue';

const props = defineProps<{
    show: boolean;
    // Single file (what the old preview modal took).
    fileUrl?: string | null;
    filename?: string | null;
    mimeType?: string | null;
    fileSize?: number | null;
    // Several files: previous/next appear. `index` is the one to open first.
    items?: ViewerItem[];
    index?: number;
}>();

const emit = defineEmits<{
    close: [];
    'update:index': [index: number];
}>();

const PDF_LOAD_TIMEOUT_MS = 15000;
const PAN_KEY_STEP = 80;
const TAP_MAX_MS = 300;
const TAP_MAX_MOVE = 10;
const DOUBLE_TAP_RADIUS = 30;

const titleId = `viewer-title-${useId()}`;
const dialogEl = ref<HTMLDialogElement | null>(null);
const stageEl = ref<HTMLElement | null>(null);

const viewport = useImageViewport();

const list = computed<ViewerItem[]>(() => {
    if (props.items?.length) return props.items;
    if (props.fileUrl) {
        return [
            {
                url: props.fileUrl,
                filename: props.filename ?? null,
                mimeType: props.mimeType ?? null,
                fileSize: props.fileSize ?? null,
            },
        ];
    }
    return [];
});

const currentIndex = ref(0);
const current = computed(() => list.value[currentIndex.value] ?? null);
const kind = computed(() =>
    current.value
        ? viewerKind(current.value.mimeType, current.value.filename)
        : 'other',
);
const displayName = computed(() => current.value?.filename || 'Document');
const meta = computed(() => {
    if (!current.value) return '';
    return [
        typeLabel(current.value.mimeType, current.value.filename),
        formatBytes(current.value.fileSize),
    ]
        .filter(Boolean)
        .join(' · ');
});

type LoadStatus = 'loading' | 'ready' | 'error';
const status = ref<LoadStatus>('loading');
const imageReady = computed(
    () => kind.value === 'image' && status.value === 'ready',
);

// --- Announcements for screen readers -------------------------------------
const announcement = ref('');
let announceTimer: ReturnType<typeof setTimeout> | undefined;
const announce = (message: string, delay = 0) => {
    clearTimeout(announceTimer);
    announceTimer = setTimeout(() => (announcement.value = message), delay);
};

// --- Opening, closing, loading --------------------------------------------
let previousOverflow = '';
let pdfTimer: ReturnType<typeof setTimeout> | undefined;

const startLoad = () => {
    clearTimeout(pdfTimer);
    viewport.resetAll();
    status.value = kind.value === 'other' || !current.value ? 'ready' : 'loading';

    if (kind.value === 'pdf') {
        // An iframe reports no error for a failed request, so a document that
        // never finishes loading is treated as failed.
        pdfTimer = setTimeout(() => {
            if (status.value === 'loading') status.value = 'error';
        }, PDF_LOAD_TIMEOUT_MS);
    }
};

const open = async () => {
    if (!dialogEl.value || dialogEl.value.open) return;

    previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    const last = Math.max(0, list.value.length - 1);
    currentIndex.value = Math.min(Math.max(props.index ?? 0, 0), last);
    startLoad();

    // The content is rendered only while open; wait for it so the close
    // button (autofocus) exists when the dialog takes focus.
    await nextTick();
    if (props.show && dialogEl.value && !dialogEl.value.open) {
        dialogEl.value.showModal();
    }

    if (list.value.length > 1) {
        announce(`File ${currentIndex.value + 1} of ${list.value.length}`);
    }
};

const dismiss = () => {
    clearTimeout(pdfTimer);
    clearTimeout(announceTimer);
    announcement.value = '';
    if (dialogEl.value?.open) dialogEl.value.close();
    document.body.style.overflow = previousOverflow;
};

watch(
    () => props.show,
    (show) => (show ? open() : dismiss()),
);
onMounted(() => {
    if (props.show) open();
});

watch(currentIndex, () => {
    startLoad();
    emit('update:index', currentIndex.value);
    announce(`File ${currentIndex.value + 1} of ${list.value.length}`);
});

const go = (step: -1 | 1) => {
    const next = currentIndex.value + step;
    if (next < 0 || next >= list.value.length) return;
    currentIndex.value = next;
};

// --- Stage size ------------------------------------------------------------
let observer: ResizeObserver | undefined;
const measure = () => {
    const el = stageEl.value;
    if (el) viewport.setStage({ w: el.clientWidth, h: el.clientHeight });
};

watch(
    stageEl,
    (el) => {
        observer?.disconnect();
        observer = undefined;
        if (el && typeof ResizeObserver !== 'undefined') {
            observer = new ResizeObserver(measure);
            observer.observe(el);
        }
        measure();
    },
    { flush: 'post' },
);

// --- Image / PDF events ----------------------------------------------------
const onImageLoad = (event: Event) => {
    const img = event.target as HTMLImageElement;
    if (!img.naturalWidth || !img.naturalHeight) {
        status.value = 'error';
        return;
    }
    viewport.setNatural({ w: img.naturalWidth, h: img.naturalHeight });
    measure();
    status.value = 'ready';
};

const onLoadError = () => {
    clearTimeout(pdfTimer);
    status.value = 'error';
};

const onFrameLoad = () => {
    clearTimeout(pdfTimer);
    if (status.value === 'loading') status.value = 'ready';
};

const imageStyle = computed(() => {
    const { w, h } = viewport.natural.value;
    return {
        width: `${w}px`,
        height: `${h}px`,
        marginLeft: `${-w / 2}px`,
        marginTop: `${-h / 2}px`,
        transform: viewport.transform.value,
        // The browser already applies the photo's own EXIF orientation. Say so
        // explicitly so it is never lost, and never rotate for EXIF ourselves.
        imageOrientation: 'from-image',
    };
});

// --- Pointer gestures (mouse, pen, touch) ----------------------------------
type Tracked = Point & { startX: number; startY: number; startTime: number };
const pointers = new Map<number, Tracked>();
let pinch: { distance: number; mid: Point } | null = null;
let gestureMoved = false;
let lastTap: { time: number; x: number; y: number } | null = null;

const toStage = (clientX: number, clientY: number): Point => {
    const rect = stageEl.value?.getBoundingClientRect();
    if (!rect) return { x: 0, y: 0 };
    return {
        x: clientX - rect.left - rect.width / 2,
        y: clientY - rect.top - rect.height / 2,
    };
};

const pinchState = () => {
    const [a, b] = [...pointers.values()];
    return {
        distance: Math.hypot(a.x - b.x, a.y - b.y),
        mid: toStage((a.x + b.x) / 2, (a.y + b.y) / 2),
    };
};

const onPointerDown = (event: PointerEvent) => {
    if (!imageReady.value) return;
    if (event.pointerType === 'mouse' && event.button !== 0) return;

    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
    pointers.set(event.pointerId, {
        x: event.clientX,
        y: event.clientY,
        startX: event.clientX,
        startY: event.clientY,
        startTime: Date.now(),
    });

    if (pointers.size === 1) gestureMoved = false;
    if (pointers.size === 2) {
        gestureMoved = true;
        pinch = pinchState();
    }
};

const onPointerMove = (event: PointerEvent) => {
    const tracked = pointers.get(event.pointerId);
    if (!tracked) return;

    const dx = event.clientX - tracked.x;
    const dy = event.clientY - tracked.y;
    tracked.x = event.clientX;
    tracked.y = event.clientY;

    if (
        Math.hypot(event.clientX - tracked.startX, event.clientY - tracked.startY) >
        TAP_MAX_MOVE
    ) {
        gestureMoved = true;
    }

    if (pointers.size >= 2 && pinch) {
        const next = pinchState();
        if (pinch.distance > 0) {
            viewport.zoomBy(next.distance / pinch.distance, next.mid);
        }
        viewport.panBy(next.mid.x - pinch.mid.x, next.mid.y - pinch.mid.y);
        pinch = next;
        return;
    }

    // One pointer: pan, and only when zoomed in.
    viewport.panBy(dx, dy);
};

const onPointerEnd = (event: PointerEvent) => {
    const tracked = pointers.get(event.pointerId);
    if (!tracked) return;
    pointers.delete(event.pointerId);
    pinch = null;

    const wasTap =
        event.type === 'pointerup' &&
        !gestureMoved &&
        pointers.size === 0 &&
        Date.now() - tracked.startTime <= TAP_MAX_MS;
    if (!wasTap) return;

    const now = Date.now();
    if (
        lastTap &&
        now - lastTap.time <= TAP_MAX_MS * 1.5 &&
        Math.hypot(event.clientX - lastTap.x, event.clientY - lastTap.y) <=
            DOUBLE_TAP_RADIUS
    ) {
        lastTap = null;
        viewport.toggleZoom(toStage(event.clientX, event.clientY));
    } else {
        lastTap = { time: now, x: event.clientX, y: event.clientY };
    }
};

const onWheel = (event: WheelEvent) => {
    if (!imageReady.value) return;
    event.preventDefault();
    const unit = event.deltaMode === 1 ? 16 : 1;
    const sensitivity = event.ctrlKey ? 0.01 : 0.0015;
    viewport.zoomBy(
        Math.exp(-event.deltaY * unit * sensitivity),
        toStage(event.clientX, event.clientY),
    );
};

// --- Keyboard ---------------------------------------------------------------
const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        // Stop here so a page-level Escape handler (the APE detail dialog
        // behind this viewer) does not close as well.
        event.preventDefault();
        event.stopPropagation();
        emit('close');
        return;
    }
    if (event.ctrlKey || event.metaKey || event.altKey) return;

    const handled = (): void => event.preventDefault();
    const canMove = imageReady.value && viewport.isZoomed.value;

    switch (event.key) {
        case 'ArrowLeft':
            if (canMove) viewport.panBy(PAN_KEY_STEP, 0);
            else go(-1);
            handled();
            return;
        case 'ArrowRight':
            if (canMove) viewport.panBy(-PAN_KEY_STEP, 0);
            else go(1);
            handled();
            return;
        case 'ArrowUp':
            if (canMove) {
                viewport.panBy(0, PAN_KEY_STEP);
                handled();
            }
            return;
        case 'ArrowDown':
            if (canMove) {
                viewport.panBy(0, -PAN_KEY_STEP);
                handled();
            }
            return;
    }

    if (!imageReady.value) return;

    switch (event.key) {
        case '+':
        case '=':
            viewport.zoomIn();
            handled();
            return;
        case '-':
        case '_':
            viewport.zoomOut();
            handled();
            return;
        case '0':
            viewport.reset();
            handled();
            return;
        case 'r':
            viewport.rotate(1);
            handled();
            return;
        case 'R':
            viewport.rotate(-1);
            handled();
            return;
    }
};

// Zoom and rotation are announced once the user stops, not on every wheel tick.
watch(viewport.zoomPercent, (percent) => {
    if (imageReady.value) announce(`Zoom ${percent}%`, 400);
});
watch(viewport.rotation, (degrees) => {
    if (imageReady.value) announce(`Rotated to ${degrees} degrees`, 100);
});

onBeforeUnmount(() => {
    observer?.disconnect();
    clearTimeout(pdfTimer);
    clearTimeout(announceTimer);
    if (dialogEl.value?.open) document.body.style.overflow = previousOverflow;
});

// Every control is at least 44px and shows a visible focus ring.
const buttonClass =
    'inline-flex h-11 min-w-11 items-center justify-center gap-2 rounded-md px-2 text-sm font-semibold text-white hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-sky disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent';
const cardButtonClass =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-md px-4 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700';
</script>

<template>
    <dialog
        ref="dialogEl"
        class="fixed inset-0 m-0 h-[100dvh] max-h-none w-full max-w-none border-0 bg-transparent p-0 backdrop:bg-black/70"
        :aria-labelledby="titleId"
        @cancel.prevent="emit('close')"
        @keydown="onKeydown"
    >
        <div v-if="show" class="flex h-full flex-col bg-slate-900 text-white">
            <header class="bg-ink">
                <div
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2"
                >
                    <div class="min-w-0 basis-full sm:flex-1 sm:basis-auto">
                        <p
                            :id="titleId"
                            class="truncate text-sm font-semibold"
                        >
                            {{ displayName }}
                        </p>
                        <p class="truncate text-xs text-slate-300">
                            {{ meta }}
                        </p>
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-x-1 gap-y-1"
                        role="toolbar"
                        aria-label="Document viewer controls"
                    >
                        <template v-if="list.length > 1">
                            <button
                                type="button"
                                :class="buttonClass"
                                aria-label="Previous file"
                                title="Previous file (Left arrow)"
                                :disabled="currentIndex === 0"
                                @click="go(-1)"
                            >
                                <AppIcon
                                    name="chevron-left"
                                    class="h-5 w-5"
                                />
                            </button>
                            <span
                                class="min-w-[4.5rem] px-1 text-center text-sm"
                            >
                                {{ currentIndex + 1 }} of {{ list.length }}
                            </span>
                            <button
                                type="button"
                                :class="buttonClass"
                                aria-label="Next file"
                                title="Next file (Right arrow)"
                                :disabled="currentIndex === list.length - 1"
                                @click="go(1)"
                            >
                                <AppIcon
                                    name="chevron-right"
                                    class="h-5 w-5"
                                />
                            </button>
                            <span
                                class="mx-1 hidden h-6 w-px bg-white/25 sm:block"
                                aria-hidden="true"
                            />
                        </template>

                        <template v-if="kind === 'image'">
                            <button
                                type="button"
                                :class="buttonClass"
                                aria-label="Zoom out"
                                title="Zoom out (-)"
                                :disabled="!imageReady || !viewport.isZoomed.value"
                                @click="viewport.zoomOut()"
                            >
                                <AppIcon name="zoom-out" class="h-5 w-5" />
                            </button>
                            <button
                                type="button"
                                :class="[buttonClass, 'min-w-[4rem] tabular-nums']"
                                :aria-label="`Fit to screen. Current zoom ${viewport.zoomPercent.value}%`"
                                title="Fit to screen (0)"
                                :disabled="!imageReady"
                                @click="viewport.reset()"
                            >
                                {{ viewport.zoomPercent.value }}%
                            </button>
                            <button
                                type="button"
                                :class="buttonClass"
                                aria-label="Zoom in"
                                title="Zoom in (+)"
                                :disabled="!imageReady"
                                @click="viewport.zoomIn()"
                            >
                                <AppIcon name="zoom-in" class="h-5 w-5" />
                            </button>
                            <span
                                class="mx-1 hidden h-6 w-px bg-white/25 sm:block"
                                aria-hidden="true"
                            />
                            <button
                                type="button"
                                :class="buttonClass"
                                aria-label="Rotate left"
                                title="Rotate left (Shift+R)"
                                :disabled="!imageReady"
                                @click="viewport.rotate(-1)"
                            >
                                <AppIcon name="rotate-left" class="h-5 w-5" />
                            </button>
                            <button
                                type="button"
                                :class="buttonClass"
                                aria-label="Rotate right"
                                title="Rotate right (R)"
                                :disabled="!imageReady"
                                @click="viewport.rotate(1)"
                            >
                                <AppIcon name="rotate-right" class="h-5 w-5" />
                            </button>
                            <span
                                class="mx-1 hidden h-6 w-px bg-white/25 sm:block"
                                aria-hidden="true"
                            />
                        </template>

                        <a
                            v-if="current"
                            :href="current.url"
                            :download="current.filename ?? ''"
                            :class="buttonClass"
                            aria-label="Download"
                            title="Download"
                        >
                            <AppIcon name="download" class="h-5 w-5" />
                        </a>
                        <a
                            v-if="current"
                            :href="current.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            :class="buttonClass"
                            aria-label="Open in new tab"
                            title="Open in new tab"
                        >
                            <AppIcon name="external-link" class="h-5 w-5" />
                        </a>
                        <button
                            type="button"
                            :class="buttonClass"
                            aria-label="Close viewer"
                            title="Close (Esc)"
                            autofocus
                            @click="emit('close')"
                        >
                            <AppIcon name="x-mark" class="h-5 w-5" />
                        </button>
                    </div>
                </div>
            </header>

            <div
                ref="stageEl"
                class="relative min-h-0 flex-1 overflow-hidden bg-slate-900"
                :class="
                    imageReady
                        ? viewport.isZoomed.value
                            ? 'cursor-grab active:cursor-grabbing'
                            : 'cursor-zoom-in'
                        : ''
                "
                :style="kind === 'image' ? { touchAction: 'none' } : undefined"
                @pointerdown="onPointerDown"
                @pointermove="onPointerMove"
                @pointerup="onPointerEnd"
                @pointercancel="onPointerEnd"
                @wheel="onWheel"
            >
                <img
                    v-if="current && kind === 'image' && status !== 'error'"
                    :key="current.url"
                    v-show="status === 'ready'"
                    :src="current.url"
                    :alt="displayName"
                    draggable="false"
                    class="absolute left-1/2 top-1/2 max-w-none select-none"
                    :style="imageStyle"
                    @load="onImageLoad"
                    @error="onLoadError"
                />

                <iframe
                    v-if="current && kind === 'pdf' && status !== 'error'"
                    :key="current.url"
                    :src="current.url"
                    :title="displayName"
                    class="h-full w-full border-0 bg-white"
                    :class="status === 'ready' ? '' : 'invisible'"
                    @load="onFrameLoad"
                    @error="onLoadError"
                />

                <div
                    v-if="status === 'loading'"
                    role="status"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-3 text-sm"
                >
                    <AppIcon
                        name="activity"
                        class="h-8 w-8 animate-spin motion-reduce:animate-none"
                    />
                    Loading document&hellip;
                </div>

                <div
                    v-else-if="status === 'error'"
                    role="alert"
                    class="absolute inset-0 flex items-center justify-center p-4"
                >
                    <div
                        class="w-full max-w-sm rounded-lg bg-white p-6 text-center text-ink shadow-xl"
                    >
                        <AppIcon
                            name="exclamation-triangle"
                            class="mx-auto h-8 w-8 text-amber-700"
                        />
                        <p class="mt-3 text-base font-semibold">
                            This file could not be opened.
                        </p>
                        <p class="mt-1 text-sm text-slate-600">
                            You can download it instead, or close this window
                            and try again.
                        </p>
                        <div
                            class="mt-4 flex flex-wrap items-center justify-center gap-2"
                        >
                            <a
                                v-if="current"
                                :href="current.url"
                                :download="current.filename ?? ''"
                                :class="[
                                    cardButtonClass,
                                    'bg-brand-700 text-white hover:bg-brand-800',
                                ]"
                            >
                                <AppIcon name="download" class="h-5 w-5" />
                                Download
                            </a>
                            <button
                                type="button"
                                :class="[
                                    cardButtonClass,
                                    'border border-slate-300 text-slate-700 hover:bg-slate-50',
                                ]"
                                @click="emit('close')"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="kind === 'other' && current"
                    class="absolute inset-0 flex items-center justify-center p-4"
                >
                    <div
                        class="w-full max-w-sm rounded-lg bg-white p-6 text-center text-ink shadow-xl"
                    >
                        <AppIcon
                            name="document"
                            class="mx-auto h-10 w-10 text-brand-700"
                        />
                        <p class="mt-3 break-words text-base font-semibold">
                            {{ displayName }}
                        </p>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ meta }}
                        </p>
                        <p class="mt-3 text-sm text-slate-600">
                            This type of file can't be previewed here.
                        </p>
                        <a
                            :href="current.url"
                            :download="current.filename ?? ''"
                            :class="[
                                cardButtonClass,
                                'mt-4 bg-brand-700 text-white hover:bg-brand-800',
                            ]"
                        >
                            <AppIcon name="download" class="h-5 w-5" />
                            Download
                        </a>
                    </div>
                </div>
            </div>

            <p class="sr-only" role="status" aria-live="polite">
                {{ announcement }}
            </p>
        </div>
    </dialog>
</template>
