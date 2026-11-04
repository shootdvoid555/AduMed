<script setup lang="ts">
// Large background icons for the Outbreak Analytics cards, exported from Figma
// ("Icona" section). Colors use currentColor so each card tints its own icon.
export type MetricGlyphName =
    | 'stethoscope'
    | 'wave-signal'
    | 'triangle-alert'
    | 'trend-up'
    | 'users'
    | 'box'
    | 'truck'
    | 'inbox-arrow-down'
    | 'exclamation-triangle'
    | 'hourglass'
    | 'calendar'
    | 'no-symbol';

defineProps<{ name: MetricGlyphName }>();
</script>

<template>
    <svg
        v-if="name === 'stethoscope'"
        viewBox="0 0 120 120"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M102.5 52.5C102.5 58.0228 98.0228 62.5 92.5 62.5C86.9772 62.5 82.5 58.0228 82.5 52.5C82.5 46.9772 86.9772 42.5 92.5 42.5C98.0228 42.5 102.5 46.9772 102.5 52.5Z"
            stroke-width="5"
            stroke="currentColor"
        />
        <path
            d="M92.5 55C93.8807 55 95 53.8807 95 52.5C95 51.1193 93.8807 50 92.5 50C91.1193 50 90 51.1193 90 52.5C90 53.8807 91.1193 55 92.5 55Z"
            fill="currentColor"
        />
        <path
            d="M42.5 75C46.6421 75 50 71.6421 50 67.5C50 63.3579 46.6421 60 42.5 60C38.3579 60 35 63.3579 35 67.5C35 71.6421 38.3579 75 42.5 75Z"
            fill="currentColor"
        />
        <path
            d="M57.5 22.5H62.5C65.26 22.5 67.51 24.735 67.335 27.49C66.33 43.29 60.47 67.5 42.5 67.5C24.535 67.5 18.67 43.29 17.665 27.49C17.49 24.735 19.74 22.5 22.5 22.5H27.5"
            stroke-width="5"
            stroke-linecap="round"
            stroke="currentColor"
        />
        <path
            d="M92.5 62.5V72.5C92.5 79.1304 89.8661 85.4893 85.1777 90.1777C80.4893 94.8661 74.1304 97.5 67.5 97.5C60.8696 97.5 54.5107 94.8661 49.8223 90.1777C45.1339 85.4893 42.5 79.1304 42.5 72.5V67.5"
            stroke-width="5"
            stroke-linecap="round"
            stroke="currentColor"
        />
    </svg>

    <svg
        v-else-if="name === 'wave-signal'"
        viewBox="0 0 109 108"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M4.28574 54.6172H21.18C21.8914 54.609 22.5877 54.4118 23.1978 54.0458C23.8078 53.6798 24.3095 53.1581 24.6514 52.5343L38.5372 24.7629C38.8794 24.0714 39.425 23.5013 40.1007 23.1289C40.7764 22.7566 41.5498 22.6 42.3172 22.68C43.0814 22.7317 43.8109 23.0191 44.405 23.5026C44.9991 23.9862 45.4286 24.6421 45.6343 25.38L62.8372 82.62C63.0629 83.3965 63.527 84.0823 64.1637 84.5807C64.8005 85.079 65.5778 85.3646 66.3857 85.3972C67.1428 85.372 67.8758 85.1245 68.4931 84.6855C69.1105 84.2465 69.5849 83.6355 69.8572 82.9286L80.4257 57.0857C80.7167 56.3608 81.2169 55.7389 81.8626 55.2993C82.5083 54.8597 83.2703 54.6222 84.0514 54.6172H104.571"
            stroke-width="8.57143"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
    </svg>

    <svg
        v-else-if="name === 'triangle-alert'"
        viewBox="0 0 120 120"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M60 45V70M60 87.5V90"
            stroke-width="10"
            stroke-linecap="round"
            stroke="currentColor"
        />
        <path
            d="M11.16 95.08L51.75 15.26C55.315 8.245 64.7 8.245 68.26 15.26L108.845 95.08C112.25 101.8 107.72 110 100.58 110H19.415C12.28 110 7.74 101.8 11.16 95.08Z"
            stroke-width="10"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
    </svg>

    <svg
        v-else-if="name === 'trend-up'"
        viewBox="0 0 120 120"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M7.75 90.05L32.05 61.3C34.8 58.05 36.2 56.4 38.05 56.15C40 55.9 41.75 57.05 45.3 59.45L63.7 71.75C67.2 74.15 69 75.3 70.9 75.05C72.8 74.8 74.15 73.15 76.9 69.9L105.3 36.2"
            stroke-width="7.5"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
        <path
            d="M111.5 59.5V50.5C111.5 41.05 111.5 36.35 108.6 33.4C105.65 30.5 100.95 30.5 91.5 30.5H82.55"
            stroke-width="7.5"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
    </svg>

    <svg
        v-else-if="name === 'box'"
        viewBox="0 0 24 24"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M21 7.5l-9-4.5-9 4.5m18 0l-9 4.5m9-4.5v9l-9 4.5m0-9L3 7.5m9 4.5v9M3 7.5v9l9 4.5"
            stroke-width="1"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
    </svg>

    <svg
        v-else-if="name === 'truck'"
        viewBox="0 0 24 24"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M3 5.25h11.25v10.5H3zM14.25 9h3.75l3 3.75v3H14.25"
            stroke-width="1"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
        <path
            d="M7.5 18a1.5 1.5 0 100-3 1.5 1.5 0 000 3zM17.25 18a1.5 1.5 0 100-3 1.5 1.5 0 000 3z"
            stroke-width="1"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
    </svg>

    <svg
        v-else-if="name === 'inbox-arrow-down'"
        viewBox="0 0 24 24"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M3 13.5l2.25-8.25h13.5L21 13.5v5.25H3zM3 13.5h5.25a1.5 1.5 0 001.5 1.5h4.5a1.5 1.5 0 001.5-1.5H21"
            stroke-width="1"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
        <path
            d="M12 5.25v6m0 0l-2.25-2.25M12 11.25l2.25-2.25"
            stroke-width="1"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
    </svg>

    <svg
        v-else-if="name === 'exclamation-triangle'"
        viewBox="0 0 24 24"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M12 9v4.5m0 3.75h.008M10.29 3.86L1.82 18a1.5 1.5 0 001.29 2.25h17.78A1.5 1.5 0 0022.18 18L13.71 3.86a1.5 1.5 0 00-3.42 0z"
            stroke-width="1"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
    </svg>

    <svg
        v-else-if="name === 'hourglass'"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1"
        stroke-linecap="round"
        stroke-linejoin="round"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path d="M6 3h12M6 21h12M7 3c0 4 4 6 5 8-1 2-5 4-5 8M17 3c0 4-4 6-5 8 1 2 5 4 5 8" />
    </svg>

    <svg
        v-else-if="name === 'calendar'"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1"
        stroke-linecap="round"
        stroke-linejoin="round"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <rect x="3.5" y="5" width="17" height="16" rx="2" />
        <path d="M3.5 9.5h17M8 3v3.5M16 3v3.5" />
    </svg>

    <svg
        v-else-if="name === 'no-symbol'"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1"
        stroke-linecap="round"
        stroke-linejoin="round"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <circle cx="12" cy="12" r="8.5" />
        <path d="m6.2 6.2 11.6 11.6" />
    </svg>

    <svg
        v-else
        viewBox="0 0 120 120"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <path
            d="M82.5 100V84.925C82.5 81.82 81.09 78.825 78.42 77.245C70.785 72.73 60.85 70 50 70C39.15 70 29.215 72.73 21.58 77.25C18.91 78.83 17.5 81.82 17.5 84.925V100"
            stroke-width="7.5"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
        <path
            d="M67.5 37.5C67.5 47.165 59.665 55 50 55C40.335 55 32.5 47.165 32.5 37.5C32.5 27.835 40.335 20 50 20C59.665 20 67.5 27.835 67.5 37.5Z"
            stroke-width="7.5"
            stroke="currentColor"
        />
        <path
            d="M102.5 100.005V84.93C102.5 81.825 101.09 78.83 98.42 77.25C95.7448 75.6804 92.9252 74.3711 90 73.34"
            stroke-width="7.5"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke="currentColor"
        />
        <path
            d="M75 20.725C78.6096 21.8052 81.7745 24.0208 84.0246 27.0429C86.2748 30.065 87.4901 33.7322 87.4901 37.5C87.4901 41.2678 86.2748 44.935 84.0246 47.9571C81.7745 50.9792 78.6096 53.1948 75 54.275"
            stroke-width="7.5"
            stroke-linecap="round"
            stroke="currentColor"
        />
    </svg>
</template>
