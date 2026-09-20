<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';

// Structural rather than a specific form type, so both the staff registration
// form and the first-login form can share this field.
defineProps<{
    form: {
        department: string;
        errors: Partial<Record<'department', string>>;
    };
}>();
</script>

<template>
    <div>
        <InputLabel for="department" value="Department (optional)" />
        <TextInput
            id="department"
            type="text"
            class="mt-1 block w-full"
            v-model="form.department"
        />
        <InputError class="mt-2" :message="form.errors.department" />
    </div>
</template>
