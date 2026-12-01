import { defineConfig } from 'vitest/config';

// Kept separate from vite.config.js: the unit tests cover plain JS helpers
// and need neither the Statamic / Laravel plugins nor a DOM.
export default defineConfig({
    test: {
        environment: 'node',
        include: ['resources/js/__tests__/**/*.test.js'],
        exclude: ['node_modules/**', 'vendor/**', 'dist/**'],
    },
});
