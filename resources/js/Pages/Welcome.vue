<script setup lang="ts">
import AboutSection from '@/Components/Landing/AboutSection.vue';
import AudienceSection from '@/Components/Landing/AudienceSection.vue';
import ContactSection from '@/Components/Landing/ContactSection.vue';
import HeroSection from '@/Components/Landing/HeroSection.vue';
import IntroSection from '@/Components/Landing/IntroSection.vue';
import PrivacySection from '@/Components/Landing/PrivacySection.vue';
import ServicesSection from '@/Components/Landing/ServicesSection.vue';
import StepsSection from '@/Components/Landing/StepsSection.vue';
import ValueStripSection from '@/Components/Landing/ValueStripSection.vue';
import SiteFooter from '@/Components/SiteFooter.vue';
import SiteHeader from '@/Components/SiteHeader.vue';
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Welcome" />

    <div class="flex min-h-screen flex-col bg-white">
        <SiteHeader />

        <main class="flex-1">
            <HeroSection />
            <IntroSection />
            <AboutSection />
            <AudienceSection />
            <ServicesSection />
            <ValueStripSection />
            <StepsSection />
            <PrivacySection />
            <ContactSection />
        </main>

        <SiteFooter />
    </div>
</template>
