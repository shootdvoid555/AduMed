<script setup lang="ts">
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div
        class="flex min-h-screen flex-col items-center bg-slate-100 pt-6 sm:justify-center sm:pt-0"
    >
        <div>
            <Link href="/" class="flex items-center gap-4">
                <ApplicationLogo class="h-20 w-20" />
                <div class="text-left">
                    <p class="text-xl font-semibold leading-tight text-slate-900">AdU CMS</p>
                    <p class="text-xs uppercase tracking-[0.15em] text-slate-500">Clinic Management System</p>
                </div>
            </Link>
        </div>

        <div
            class="mt-6 w-full overflow-hidden bg-white px-6 py-4 shadow-md sm:max-w-md sm:rounded-lg"
        >
            <slot />
        </div>
    </div>
</template>
