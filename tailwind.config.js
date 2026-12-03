import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

const neutral = {
    50: '#fafafa', 100: '#f5f5f5', 200: '#e5e5e5', 300: '#d4d4d4',
    400: '#a3a3a3', 500: '#737373', 600: '#595959', 700: '#404040',
    800: '#262626', 900: '#171717', 950: '#0a0a0a',
};
// Keep existing page utilities monochrome while their layouts are restyled in later stages.
const monochromeAliases = Object.fromEntries(
    ['slate', 'gray', 'zinc', 'neutral', 'stone', 'red', 'orange', 'amber', 'yellow',
        'lime', 'green', 'emerald', 'teal', 'cyan', 'sky', 'blue', 'indigo', 'violet',
        'purple', 'fuchsia', 'pink', 'rose'].map(name => [name, neutral]),
);

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        colors: {
            inherit: 'inherit', current: 'currentColor', transparent: 'transparent',
            black: '#000000', white: '#ffffff',
            ink: '#171717', paper: '#ffffff', canvas: '#f7f7f7', line: '#dedede', muted: '#595959',
            ...monochromeAliases,
        },
        extend: {
            fontFamily: {
                sans: defaultTheme.fontFamily.sans,
            },
        },
    },

    plugins: [forms],
};
