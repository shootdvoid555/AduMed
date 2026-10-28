<script setup lang="ts">
import { useToast } from '@/composables/useToast';
import { computed, onMounted, ref, watch } from 'vue';

type Approver = { id: number; name: string; role_label: string };

const toast = useToast();

const props = defineProps<{
    url: (format: 'pdf' | 'xlsx') => string;      // base export URL, without page setup params
    params: Record<string, string | number | null | undefined> | URLSearchParams;   // current filters
    approvers: { list: Approver[]; default_id: number | null };
    defaultOrientation?: 'portrait' | 'landscape';
    disabled?: boolean;
}>();

const open = ref(false);
const paper = ref<'letter' | 'long' | 'officio' | 'a4'>('a4');
const orientation = ref<'portrait' | 'landscape'>(props.defaultOrientation ?? 'portrait');
const showApproved = ref(true);
const approverId = ref<number | null>(props.approvers.default_id);
const KEY = 'reportPageSetup';

onMounted(() => {
    try {
        const saved = JSON.parse(localStorage.getItem(KEY) ?? '{}');
        if (saved.paper) paper.value = saved.paper;
        if (saved.orientation) orientation.value = saved.orientation;
    } catch {
        /* storage unavailable, keep defaults */
    }
});
watch([paper, orientation], () => {
    try {
        localStorage.setItem(KEY, JSON.stringify({ paper: paper.value, orientation: orientation.value }));
    } catch {
        /* ignore */
    }
});

const query = computed(() => {
    const q = new URLSearchParams();
    const entries = props.params instanceof URLSearchParams ? props.params.entries() : Object.entries(props.params);
    for (const [k, v] of entries) {
        if (v !== null && v !== undefined && v !== '') q.set(k, String(v));
    }
    q.set('paper', paper.value);
    q.set('orientation', orientation.value);
    q.set('show_approved', showApproved.value ? '1' : '0');
    if (showApproved.value && approverId.value) q.set('approved_by', String(approverId.value));
    return q.toString();
});

function exportAs(format: 'pdf' | 'xlsx') {
    const base = props.url(format);
    const separator = base.includes('?') ? '&' : '?';
    const href = `${base}${separator}${query.value}`;
    if (format === 'pdf') window.open(href, '_blank', 'noopener');
    else window.location.href = href;
    open.value = false;
}

const printing = ref(false);

function printFallback(href: string) {
    window.open(href, '_blank', 'noopener');
    toast.warning('Your browser blocked direct printing. The PDF opened in a new tab, print it from there.');
}

async function printDocument() {
    const base = props.url('pdf');
    const separator = base.includes('?') ? '&' : '?';
    const href = `${base}${separator}${query.value}&print=1`;

    printing.value = true;

    try {
        const response = await fetch(href, { credentials: 'include' });
        if (!response.ok) throw new Error('Failed to prepare the PDF for printing.');

        const blob = await response.blob();
        const blobUrl = URL.createObjectURL(blob);

        const iframe = document.createElement('iframe');
        iframe.style.display = 'none';
        iframe.src = blobUrl;

        let cleaned = false;
        const cleanup = () => {
            if (cleaned) return;
            cleaned = true;
            URL.revokeObjectURL(blobUrl);
            iframe.remove();
        };

        iframe.addEventListener('load', () => {
            try {
                iframe.contentWindow?.focus();
                iframe.contentWindow?.print();
                iframe.contentWindow?.addEventListener('afterprint', cleanup);
            } catch {
                cleanup();
                printFallback(href);
            }
        });

        document.body.appendChild(iframe);
        setTimeout(cleanup, 60000);
        open.value = false;
    } catch {
        printFallback(href);
        open.value = false;
    } finally {
        printing.value = false;
    }
}
</script>

<template>
    <div class="relative">
        <button type="button" :disabled="disabled" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50" @click="open = !open">
            Export
        </button>
        <div v-if="open" class="absolute right-0 z-50 mt-2 w-72 space-y-3 rounded-md border border-slate-200 bg-white p-4 shadow-lg">
            <div>
                <p class="text-xs font-semibold text-slate-500">Page setup</p>
                <div class="mt-1 grid grid-cols-2 gap-2">
                    <select v-model="paper" class="rounded-md border-slate-300 text-sm">
                        <option value="a4">A4</option>
                        <option value="letter">Letter</option>
                        <option value="long">Long</option>
                        <option value="officio">Officio</option>
                    </select>
                    <select v-model="orientation" class="rounded-md border-slate-300 text-sm">
                        <option value="portrait">Portrait</option>
                        <option value="landscape">Landscape</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="flex items-center gap-2 text-sm"><input v-model="showApproved" type="checkbox" class="rounded border-slate-300" /> Include approved by</label>
                <select v-if="showApproved" v-model="approverId" class="mt-2 w-full rounded-md border-slate-300 text-sm">
                    <option v-for="a in approvers.list" :key="a.id" :value="a.id">{{ a.name }} ({{ a.role_label }})</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="button" class="flex-1 rounded-md bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800" @click="exportAs('pdf')">PDF</button>
                <button type="button" class="flex-1 rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50" @click="exportAs('xlsx')">Excel</button>
            </div>
            <button
                type="button"
                :disabled="printing"
                class="flex w-full items-center justify-center gap-2 rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                @click="printDocument"
            >
                <svg v-if="printing" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                </svg>
                {{ printing ? 'Preparing...' : 'Print' }}
            </button>
        </div>
    </div>
</template>
