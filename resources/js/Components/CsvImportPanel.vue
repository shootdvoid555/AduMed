<script setup lang="ts">
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type ImportResult = {
    created: number;
    skipped: number;
    errors: { row: number; errors: string[] }[];
};

const props = defineProps<{
    /** Route name to POST the file to, e.g. "inventory.items.import" */
    submitRoute: string;
    /** Optional link to download a starter CSV template */
    templateUrl?: string;
    result?: ImportResult | null;
    /** Extra fields posted with the file (e.g. the target branch). */
    extraData?: Record<string, unknown>;
}>();

const fileInput = ref<HTMLInputElement | null>(null);

const form = useForm<{ file: File | null }>({ file: null });

const submit = () => {
    form.transform((data) => ({ ...data, ...(props.extraData ?? {}) })).post(route(props.submitRoute), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            if (fileInput.value) fileInput.value.value = '';
        },
    });
};

const onFileChange = (event: Event) => {
    const target = event.target as HTMLInputElement;
    form.file = target.files?.[0] ?? null;
};
</script>

<template>
    <div class="space-y-4">
        <a
            v-if="templateUrl"
            :href="templateUrl"
            class="text-sm font-medium text-brand-700 hover:underline"
        >
            Download CSV template
        </a>

        <form class="flex items-center gap-3" @submit.prevent="submit">
            <input
                ref="fileInput"
                type="file"
                accept=".csv,text/csv"
                class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200"
                @change="onFileChange"
            />
            <PrimaryButton :disabled="!form.file || form.processing">
                Import
            </PrimaryButton>
        </form>
        <ul v-if="Object.keys(form.errors).length" class="space-y-1 text-sm text-red-600">
            <li v-for="(message, field) in form.errors" :key="field">
                {{ message }}
            </li>
        </ul>

        <div
            v-if="result"
            class="rounded-md border border-slate-200 bg-slate-50 p-4 text-sm"
        >
            <p class="font-medium text-slate-800">
                Imported {{ result.created }} row(s), skipped
                {{ result.skipped }}.
            </p>
            <ul
                v-if="result.errors.length"
                class="mt-2 max-h-48 list-disc space-y-1 overflow-y-auto pl-5 text-slate-600"
            >
                <li v-for="err in result.errors" :key="err.row">
                    Row {{ err.row }}: {{ err.errors.join(', ') }}
                </li>
            </ul>
        </div>
    </div>
</template>
