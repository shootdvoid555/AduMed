<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import ClinicStaffLayout from '@/Layouts/ClinicStaffLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

defineOptions({ layout: ClinicStaffLayout });

const props = defineProps<{
    samples: Record<string, string>;
    result?: {
        sample: string;
        sentAt: string;
        results: { channel: string; ok: boolean; message: string | null }[];
    } | null;
    delivery: {
        mail: {
            mailer: string;
            from: string;
            reply_to: string | null;
            resend_key_set: boolean;
        };
        sms: {
            driver: 'log' | 'semaphore' | 'null' | 'unknown';
            configured: string;
            sender_id: string;
            timeout: number;
            api_key_set: boolean;
            allowlist: string[];
            balance: { balance: number | null; error: string | null; checkedAt: string } | null;
        };
    };
}>();

const form = useForm({
    email: '',
    phone: '',
    sample: 'account-created',
    channels: ['mail'] as string[],
});

const submit = () => {
    form.post(route('clinical.notifications.test.send'), { preserveScroll: true });
};

/**
 * The panel exists so a silent non-delivery is readable. `log` and `null` send
 * nothing at all, which looks identical to a success on the result panel — say
 * so in words rather than leaving staff to decode a driver name.
 */
const mailVerdict = computed(() => {
    switch (props.delivery.mail.mailer) {
        case 'log':
            return 'Emails are written to the log file — nothing is actually sent.';
        case 'array':
            return 'Emails are discarded (test mailer).';
        case 'resend':
            return props.delivery.mail.resend_key_set
                ? 'Emails are sent live through Resend.'
                : 'Resend is selected but RESEND_API_KEY is missing — sends will fail.';
        default:
            return `Emails are sent through the "${props.delivery.mail.mailer}" mailer.`;
    }
});

const smsVerdict = computed(() => {
    switch (props.delivery.sms.driver) {
        case 'log':
            return 'Texts are written to the log file — nothing is actually sent.';
        case 'null':
            return 'SMS is switched off — texts are discarded.';
        case 'semaphore':
            return 'Texts are sent live through Semaphore, and each one is billed.';
        default:
            return `SMS_PROVIDER is "${props.delivery.sms.configured}", which matches no driver — texts fall through to the log.`;
    }
});

const channelLabels: Record<string, string> = { mail: 'Email', sms: 'SMS' };
const channelLabel = (channel: string) => channelLabels[channel] ?? channel;

const balanceLine = computed(() => {
    const b = props.delivery.sms.balance;
    if (!b) return null;
    if (b.error) return b.error;
    return `${b.balance} credits, checked ${new Date(b.checkedAt).toLocaleTimeString()}`;
});
</script>

<template>
    <Head title="Notification Test" />

    <div class="mx-auto max-w-5xl space-y-6">
        <div>
            <h1 class="text-lg font-bold text-slate-900">Notification Test</h1>
            <p class="mt-1 text-sm text-slate-600">
                Send yourself a sample notification to confirm email and SMS delivery are
                working. Samples are rendered from an in-memory patient — no clinic data is
                created or changed.
            </p>
        </div>

        <div v-if="result" class="space-y-2 rounded-lg bg-white p-4 shadow-sm">
            <p class="text-sm font-medium text-slate-900">
                "{{ result.sample }}" &middot; {{ result.sentAt }}
            </p>
            <!--
                One row per channel. A single verdict cannot describe a send
                where the email arrived and the text did not, which is exactly
                what a Semaphore outage looks like.
            -->
            <div
                v-for="row in result.results"
                :key="row.channel"
                class="rounded-md p-3"
                :class="row.ok
                    ? (row.message ? 'bg-amber-50 text-amber-900' : 'bg-green-50 text-green-800')
                    : 'border border-red-200 bg-red-50 text-red-800'"
            >
                <p class="text-sm font-medium">
                    {{ channelLabel(row.channel) }}:
                    {{ row.ok ? (row.message ? 'accepted, but not delivered' : 'sent') : 'failed' }}
                </p>
                <p v-if="row.message" class="mt-1 font-mono text-xs">{{ row.message }}</p>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <form
                @submit.prevent="submit"
                class="space-y-4 rounded-lg bg-white p-6 shadow-sm lg:col-span-2"
            >
                <div
                    v-if="Object.keys(form.errors).length"
                    class="rounded-md border border-red-200 bg-red-50 p-3"
                >
                    <p class="text-sm font-semibold text-red-800">Please fix the following:</p>
                    <ul class="mt-1 list-inside list-disc text-sm text-red-700">
                        <li v-for="(message, field) in form.errors" :key="field">{{ message }}</li>
                    </ul>
                </div>

                <div>
                    <InputLabel for="email" value="Email address" />
                    <TextInput
                        id="email"
                        type="email"
                        class="mt-1 block w-full"
                        v-model="form.email"
                        placeholder="you@example.com"
                        autofocus
                    />
                    <InputError class="mt-2" :message="form.errors.email" />
                </div>

                <div>
                    <InputLabel for="phone" value="Mobile number" />
                    <TextInput
                        id="phone"
                        type="text"
                        inputmode="tel"
                        class="mt-1 block w-full"
                        v-model="form.phone"
                        placeholder="09171234567"
                    />
                    <InputError class="mt-2" :message="form.errors.phone" />
                </div>

                <div>
                    <InputLabel for="sample" value="Sample to send" />
                    <select
                        id="sample"
                        v-model="form.sample"
                        class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-brand-600 focus:ring-brand-600"
                    >
                        <option v-for="(label, key) in samples" :key="key" :value="key">
                            {{ label }}
                        </option>
                    </select>
                    <InputError class="mt-2" :message="form.errors.sample" />
                </div>

                <div>
                    <InputLabel value="Send over" />
                    <div class="mt-1 flex gap-4">
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                value="mail"
                                v-model="form.channels"
                                class="rounded border-slate-300 text-brand-700 shadow-sm focus:ring-brand-600"
                            />
                            Email
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                value="sms"
                                v-model="form.channels"
                                class="rounded border-slate-300 text-brand-700 shadow-sm focus:ring-brand-600"
                            />
                            SMS
                        </label>
                    </div>
                    <InputError class="mt-2" :message="form.errors.channels" />
                </div>

                <div class="flex items-center gap-3 pt-2">
                    <PrimaryButton :disabled="form.processing">
                        {{ form.processing ? 'Sending…' : 'Send sample' }}
                    </PrimaryButton>
                    <span class="text-xs text-slate-500">
                        One sample per send — on Semaphore each text is billed.
                    </span>
                </div>
            </form>

            <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Delivery config</h2>

                <div class="space-y-1">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Email</p>
                    <dl class="space-y-1 text-sm text-slate-700">
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Mailer</dt>
                            <dd class="font-mono">{{ delivery.mail.mailer }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">From</dt>
                            <dd class="truncate font-mono">{{ delivery.mail.from }}</dd>
                        </div>
                        <div v-if="delivery.mail.reply_to" class="flex justify-between gap-2">
                            <dt class="text-slate-500">Reply-to</dt>
                            <dd class="truncate font-mono">{{ delivery.mail.reply_to }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Resend key</dt>
                            <dd>{{ delivery.mail.resend_key_set ? 'set' : 'missing' }}</dd>
                        </div>
                    </dl>
                    <p class="pt-1 text-xs text-slate-600">{{ mailVerdict }}</p>
                </div>

                <div class="space-y-1 border-t border-slate-100 pt-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">SMS</p>
                    <dl class="space-y-1 text-sm text-slate-700">
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Driver</dt>
                            <dd class="font-mono">{{ delivery.sms.driver }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">SMS_PROVIDER</dt>
                            <dd class="font-mono">{{ delivery.sms.configured }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Sender ID</dt>
                            <dd class="font-mono">{{ delivery.sms.sender_id }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">API key</dt>
                            <dd>{{ delivery.sms.api_key_set ? 'set' : 'missing' }}</dd>
                        </div>
                        <div v-if="balanceLine" class="flex justify-between gap-2">
                            <dt class="shrink-0 text-slate-500">Credits</dt>
                            <dd class="text-right">{{ balanceLine }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Allowlist</dt>
                            <dd class="text-right font-mono">
                                <template v-if="delivery.sms.allowlist.length">
                                    <span v-for="number in delivery.sms.allowlist" :key="number" class="block">
                                        {{ number }}
                                    </span>
                                </template>
                                <span v-else>none</span>
                            </dd>
                        </div>
                    </dl>
                    <p class="pt-1 text-xs text-slate-600">{{ smsVerdict }}</p>
                    <p v-if="delivery.sms.allowlist.length" class="text-xs text-slate-600">
                        Only the allowlisted numbers are ever texted; anything else is dropped.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
