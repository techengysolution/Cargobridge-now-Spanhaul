import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.jsx',
    ],

    theme: {
        extend: {
            // Spanhaul house style v1: IBM Plex is self-hosted in resources/fonts,
            // so the platform carries its own typeface rather than reaching for a
            // web font (and the tracking that comes with one).
            fontFamily: {
                sans: ['Plex', ...defaultTheme.fontFamily.sans],
                mono: ['PlexMono', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                // Port orange, with the shades the older form components expect.
                brand: {
                    50: '#FBEEE7', 100: '#F6DCCF', 200: '#EDC0AB', 300: '#E2A184',
                    400: '#D4794C', 500: '#C1511C', 600: '#A84417', 700: '#9E3F12',
                    800: '#8A3A12', 900: '#71300F',
                },
                // The forms plugin defaults its focus ring and checkbox accent to
                // theme('colors.blue.600'), which would keep Tailwind blue on every
                // field. Point it at the brand instead.
                blue: { 500: '#C1511C', 600: '#C1511C', 700: '#9E3F12' },
                // Warm neutrals replacing the cold slate the scaffold shipped with.
                ink: { 100: '#F0ECE3', 200: '#E4DDD1', 300: '#CFC6B6', 500: '#6F767D', 700: '#4A5560', 900: '#16212A' },
            },
        },
    },

    plugins: [forms],
};
