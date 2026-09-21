<script setup lang="ts">
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import TextInput from '@/Components/TextInput.vue';

// Structural rather than a specific form type, so both the staff registration
// form and the first-login form can share this block.
defineProps<{
    form: {
        is_athlete: boolean;
        sport: string;
        is_student_assistant: boolean;
        student_assistant_department: string;
        errors: Partial<Record<'sport' | 'student_assistant_department', string>>;
    };
}>();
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

                <TextInput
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
