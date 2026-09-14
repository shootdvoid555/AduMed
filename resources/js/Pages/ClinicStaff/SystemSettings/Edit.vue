<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import LayoutTeleport from '@/Components/LayoutTeleport.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    outbreakAttackRateThreshold: number;
}>();

const form = useForm({
    outbreak_attack_rate_threshold: props.outbreakAttackRateThreshold,
});

const submit = (): void => {
    form.patch(route('system.settings.update'), { preserveScroll: true });
};
</script>

<template>
    <Head title="System Settings" />

    <LayoutTeleport to="#layout-topbar-title">
        <h1 class="truncate text-[28px] font-black tracking-tight text-[#18181B]">System Settings</h1>
    </LayoutTeleport>

    <div class="py-12">
        <div class="mx-auto max-w-xl space-y-4 px-4 sm:px-6 lg:px-8">
            <form @submit.prevent="submit" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <div>
                    <InputLabel for="threshold" value="Outbreak attack rate threshold (%)" />
                    <input
                        id="threshold"
                        v-model.number="form.outbreak_attack_rate_threshold"
                        type="number"
                        step="0.1"
                        min="0"
                        max="100"
                        required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    />
                    <p class="mt-1 text-xs text-gray-500">
                        A college/department is flagged as an active outbreak once its 7-day attack rate reaches
                        this percentage. Currently {{ props.outbreakAttackRateThreshold }}%.
                    </p>
                    <InputError :message="form.errors.outbreak_attack_rate_threshold" class="mt-1" />
                </div>

                <PrimaryButton :disabled="form.processing">Save settings</PrimaryButton>
                <p v-if="form.recentlySuccessful" class="text-sm text-green-600">Saved.</p>
            </form>
        </div>
    </div>
</template>
