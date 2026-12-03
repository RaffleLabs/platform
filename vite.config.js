import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { cpSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

const root = fileURLToPath(new URL('.', import.meta.url));
const iwGames = resolve(root, 'packages/iw-games');

/**
 * The instant-win games' artwork (packages/iw-games/public/iw-games) is served as plain files at /iw-games/,
 * where the games look for it by default. It's copied into public/ on every build and dev start, so the
 * package stays the only copy in git (public/iw-games is ignored).
 */
const iwGamesArt = () => ({
    name: 'iw-games-art',
    buildStart() {
        const from = resolve(iwGames, 'public/iw-games');
        if (existsSync(from)) cpSync(from, resolve(root, 'public/iw-games'), { recursive: true });
    },
});

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.tsx',
                'resources/css/storefront.css',
                'resources/js/storefront.ts',
                'resources/css/marketing.css',
                'resources/js/marketing.ts',
                'resources/js/games-showcase.tsx',
                'resources/js/storefront-games.tsx',
            ],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
        iwGamesArt(),
    ],
    resolve: {
        // @rafflelabs/iw-games runs from its source, as in its own playground (docs/INTEGRATION.md §1).
        alias: { '@rafflelabs/iw-games': resolve(iwGames, 'src/index.ts') },
    },
    esbuild: {
        jsx: 'automatic',
    },
});
