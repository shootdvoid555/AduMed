<script setup lang="ts">
import InfoTip from '@/Components/Analytics/InfoTip.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

// Population masterlist import: lets staff override the attack-rate
// denominator with a real headcount (employees -> departments, students ->
// colleges), inside this existing System Settings page. Preview parses and
// matches without writing anything; Confirm import applies the cached
// result the preview returned (its token), per the two-phase flow the spec
// requires (matched/unmatched/grand total shown before any commit).

type MasterlistUnit = {
    id: number;
    name: string;
    population: number | null;
    population_source: string | null;
    population_term: string | null;
};

type PreviewResult = {
    token: string;
    unitType: 'office' | 'college';
    matched: { id: number; name: string; population: number }[];
    unmatchedRows: { row: number; name: string; population: number }[];
    grandTotal: number;
};

type ImportResult = { updated: number; unitType: 'office' | 'college' };

const props = defineProps<{
    masterlistDepartments: MasterlistUnit[];
    masterlistColleges: MasterlistUnit[];
    masterlistPreview?: PreviewResult | null;
    masterlistImportResult?: ImportResult | null;
}>();

const unitsFor = (unitType: 'office' | 'college') =>
    unitType === 'college'
        ? props.masterlistColleges
        : props.masterlistDepartments;

const unitLabel = (unitType: 'office' | 'college') =>
    unitType === 'college' ? 'college' : 'office';

// ─── Upload + preview ───────────────────────────────────────────────────
const employeeFile = ref<File | null>(null);
const collegeFile = ref<File | null>(null);

const previewForm = useForm<{
    file: File | null;
    unit_type: 'office' | 'college';
}>({
    file: null,
    unit_type: 'office',
});

const expectedTotal = ref<number | null>(null);

function submitPreview(unitType: 'office' | 'college', file: File | null) {
    previewForm.file = file;
    previewForm.unit_type = unitType;
    previewForm.post(route('system.settings.masterlist.preview'), {
        forceFormData: true,
        preserveScroll: true,
    });
}

const totalMismatch = computed(() => {
    if (!props.masterlistPreview || expectedTotal.value === null) return false;
    return props.masterlistPreview.grandTotal !== expectedTotal.value;
});

// ─── Commit ─────────────────────────────────────────────────────────────
const commitForm = useForm<{ token: string; term: string }>({
    token: '',
    term: '',
});

const confirmingCommit = ref(false);

function startCommit() {
    if (!props.masterlistPreview || !commitForm.term) return;
    confirmingCommit.value = true;
}

function submitCommit() {
    if (!props.masterlistPreview) return;
    commitForm.token = props.masterlistPreview.token;
    commitForm.post(route('system.settings.masterlist.commit'), {
        preserveScroll: true,
        onSuccess: () => (confirmingCommit.value = false),
    });
}

// ─── Map an unmatched name to a canonical unit (creates an alias, then re-run preview) ──
const aliasPicks = ref<Record<number, number | null>>({});

const aliasForm = useForm<{
    alias_name: string;
    unit_type: 'office' | 'college';
    unit_id: number | null;
}>({
    alias_name: '',
    unit_type: 'office',
    unit_id: null,
});

function createAlias(row: { row: number; name: string }) {
    if (!props.masterlistPreview) return;
    const unitId = aliasPicks.value[row.row];
    if (!unitId) return;
    aliasForm.alias_name = row.name;
    aliasForm.unit_type = props.masterlistPreview.unitType;
    aliasForm.unit_id = unitId;
    aliasForm.post(route('system.settings.masterlist.alias.store'), {
        preserveScroll: true,
    });
}

// ─── Manual single-unit edit ────────────────────────────────────────────
const manualForm = useForm<{
    unit_type: 'office' | 'college';
    unit_id: number | null;
    population: number | null;
    term: string;
}>({
    unit_type: 'office',
    unit_id: null,
    population: null,
    term: '',
});

const confirmingManual = ref(false);

const manualUnitName = computed(
    () =>
        unitsFor(manualForm.unit_type).find((u) => u.id === manualForm.unit_id)
            ?.name ?? 'this unit',
);
const manualOldPopulation = computed(
    () =>
        unitsFor(manualForm.unit_type).find((u) => u.id === manualForm.unit_id)
            ?.population ?? null,
);

function startManual() {
    if (
        !manualForm.unit_id ||
        manualForm.population === null ||
        !manualForm.term
    ) {
        return;
    }
    confirmingManual.value = true;
}

function submitManual() {
    manualForm.post(route('system.settings.masterlist.unit.update'), {
        preserveScroll: true,
        onSuccess: () => {
            manualForm.population = null;
            manualForm.term = '';
            confirmingManual.value = false;
        },
    });
}
</script>

<template>
    <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div>
            <div class="flex items-center gap-1.5">
                <h2 class="text-lg font-bold text-slate-900">
                    Population masterlist
                </h2>
                <InfoTip label="About the population masterlist">
                    <p>
                        The imported headcount replaces registered accounts as
                        the attack-rate denominator.
                    </p>
                    <p class="mt-1">
                        Units with no masterlist value keep using the live
                        registered-account count, exactly as before.
                    </p>
                </InfoTip>
            </div>
            <p class="mt-1 text-sm text-slate-600">
                Upload a CSV headcount to use as the attack-rate denominator.
                Review the preview, then confirm. Nothing is saved until you
                confirm.
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-lg border border-slate-200 p-4">
                <h3 class="text-sm font-semibold text-slate-900">
                    Employees (offices)
                </h3>
                <p class="mt-1 text-xs text-slate-500">
                    CSV columns: office_name, population, term
                </p>
                <a
                    :href="route('system.settings.masterlist.template.offices')"
                    class="mt-1 inline-block text-xs font-medium text-brand-700 underline hover:text-brand-800"
                >
                    Download template
                </a>
                <input
                    type="file"
                    accept=".csv,text/csv"
                    class="mt-2 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200"
                    @change="
                        (e) =>
                            (employeeFile =
                                (e.target as HTMLInputElement).files?.[0] ??
                                null)
                    "
                />
                <SecondaryButton
                    class="mt-2"
                    :disabled="!employeeFile || previewForm.processing"
                    @click="submitPreview('office', employeeFile)"
                >
                    Preview
                </SecondaryButton>
            </div>

            <div class="rounded-lg border border-slate-200 p-4">
                <h3 class="text-sm font-semibold text-slate-900">
                    Students (colleges)
                </h3>
                <p class="mt-1 text-xs text-slate-500">
                    CSV columns: college_name, population, term. Extra columns
                    (e.g. program, year level) are ignored.
                </p>
                <a
                    :href="route('system.settings.masterlist.template.colleges')"
                    class="mt-1 inline-block text-xs font-medium text-brand-700 underline hover:text-brand-800"
                >
                    Download template
                </a>
                <input
                    type="file"
                    accept=".csv,text/csv"
                    class="mt-2 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200"
                    @change="
                        (e) =>
                            (collegeFile =
                                (e.target as HTMLInputElement).files?.[0] ??
                                null)
                    "
                />
                <SecondaryButton
                    class="mt-2"
                    :disabled="!collegeFile || previewForm.processing"
                    @click="submitPreview('college', collegeFile)"
                >
                    Preview
                </SecondaryButton>
            </div>
        </div>
        <InputError :message="previewForm.errors.file" />

        <div
            v-if="masterlistImportResult"
            class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800"
        >
            Updated {{ masterlistImportResult.updated }}
            {{ unitLabel(masterlistImportResult.unitType) }}(s).
        </div>

        <div
            v-if="masterlistPreview"
            class="space-y-3 rounded-lg border border-slate-200 p-4"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-slate-800">
                    Preview: {{ masterlistPreview.matched.length }} matched
                    {{ unitLabel(masterlistPreview.unitType) }}(s),
                    {{ masterlistPreview.unmatchedRows.length }} unmatched
                    row(s), grand total {{ masterlistPreview.grandTotal }}
                </p>
                <label class="flex items-center gap-2 text-xs text-slate-600">
                    Expected total
                    <input
                        v-model.number="expectedTotal"
                        type="number"
                        class="w-24 rounded-md border-slate-300 text-sm"
                    />
                </label>
            </div>
            <p
                v-if="totalMismatch"
                class="text-xs font-semibold text-amber-700"
            >
                The grand total ({{ masterlistPreview.grandTotal }}) does not
                match the expected total ({{ expectedTotal }}).
            </p>

            <table class="w-full min-w-[24rem] text-left text-sm">
                <thead>
                    <tr class="text-xs font-semibold uppercase text-slate-500">
                        <th class="py-1 pr-3">Matched unit</th>
                        <th class="py-1 pr-3 text-right">Population</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in masterlistPreview.matched" :key="row.id">
                        <td class="py-1 pr-3 text-slate-800">{{ row.name }}</td>
                        <td class="py-1 pr-3 text-right tabular-nums">
                            {{ row.population }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <div v-if="masterlistPreview.unmatchedRows.length">
                <h4 class="text-xs font-semibold uppercase text-slate-500">
                    Unmatched rows — map each to a canonical unit, or leave
                    unmapped and re-upload later
                </h4>
                <ul class="mt-2 space-y-2">
                    <li
                        v-for="row in masterlistPreview.unmatchedRows"
                        :key="row.row"
                        class="flex flex-wrap items-center gap-2 text-sm"
                    >
                        <span class="text-slate-700">
                            Row {{ row.row }}: "{{ row.name }}" ({{
                                row.population
                            }})
                        </span>
                        <select
                            v-model="aliasPicks[row.row]"
                            class="rounded-md border-slate-300 text-xs"
                        >
                            <option :value="null">Map to...</option>
                            <option
                                v-for="unit in unitsFor(
                                    masterlistPreview.unitType,
                                )"
                                :key="unit.id"
                                :value="unit.id"
                            >
                                {{ unit.name }}
                            </option>
                        </select>
                        <SecondaryButton
                            :disabled="
                                !aliasPicks[row.row] || aliasForm.processing
                            "
                            @click="createAlias(row)"
                        >
                            Create alias
                        </SecondaryButton>
                    </li>
                </ul>
                <p class="mt-2 text-xs text-slate-500">
                    After creating an alias, run Preview again to include it in
                    the matched totals.
                </p>
            </div>

            <form
                class="flex items-center gap-3 border-t border-slate-200 pt-3"
                @submit.prevent="startCommit"
            >
                <InputLabel for="commit_term" value="Term" />
                <input
                    id="commit_term"
                    v-model="commitForm.term"
                    type="text"
                    placeholder="e.g. 2026-2027 First Semester"
                    required
                    class="block w-64 rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600"
                />
                <PrimaryButton :disabled="commitForm.processing">
                    Import
                </PrimaryButton>
                <InputError :message="commitForm.errors.term" />
            </form>
        </div>

        <form
            class="space-y-3 rounded-lg border border-slate-200 p-4"
            @submit.prevent="startManual"
        >
            <h3 class="text-sm font-semibold text-slate-900">
                Add or edit one unit's population
            </h3>
            <div class="grid gap-3 sm:grid-cols-4">
                <select
                    v-model="manualForm.unit_type"
                    class="rounded-md border-slate-300 text-sm"
                >
                    <option value="office">Office</option>
                    <option value="college">College</option>
                </select>
                <select
                    v-model="manualForm.unit_id"
                    class="rounded-md border-slate-300 text-sm"
                >
                    <option :value="null">Select unit...</option>
                    <option
                        v-for="unit in unitsFor(manualForm.unit_type)"
                        :key="unit.id"
                        :value="unit.id"
                    >
                        {{ unit.name }}
                        {{
                            unit.population !== null
                                ? `(current: ${unit.population})`
                                : ''
                        }}
                    </option>
                </select>
                <input
                    v-model.number="manualForm.population"
                    type="number"
                    min="0"
                    placeholder="Population"
                    class="rounded-md border-slate-300 text-sm"
                />
                <input
                    v-model="manualForm.term"
                    type="text"
                    placeholder="Term"
                    class="rounded-md border-slate-300 text-sm"
                />
            </div>
            <PrimaryButton
                :disabled="
                    !manualForm.unit_id ||
                    manualForm.population === null ||
                    !manualForm.term ||
                    manualForm.processing
                "
            >
                Save
            </PrimaryButton>
            <InputError :message="manualForm.errors.population" />
        </form>
    </div>

    <ConfirmDialog
        :show="confirmingCommit"
        :title="`Import ${masterlistPreview?.matched.length ?? 0} ${unitLabel(masterlistPreview?.unitType ?? 'office')}(s)?`"
        message="Each matched unit's population is overwritten with the imported value and used for attack rate instead of registered accounts. This does not change case counts or outbreak detection."
        icon="upload-cloud"
        tone="primary"
        confirm-label="Import"
        :processing="commitForm.processing"
        processing-label="Importing…"
        @confirm="submitCommit"
        @cancel="confirmingCommit = false"
    >
        <p>
            Term: <strong>{{ commitForm.term }}</strong> · Grand total:
            <strong>{{ masterlistPreview?.grandTotal ?? 0 }}</strong>
        </p>
        <p
            v-if="masterlistPreview?.unmatchedRows.length"
            class="mt-1 text-amber-700"
        >
            {{ masterlistPreview.unmatchedRows.length }} unmatched row(s) are
            not included and keep their current value.
        </p>
    </ConfirmDialog>

    <ConfirmDialog
        :show="confirmingManual"
        :title="`Set ${manualUnitName}'s population to ${manualForm.population}?`"
        message="This becomes the attack-rate denominator for this unit, replacing the registered-accounts fallback."
        icon="upload-cloud"
        tone="primary"
        confirm-label="Save population"
        :processing="manualForm.processing"
        processing-label="Saving…"
        @confirm="submitManual"
        @cancel="confirmingManual = false"
    >
        <p>
            Old value:
            <strong>{{
                manualOldPopulation ?? 'none (registered accounts)'
            }}</strong>
            → New value: <strong>{{ manualForm.population }}</strong>
        </p>
        <p>
            Term: <strong>{{ manualForm.term }}</strong>
        </p>
    </ConfirmDialog>
</template>
