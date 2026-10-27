<script setup lang="ts">
import AppIcon, { type IconName } from '@/Components/AppIcon.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { nextTick, ref, useId, watch } from 'vue';

// Unique per instance, so labels stay linked when this component renders more than once on a page.
const uid = useId();

// The one confirmation dialog for the whole app. Every prop below is
// optional except show/message, so every existing caller (ClinicBranchesSection,
// SchedulingScaffold, ApeLabTestCard, and friends) keeps working unchanged;
// tone/icon/processing/note/error/the default slot are additive.

export type ConfirmTone =
    | 'danger'
    | 'warning'
    | 'primary'
    | 'success'
    | 'neutral';

const props = withDefaults(
    defineProps<{
        show: boolean;
        title?: string;
        message: string;
        confirmLabel?: string;
        cancelLabel?: string;
        /** Legacy prop: true behaves exactly like tone="danger" when tone is not set. */
        danger?: boolean;
        tone?: ConfirmTone;
        icon?: IconName;
        /** Disables both buttons and shows processingLabel on the confirm button. */
        processing?: boolean;
        processingLabel?: string;
        /** Shows an optional note textarea when set; use with v-model:note. */
        noteLabel?: string;
        note?: string;
        notePlaceholder?: string;
        /** An inline error message, e.g. after a failed submit; the dialog stays open. */
        error?: string | null;
    }>(),
    {
        title: undefined,
        confirmLabel: undefined,
        cancelLabel: undefined,
        danger: false,
        tone: undefined,
        icon: undefined,
        processing: false,
        processingLabel: undefined,
        noteLabel: undefined,
        note: '',
        notePlaceholder: 'Optional note',
        error: null,
    },
);

const emit = defineEmits<{
    confirm: [];
    cancel: [];
    'update:note': [value: string];
}>();

const resolvedTone = (): ConfirmTone =>
    props.tone ?? (props.danger ? 'danger' : 'primary');

const TONE_CIRCLE: Record<ConfirmTone, string> = {
    danger: 'bg-red-100 text-red-600',
    warning: 'bg-amber-100 text-amber-600',
    primary: 'bg-brand-100 text-brand-700',
    success: 'bg-emerald-100 text-emerald-600',
    neutral: 'bg-slate-100 text-slate-600',
};

// Only danger already has a dedicated button component (DangerButton); the
// others are built from the same structural classes as PrimaryButton rather
// than adding new global Button*.vue files for a dialog-only need.
const TONE_BUTTON: Record<Exclude<ConfirmTone, 'danger'>, string> = {
    warning:
        'inline-flex items-center justify-center rounded-md border border-transparent bg-amber-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-amber-700 focus:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2 active:bg-amber-800 disabled:opacity-50',
    primary:
        'inline-flex items-center justify-center rounded-md border border-transparent bg-brand-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-brand-800 focus:bg-brand-800 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2 active:bg-brand-900 disabled:opacity-50',
    success:
        'inline-flex items-center justify-center rounded-md border border-transparent bg-emerald-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-emerald-700 focus:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 active:bg-emerald-800 disabled:opacity-50',
    neutral:
        'inline-flex items-center justify-center rounded-md border border-transparent bg-slate-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-slate-800 focus:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-500 focus:ring-offset-2 active:bg-slate-900 disabled:opacity-50',
};

// Escape and the backdrop both route through Modal's own close event, treated
// exactly like Cancel (and ignored while a request is in flight, so an
// in-progress submit can't be walked away from by accident).
const onModalClose = () => {
    if (!props.processing) emit('cancel');
};

const cancelRef = ref<InstanceType<typeof SecondaryButton> | null>(null);

// Danger and warning dialogs default focus to Cancel, so a reflexive Enter
// never fires the destructive/disruptive action.
watch(
    () => props.show,
    async (show) => {
        if (!show) return;
        const tone = resolvedTone();
        if (tone !== 'danger' && tone !== 'warning') return;
        await nextTick();
        (cancelRef.value?.$el as HTMLElement | undefined)?.focus();
    },
);
</script>

<template>
    <Modal
        :show="show"
        max-width="sm"
        :closeable="!processing"
        @close="onModalClose"
    >
        <div class="p-4 sm:p-6">
            <div
                v-if="icon"
                class="mx-auto flex h-12 w-12 items-center justify-center rounded-full"
                :class="TONE_CIRCLE[resolvedTone()]"
            >
                <AppIcon :name="icon" class="h-6 w-6" />
            </div>
            <h3
                class="text-base font-semibold text-slate-900"
                :class="icon ? 'mt-3 text-center' : ''"
            >
                {{ title ?? 'Confirm' }}
            </h3>
            <p
                class="mt-2 text-sm text-slate-600"
                :class="icon ? 'text-center' : ''"
            >
                {{ message }}
            </p>

            <div
                v-if="$slots.default"
                class="mt-3 rounded-md bg-slate-50 p-3 text-sm"
            >
                <slot />
            </div>

            <div v-if="noteLabel" class="mt-3 text-left">
                <label
                    :for="`${uid}-note`"
                    class="block text-xs font-medium text-slate-600"
                >
                    {{ noteLabel }}
                </label>
                <textarea
                    :id="`${uid}-note`"
                    :value="note"
                    rows="2"
                    :placeholder="notePlaceholder"
                    class="mt-1 w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    @input="
                        emit(
                            'update:note',
                            ($event.target as HTMLTextAreaElement).value,
                        )
                    "
                />
            </div>

            <p
                v-if="error"
                class="mt-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700"
                role="alert"
            >
                {{ error }}
            </p>

            <div class="mt-5 flex justify-end gap-3">
                <SecondaryButton
                    ref="cancelRef"
                    :disabled="processing"
                    @click="emit('cancel')"
                >
                    {{ cancelLabel ?? 'Cancel' }}
                </SecondaryButton>
                <DangerButton
                    v-if="resolvedTone() === 'danger'"
                    type="button"
                    :disabled="processing"
                    @click="emit('confirm')"
                >
                    {{
                        processing
                            ? (processingLabel ?? 'Working…')
                            : (confirmLabel ?? 'Confirm')
                    }}
                </DangerButton>
                <button
                    v-else
                    type="button"
                    :class="
                        TONE_BUTTON[
                            resolvedTone() as Exclude<ConfirmTone, 'danger'>
                        ]
                    "
                    :disabled="processing"
                    @click="emit('confirm')"
                >
                    {{
                        processing
                            ? (processingLabel ?? 'Working…')
                            : (confirmLabel ?? 'Confirm')
                    }}
                </button>
            </div>
        </div>
    </Modal>
</template>
