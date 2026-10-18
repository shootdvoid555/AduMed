<script setup lang="ts">
import SiteFooter from '@/Components/SiteFooter.vue';
import SiteHeader from '@/Components/SiteHeader.vue';
</script>

<template>
    <div
        class="flex min-h-screen flex-col bg-gradient-to-br from-slate-100 via-sky-50 to-slate-100"
    >
        <SiteHeader />

        <main
            class="flex flex-1 flex-col items-center px-4 py-10 sm:justify-center sm:py-16"
        >
            <div
                class="w-full overflow-hidden bg-white px-6 py-4 shadow-md sm:max-w-md sm:rounded-lg"
            >
                <slot />
            </div>
        </main>

        <SiteFooter />
    </div>
</template>
