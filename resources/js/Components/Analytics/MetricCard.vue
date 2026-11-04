<script setup lang="ts">
import MetricGlyph, {
    type MetricGlyphName,
} from '@/Components/Analytics/MetricGlyph.vue';
import WidgetInfo from '@/Components/Analytics/WidgetInfo.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

// The tinted key-figure card used by the Outbreak and Inventory dashboards.
// Three modes: `action` renders the stretched button (opens a detail),
// `href` renders the stretched Inertia link (navigates), and with neither
// the card is static, with no hover lift, so motion never suggests a click.
const props = defineProps<{
    label: string;
    value: number | string;
    suffix?: string;
    note: string;
    cardBg: string;
    cardBorder: string;
    iconColor: string;
    iconBox: string;
    glyph: MetricGlyphName;
    source?: string;
    info?: string;
    infoLabel?: string;
    action?: () => void;
    actionLabel?: string;
    href?: string;
    ariaLabel?: string;
}>();

const interactive = computed(() => !!props.action || !!props.href);

const stretchClass =
    'mt-1.5 w-full flex-1 cursor-pointer text-left after:absolute after:inset-0 after:rounded-[10px] focus:outline-none focus-visible:after:ring-2 focus-visible:after:ring-brand-500';
</script>

<template>
    <article
        :class="[
            'relative flex min-h-[121px] flex-col rounded-[10px] border px-3 py-[17px] text-[#6e7191] shadow-sm',
            interactive
                ? [
                      'transition duration-200 ease-out',
                      'hover:z-10 hover:scale-[1.03] hover:shadow-md',
                      'focus-within:z-10 focus-within:scale-[1.03] focus-within:shadow-md',
                      'active:scale-100',
                      'motion-reduce:transform-none motion-reduce:transition-none',
                  ]
                : '',
            cardBg,
            cardBorder,
        ]"
    >
        <div
            class="pointer-events-none absolute inset-0 overflow-hidden rounded-[10px]"
            aria-hidden="true"
        >
            <MetricGlyph :name="glyph" :class="['absolute', iconBox, iconColor]" />
        </div>
        <div v-if="info" class="relative flex items-start gap-1">
            <p class="text-sm leading-[1.15] tracking-[-0.025em] text-[#6e7191]">
                {{ label }}
            </p>
            <span class="relative z-10 mt-0.5 shrink-0">
                <WidgetInfo :label="infoLabel ?? ''" :source="source ?? ''">{{
                    info
                }}</WidgetInfo>
            </span>
        </div>
        <p
            v-else
            class="relative text-sm leading-[1.15] tracking-[-0.025em] text-[#6e7191]"
        >
            {{ label }}
        </p>

        <Link
            v-if="href"
            :href="href"
            :class="stretchClass"
            :aria-label="ariaLabel ?? `${label}: ${value}${suffix ?? ''}`"
        >
            <p
                class="text-[40px] font-semibold leading-[1.15] tracking-[-0.025em] text-[#6e7191]"
            >
                {{ value }}{{ suffix ?? '' }}
            </p>
            <p class="mt-1 text-[11px] leading-snug text-[#6e7191]">
                {{ note }}
            </p>
        </Link>
        <button
            v-else-if="action"
            type="button"
            :class="stretchClass"
            :aria-label="`${label}: ${value}${suffix ?? ''}. ${actionLabel}`"
            @click="action()"
        >
            <p
                class="text-[40px] font-semibold leading-[1.15] tracking-[-0.025em] text-[#6e7191]"
            >
                {{ value }}{{ suffix ?? '' }}
            </p>
            <p class="mt-1 text-[11px] leading-snug text-[#6e7191]">
                {{ note }}
            </p>
        </button>
        <div v-else class="relative mt-1.5">
            <p
                class="text-[40px] font-semibold leading-[1.15] tracking-[-0.025em] text-[#6e7191]"
            >
                {{ value }}
            </p>
            <p class="mt-1 text-[11px] leading-snug text-[#6e7191]">
                {{ note }}
            </p>
        </div>
    </article>
</template>
