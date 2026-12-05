import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

const fromRoot = (path) => fileURLToPath(new URL(path, import.meta.url));

// JavaScript unit tests for the admin application (platforms/common/application)
// and the frontend scripts (assets/common/application). See tests/js/README.md.
export default defineConfig({
    resolve: {
        alias: [
            { find: '@admin', replacement: fromRoot('./platforms/common/application') },
            { find: '@frontend', replacement: fromRoot('./assets/common/application') },
            // Bootstrap's ES module build, as in the bundle (esbuild): Node's resolution would load its CommonJS
            // build, whose module namespace has only a default export, so window.bootstrap had no components.
            { find: /^bootstrap$/, replacement: fromRoot('./assets/common/node_modules/bootstrap/dist/js/bootstrap.esm.js') }
        ]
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
