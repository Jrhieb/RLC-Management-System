import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

// Mula sa mga entry point, bina-bundle ng Vite ang staff at public assets para magamit ng Blade.
export default defineConfig({
    // Keep custom environment variables out of client assets.
    envPrefix: [],
    plugins: lazyPlugins(() => [
        laravel({
            input: [
                'Frontend/css/app.css',
                'Frontend/js/app.js',
                'Frontend/js/activity-workspaces.tsx',
                'Frontend/js/passkeys.js',
                'Frontend/css/public-home.css',
                'Frontend/js/public-home.js',
                'Frontend/css/registration.css',
                'Frontend/js/registration-ui.js',
            ],
            // Nire-refresh din ang browser kapag server-rendered source ang nagbago sa development.
            refresh: [
                'Backend/Livewire/**',
                'Backend/View/Components/**',
                'Frontend/views/**',
                'Frontend/lang/**',
                'lang/**',
                'routes/**',
            ],
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ]),
    resolve: {
        alias: {
            '@': '/Frontend/js',
        },
    },
    server: {
        cors: true,
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/storage/framework/views/**',
                '**/vendor/**',
            ],
        },
    },
});
