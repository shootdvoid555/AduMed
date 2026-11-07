<script setup lang="ts">
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import TextInput from '@/Components/TextInput.vue';
import { computed } from 'vue';

// Structural rather than a specific form type, so both the staff registration
// form and the first-login form can share this block.
const props = defineProps<{
    // The office masterlist (the server's `departments` table). The assigned
    // office is picked from it; nothing here decides which offices exist.
    offices?: { id: number; name: string }[];
    form: {
        is_athlete: boolean;
        sport: string;
        is_student_assistant: boolean;
        student_assistant_department: string;
        errors: Partial<Record<'sport' | 'student_assistant_department', string>>;
    };
}>();

// A stored value that is not in the list (older free-text entries) stays
// selectable so editing a record never blanks it.
const legacyOffice = computed(() => {
    const current = props.form.student_assistant_department;
    return current && !props.offices?.some((o) => o.name === current) ? current : '';
});
</script>

<template>
    <!--
        A student can be both, so these are independent. Each detail
        field stays disabled and dimmed until its box is ticked, which
        is also what the server enforces via required_if.
    -->
    <div class="space-y-4 rounded-lg border border-slate-200 p-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="flex items-center gap-2">
                    <Checkbox v-model:checked="form.is_athlete" />
                    <span class="text-sm text-slate-700">Athlete</span>
                </label>

                <TextInput
                    id="sport"
                    type="text"
                    placeholder="Sport represented"
                    class="mt-2 block w-full disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400"
                    v-model="form.sport"
                    :disabled="!form.is_athlete"
                />
                <InputError class="mt-2" :message="form.errors.sport" />
            </div>

            <div>
                <label class="flex items-center gap-2">
                    <Checkbox v-model:checked="form.is_student_assistant" />
                    <span class="text-sm text-slate-700">Student assistant</span>
                </label>

                <select
                    v-if="offices"
                    id="student_assistant_department"
                    v-model="form.student_assistant_department"
                    :disabled="!form.is_student_assistant"
                    aria-label="Assigned office"
                    class="mt-2 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400"
                >
                    <option value="">Select assigned office</option>
                    <option v-if="legacyOffice" :value="legacyOffice">{{ legacyOffice }} (not in the office list)</option>
                    <option v-for="office in offices" :key="office.id" :value="office.name">{{ office.name }}</option>
                </select>
                <TextInput
                    v-else
                    id="student_assistant_department"
                    type="text"
                    placeholder="Department they reside in"
                    class="mt-2 block w-full disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400"
                    v-model="form.student_assistant_department"
                    :disabled="!form.is_student_assistant"
                />
                <InputError class="mt-2" :message="form.errors.student_assistant_department" />
            </div>
        </div>
    </div>
</template>
