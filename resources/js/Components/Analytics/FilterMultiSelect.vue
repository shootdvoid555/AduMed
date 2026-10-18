<script setup lang="ts">
import AppIcon from '@/Components/AppIcon.vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type Option = { value: string | number; label: string };

const props = defineProps<{
    label: string;
    options: Option[];
    modelValue: (string | number)[];
    disabled?: boolean;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: (string | number)[]];
}>();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const id = `ms-${Math.random().toString(36).slice(2, 9)}`;

const summary = computed(() => {
    if (props.modelValue.length === 0) return 'All';
    if (props.modelValue.length === 1)
        return (
            props.options.find((o) => o.value === props.modelValue[0])?.label ??
            '1 selected'
        );
    return `${props.modelValue.length} selected`;
});

const toggle = (value: string | number) => {
    const next = props.modelValue.includes(value)
        ? props.modelValue.filter((v) => v !== value)
        : [...props.modelValue, value];
    emit('update:modelValue', next);
};

const onDocumentClick = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node))
        open.value = false;
};
const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') open.value = false;
};

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onKey);
});
</script>

<template>
    <div ref="root" class="relative">
        <button
            type="button"
            :id="`${id}-button`"
            class="flex w-full min-w-[9rem] items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="disabled"
            aria-haspopup="listbox"
            :aria-expanded="open"
            :aria-controls="`${id}-list`"
            @click="open = !open"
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

        <ul
            v-if="open"
            :id="`${id}-list`"
            role="listbox"
            aria-multiselectable="true"
            :aria-labelledby="`${id}-button`"
            class="absolute left-0 z-30 mt-1 max-h-64 w-64 overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
        >
            <li
                v-for="option in options"
                :key="option.value"
                role="option"
                :aria-selected="modelValue.includes(option.value)"
            >
                <label
                    class="flex cursor-pointer items-center gap-2 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50"
                >
                    <input
                        type="checkbox"
                        class="rounded border-slate-300 text-brand-700 focus:ring-brand-500"
                        :checked="modelValue.includes(option.value)"
                        @change="toggle(option.value)"
                    />
                    <span class="truncate">{{ option.label }}</span>
                </label>
            </li>
            <li
                v-if="options.length === 0"
                class="px-3 py-2 text-xs text-slate-500"
            >
                No options
            </li>
        </ul>
    </div>
</template>
