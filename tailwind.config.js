import defaultTheme from 'tailwindcss/defaultTheme';

/** Colours come from CSS variables, so a school's colour theme can swap them at runtime. */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'IBM Plex Sans Arabic', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                brand: {
                    primary: 'var(--brand-primary)',
                    accent: 'var(--brand-accent)',
                    danger: 'var(--brand-danger)',
                    info: 'var(--brand-info)',
                },
                ink: '#2B2233',
                muted: '#7A7085',
                line: '#E8E2EE',
                canvas: '#F8F6FA',
                sidebar: '#3A1B42',
            },
        },
    },
    plugins: [],
};
