import { readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

const games = readdirSync(resolve(import.meta.dirname, 'src/games'));

export default defineConfig({
  plugins: [react()],
  build: {
    target: 'es2022',
    sourcemap: true,
    lib: {
      entry: {
        index: resolve(import.meta.dirname, 'src/index.ts'),
        ...Object.fromEntries(
          games.map((g) => [`games/${g}`, resolve(import.meta.dirname, `src/games/${g}/index.ts`)]),
        ),
      },
      formats: ['es'],
    },
    rollupOptions: {
      // React comes from the host app; Pixi stays a separate, shared, lazily-loaded chunk there.
      external: ['react', 'react-dom', 'react/jsx-runtime', /^pixi\.js/],
      output: {
        chunkFileNames: 'shared/[name]-[hash].js',
        // Every game's skin list is needed by the registry (for pickers) as well as by the game, so
        // they travel together as one small file instead of one request per game.
        manualChunks: (id) => (/src\/games\/[^/]+\/skins\.ts$/.test(id) ? 'skins' : undefined),
      },
    },
  },
  test: {
    environment: 'node',
    include: ['test/**/*.test.{ts,tsx}'],
    testTimeout: 60_000,
  },
});
