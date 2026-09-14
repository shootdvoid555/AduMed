<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    canLogin?: boolean;
}>();

const appName = 'AdU Clinic Management System';
const subtitle = 'Secure appointment and record access for authorized users.';
</script>

<template>
    <Head title="Welcome" />

    <div class="relative min-h-screen overflow-hidden bg-slate-950 text-slate-100">
        <div
            class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_15%_20%,rgba(14,165,233,0.25),transparent_35%),radial-gradient(circle_at_85%_10%,rgba(56,189,248,0.2),transparent_30%),radial-gradient(circle_at_50%_90%,rgba(59,130,246,0.22),transparent_40%)]"
        />

        <div class="relative mx-auto flex min-h-screen w-full max-w-6xl items-center px-6 py-14 sm:px-10">
            <div class="grid w-full gap-10 lg:grid-cols-[1.25fr_1fr] lg:items-center">
                <section>
                    <p class="inline-flex items-center gap-2 rounded-full border border-sky-400/30 bg-sky-400/10 px-4 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-sky-200">
                        Private Internal System
                    </p>

                    <h1 class="mt-6 text-4xl font-bold tracking-tight text-white sm:text-5xl lg:text-6xl">
                        {{ appName }}
                    </h1>

                    <p class="mt-5 max-w-2xl text-base leading-7 text-slate-300 sm:text-lg">
                        {{ subtitle }}
                    </p>

                    <div class="mt-8 flex flex-wrap items-center gap-4">
                        <Link
                            v-if="canLogin"
                            :href="route('login')"
                            class="inline-flex items-center justify-center rounded-lg bg-sky-400 px-6 py-3 text-sm font-semibold text-slate-950 transition hover:bg-sky-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-300"
                        >
                            Sign in
                        </Link>

                        <span class="rounded-lg border border-slate-700 bg-slate-900/60 px-4 py-3 text-sm text-slate-300">
                            Access is restricted to approved accounts.
                        </span>
                    </div>
                </section>

                <aside class="rounded-2xl border border-slate-800/80 bg-slate-900/65 p-6 shadow-xl shadow-cyan-900/20 backdrop-blur">
                    <h2 class="text-sm font-semibold uppercase tracking-[0.16em] text-cyan-300">
                        Security Notes
                    </h2>

                    <ul class="mt-4 space-y-3 text-sm leading-6 text-slate-300">
                        <li>Only authenticated users can view protected data.</li>
                        <li>Login attempts are rate-limited and monitored.</li>
                        <li>Account permissions are enforced server-side.</li>
                    </ul>
                </aside>
            </div>
        </div>
    </div>
</template>
