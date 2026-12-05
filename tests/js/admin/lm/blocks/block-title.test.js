import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import Blocks from '@admin/lm/blocks/index.js';

// Layout manager blocks (particle, position, spacer, system, atom): the action icons (remove,
// settings) of a narrow block used to be absolutely positioned over the title, which ran under
// them ("Logo / Image" in a small column). The compiled admin CSS now lays the text and the
// actions out side by side (flex), the text shrinks and ends with an ellipsis, and the title
// attribute keeps the full title. jsdom has no layout, so the rules that guarantee this are
// checked on the computed style of a real block; the e2e spec admin.spec.ts measures the boxes.

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../../../..');
const css = readFileSync(resolve(root, 'platforms/common/css-compiled/g-admin.css'), 'utf8');

// Only the layout manager rules: jsdom's CSS parser does not need the whole admin stylesheet.
const lmRules = css.split('\n}').filter((rule) => rule.includes('.lm-blocks')).map((rule) => rule + '\n}').join('\n');

const setup = (dir = 'ltr') => {
    document.documentElement.setAttribute('dir', dir);
    document.head.innerHTML = '<style>' + lmRules + '</style>';
    document.body.innerHTML = '<div data-genesis-container>' +
        '<select id="configuration-selector"><option value="default" selected>Default</option></select>' +
        '<div class="particles-container"><div data-lm-blocktype="particle" data-lm-subtype="logo" data-lm-icon="fa-image"></div></div>' +
        '<div class="lm-blocks" data-lm-root data-lm-page="default"><div class="section"><div class="row"><div class="col" id="col"></div></div></div></div></div>';
    document.querySelector('#configuration-selector').selectizeInstance = { Options: {}, getValue: () => 'default' };
    window.Genesis = { tips: { reload: vi.fn() } };
};

const render = (block) => {
    document.getElementById('col').appendChild(block.block[0]);
    return block.block[0];
};

const blocks = {
    particle: () => new Blocks.particle({ type: 'particle', subtype: 'logo', title: 'Logo / Image' }),
    position: () => new Blocks.position({ type: 'position', title: 'Sidebar Position' }),
    spacer: () => new Blocks.spacer({ type: 'spacer', title: 'Spacer' }),
    system: () => new Blocks.system({ type: 'system', subtype: 'messages', title: 'System Messages' }),
    atom: () => new Blocks.atom({ type: 'atom', subtype: 'analytics', title: 'Google Analytics' })
};

describe('layout manager block title and actions', () => {
    for (const dir of ['ltr', 'rtl']) {
        for (const [type, create] of Object.entries(blocks)) {
            it(`${type} (${dir}): the actions sit beside the title, which ends with an ellipsis`, () => {
                setup(dir);
                const element = render(create());
                const text = element.querySelector(':scope > span');
                const title = element.querySelector('.title');
                const actions = element.querySelector(':scope > .float-end');
                const style = (node) => window.getComputedStyle(node);

                // Text and actions share one flex row, in the writing direction.
                expect(style(element).display).toBe('flex');
                expect(style(element).whiteSpace).toBe('nowrap');
                // The text may shrink below its content width...
                expect(style(text).minWidth).toBe('0px');
                expect(style(text).flexShrink).toBe('1');
                // ...the actions keep theirs and are in the flow, not on top of the text.
                expect(style(actions).position).not.toBe('absolute');
                expect(style(actions).flexShrink).toBe('0');
                // The title is cut with an ellipsis and its full text stays available.
                expect(style(title).overflow).toBe('hidden');
                expect(style(title).textOverflow).toBe('ellipsis');
                expect(title.getAttribute('title')).toBe(title.textContent);

                // The actions stay keyboard operable (admin-a11y.spec.ts checks the same live).
                const buttons = [...actions.querySelectorAll('i[data-lm-settings], i[data-lm-particle-remove]')];
                expect(buttons.length).toBeGreaterThan(0);
                for (const button of buttons) {
                    expect(button.getAttribute('role')).toBe('button');
                    expect(button.getAttribute('tabindex')).toBe('0');
                }
            });
        }
    }

    it('a renamed block updates the full title kept in the title attribute', () => {
        setup();
        const particle = blocks.particle();
        const element = render(particle);
        particle.updateTitle('A much longer logo title');
        expect(element.querySelector('.title').getAttribute('title')).toBe('A much longer logo title');
    });

    it('the phpBB copy of the admin CSS carries the same rules', () => {
        const copy = readFileSync(resolve(root, 'platforms/phpbb/genesis/admin/common/css-compiled/g-admin.css'), 'utf8');
        expect(copy).toBe(css);
    });
});
