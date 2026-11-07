<script setup lang="ts">
export type IconName =
    | 'sparkles'
    | 'calendar'
    | 'no-symbol'
    | 'users'
    | 'hourglass'
    | 'x-mark'
    | 'bars-3'
    | 'check-circle'
    | 'x-circle'
    | 'exclamation-triangle'
    | 'chevron-left'
    | 'chevron-right'
    | 'corner-down-right'
    | 'arrow-left'
    | 'stethoscope'
    | 'tooth'
    | 'magnifying-glass'
    | 'trending-up'
    | 'information-circle'
    | 'activity'
    | 'pill'
    | 'home'
    | 'user-circle'
    | 'bell'
    | 'box'
    | 'inbox-arrow-down'
    | 'truck'
    | 'pencil'
    | 'eye'
    | 'eye-slash'
    | 'chart-bar'
    | 'printer'
    | 'upload-cloud'
    | 'document'
    | 'trash'
    | 'refresh'
    | 'check'
    | 'chevron-down'
    | 'shield'
    | 'play'
    | 'pause'
    | 'map-pin'
    | 'arrow-right'
    | 'save'
    | 'key'
    | 'power'
    | 'zoom-in'
    | 'zoom-out'
    | 'rotate-left'
    | 'rotate-right'
    | 'download'
    | 'external-link'
    | 'question-mark-circle';

defineProps<{
    name: IconName;
}>();
</script>

<template>
    <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <path
            v-if="name === 'sparkles'"
            d="M9.5 3.5 11 8l4.5 1.5L11 11l-1.5 4.5L8 11l-4.5-1.5L8 8l1.5-4.5ZM18 14l.8 2.2L21 17l-2.2.8-.8 2.2-.8-2.2L15 17l2.2-.8.8-2.2Z"
        />
        <template v-else-if="name === 'calendar'">
            <rect x="3.5" y="5" width="17" height="16" rx="2" />
            <path d="M3.5 9.5h17M8 3v3.5M16 3v3.5" />
        </template>
        <template v-else-if="name === 'no-symbol'">
            <circle cx="12" cy="12" r="8.5" />
            <path d="m6.2 6.2 11.6 11.6" />
        </template>
        <path
            v-else-if="name === 'users'"
            d="M16 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 17.5V19M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM20 19v-1.5a3.5 3.5 0 0 0-2.5-3.36M14.5 5.13a3 3 0 0 1 0 5.74"
        />
        <path
            v-else-if="name === 'hourglass'"
            d="M6 3h12M6 21h12M7 3c0 4 4 6 5 8-1 2-5 4-5 8M17 3c0 4-4 6-5 8 1 2 5 4 5 8"
        />
        <path v-else-if="name === 'x-mark'" d="M6 6l12 12M18 6 6 18" />
        <path v-else-if="name === 'bars-3'" d="M4 6h16M4 12h16M4 18h16" />
        <template v-else-if="name === 'check-circle'">
            <circle cx="12" cy="12" r="8.5" />
            <path d="m8.5 12.3 2.3 2.3 4.7-5" />
        </template>
        <template v-else-if="name === 'x-circle'">
            <circle cx="12" cy="12" r="8.5" />
            <path d="m9 9 6 6M15 9l-6 6" />
        </template>
        <path
            v-else-if="name === 'exclamation-triangle'"
            d="M12 4 3 20h18L12 4ZM12 10.5v4M12 17h.01"
        />
        <path v-else-if="name === 'chevron-left'" d="m14.5 5.5-7 6.5 7 6.5" />
        <path v-else-if="name === 'chevron-right'" d="m9.5 5.5 7 6.5-7 6.5" />
        <path
            v-else-if="name === 'corner-down-right'"
            d="M6 4v6a3 3 0 0 0 3 3h9M14 9.5l4 3.5-4 3.5"
        />
        <path v-else-if="name === 'arrow-left'" d="M19 12H5M11 6l-6 6 6 6" />
        <path
            v-else-if="name === 'stethoscope'"
            d="M6 4v6a4 4 0 0 0 8 0V4M6 4H4.5M14 4h1.5M8 14v1a5 5 0 0 0 10 0v-2M18 13a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"
        />
        <path
            v-else-if="name === 'tooth'"
            d="M8 3c-2.5 0-4 2-4 4.5 0 3 1.3 4 1.7 8 .2 2 .7 4.5 2.3 4.5s1.7-3 2-5c.2-1.4.7-2 1-2s.8.6 1 2c.3 2 .4 5 2 5s2.1-2.5 2.3-4.5c.4-4 1.7-5 1.7-8C18 5 16.5 3 14 3c-1.4 0-2 .8-2 .8S11.4 3 10 3Z"
        />
        <template v-else-if="name === 'magnifying-glass'">
            <circle cx="10.5" cy="10.5" r="6.5" />
            <path d="m20 20-4.35-4.35" />
        </template>
        <path
            v-else-if="name === 'trending-up'"
            d="m4 16 5.5-5.5 4 4L20 7M20 7h-4.5M20 7v4.5"
        />
        <template v-else-if="name === 'information-circle'">
            <circle cx="12" cy="12" r="8.5" />
            <path d="M12 11v5.5M12 7.5h.01" />
        </template>
        <path v-else-if="name === 'activity'" d="M3 12h4l2.5-7 4 14 2.5-7H21" />
        <path
            v-else-if="name === 'pill'"
            d="M10.5 3.5a4.95 4.95 0 0 1 7 7l-7 7a4.95 4.95 0 0 1-7-7l7-7ZM7 7l7 7"
        />
        <path
            v-else-if="name === 'home'"
            d="m3.5 10.5 8.5-7 8.5 7V20a1 1 0 0 1-1 1h-5v-6h-5v6h-5a1 1 0 0 1-1-1v-9.5Z"
        />
        <template v-else-if="name === 'user-circle'">
            <circle cx="12" cy="12" r="8.5" />
            <path
                d="M12 12.5a2.75 2.75 0 1 0 0-5.5 2.75 2.75 0 0 0 0 5.5ZM6.5 18.6a6 6 0 0 1 11 0"
            />
        </template>
        <path
            v-else-if="name === 'bell'"
            d="M6 9a6 6 0 0 1 12 0c0 3.5 1 5 1.5 6H4.5C5 14 6 12.5 6 9ZM10 19a2 2 0 0 0 4 0"
        />
        <template v-else-if="name === 'box'">
            <path d="M3.5 8.5 12 4l8.5 4.5V16L12 20.5 3.5 16Z" />
            <path d="M3.5 8.5 12 13l8.5-4.5M12 13v7.5" />
        </template>
        <path
            v-else-if="name === 'inbox-arrow-down'"
            d="M4 13V6a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v7M4 13l2.5 5h11L20 13M4 13h4.5l1 2h5l1-2H20M12 3v6.5M9 7l3 3 3-3"
        />
        <path
            v-else-if="name === 'truck'"
            d="M3 6.5h9v9H3zM12 10h4l3 3v2.5h-7zM6.5 18.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM16.5 18.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Z"
        />
        <path
            v-else-if="name === 'pencil'"
            d="M4 20l.9-4.2L15.6 5.1a1.5 1.5 0 0 1 2.1 0l1.2 1.2a1.5 1.5 0 0 1 0 2.1L8.2 19.1 4 20ZM14 7l3 3"
        />
        <template v-else-if="name === 'eye'">
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
            <circle cx="12" cy="12" r="3" />
        </template>
        <template v-else-if="name === 'eye-slash'">
            <path d="M3 3l18 18" />
            <path
                d="M10.6 5.2A10.6 10.6 0 0 1 12 5c6.5 0 10 7 10 7a15.6 15.6 0 0 1-3.2 4.2M6.6 6.6C4 8.3 2 12 2 12s3.5 7 10 7a9.9 9.9 0 0 0 4.2-.9"
            />
            <path d="M9.9 10.1a3 3 0 0 0 4.2 4.2" />
        </template>
        <path
            v-else-if="name === 'chart-bar'"
            d="M4 20V10M10 20V4M16 20v-7M4 20h16"
        />
        <template v-else-if="name === 'printer'">
            <path
                d="M6 9V4h12v5M6 18H4.5A1.5 1.5 0 0 1 3 16.5v-5A1.5 1.5 0 0 1 4.5 10h15a1.5 1.5 0 0 1 1.5 1.5v5a1.5 1.5 0 0 1-1.5 1.5H18"
            />
            <rect x="6" y="14" width="12" height="7" />
        </template>
        <path
            v-else-if="name === 'upload-cloud'"
            d="M7.5 18a4.5 4.5 0 0 1-.9-8.9 5.5 5.5 0 0 1 10.6-1.7A4 4 0 0 1 17 15.5M12 11v8M9 14l3-3 3 3"
        />
        <template v-else-if="name === 'document'">
            <path
                d="M7 3.5h7l4 4V19a1.2 1.2 0 0 1-1.2 1.2H7A1.2 1.2 0 0 1 5.8 19V4.7A1.2 1.2 0 0 1 7 3.5Z"
            />
            <path d="M14 3.5V8h4.5" />
        </template>
        <template v-else-if="name === 'trash'">
            <path
                d="M4.5 7h15M9.5 7V5a1.5 1.5 0 0 1 1.5-1.5h2A1.5 1.5 0 0 1 14.5 5v2M18 7l-.8 12.1A1.5 1.5 0 0 1 15.7 20.5H8.3a1.5 1.5 0 0 1-1.5-1.4L6 7"
            />
            <path d="M10 11v6M14 11v6" />
        </template>
        <path
            v-else-if="name === 'refresh'"
            d="M4.5 12a7.5 7.5 0 0 1 12.8-5.3L19.5 8.5M19.5 4.5v4h-4M19.5 12a7.5 7.5 0 0 1-12.8 5.3L4.5 15.5M4.5 19.5v-4h4"
        />
        <path v-else-if="name === 'check'" d="m5 12.5 4.5 4.5L19 7" />
        <path v-else-if="name === 'chevron-down'" d="m5.5 9.5 6.5 7 6.5-7" />
        <path
            v-else-if="name === 'shield'"
            d="M12 3.5 5 6v5.5c0 5 3 8 7 9 4-1 7-4 7-9V6l-7-2.5ZM9 12l2.2 2.2L15.5 9.5"
        />
        <path v-else-if="name === 'play'" d="M7 4.5v15l13-7.5-13-7.5Z" />
        <path
            v-else-if="name === 'pause'"
            d="M7 4.5h3.5v15H7zM13.5 4.5H17v15h-3.5z"
        />
        <template v-else-if="name === 'map-pin'">
            <path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21Z" />
            <circle cx="12" cy="9.5" r="2.5" />
        </template>
        <path v-else-if="name === 'arrow-right'" d="M5 12h14M13 6l6 6-6 6" />
        <template v-else-if="name === 'save'">
            <path
                d="M5 4.5h11l3 3V18a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 3.5 18V6A1.5 1.5 0 0 1 5 4.5Z"
            />
            <path d="M7.5 4.5V9h7V4.5" />
            <path d="M7.5 19.5V14h9v5.5" />
        </template>
        <template v-else-if="name === 'key'">
            <circle cx="8" cy="15" r="3.5" />
            <path d="M10.5 12.5 18 5M15.5 7.5 18 5M18 5l1.5 1.5" />
        </template>
        <template v-else-if="name === 'power'">
            <path d="M12 4v7" />
            <path d="M7 6.5a7 7 0 1 0 10 0" />
        </template>
        <template v-else-if="name === 'zoom-in'">
            <circle cx="10.5" cy="10.5" r="6.5" />
            <path d="m20 20-4.35-4.35M10.5 7.5v6M7.5 10.5h6" />
        </template>
        <template v-else-if="name === 'zoom-out'">
            <circle cx="10.5" cy="10.5" r="6.5" />
            <path d="m20 20-4.35-4.35M7.5 10.5h6" />
        </template>
        <path
            v-else-if="name === 'rotate-left'"
            d="M4 5v4.5h4.5M4.6 9.5A8 8 0 1 1 4 12"
        />
        <path
            v-else-if="name === 'rotate-right'"
            d="M20 5v4.5h-4.5M19.4 9.5A8 8 0 1 0 20 12"
        />
        <path
            v-else-if="name === 'download'"
            d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"
        />
        <path
            v-else-if="name === 'external-link'"
            d="M14 4h6v6M20 4l-9 9M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"
        />
        <template v-else-if="name === 'question-mark-circle'">
            <circle cx="12" cy="12" r="8.5" />
            <path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 16.8v.2" />
        </template>
    </svg>
</template>
