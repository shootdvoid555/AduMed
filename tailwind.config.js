import defaultTheme from 'tailwindcss/defaultTheme';
import colors from 'tailwindcss/colors';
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
                sans: ['"Atkinson Hyperlegible Next Variable"', ...defaultTheme.fontFamily.sans],
                serif: ['"Newsreader Variable"', ...defaultTheme.fontFamily.serif],
            },
            fontSize: {
                xs: ['0.8125rem', { lineHeight: '1.125rem' }],
            },
            colors: {
                ink: '#12263F',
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
                    DEFAULT: '#0B5C8E',
                    dark: '#083F63',
                    tint: '#E6F1F8',
                    sky: '#7CC4E8',
                },
                gold: '#F2A93B',
                surface: '#F5F8FB',
                slate: {
                    ...colors.slate,
                    DEFAULT: '#475569',
                },
                field: '#7A8CA3',
            },
        },
    },

    plugins: [forms],
};
