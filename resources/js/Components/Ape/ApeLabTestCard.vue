<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import Checkbox from '@/Components/Checkbox.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import type { UploadProgress } from '@/composables/useApeCompliance';
import type { CardFeedback } from '@/composables/useApeFeedback';
import { computed, ref, watch } from 'vue';

type RequiredTestDocument = {
    id: number;
    original_filename: string;
    mime_type: string;
    file_size: number;
    uploaded_at: string | null;
    reviewed_at: string | null;
    reviewed_by?: string | null;
};

type RequiredTest = {
    id: number;
    label: string;
    document: RequiredTestDocument | null;
};

const props = defineProps<{
    test: RequiredTest;
    progress?: UploadProgress;
    feedback?: CardFeedback | null;
    canReview: boolean;
    defaultOpen?: boolean;
    // Both default to allowed (the staff page). The patient page turns them
    // off to mirror the server's rules; the server still enforces them.
    canDelete?: boolean;
    canReplace?: boolean;
    // Shown when an action above is unavailable.
    lockedReason?: string | null;
}>();

const emit = defineEmits<{
    upload: [file: File];
    'cancel-upload': [];
    delete: [];
    'toggle-reviewed': [checked: boolean];
    view: [];
}>();

const open = ref(props.defaultOpen ?? false);
const replacing = ref(false);
const dragActive = ref(false);
const savingReview = ref(false);
const pendingAction = ref<
    { kind: 'delete' } | { kind: 'replace'; file: File } | null
>(null);

// Feedback is for an action on this card, so the card must be open to show it.
watch(
    () => props.feedback,
    (feedback) => {
        if (feedback) open.value = true;
    },
);

// Once a fresh document lands (upload finished), drop back out of the
// "replace" dropzone view so the newly uploaded file's card shows instead.
watch(
    () => props.test.document?.id,
    () => {
        replacing.value = false;
    },
);

const isReviewed = computed(() => !!props.test.document?.reviewed_at);
const showDropzone = computed(
    () => !props.progress && (!props.test.document || replacing.value),
);
const showUploading = computed(() => !!props.progress);
const showUploaded = computed(
    () => !props.progress && !!props.test.document && !replacing.value,
);

const acceptedFormats = '.pdf,.jpg,.jpeg,.png';

const formatBytes = (bytes: number): string => {
    if (!bytes) return '0 KB';
    if (bytes < 1024) return `${bytes} B`;
    const kb = bytes / 1024;
    if (kb < 1024) return `${Math.round(kb)} KB`;
    return `${(kb / 1024).toFixed(1)} MB`;
};

const progressPercent = computed(() => {
    if (!props.progress || !props.progress.total) return 0;
    return Math.min(
        100,
        Math.round((props.progress.loaded / props.progress.total) * 100),
    );
});

const fileInput = ref<HTMLInputElement>();

const selectFile = (file: File | undefined | null) => {
    if (!file) return;
    if (props.test.document) {
        pendingAction.value = { kind: 'replace', file };
        return;
    }
    emit('upload', file);
};

const confirmMessage = computed(() => {
    const action = pendingAction.value;
    if (!action) return '';
    const review = props.canReview
        ? ' The clinic review will be reset and the new file must be reviewed again.'
        : '';
    if (action.kind === 'delete') {
        return `"${props.test.document?.original_filename}" will be permanently removed.${review}`;
    }
    return `"${props.test.document?.original_filename}" will be permanently replaced by "${action.file.name}".${review}`;
});

const confirmTitle = computed(() =>
    pendingAction.value?.kind === 'delete'
        ? `Delete "${props.test.document?.original_filename}"?`
        : `Replace "${props.test.document?.original_filename}"?`,
);

// Both delete and replace destroy data (the old file, or the review state),
// so both use the danger tone; the icon just distinguishes the two actions.
const confirmIcon = computed(() =>
    pendingAction.value?.kind === 'delete' ? 'trash' : 'exclamation-triangle',
);

const confirmPendingAction = () => {
    const action = pendingAction.value;
    pendingAction.value = null;
    if (!action) return;
    if (action.kind === 'delete') {
        emit('delete');
    } else {
        emit('upload', action.file);
    }
};

const onFileChange = (event: Event) => {
    const input = event.target as HTMLInputElement;
    selectFile(input.files?.[0]);
    input.value = '';
};

const onDrop = (event: DragEvent) => {
    dragActive.value = false;
    selectFile(event.dataTransfer?.files?.[0]);
};

const onToggleReviewed = async (checked: boolean) => {
    savingReview.value = true;
    emit('toggle-reviewed', checked);
};

// Parent flips test.document.reviewed_at once the save round-trips; clear
// the transient "Saving…" indicator whenever that settles.
watch(
    () => props.test.document?.reviewed_at,
    () => {
        savingReview.value = false;
    },
);
</script>

<template>
    <div
        class="overflow-hidden rounded-xl border transition-colors"
        :class="
            isReviewed
                ? 'border-emerald-300 bg-emerald-50/40'
                : test.document
                  ? 'border-slate-200 bg-white'
                  : 'border-slate-200 bg-white'
        "
    >
        <button
            type="button"
            class="flex min-h-11 w-full items-center justify-between gap-3 px-3 py-3 text-left"
            :aria-expanded="open"
            @click="open = !open"
        >
            <div class="flex items-center gap-3">
                <AppIcon
                    :name="
                        isReviewed
                            ? 'check-circle'
                            : test.document
                              ? 'document'
                              : 'hourglass'
                    "
                    class="h-5 w-5 shrink-0"
                    :class="
                        isReviewed
                            ? 'text-emerald-600'
                            : test.document
                              ? 'text-brand-600'
                              : 'text-amber-500'
                    "
                />
                <div>
                    <p class="text-sm font-semibold text-slate-900">
                        {{ test.label }}
                    </p>
                    <p class="text-xs text-slate-500">
                        <template v-if="progress"
                            >Uploading&hellip; {{ progressPercent }}%</template
                        >
                        <template v-else-if="test.document">
                            {{ test.document.original_filename }}
                            <span v-if="isReviewed" class="text-emerald-800"
                                >&middot; Reviewed</span
                            >
                            <span v-else-if="canReview" class="text-amber-800"
                                >&middot; Awaiting review</span
                            >
                        </template>
                        <template v-else>No document uploaded yet</template>
                    </p>
                </div>
            </div>
            <AppIcon
                name="chevron-down"
                class="h-4 w-4 shrink-0 text-slate-400 transition-transform"
                :class="open ? 'rotate-180' : ''"
            />
        </button>

        <div v-if="open" class="border-t border-slate-200 px-3 pb-3 pt-3">
            <p
                v-if="feedback"
                :role="feedback.type === 'error' ? 'alert' : 'status'"
                class="mb-3 flex items-start gap-2 rounded-md px-3 py-2 text-xs font-medium"
                :class="
                    feedback.type === 'success'
                        ? 'bg-emerald-50 text-emerald-800'
                        : 'bg-red-50 text-red-700'
                "
            >
                <AppIcon
                    :name="
                        feedback.type === 'success' ? 'check-circle' : 'x-mark'
                    "
                    class="mt-0.5 h-3.5 w-3.5 shrink-0"
                />
                {{ feedback.message }}
            </p>

            <!-- State: no file / replacing -->
            <div
                v-if="showDropzone"
                class="rounded-lg border-2 border-dashed p-6 text-center transition-colors"
                :class="
                    dragActive
                        ? 'border-brand-500 bg-brand-50'
                        : 'border-slate-300 bg-slate-50'
                "
                @dragover.prevent="dragActive = true"
                @dragenter.prevent="dragActive = true"
                @dragleave.prevent="dragActive = false"
                @drop.prevent="onDrop"
            >
                <AppIcon
                    name="upload-cloud"
                    class="mx-auto h-8 w-8 text-slate-400"
                />
                <p class="mt-2 text-sm font-semibold text-slate-700">
                    <span class="sm:hidden">Choose a file or take a photo</span>
                    <span class="hidden sm:inline"
                        >Choose a file or drag &amp; drop it here</span
                    >
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    JPEG, PNG, and PDF formats, up to 10MB
                </p>
                <!-- The input is visually hidden (not display:none) so keyboard
                     users can reach it; the label shows the focus ring. -->
                <label
                    class="mt-3 inline-flex min-h-11 cursor-pointer items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-within:ring-2 focus-within:ring-brand-600 focus-within:ring-offset-2"
                >
                    Browse File
                    <input
                        ref="fileInput"
                        type="file"
                        class="sr-only"
                        :accept="acceptedFormats"
                        @change="onFileChange"
                    />
                </label>
                <button
                    v-if="replacing"
                    type="button"
                    class="mt-3 block min-h-11 w-full text-sm font-semibold text-slate-600 hover:underline"
                    @click="replacing = false"
                >
                    Cancel replace
                </button>
            </div>

            <!-- State: uploading -->
            <div
                v-else-if="showUploading"
                class="flex items-start gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3"
            >
                <AppIcon
                    name="document"
                    class="mt-0.5 h-6 w-6 shrink-0 text-slate-400"
                />
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-2">
                        <p class="truncate text-sm font-medium text-slate-800">
                            {{
                                test.document?.original_filename ??
                                'Uploading file'
                            }}
                        </p>
                        <button
                            type="button"
                            class="-my-2 -mr-2 inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md text-slate-500 hover:bg-slate-200 hover:text-red-700"
                            title="Cancel upload"
                            :aria-label="`Cancel upload of ${test.label}`"
                            @click="emit('cancel-upload')"
                        >
                            <AppIcon name="x-mark" class="h-4 w-4" />
                        </button>
                    </div>
                    <p
                        class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500"
                    >
                        {{ formatBytes(progress!.loaded) }} of
                        {{ formatBytes(progress!.total) }}
                        <AppIcon
                            name="activity"
                            class="h-3.5 w-3.5 animate-spin text-brand-600"
                        />
                        Uploading&hellip;
                    </p>
                    <div
                        class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-200"
                    >
                        <div
                            class="h-full rounded-full bg-brand-600 transition-all"
                            :style="{ width: `${progressPercent}%` }"
                        />
                    </div>
                </div>
            </div>

            <!-- State: uploaded -->
            <div v-else-if="showUploaded" class="space-y-3">
                <div
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-slate-200 bg-slate-50 p-3"
                >
                    <AppIcon
                        name="document"
                        class="h-6 w-6 shrink-0 text-emerald-600"
                    />
                    <div class="min-w-0 flex-1 basis-32">
                        <p class="truncate text-sm font-medium text-slate-800">
                            {{ test.document!.original_filename }}
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ formatBytes(test.document!.file_size) }}
                        </p>
                    </div>
                    <div class="ml-auto flex shrink-0 items-center gap-1">
                        <button
                            type="button"
                            class="inline-flex h-11 w-11 items-center justify-center rounded-md text-slate-600 hover:bg-slate-200 hover:text-slate-800"
                            title="View"
                            :aria-label="`View ${test.label} document`"
                            @click="emit('view')"
                        >
                            <AppIcon name="eye" class="h-5 w-5" />
                        </button>
                        <button
                            v-if="canReplace !== false"
                            type="button"
                            class="inline-flex h-11 w-11 items-center justify-center rounded-md text-slate-600 hover:bg-slate-200 hover:text-slate-800"
                            title="Replace"
                            :aria-label="`Replace ${test.label} document`"
                            @click="replacing = true"
                        >
                            <AppIcon name="refresh" class="h-5 w-5" />
                        </button>
                        <button
                            v-if="canDelete !== false"
                            type="button"
                            class="inline-flex h-11 w-11 items-center justify-center rounded-md text-slate-600 hover:bg-red-100 hover:text-red-700"
                            title="Delete"
                            :aria-label="`Delete ${test.label} document`"
                            @click="pendingAction = { kind: 'delete' }"
                        >
                            <AppIcon name="trash" class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <p
                    v-if="lockedReason && (canDelete === false || canReplace === false)"
                    class="text-xs text-slate-500"
                >
                    {{ lockedReason }}
                </p>

                <label
                    v-if="canReview"
                    class="flex min-h-11 items-center gap-2 text-sm text-slate-700"
                >
                    <Checkbox
                        :checked="isReviewed"
                        @update:checked="onToggleReviewed"
                    />
                    Mark as Reviewed
                    <AppIcon
                        v-if="savingReview"
                        name="activity"
                        class="h-3.5 w-3.5 animate-spin text-slate-400"
                    />
                </label>
                <p
                    v-else
                    class="flex items-center gap-1.5 text-xs font-medium"
                    :class="isReviewed ? 'text-emerald-800' : 'text-amber-800'"
                >
                    <AppIcon
                        :name="isReviewed ? 'check' : 'hourglass'"
                        class="h-3.5 w-3.5"
                    />
                    {{
                        isReviewed
                            ? 'Reviewed by clinic'
                            : 'Awaiting physician review'
                    }}
                </p>
            </div>
        </div>

        <ConfirmDialog
            :show="pendingAction !== null"
            :title="confirmTitle"
            :message="confirmMessage"
            :confirm-label="
                pendingAction?.kind === 'delete'
                    ? 'Delete document'
                    : 'Replace document'
            "
            :icon="confirmIcon"
            tone="danger"
            @confirm="confirmPendingAction"
            @cancel="pendingAction = null"
        />
    </div>
</template>
