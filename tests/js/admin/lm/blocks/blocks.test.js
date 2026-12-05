import { beforeEach, describe, expect, it, vi } from 'vitest';
import Blocks from '@admin/lm/blocks/index.js';
import Builder from '@admin/lm/builder.js';

const setup = (extra = '') => {
    document.body.innerHTML = '<div data-genesis-container>' +
        '<select id="configuration-selector"><option value="default" selected>Default</option><option value="home">Home</option></select>' +
        '<div class="particles-container"><div data-lm-blocktype="particle" data-lm-subtype="logo" data-lm-icon="fa-image" data-lm-category="branding"></div></div>' +
        '<div data-lm-root data-lm-page="default"></div>' + extra + '</div>';
    // Simulates the selectize instance names the inheritance tooltips use.
    document.querySelector('#configuration-selector').selectizeInstance = {
        Options: { home: { text: ' Home Page ' } },
        getValue: () => 'default'
    };
    window.Genesis = { tips: { reload: vi.fn() } };
};

// Base has no layout of its own; concrete blocks override layout().
class Custom extends Blocks.base {
    layout() { return '<div class="custom" data-lm-id="' + this.getId() + '"></div>'; }
}

describe('lm/blocks/base', () => {
    beforeEach(() => setup());

    it('stores options, attributes and creates an id when missing', () => {
        const base = new Custom({ type: 'custom', subtype: 'x', title: '  Hello ', attributes: { a: { b: 1 } } });
        expect(base.isNew()).toBe(true);
        expect(base.getId()).toMatch(/^custom-x-\d{4}$/);
        expect(base.getType()).toBe('custom');
        expect(base.getSubType()).toBe('x');
        expect(base.getTitle()).toBe('Hello');
        expect(base.getAttribute('a.b')).toBe(1);
        expect(base.hasAttribute('a.c')).toBe(false);
        base.setAttribute('a.c.d', 2);
        expect(base.getAttributes()).toEqual({ a: { b: 1, c: { d: 2 } } });
        expect(base.getKey()).toBe('');
        expect(base.getLimits()).toBe(false);
        expect(base.dropzone).toBeUndefined();
        expect(base.getPageId()).toBe('default');
    });

    it('merges nested options without sharing defaults between instances', () => {
        const first = new Blocks.block({ attributes: { columns: { md: 4 } } });
        const second = new Blocks.block({});
        expect(first.getAttribute('columns')).toEqual({ xs: 12, md: 4 });
        expect(second.getAttribute('columns')).toEqual({ xs: 12 });
    });

    it('keeps a provided id and isNew can be toggled', () => {
        const base = new Custom({ id: 'fixed', type: 'custom' });
        expect(base.isNew()).toBe(false);
        expect(base.getId()).toBe('fixed');
        base.isNew(true);
        expect(base.isNew()).toBe(true);
        expect(base.setTitle('').getTitle()).toBe('Untitled');
    });

    it('reports page id fallback without a root', () => {
        document.body.innerHTML = '';
        expect(new Custom({ type: 'x' }).getPageId()).toBe('data-root-not-found');
    });

    it('hasInheritance is true only for another outline', () => {
        const base = new Custom({ type: 'x', inherit: { outline: 'home' } });
        expect(Boolean(base.hasInheritance())).toBe(true);
        base.setInheritance({ outline: 'default' });
        expect(base.hasInheritance()).toBe(false);
        base.setInheritance({});
        expect(Boolean(base.hasInheritance())).toBe(false);
        expect(base.getInheritance()).toEqual({});
    });

    it('enable/disable toggle markup, without drop zone or drag attributes', () => {
        const atom = new Blocks.atom({ subtype: 'analytics' });
        expect(atom.addDropzone).toBeUndefined();
        expect(atom.block[0].hasAttribute('data-lm-dropzone')).toBe(false);
        expect(atom.block[0].querySelector('[data-lm-nodrag]')).toBeNull();
        atom.disable();
        expect(atom.block[0].classList.contains('particle-disabled')).toBe(true);
        expect(atom.block[0].title).toBe('GENESIS_PLATFORM_JS_LM_DISABLED_PARTICLE');
        atom.enable();
        expect(atom.block[0].classList.contains('particle-disabled')).toBe(false);
        expect(atom.block[0].hasAttribute('title')).toBe(false);
    });

    it('insert and adopt place blocks relative to each other', () => {
        const parent = new Blocks.grid({});
        const child = new Blocks.block({});
        document.querySelector('[data-lm-root]').appendChild(parent.block[0]);
        // adopt() takes the child's dom collection, as layoutmanager.stop() does.
        parent.adopt(child.block);
        expect(child.block[0].parentElement).toBe(parent.block[0]);
        const sibling = new Blocks.block({});
        sibling.insert(child.block, 'before');
        expect(child.block[0].previousElementSibling).toBe(sibling.block[0]);
    });
});

describe('lm/blocks/block', () => {
    beforeEach(() => setup());

    it('clamps spans between 1 and 12 and only falls back for xs', () => {
        const block = new Blocks.block({ attributes: { columns: { xs: 20, md: 0 } } });
        expect(block.getColumnSpan()).toBe(12);
        expect(block.getColumnSpan('md')).toBeNull();
        block.setAttribute('columns.xs', -3);
        expect(block.getColumnSpan()).toBe(1);
    });

    it('setColumnSpan stores, re-applies classes and emits resized', () => {
        const block = new Blocks.block({ attributes: { columns: { xs: 12, lg: 3 } } });
        const resized = vi.fn();
        block.on('resized', resized);
        block.block[0].style.width = '50%';
        block.setColumnSpan('5');
        expect(block.getAttribute('columns.xs')).toBe(5);
        expect(Array.from(block.block[0].classList)).toEqual(['col', 'col-5', 'col-lg-3']);
        expect(block.block[0].hasAttribute('style')).toBe(false);
        expect(resized).toHaveBeenCalledWith(5, block);

        block.setColumnSpan(7, false);
        expect(block.getAttribute('columns.xs')).toBe(5);
        expect(block.block[0].classList.contains('col-5')).toBe(true);

        block.setColumnSpan(4, true, 'md');
        expect(block.block[0].classList.contains('col-md-4')).toBe(true);
        block.setColumnSpan();
        expect(block.getColumnSpan()).toBe(5);
    });

    it('renders no drop zone or drag attributes, with or without a nested section', () => {
        const block = new Blocks.block({});
        block.block[0].insertAdjacentHTML('beforeend', '<div data-lm-blocktype="section"></div>');
        block.emit('rendered', block, null);
        expect(block.block[0].hasAttribute('data-lm-dropzone')).toBe(false);
        expect(block.block[0].outerHTML).not.toMatch(/data-lm-(dropzone|nodrag)|draggable/);
    });

    it('forwards changed state to its direct particle', () => {
        const builder = new Builder();
        const block = new Blocks.block({ builder });
        const particle = new Blocks.particle({ subtype: 'logo', builder });
        builder.add(particle);
        block.block[0].appendChild(particle.block[0]);
        block.emit('changed', true);
        expect(block.changeState).toBe(true);
        expect(particle.block[0].classList.contains('block-has-changes')).toBe(true);
        expect(particle.block[0].querySelector('.changes-indicator')).not.toBeNull();
        // A block without changes does not clear an indicator its particle
        // owns; the particle's own 'changed' event (from updatePendingChanges) does.
        block.emit('changed', false);
        expect(particle.block[0].querySelector('.changes-indicator')).not.toBeNull();
        particle.emit('changed', false);
        expect(particle.block[0].querySelector('.changes-indicator')).toBeNull();
    });
});

describe('lm/blocks/particle', () => {
    beforeEach(() => setup());

    it('renders icon, category, key and settings URL from the particle template', () => {
        const particle = new Blocks.particle({ id: 'logo-1', subtype: 'logo', title: 'Logo' });
        const element = particle.block[0];
        expect(element.className).toBe('particle particle-category-branding');
        expect(element.querySelector('.icon i').className).toBe('fa fa-image');
        expect(element.querySelector('.title').textContent).toBe('Logo');
        expect(element.querySelector('.font-small').textContent).toBe('logo');
        expect(element.querySelector('[data-lm-settings]').getAttribute('data-lm-settings'))
            .toBe('/administrator/index.php?option=com_genesis&view=configurations/default/default/layout/particle/logo-1&format=json');
    });

    it('defaults to a cube icon without a template', () => {
        const particle = new Blocks.particle({ subtype: 'unknown' });
        expect(particle.getIcon()).toBe('fa-cube');
        expect(particle.getCategoryClass()).toBe('');
    });

    it('renders as inherited with a lock and tooltip when inheriting another outline', () => {
        const particle = new Blocks.particle({ subtype: 'logo', inherit: { outline: 'home', particle: 'logo-9', include: ['attributes', 'block'] } });
        const element = particle.block[0];
        expect(element.classList.contains('g-inheriting')).toBe(true);
        expect(element.classList.contains('g-inheriting-attributes')).toBe(true);
        expect(element.querySelector('.icon i').className).toBe('fa fa-lock');
        expect(element.querySelector('.icon').getAttribute('data-tip')).toBe('GENESIS_PLATFORM_INHERITING_FROM_X<br />ID: logo-9<br />Replace: attributes, block');
    });

    it('disables itself when globally disabled or enabled === 0', () => {
        const disabled = new Blocks.particle({ subtype: 'logo', attributes: { enabled: 0 } });
        disabled.emit('rendered', disabled, null);
        expect(disabled.block[0].classList.contains('particle-disabled')).toBe(true);

        document.body.insertAdjacentHTML('beforeend', '<div data-lm-disabled data-lm-subtype="logo"></div>');
        const global = new Blocks.particle({ subtype: 'logo', attributes: { enabled: 1 } });
        global.emit('rendered', global, null);
        expect(global.block[0].classList.contains('particle-disabled')).toBe(true);
    });

    it('enable/disable/refresh inheritance update classes and tooltip data', () => {
        const particle = new Blocks.particle({ subtype: 'logo' });
        const element = particle.block[0];
        particle.setInheritance({ outline: 'home', particle: 'p', include: ['attributes'] });
        particle.enableInheritance();
        expect(element.classList.contains('g-inheriting-attributes')).toBe(true);
        expect(element.querySelector('.icon').getAttribute('data-tip-place')).toBe('top-right');
        expect(element.querySelector('.icon .fa').className).toBe('fa fa-lock');
        expect(window.Genesis.tips.reload).toHaveBeenCalled();

        particle.refreshInheritance();
        expect(element.classList.contains('g-inheritance')).toBe(false);

        particle.setInheritance({});
        particle.disableInheritance();
        expect(element.classList.contains('g-inheriting')).toBe(false);
        expect(element.classList.contains('g-inheriting-attributes')).toBe(false);
        expect(element.querySelector('.icon').hasAttribute('data-tip')).toBe(false);
        expect(element.querySelector('.icon .fa').className).toBe('fa fa-image');
        particle.refreshInheritance();
        expect(element.classList.contains('g-inheritance')).toBe(true);
        particle.enableInheritance();
        expect(element.classList.contains('g-inheriting')).toBe(false);
    });

    it('updateTitle rewrites the title node', () => {
        const particle = new Blocks.particle({ subtype: 'logo', title: 'A' });
        particle.updateTitle('B');
        expect(particle.getTitle()).toBe('B');
        expect(particle.block[0].querySelector('.title').textContent).toBe('B');
    });

    it('getParent resolves the containing block through the builder', () => {
        const builder = new Builder();
        const block = new Blocks.block({ builder });
        const particle = new Blocks.particle({ subtype: 'logo', builder });
        builder.add(block);
        block.block[0].appendChild(particle.block[0]);
        expect(particle.getParent()).toBe(block);
        expect(new Blocks.particle({}).getParent()).toBeNull();
    });

    it('spacer and system are particle subclasses with their own type', () => {
        expect(new Blocks.spacer({}).getType()).toBe('spacer');
        expect(new Blocks.spacer({}).getTitle()).toBe('Spacer');
        expect(new Blocks.system({ subtype: 'messages' }).block[0].getAttribute('data-lm-blocktype')).toBe('system');
    });
});

describe('lm/blocks/position', () => {
    beforeEach(() => setup());

    it('derives title and key and stores them as attributes', () => {
        const position = new Blocks.position({ id: 'position-1', title: 'Main Sidebar' });
        expect(position.getAttribute('title')).toBe('Main Sidebar');
        expect(position.getAttribute('key')).toBe('main-sidebar');
        expect(position.block[0].querySelector('.font-small').textContent).toBe('main-sidebar');
    });

    it('updateKey refreshes the displayed key', () => {
        const position = new Blocks.position({ id: 'position-2', title: 'Foo', attributes: { key: 'custom-key' } });
        expect(position.getKey()).toBe('custom-key');
        position.block[0].querySelector('.font-small').textContent = 'stale';
        position.updateKey();
        expect(position.block[0].querySelector('.font-small').textContent).toBe('custom-key');
    });

    it('numbers untitled positions', () => {
        const position = new Blocks.position({ id: 'position-3' });
        expect(position.getTitle()).toMatch(/^Position \d+$/);
    });
});

describe('lm/blocks/atom', () => {
    beforeEach(() => setup());

    it('renders title, subtype and settings, and shows a changes indicator', () => {
        const atom = new Blocks.atom({ id: 'atom-1', subtype: 'analytics', title: 'GA' });
        const element = atom.block[0];
        expect(element.getAttribute('data-lm-blocksubtype')).toBe('analytics');
        expect(element.querySelector('.font-small').textContent).toBe('analytics');
        atom.emit('changed', true);
        expect(element.classList.contains('block-has-changes')).toBe(true);
        expect(element.querySelector('span > i.changes-indicator')).not.toBeNull();
        atom.emit('changed', false);
        expect(element.querySelector('.changes-indicator')).toBeNull();
        atom.updateTitle('New');
        expect(element.querySelector('.title').textContent).toBe('New');
    });

    it('keeps an indicator owned by another child', () => {
        const atom = new Blocks.atom({ subtype: 'analytics' });
        atom.emit('changed', true);
        atom.emit('changed', false, { changeState: false });
        expect(atom.block[0].querySelector('.changes-indicator')).not.toBeNull();
    });

    it('disables when enabled === 0', () => {
        const atom = new Blocks.atom({ subtype: 'x', attributes: { enabled: 0 } });
        atom.emit('rendered');
        expect(atom.block[0].classList.contains('particle-disabled')).toBe(true);
    });
});

describe('lm/blocks/section family', () => {
    beforeEach(() => setup());

    it('section renders header, actions and inheritance label', () => {
        const section = new Blocks.section({ id: 'section-1', type: 'section', subtype: 'header', title: 'Header', inherit: { outline: 'home', include: ['children'] } });
        const element = section.block[0];
        expect(element.className).toBe('section g-inheriting g-inheriting-children');
        expect(element.querySelector('h4').textContent).toBe('Header');
        expect(element.querySelector('.g-inherit-content').textContent.trim()).toBe('GENESIS_PLATFORM_INHERITING_FROM_X');
        expect(element.querySelector('.g-inherit-content').getAttribute('data-tip')).toContain('Outline ID: home');
    });

    it('section changed indicator lives in the heading', () => {
        const section = new Blocks.section({ type: 'section', subtype: 'main' });
        section.emit('changed', true);
        expect(section.block[0].querySelector('h4 > i.changes-indicator')).not.toBeNull();
        section.emit('changed', false, { changeState: false });
        expect(section.block[0].querySelector('h4 > i.changes-indicator')).not.toBeNull();
        section.emit('changed', false);
        expect(section.block[0].querySelector('h4 > i')).toBeNull();
    });

    it('section enable/disable/refresh inheritance toggles the overlay', () => {
        const section = new Blocks.section({ type: 'section', subtype: 'main' });
        const element = section.block[0];
        section.enableInheritance();
        expect(element.querySelector('.g-inherit')).toBeNull();

        section.setInheritance({ outline: 'home', include: ['attributes'] });
        section.enableInheritance();
        expect(element.classList.contains('g-inheriting-attributes')).toBe(true);
        expect(element.querySelector(':scope > .g-inherit')).not.toBeNull();
        section.refreshInheritance();
        expect(element.querySelectorAll(':scope > .g-inherit')).toHaveLength(1);

        section.disableInheritance();
        expect(element.querySelector('.g-inherit')).toBeNull();
        expect(element.classList.contains('g-inheriting')).toBe(false);
    });

    it('section adopts children into its row', () => {
        const builder = new Builder();
        const section = new Blocks.section({ type: 'section', subtype: 'main', builder });
        section.emit('done');
        const block = new Blocks.block({});
        section.adopt(block.block);
        expect(block.block[0].parentElement.classList.contains('row')).toBe(true);
    });

    it('grid forwards changed state to its parent section', () => {
        const builder = new Builder([{ id: 's', type: 'section', subtype: 'main', children: [{ id: 'g', type: 'grid', children: [] }] }]);
        builder.load();
        builder.get('g').emit('changed', true);
        expect(document.querySelector('[data-lm-id="s"]').classList.contains('block-has-changes')).toBe(true);
    });

    it('grid row menu: the accessible name starts with the visible text', () => {
        const button = new Blocks.grid({}).block[0].querySelector('.grid-structure-menu[data-lm-actions]');
        const visible = button.textContent.trim();
        expect(visible).not.toBe('');
        expect(button.getAttribute('aria-label').startsWith(visible)).toBe(true);
    });

    it('grid renders preset attribute, no drop zone, and loses nowrap depending on parent', () => {
        const grid = new Blocks.grid({ attributes: { layoutPreset: 'bootstrap' } });
        expect(grid.block[0].getAttribute('data-lm-preset-grid')).toBe('bootstrap');
        const root = document.querySelector('[data-lm-root]');
        root.setAttribute('data-lm-root', '{}');
        root.appendChild(grid.block[0]);
        grid.emit('rendered');
        expect(grid.block[0].hasAttribute('data-lm-dropzone')).toBe(false);

        const atoms = document.createElement('div');
        atoms.setAttribute('data-lm-blocktype', 'atoms');
        const other = new Blocks.grid({});
        atoms.appendChild(other.block[0]);
        other.emit('rendered');
        expect(other.block[0].classList.contains('nowrap')).toBe(false);
    });

    it('container adds settings when top level and shows change indicators', () => {
        const container = new Blocks.container({ id: 'container-1' });
        container.emit('rendered', container, null);
        const element = container.block[0];
        expect(element.querySelector('.container-wrapper [data-lm-settings]').getAttribute('data-lm-settings'))
            .toContain('layout/container/container-1');
        container.emit('changed', true);
        expect(element.querySelector('span.title > i.changes-indicator')).not.toBeNull();
        container.emit('changed', false, { changeState: false });
        expect(element.querySelector('span.title > i')).not.toBeNull();
        container.emit('changed', false);
        expect(element.querySelector('span.title > i')).toBeNull();
    });

    it('offcanvas and wrapper keep their type-based ids', () => {
        const offcanvas = new Blocks.offcanvas({ id: 'offcanvas', inherit: { outline: 'home', include: ['children'] } });
        expect(offcanvas.getId()).toBe('offcanvas');
        expect(offcanvas.block[0].className).toBe('offcanvas-section g-inheriting g-inheriting-children');
        expect(offcanvas.block[0].querySelector('h4').textContent).toBe('Offcanvas Section');
        expect(offcanvas.block[0].querySelector('.g-inherit-content').innerHTML).toContain('GENESIS_PLATFORM_INHERITING_FROM_X');
        const wrapper = new Blocks.wrapper({});
        wrapper.id = null;
        expect(wrapper.getId()).toBe('wrapper');
        expect(wrapper.hasChanged()).toBeUndefined();
    });

    it('div renders a structural container with settings', () => {
        const div = new Blocks.div({ id: 'div-1' });
        expect(div.getSubType()).toBe('div');
        expect(div.getAttribute('tag')).toBe('div');
        expect(div.block[0].querySelector('[data-lm-settings]').getAttribute('data-lm-settings')).toContain('layout/div/div-1');
        expect(div.block[0].querySelector('[data-lm-div-addrow]')).not.toBeNull();
    });

    it('atoms section is replaced by a notice when it has no atoms', () => {
        document.body.insertAdjacentHTML('beforeend', '<a data-genesis-nav="page" href="#">Page</a>');
        const builder = new Builder([{ id: 'atoms', type: 'atoms', children: [] }]);
        builder.load();
        expect(builder.map.atoms).toBeUndefined();
        const notice = document.querySelector('.atoms-notice');
        expect(notice).not.toBeNull();
        const nav = vi.fn((event) => event.preventDefault());
        document.querySelector('[data-genesis-nav="page"]').addEventListener('click', nav);
        notice.querySelector('a').click();
        expect(nav).toHaveBeenCalled();
    });

    it('atoms section with atoms keeps them and appends the notice', () => {
        const builder = new Builder([{ id: 'atoms', type: 'atoms', children: [
            { id: 'grid-a', type: 'grid', children: [{ id: 'atom-1', type: 'atom', subtype: 'analytics', children: [] }] }
        ] }]);
        builder.load();
        expect(builder.map['atom-1']).toBeDefined();
        expect(document.querySelector('.atoms-section').nextElementSibling.classList.contains('atoms-notice')).toBe(true);
    });
});
