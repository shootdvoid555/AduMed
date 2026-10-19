import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        './resources/js/**/*.ts',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            fontSize: {
                xs: ['0.8125rem', { lineHeight: '1.125rem' }],
            },
            colors: {
                brand: {
                    50: '#eef0fa',
                    100: '#d7dcf2',
                    200: '#b0b9e5',
                    300: '#8590d3',
                    400: '#5a67bf',
                    500: '#38449f',
                    600: '#212b85',
                    700: '#000080',
                    800: '#00006b',
                    900: '#00004d',
                    950: '#00002e',
                },
            },
        },
    },

    plugins: [forms],
};
