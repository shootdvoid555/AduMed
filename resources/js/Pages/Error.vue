<script setup lang="ts">
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{
    status: number;
}>();

const messages: Record<number, { title: string; description: string }> = {
    403: {
        title: 'Access Denied',
        description: "You don't have permission to access this page.",
    },
    404: {
        title: 'Page Not Found',
        description:
            "The page you're looking for doesn't exist or may have been moved.",
    },
    419: {
        title: 'Page Expired',
        description:
            'Your session has expired. Please refresh the page or log in again.',
    },
    500: {
        title: 'Server Error',
        description: 'Something went wrong on our end. Please try again later.',
    },
    503: {
        title: 'Service Unavailable',
        description:
            'AduMed is temporarily unavailable. Please try again in a few moments.',
    },
};

const message = computed(() => messages[props.status] ?? messages[500]);

const page = usePage();

// Shared props may be absent (e.g. 404s outside the web middleware), so
// everything here falls back to the public home page. landingRoute is only
// meaningful for staff: for a signed-in patient it resolves to a staff page.
const homeHref = computed(() => {
    const auth = (
        page.props as {
            auth?: { staff?: unknown; landingRoute?: string | null };
        }
    ).auth;
    const landing = auth?.staff ? auth.landingRoute : null;
    try {
        return landing ? route(landing) : '/';
    } catch {
        return '/';
    }
});
const homeLabel = computed(() =>
    homeHref.value === '/' ? 'Go to home' : 'Go to dashboard',
);

const canGoBack = ref(false);
onMounted(() => {
    canGoBack.value = window.history.length > 1;
});

const goBack = () => window.history.back();
const reload = () => window.location.reload();
const goTo = (href: string) => {
    window.location.href = href;
};
const loginHref = () => {
    try {
        return route('login');
    } catch {
        return '/login';
    }
};
</script>

<template>
    <GuestLayout>
        <Head :title="message.title" />

        <div class="py-4 text-center">
            <p
                class="font-serif text-6xl font-semibold text-brand-700"
                aria-hidden="true"
            >
                {{ status }}
            </p>
            <h1 class="mt-3 text-xl font-semibold text-ink">
                <span class="sr-only">Error {{ status }}: </span
                >{{ message.title }}
            </h1>
            <p class="mt-2 text-sm text-slate-600">
                {{ message.description }}
            </p>

            <div
                class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-center"
            >
                <template v-if="status === 403 || status === 404">
                    <SecondaryButton v-if="canGoBack" @click="goBack">
                        Go back
                    </SecondaryButton>
                    <PrimaryButton type="button" @click="goTo(homeHref)">
                        {{ homeLabel }}
                    </PrimaryButton>
                </template>

                <template v-else-if="status === 419">
                    <SecondaryButton @click="reload">Refresh page</SecondaryButton>
                    <PrimaryButton type="button" @click="goTo(loginHref())">
                        Log in again
                    </PrimaryButton>
                </template>

                <template v-else-if="status === 503">
                    <PrimaryButton type="button" @click="reload">
                        Try again
                    </PrimaryButton>
                </template>

                <template v-else>
                    <SecondaryButton @click="goTo(homeHref)">
                        {{ homeLabel }}
                    </SecondaryButton>
                    <PrimaryButton type="button" @click="reload">
                        Try again
                    </PrimaryButton>
                </template>
            </div>
        </div>
    </GuestLayout>
</template>
