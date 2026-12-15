import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Paleta de CasaMarket
                ink: { DEFAULT: '#1C2230', 700: '#262D3D' }, // azul oscuro del menú
                cream: '#F5F3EE',                            // fondo de las pantallas
                brand: '#E8A33D',                            // ámbar de acento

                // Todos los botones y enlaces existentes usan "indigo": se redefine con una escala ámbar,
                // así cambian de color sin editar cada vista. Desde el 500 los tonos son oscuros a propósito
                // para que el texto blanco de los botones siga leyéndose bien.
                indigo: {
                    50: '#fffbeb',
                    100: '#fef3c7',
                    200: '#fde68a',
                    300: '#fcd34d',
                    400: '#f59e0b',
                    500: '#d97706',
                    600: '#b45309',
                    700: '#92400e',
                    800: '#78350f',
                    900: '#451a03',
                },
            },
        },
    },

    plugins: [forms],
};
