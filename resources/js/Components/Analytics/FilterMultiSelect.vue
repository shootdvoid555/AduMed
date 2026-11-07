<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';

// One reusable multi-select for every analytics filter with many options
// (college or office, symptom, branch). Checkbox options, optional groups,
// a search box, "Select all" and "Clear" that act on the visible items, and
// full keyboard support: arrow keys move, space toggles, escape closes.

export type MultiOptionMeta = {
    code?: string;
    branchLabel?: string;
    stockLabel?: string;
    stockTone?:
        | 'success'
        | 'warning'
        | 'danger'
        | 'info'
        | 'neutral'
        | 'orange';
    disabled?: boolean;
};

export type MultiOption = {
    value: string | number;
    label: string;
    group?: string;
    /** Optional short hint shown under the label (and searchable). */
    description?: string;
    /** Set to render the richer row (code, name, branch tag, right-aligned stock tag) used by item pickers. */
    meta?: MultiOptionMeta;
};

const props = withDefaults(
    defineProps<{
        label: string;
        options: MultiOption[];
        modelValue: (string | number)[];
        disabled?: boolean;
        /** Search box: 'auto' shows it when there are more than 6 options. */
        search?: 'auto' | 'always' | 'never';
        /** 'single' hides Select all/Clear, picks one value and closes, no checkbox. */
        mode?: 'multiple' | 'single';
        /** Explicit id for the trigger button, so an external <label for> can target it directly. */
        fieldId?: string;
    }>(),
    { search: 'auto', mode: 'multiple' },
);

const emit = defineEmits<{
    'update:modelValue': [value: (string | number)[]];
}>();

const SEARCH_THRESHOLD = 6;

const open = ref(false);
const query = ref('');
const active = ref(0);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const searchInput = ref<HTMLInputElement | null>(null);
const list = ref<HTMLElement | null>(null);
const id = `ms-${Math.random().toString(36).slice(2, 9)}`;

const showSearch = computed(() =>
    props.search === 'auto'
        ? props.options.length > SEARCH_THRESHOLD
        : props.search === 'always',
);

const visible = computed(() => {
    const needle = query.value.trim().toLowerCase();
    if (!needle) return props.options;
    return props.options.filter(
        (o) =>
            o.label.toLowerCase().includes(needle) ||
            (o.description ?? '').toLowerCase().includes(needle),
    );
});

// Options in display order with group headings between them.
const rows = computed(() => {
    const out: (
        | { kind: 'group'; label: string }
        | { kind: 'option'; option: MultiOption; index: number }
    )[] = [];
    let lastGroup: string | undefined;
    visible.value.forEach((option, index) => {
        if (option.group !== undefined && option.group !== lastGroup) {
            out.push({ kind: 'group', label: option.group });
        }
        lastGroup = option.group;
        out.push({ kind: 'option', option, index });
    });
    return out;
});

const isSelected = (value: string | number) => props.modelValue.includes(value);

const summary = computed(() => {
    const count = props.modelValue.length;
    if (count === 0) return props.mode === 'single' ? 'None selected' : 'All';
    if (count === 1)
        return (
            props.options.find((o) => o.value === props.modelValue[0])?.label ??
            '1 selected'
        );
    return `${count} selected`;
});

const isDisabled = (value: string | number) =>
    props.options.find((o) => o.value === value)?.meta?.disabled ?? false;

const toggle = (value: string | number) => {
    if (isDisabled(value)) return;

    if (props.mode === 'single') {
        emit('update:modelValue', [value]);
        close();
        return;
    }

    emit(
        'update:modelValue',
        isSelected(value)
            ? props.modelValue.filter((v) => v !== value)
            : [...props.modelValue, value],
    );
};

// Both actions apply to the visible (searched) items only.
const selectAll = () => {
    const next = new Set(props.modelValue);
    visible.value.forEach((o) => next.add(o.value));
    emit('update:modelValue', [...next]);
};
const clear = () => {
    const hide = new Set(visible.value.map((o) => o.value));
    emit(
        'update:modelValue',
        props.modelValue.filter((v) => !hide.has(v)),
    );
};

const optionId = (index: number) => `${id}-opt-${index}`;

const close = (returnFocus = true) => {
    open.value = false;
    query.value = '';
    if (returnFocus) trigger.value?.focus();
};

const openList = async () => {
    open.value = true;
    active.value = 0;
    await nextTick();
    (searchInput.value ?? list.value)?.focus();
};

const move = (delta: number) => {
    const count = visible.value.length;
    if (count === 0) return;
    active.value = (active.value + delta + count) % count;
    document
        .getElementById(optionId(active.value))
        ?.scrollIntoView({ block: 'nearest' });
};

const onKeydown = (event: KeyboardEvent) => {
    switch (event.key) {
        case 'ArrowDown':
            event.preventDefault();
            move(1);
            break;
        case 'ArrowUp':
            event.preventDefault();
            move(-1);
            break;
        case 'Home':
            if (!showSearch.value || event.ctrlKey) {
                event.preventDefault();
                active.value = 0;
            }
            break;
        case 'End':
            if (!showSearch.value || event.ctrlKey) {
                event.preventDefault();
                active.value = Math.max(visible.value.length - 1, 0);
            }
            break;
        case ' ':
            // In the search box a space is part of the text, unless nothing is typed.
            if (!showSearch.value || query.value === '') {
                event.preventDefault();
                const option = visible.value[active.value];
                if (option) toggle(option.value);
            }
            break;
        case 'Enter':
            event.preventDefault();
            {
                const option = visible.value[active.value];
                if (option) toggle(option.value);
            }
            break;
        case 'Escape':
            event.preventDefault();
            event.stopPropagation();
            close();
            break;
        case 'Tab':
            close(false);
            break;
    }
};

const onTriggerKeydown = (event: KeyboardEvent) => {
    if (event.key === 'ArrowDown' && !open.value) {
        event.preventDefault();
        openList();
    }
};

watch(query, () => {
    active.value = 0;
});

const onDocumentClick = (event: MouseEvent) => {
    if (open.value && root.value && !root.value.contains(event.target as Node))
        close(false);
};

onMounted(() => document.addEventListener('click', onDocumentClick));
onBeforeUnmount(() => document.removeEventListener('click', onDocumentClick));
</script>

<template>
    <div ref="root" class="relative">
        <button
            ref="trigger"
            type="button"
            :id="fieldId ?? `${id}-button`"
            class="flex w-full min-w-[9rem] items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="disabled"
            aria-haspopup="listbox"
            :aria-expanded="open"
            :aria-controls="`${id}-panel`"
            @click="open ? close() : openList()"
            @keydown="onTriggerKeydown"
        >
            <span class="truncate"
                ><span class="font-normal text-slate-500">{{ label }}: </span
                >{{ summary }}</span
            >
            <AppIcon
                name="chevron-down"
                class="h-3.5 w-3.5 shrink-0 text-slate-400"
            />
        </button>

        <div
            v-if="open"
            :id="`${id}-panel`"
            class="absolute left-0 z-30 mt-1 w-max min-w-full max-w-[calc(100vw-2rem)] rounded-lg border border-slate-200 bg-white shadow-lg"
            @keydown="onKeydown"
        >
            <div class="border-b border-slate-100 p-2">
                <input
                    v-if="showSearch"
                    ref="searchInput"
                    v-model="query"
                    type="text"
                    class="w-full rounded-md border border-slate-200 px-2.5 py-1.5 text-xs focus:border-brand-500 focus:ring-brand-500"
                    :placeholder="`Search ${label.toLowerCase()}`"
                    :aria-label="`Search ${label.toLowerCase()}`"
                    role="combobox"
                    aria-expanded="true"
                    :aria-controls="`${id}-list`"
                    :aria-activedescendant="
                        visible.length ? optionId(active) : undefined
                    "
                    autocomplete="off"
                />
                <div
                    v-if="mode === 'multiple'"
                    class="flex items-center justify-between"
                    :class="showSearch ? 'mt-2' : ''"
                >
                    <button
                        type="button"
                        class="rounded px-1.5 py-0.5 text-xs font-semibold text-brand-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:text-slate-300 disabled:no-underline"
                        :disabled="visible.length === 0"
                        @click="selectAll"
                    >
                        Select all
                    </button>
                    <button
                        type="button"
                        class="rounded px-1.5 py-0.5 text-xs font-semibold text-brand-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:text-slate-300 disabled:no-underline"
                        :disabled="visible.length === 0"
                        @click="clear"
                    >
                        Clear
                    </button>
                </div>
            </div>

            <ul
                :id="`${id}-list`"
                ref="list"
                role="listbox"
                :aria-multiselectable="mode === 'multiple'"
                :aria-label="label"
                :tabindex="showSearch ? -1 : 0"
                :aria-activedescendant="
                    !showSearch && visible.length ? optionId(active) : undefined
                "
                class="max-h-64 overflow-y-auto py-1 focus:outline-none"
            >
                <template
                    v-for="row in rows"
                    :key="
                        row.kind === 'group'
                            ? `g-${row.label}`
                            : `o-${row.option.value}`
                    "
                >
                    <li
                        v-if="row.kind === 'group'"
                        role="presentation"
                        class="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400"
                    >
                        {{ row.label }}
                    </li>
                    <li
                        v-else
                        :id="optionId(row.index)"
                        role="option"
                        :aria-selected="isSelected(row.option.value)"
                        :aria-disabled="row.option.meta?.disabled || undefined"
                        :aria-label="
                            row.option.meta
                                ? `${row.option.label}, ${row.option.meta.branchLabel ?? ''}, ${row.option.meta.stockLabel ?? ''}${row.option.meta.disabled ? ', out of stock' : ''}`
                                : undefined
                        "
                        class="flex items-center gap-2 px-3 py-1.5 text-xs text-slate-700"
                        :class="[
                            active === row.index
                                ? 'bg-slate-100'
                                : 'hover:bg-slate-50',
                            row.option.meta?.disabled
                                ? 'cursor-not-allowed opacity-50'
                                : 'cursor-pointer',
                        ]"
                        @click="toggle(row.option.value)"
                        @mousemove="active = row.index"
                    >
                        <template v-if="row.option.meta">
                            <span
                                v-if="row.option.meta.code"
                                class="shrink-0 font-mono text-[11px] text-slate-400"
                                >[{{ row.option.meta.code }}]</span
                            >
                            <span
                                class="min-w-0 flex-1 truncate"
                                :title="row.option.label"
                                >{{ row.option.label }}</span
                            >
                            <span
                                v-if="row.option.meta.branchLabel"
                                class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600"
                                >{{ row.option.meta.branchLabel }}</span
                            >
                            <span
                                v-if="row.option.meta.stockLabel"
                                class="ml-auto shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                :class="{
                                    'bg-emerald-100 text-emerald-800':
                                        row.option.meta.stockTone === 'success',
                                    'bg-amber-100 text-amber-800':
                                        row.option.meta.stockTone === 'warning',
                                    'bg-red-100 text-red-800':
                                        row.option.meta.stockTone === 'danger',
                                    'bg-slate-100 text-slate-600':
                                        !row.option.meta.stockTone ||
                                        row.option.meta.stockTone === 'neutral',
                                }"
                                >{{
                                    row.option.meta.disabled
                                        ? 'Out of stock'
                                        : row.option.meta.stockLabel
                                }}</span
                            >
                        </template>
                        <template v-else>
                            <input
                                v-if="mode === 'multiple'"
                                type="checkbox"
                                tabindex="-1"
                                aria-hidden="true"
                                class="pointer-events-none rounded border-slate-300 text-brand-700"
                                :checked="isSelected(row.option.value)"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate">{{
                                    row.option.label
                                }}</span>
                                <span
                                    v-if="row.option.description"
                                    class="block truncate text-[11px] text-slate-500"
                                    >{{ row.option.description }}</span
                                >
                            </span>
                            <AppIcon
                                v-if="
                                    mode === 'single' &&
                                    isSelected(row.option.value)
                                "
                                name="check"
                                class="h-3.5 w-3.5 shrink-0 text-brand-700"
                            />
                        </template>
                    </li>
                </template>
                <li
                    v-if="visible.length === 0"
                    role="presentation"
                    class="px-3 py-2 text-xs text-slate-500"
                >
                    No matches
                </li>
            </ul>
        </div>
    </div>
</template>
