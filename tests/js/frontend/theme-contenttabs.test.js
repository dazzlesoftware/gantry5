import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { runInNewContext } from 'node:vm';
import { beforeEach, describe, expect, it } from 'vitest';
import { html } from '../helpers.js';

// Content Tabs (theme particle, themes/*/common/particles/contenttabs.html.twig): the inline script
// gives the tab list ARIA tab semantics. The list items and heads between the tablist and its tabs
// are presentation, so the tabs are owned by the tablist (axe: aria-required-children,
// aria-required-parent, listitem).

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const templates = readdirSync(resolve(root, 'themes'))
    .map((theme) => `themes/${theme}/common/particles/contenttabs.html.twig`)
    .filter((template) => existsSync(resolve(root, template)))
    .sort();

// The script of the template's javascript_footer block, for the particle id "tabs-1".
const script = (template) => {
    const source = readFileSync(resolve(root, template), 'utf8');
    const block = source.slice(source.indexOf('{% block javascript_footer %}'));
    const code = block.slice(block.indexOf('<script>') + 8, block.indexOf('</script>'));
    expect(code).not.toMatch(/\{%/);

    return code.replaceAll('{{ id }}', 'tabs-1');
};

// Argon's markup (two tabs): ul > li > span > a, panels in a second list. The container id is the
// one the script looks up ("g-contenttabs-<id>" or "<id>", depending on the theme).
const markup = (container) => `
    <div class="g-contenttabs">
        <div id="${container}" class="g-contenttabs-container">
            <ul class="g-contenttabs-tab-wrapper-container">
                <li class="g-contenttabs-tab-wrapper"><span class="g-contenttabs-tab-wrapper-head">
                    <a class="g-contenttabs-tab" href="#g-contenttabs-item-tabs-1-1"><span class="g-contenttabs-tab-title">One</span></a>
                </span></li>
                <li class="g-contenttabs-tab-wrapper"><span class="g-contenttabs-tab-wrapper-head">
                    <a class="g-contenttabs-tab" href="#g-contenttabs-item-tabs-1-2"><span class="g-contenttabs-tab-title">Two</span></a>
                </span></li>
            </ul>
            <ul class="g-contenttabs-content-wrapper-container">
                <li class="g-contenttabs-tab-wrapper"><div class="g-contenttabs-tab-wrapper-body">
                    <div id="g-contenttabs-item-tabs-1-1" class="g-contenttabs-content">First</div>
                </div></li>
                <li class="g-contenttabs-tab-wrapper"><div class="g-contenttabs-tab-wrapper-body">
                    <div id="g-contenttabs-item-tabs-1-2" class="g-contenttabs-content">Second</div>
                </div></li>
            </ul>
        </div>
    </div>`;

beforeEach(() => {
    html('');
});

describe('contenttabs particle scripts', () => {
    it('finds the Content Tabs templates', () => {
        expect(templates.length).toBeGreaterThanOrEqual(20);
        expect(templates).toContain('themes/argon/common/particles/contenttabs.html.twig');
    });

    it.each(templates)('%s: the tabs are owned by the tablist', (template) => {
        const code = script(template);
        html(markup(code.match(/getElementById\('([^']+)'\)/)[1]));
        runInNewContext(code, { document });

        const tablist = document.querySelector('.g-contenttabs-tab-wrapper-container');
        expect(tablist.getAttribute('role')).toBe('tablist');

        const tabs = Array.from(document.querySelectorAll('.g-contenttabs-tab'));
        tabs.forEach((tab, index) => {
            expect(tab.getAttribute('role')).toBe('tab');
            expect(tab.getAttribute('aria-controls')).toBe(`g-contenttabs-item-tabs-1-${index + 1}`);
            // Every element between the tab and the tablist is presentation.
            for (let node = tab.parentElement; node !== tablist; node = node.parentElement) {
                expect(node.getAttribute('role')).toBe('presentation');
            }
        });
        expect(tabs.map((tab) => tab.getAttribute('aria-selected'))).toEqual(['true', 'false']);

        // The panels keep their list; nothing outside the tablist becomes presentation.
        document.querySelectorAll('.g-contenttabs-content-wrapper-container > li').forEach((item) => {
            expect(item.hasAttribute('role')).toBe(false);
        });
        expect(document.querySelectorAll('[role="presentation"]')).toHaveLength(4);
        expect(Array.from(document.querySelectorAll('[role="tabpanel"]')).map((panel) => panel.hidden)).toEqual([false, true]);

        // Selecting the second tab still works.
        tabs[1].click();
        expect(tabs.map((tab) => tab.getAttribute('aria-selected'))).toEqual(['false', 'true']);
    });
});
