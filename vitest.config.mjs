import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));

// JavaScript unit tests for the admin application (platforms/common/application)
// and the frontend scripts (assets/common/application). See tests/js/README.md.
export default defineConfig({
    resolve: {
        alias: {
            '@admin': fromRoot('./platforms/common/application'),
            '@frontend': fromRoot('./assets/common/application')
        }
    },
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.js'],
        setupFiles: ['tests/js/setup.js'],
        // Every test file gets its own jsdom window and module registry, so the
        // side effects modules run on import (delegated listeners on <body>,
        // singletons) never leak between files.
        isolate: true,
        restoreMocks: true,
        unstubGlobals: true,
        coverage: {
            provider: 'v8',
            include: [
                'platforms/common/application/**/*.js',
                'assets/common/application/**/*.js'
            ],
            reportsDirectory: './coverage/js',
            reporter: ['text', 'text-summary', 'json-summary', 'html', 'lcov']
        }
    }
});
