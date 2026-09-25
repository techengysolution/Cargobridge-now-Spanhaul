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
                // The logo's navy (its tile) and brass (its mark). Navy is the brand
                // on light surfaces; brass carries the brand on dark chrome, exactly
                // as the brand lockup does. The orange that stood here for a day was
                // never in the brand sheet — this is.
                brand: {
                    50: '#EDF1F6', 100: '#DCE4ED', 200: '#C9D4E2', 300: '#A9BED6',
                    400: '#3C6484', 500: '#24557F', 600: '#1E4265', 700: '#16324F',
                    800: '#0F2438', 900: '#0A1A28',
                },
                brass: {
                    100: '#F5EBD9', 300: '#DDAB4A', 500: '#C08A22', 700: '#8F6716',
                },
                // The forms plugin defaults its focus ring and checkbox accent to
                // theme('colors.blue.600'), which would keep Tailwind blue on every
                // field. Point it at the brand instead.
                blue: { 500: '#16324F', 600: '#16324F', 700: '#0F2438' },
                // Warm neutrals replacing the cold slate the scaffold shipped with.
                ink: { 100: '#F0ECE3', 200: '#E4DDD1', 300: '#CFC6B6', 500: '#6F767D', 700: '#4A5560', 900: '#16212A' },
            },
        },
    },

    plugins: [forms],
};
