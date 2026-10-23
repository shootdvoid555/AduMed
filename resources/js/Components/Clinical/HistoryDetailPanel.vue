<script setup lang="ts">
import { ref, reactive, computed } from 'vue';
import type { BodyRegion, CatalogSymptom, MedicalHistoryRecord, InventoryItem, DispensedItem } from '@/types/clinical';
import AppIcon from '@/Components/AppIcon.vue';
import DentalHistoryDetail from '@/Components/Clinical/DentalHistoryDetail.vue';
import SymptomSelector from '@/Components/Clinical/SymptomSelector.vue';
import { summarizeDentalChart, servicesPerformedLabel } from '@/dentalChartSummary';

interface Props {
    record: MedicalHistoryRecord;
    bodyRegions: BodyRegion[];
    isResolvingFollowUp?: boolean;
    inventoryResults?: InventoryItem[];
    isSearchingInventory?: boolean;
    followUpDispenseItems?: DispensedItem[];
    isSubmittingFollowUp?: boolean;
    followUpError?: string;
    followUpSuccess?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    bodyRegions: () => [],
    isResolvingFollowUp: false,
    inventoryResults: () => [],
    isSearchingInventory: false,
    followUpDispenseItems: () => [],
    isSubmittingFollowUp: false,
    followUpError: '',
    followUpSuccess: false,
});

interface Emits {
    (e: 'close'): void;
    (e: 'resolve', id: number): void;
    (e: 'search-inventory', q: string): void;
    (e: 'add-follow-up-item', item: InventoryItem): void;
    (e: 'remove-follow-up-item', id: number): void;
    (e: 'update-follow-up-qty', id: number, qty: number): void;
    (e: 'submit-follow-up', data: FollowUpFormData): void;
}

interface FollowUpFormData {
    symptoms: Array<{ body_region: string; symptoms: CatalogSymptom[] }>;
    nurseRemarks: string;
    followUpPlan: { requires_follow_up: boolean; preferred_date?: string; preferred_time?: string; reason?: string };
}

const emit = defineEmits<Emits>();

// Dental records carry none of the consultation fields below (vitals, symptoms,
// dispensing, follow-up) — they're a different kind of visit, rendered via the
// same DentalHistoryDetail body the Odontogram history modal uses.
const isDental = computed(() => props.record.category === 'dental');

const dentalTitle = computed(() => {
    const { servicesPerformed } = summarizeDentalChart(props.record.dental_chart);
    return servicesPerformedLabel(servicesPerformed, props.record.condition_name);
});

const getStatusBadgeClass = (status: string): string => {
    switch (status) {
        case 'active':    return 'bg-red-50 text-red-700';
        case 'resolved':  return 'bg-green-50 text-green-700';
        case 'pending':   return 'bg-amber-50 text-amber-700';
        case 'follow-up': return 'bg-brand-50 text-brand-700';
        case 'no-show':   return 'bg-amber-50 text-amber-700';
        default:          return 'bg-slate-100 text-slate-700';
    }
};

const formatDate = (dateString: string | null | undefined): string => {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return 'N/A';
    return date.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
};

const formatTime = (timeString: string | undefined): string => {
    if (!timeString) return '';
    const [h, m] = timeString.split(':');
    const hour = parseInt(h);
    const ampm = hour >= 12 ? 'PM' : 'AM';
    return `${hour % 12 || 12}:${m} ${ampm}`;
};

// ─── Follow-up visit form state ───────────────────────────────────────────────
const showVisitForm = ref(false);

const hasSymptoms = ref(false);
const symptomRegions = reactive<Array<{ body_region: string; symptoms: CatalogSymptom[] }>>([
    { body_region: '', symptoms: [] },
]);

const nurseRemarks = ref('');

const requiresAnotherFollowUp = ref(false);
const nextFollowUp = reactive({ preferred_date: '', preferred_time: '', reason: '' });

const dispenseSearch = ref('');
const showDispenseDropdown = ref(false);

const timeOptions = ['08:00','09:00','10:00','11:00','12:00','14:00','15:00','16:00','17:00'];

const addSymptomRegion = () => symptomRegions.push({ body_region: '', symptoms: [] });
const removeSymptomRegion = (i: number) => { if (symptomRegions.length > 1) symptomRegions.splice(i, 1); };

const addSymptomTag = (i: number, symptom: CatalogSymptom) => {
    if (!symptomRegions[i].symptoms.some((s) => s.id === symptom.id)) {
        symptomRegions[i].symptoms.push(symptom);
    }
};

const removeSymptomTag = (ri: number, symptomId: number) => {
    symptomRegions[ri].symptoms = symptomRegions[ri].symptoms.filter((s) => s.id !== symptomId);
};

const invalidSymptomIds = (regionIndex: number): number[] => {
    const region = symptomRegions[regionIndex];
    const bodyRegion = props.bodyRegions.find((r) => r.name === region.body_region);
    return region.symptoms
        .filter((s) => !s.is_systemic && (!bodyRegion || !s.body_region_ids.includes(bodyRegion.id)))
        .map((s) => s.id);
};

// Aggregates invalidSymptomIds across every region block in this follow-up
// form — used to disable submission and re-checked in submitVisit (not just
// the disabled attribute) so Enter-key submission can't slip past it.
const hasAnyInvalidFollowUpSymptoms = computed(() =>
    hasSymptoms.value && symptomRegions.some((_, i) => invalidSymptomIds(i).length > 0),
);

const handleDispenseSearch = (val: string) => {
    dispenseSearch.value = val;
    showDispenseDropdown.value = val.trim().length > 0;
    emit('search-inventory', val);
};

const handleDispenseBlur = () => {
    setTimeout(() => {
        showDispenseDropdown.value = false;
    }, 150);
};

const handleSelectItem = (item: InventoryItem) => {
    emit('add-follow-up-item', item);
    dispenseSearch.value = '';
    showDispenseDropdown.value = false;
};

const submitVisit = () => {
    if (hasAnyInvalidFollowUpSymptoms.value) return;

    const symptoms = hasSymptoms.value
        ? symptomRegions.filter((r) => r.body_region && r.symptoms.length > 0).map((r) => ({ body_region: r.body_region, symptoms: r.symptoms }))
        : [];

    emit('submit-follow-up', {
        symptoms,
        nurseRemarks: nurseRemarks.value,
        followUpPlan: {
            requires_follow_up: requiresAnotherFollowUp.value,
            preferred_date: requiresAnotherFollowUp.value ? nextFollowUp.preferred_date : undefined,
            preferred_time: requiresAnotherFollowUp.value ? nextFollowUp.preferred_time : undefined,
            reason: requiresAnotherFollowUp.value ? nextFollowUp.reason : undefined,
        },
    });
};
</script>

<template>
    <div class="flex min-h-0 flex-col lg:h-full">
        <!-- Header -->
        <div class="flex items-start justify-between border-b border-slate-200 pb-4">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="text-lg font-semibold text-slate-900">{{ isDental ? dentalTitle : record.condition_name }}</h3>
                    <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', getStatusBadgeClass(record.status)]">
                        {{ record.status.charAt(0).toUpperCase() + record.status.slice(1) }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    {{ formatDate(record.date) }} &nbsp;·&nbsp; Dr. {{ record.doctor_name }}
                </p>
            </div>
            <button type="button" @click="$emit('close')"
                class="inline-flex items-center gap-1 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 transition">
                <AppIcon name="arrow-left" class="h-4 w-4" /> Back
            </button>
        </div>

        <!-- Scrolling detail area -->
        <div data-triage-scroll class="min-h-0 flex-1 space-y-4 overflow-y-auto py-4">
            <DentalHistoryDetail v-if="isDental" :record="record" />

            <template v-else>
            <!-- Vitals -->
            <div>
                <h4 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">Vitals</h4>
                <div class="grid grid-cols-2 gap-4">
                    <div class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                        <p class="text-xs text-slate-500">Blood Pressure</p>
                        <p class="mt-1 font-semibold text-slate-900">
                            {{ record.vitals?.blood_pressure || '—' }}
                            <span v-if="record.vitals?.blood_pressure" class="text-xs font-normal text-slate-500">mmHg</span>
                        </p>
                    </div>
                    <div class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                        <p class="text-xs text-slate-500">Temperature</p>
                        <p class="mt-1 font-semibold text-slate-900">
                            {{ record.vitals?.temperature ?? '—' }}
                            <span v-if="record.vitals?.temperature != null" class="text-xs font-normal text-slate-500">°C</span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Symptoms -->
            <div v-if="record.symptoms && record.symptoms.length > 0">
                <h4 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">Symptoms</h4>
                <div class="space-y-2">
                    <div v-for="assessment in record.symptoms" :key="assessment.body_region">
                        <p class="text-sm font-medium text-slate-700">{{ assessment.body_region }}</p>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <span v-for="symptom in assessment.symptoms" :key="symptom"
                                class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs text-brand-700">
                                {{ symptom }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Notes -->
            <div v-if="record.additional_notes">
                <h4 class="mb-2 text-sm font-bold uppercase tracking-wide text-slate-500">Clinical Notes</h4>
                <p class="text-sm text-slate-700">{{ record.additional_notes }}</p>
            </div>

            <!-- Medicines Dispensed -->
            <div>
                <h4 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">Medicines Dispensed</h4>
                <div v-if="record.dispensed_medicines && record.dispensed_medicines.length > 0"
                    class="overflow-hidden rounded-lg border border-slate-200">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-2 text-left font-medium text-slate-600">Medicine</th>
                                <th class="px-4 py-2 text-right font-medium text-slate-600">Qty</th>
                                <th class="px-4 py-2 text-left font-medium text-slate-600">Unit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="med in record.dispensed_medicines" :key="med.name">
                                <td class="px-4 py-2 text-slate-900">{{ med.name }}</td>
                                <td class="px-4 py-2 text-right text-slate-900">{{ med.quantity }}</td>
                                <td class="px-4 py-2 text-slate-500">{{ med.unit }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-slate-500">None dispensed during this visit.</p>
            </div>

            <!-- Follow-up -->
            <div>
                <h4 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">Follow-up</h4>
                <div v-if="record.follow_up?.requires_follow_up"
                    class="rounded-lg border border-blue-100 bg-blue-50 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-medium text-blue-900">Follow-up scheduled</p>
                            <div class="mt-2 space-y-1 text-sm text-blue-800">
                                <p v-if="record.follow_up.preferred_date">
                                    <span class="font-medium">Date:</span> {{ formatDate(record.follow_up.preferred_date) }}
                                </p>
                                <p v-if="record.follow_up.preferred_time">
                                    <span class="font-medium">Time:</span> {{ formatTime(record.follow_up.preferred_time) }}
                                </p>
                                <p v-if="record.follow_up.reason">
                                    <span class="font-medium">Reason:</span> {{ record.follow_up.reason }}
                                </p>
                            </div>
                        </div>
                        <!-- Mark as Done button -->
                        <button type="button"
                            :disabled="isResolvingFollowUp"
                            @click="$emit('resolve', record.id)"
                            class="shrink-0 rounded-md bg-green-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-green-700 disabled:opacity-50 transition">
                            {{ isResolvingFollowUp ? 'Saving…' : 'Mark as Done' }}
                        </button>
                    </div>
                </div>
                <p v-else class="text-sm text-slate-500">No follow-up scheduled.</p>
            </div>

            <!-- ── Follow-up Visit Form (shown when appointment has pending follow-up) ── -->
            <div v-if="record.status === 'follow-up' || record.status === 'no-show'"
                class="border-t border-slate-200 pt-6">

                <!-- Toggle button -->
                <button type="button" @click="showVisitForm = !showVisitForm"
                    class="flex w-full items-center justify-between rounded-lg border border-dashed border-blue-300 bg-blue-50 px-4 py-3 text-sm font-medium text-brand-700 hover:bg-blue-100 transition">
                    <span>Record Follow-up Visit</span>
                    <span>{{ showVisitForm ? '▲' : '▼' }}</span>
                </button>

                <div v-if="showVisitForm" class="mt-4 space-y-5">

                    <!-- Success / Error -->
                    <div v-if="followUpSuccess" class="rounded-md bg-green-50 p-3 text-sm text-green-800">
                        Follow-up visit recorded successfully.
                    </div>
                    <div v-if="followUpError" class="rounded-md bg-red-50 p-3 text-sm text-red-700">
                        {{ followUpError }}
                    </div>
                    <div v-if="hasAnyInvalidFollowUpSymptoms" class="rounded-md bg-red-50 p-3 text-sm text-red-700">
                        Resolve the symptom selections flagged in red below — they no longer apply to
                        their selected body region. Remove them or change the region back before saving.
                    </div>

                    <!-- Symptoms toggle -->
                    <div>
                        <label class="flex cursor-pointer items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" v-model="hasSymptoms" class="rounded border-slate-300 text-brand-700" />
                            Patient has new / ongoing symptoms
                        </label>

                        <div v-if="hasSymptoms" class="mt-3 space-y-3">
                            <div v-for="(region, ri) in symptomRegions" :key="ri"
                                class="rounded-lg border border-slate-200 p-3">
                                <div class="flex items-center gap-2">
                                    <select v-model="region.body_region"
                                        class="flex-1 rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-600 focus:outline-none">
                                        <option value="" disabled>Select body region</option>
                                        <option v-for="opt in bodyRegions" :key="opt.id" :value="opt.name">{{ opt.name }}</option>
                                    </select>
                                    <button v-if="symptomRegions.length > 1" type="button"
                                        @click="removeSymptomRegion(ri)"
                                        class="text-xs text-red-500 hover:text-red-700">Remove</button>
                                </div>
                                <div class="mt-2">
                                    <SymptomSelector
                                        :body-regions="bodyRegions"
                                        :body-region-name="region.body_region"
                                        :selected="region.symptoms"
                                        :invalid-ids="invalidSymptomIds(ri)"
                                        @add="(symptom) => addSymptomTag(ri, symptom)"
                                        @remove="(symptomId) => removeSymptomTag(ri, symptomId)"
                                    />
                                </div>
                            </div>
                            <button type="button" @click="addSymptomRegion"
                                class="text-sm text-brand-700 hover:underline">+ Add body region</button>
                        </div>
                    </div>

                    <!-- Clinical notes -->
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Clinical Notes <span class="text-slate-400">(optional)</span></label>
                        <textarea v-model="nurseRemarks" rows="2" placeholder="Nurse remarks…"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-brand-600 focus:outline-none" />
                    </div>

                    <!-- Medicine dispensing -->
                    <div>
                        <p class="text-sm font-medium text-slate-700">Dispense Medicine <span class="text-slate-400">(optional)</span></p>
                        <div class="relative mt-1">
                            <input :value="dispenseSearch" type="text" placeholder="Search medicine…"
                                class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-brand-600 focus:outline-none"
                                @input="handleDispenseSearch(($event.target as HTMLInputElement).value)"
                                @blur="handleDispenseBlur" />
                            <div v-if="showDispenseDropdown && inventoryResults.length > 0"
                                class="absolute z-10 mt-1 w-full rounded-md border border-slate-200 bg-white shadow-lg">
                                <div v-if="isSearchingInventory" class="px-3 py-2 text-sm text-slate-500">Searching…</div>
                                <button v-else v-for="item in inventoryResults" :key="item.id" type="button"
                                    @click="handleSelectItem(item)"
                                    class="flex w-full items-center justify-between px-3 py-2 text-sm hover:bg-slate-50">
                                    <span>{{ item.name }}</span>
                                    <span :class="item.quantity > 10 ? 'text-green-600' : item.quantity > 0 ? 'text-amber-600' : 'text-red-600'"
                                        class="text-xs">{{ item.quantity }} in stock</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Selected dispense items -->
                    <div v-if="props.followUpDispenseItems.length > 0" class="overflow-hidden rounded-lg border border-slate-200">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th class="px-3 py-2 text-left font-medium text-slate-600">Medicine</th>
                                    <th class="px-3 py-2 text-center font-medium text-slate-600">Qty</th>
                                    <th class="px-3 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="item in props.followUpDispenseItems" :key="item.id">
                                    <td class="px-3 py-2 text-slate-900">{{ item.name }} <span class="text-xs text-slate-400">{{ item.unit }}</span></td>
                                    <td class="px-3 py-2">
                                        <div class="flex items-center justify-center gap-1">
                                            <button type="button" @click="$emit('update-follow-up-qty', item.id, item.quantity - 1)"
                                                class="rounded border px-1.5 py-0.5 text-xs hover:bg-slate-100">−</button>
                                            <span class="w-6 text-center text-sm">{{ item.quantity }}</span>
                                            <button type="button" @click="$emit('update-follow-up-qty', item.id, item.quantity + 1)"
                                                class="rounded border px-1.5 py-0.5 text-xs hover:bg-slate-100">+</button>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <button type="button" @click="$emit('remove-follow-up-item', item.id)"
                                            class="text-xs text-red-500 hover:text-red-700">Remove</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Another follow-up toggle -->
                    <div>
                        <label class="flex cursor-pointer items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" v-model="requiresAnotherFollowUp" class="rounded border-slate-300 text-brand-700" />
                            Schedule another follow-up
                        </label>
                        <div v-if="requiresAnotherFollowUp" class="mt-3 grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Date</label>
                                <input v-model="nextFollowUp.preferred_date" type="date"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-600 focus:outline-none" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Time</label>
                                <select v-model="nextFollowUp.preferred_time"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-600 focus:outline-none">
                                    <option value="">-- Select time --</option>
                                    <option v-for="t in timeOptions" :key="t" :value="t">{{ t }}</option>
                                </select>
                            </div>
                            <div class="col-span-2">
                                <label class="block text-xs font-medium text-slate-600">Reason</label>
                                <input v-model="nextFollowUp.reason" type="text" placeholder="Reason for follow-up…"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-600 focus:outline-none" />
                            </div>
                        </div>
                    </div>

                    <!-- Submit -->
                    <button type="button"
                        :disabled="isSubmittingFollowUp || hasAnyInvalidFollowUpSymptoms"
                        @click="submitVisit()"
                        class="w-full rounded-lg bg-brand-700 px-4 py-2.5 font-medium text-white hover:bg-brand-800 disabled:opacity-50 transition">
                        {{ isSubmittingFollowUp ? 'Saving…' : 'Save Follow-up Visit' }}
                    </button>
                </div>
            </div>
            </template>
        </div>
    </div>
</template>
