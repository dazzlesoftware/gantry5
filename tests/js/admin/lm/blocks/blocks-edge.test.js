// lm/blocks: inheritance without includes, nested sections, atoms clean-up
// and the fallbacks of the base block.
import { beforeEach, describe, expect, it, vi } from 'vitest';
import Blocks from '@admin/lm/blocks/index.js';
import Builder from '@admin/lm/builder.js';

const setup = () => {
    document.body.innerHTML = '<div data-genesis-container>' +
        '<select id="configuration-selector"><option value="default" selected>Default</option><option value="home">Home</option></select>' +
        '<div data-lm-root data-lm-page="default"></div></div>';
    document.querySelector('#configuration-selector').selectizeInstance = {
        Options: { home: { text: ' Home Page ' } },
        getValue: () => 'default'
    };
    window.Genesis = { tips: { reload: vi.fn() } };
};

class Custom extends Blocks.base {
    layout() { return '<div class="custom" data-lm-id="' + this.getId() + '"></div>'; }
}

describe('lm/blocks: base fallbacks', () => {
    beforeEach(() => setup());

    it('guid() uses crypto.randomUUID and falls back without it', () => {
        const block = new Custom({ type: 'custom' });
        expect(block.guid()).toMatch(/^[0-9a-f-]{36}$/);
        vi.stubGlobal('crypto', {});
        expect(block.guid()).toMatch(/^[0-9a-z]{12,}$/);
    });

    it('regenerates a missing id and reports empty type, attributes and inheritance', () => {
        const block = new Custom();
        block.id = null;
        expect(block.getId()).toMatch(/^\d{4}$|-/);
        expect(block.getType()).toBe('');
        block.setAttributes(null).setInheritance(null);
        expect(block.getAttributes()).toEqual({});
        expect(block.getInheritance()).toEqual({});
        expect(block.hasInheritance()).toBeFalsy();
    });

    it('blocks without markup skip column classes', () => {
        const block = new Blocks.block({ id: 'b' });
        block.block = null;
        expect(block.applyColumnClasses()).toBe(block);
    });
});

describe('lm/blocks: positions', () => {
    beforeEach(() => setup());

    it('new positions from the picker do not consume a position number', () => {
        const first = new Blocks.position({});
        const second = new Blocks.position({});
        expect(first.isNew()).toBe(true);
        expect(second.getAttribute('title')).toBe(first.getAttribute('title'));
        // The number is still free for the next stored position.
        const stored = new Blocks.position({ id: 'position-x' });
        expect(stored.getAttribute('title')).toBe(first.getAttribute('title'));
        expect(new Blocks.position({ id: 'position-y' }).getAttribute('title')).not.toBe(stored.getAttribute('title'));
    });
});

describe('lm/blocks: particles and atoms', () => {
    beforeEach(() => setup());

    it('inheriting without includes adds no include classes', () => {
        const particle = new Blocks.particle({ subtype: 'logo', inherit: { outline: 'home', include: [] } });
        const element = particle.block[0];
        expect(element.className).toBe('particle g-inheriting');
        expect(particle.addInheritanceTip(false)).toMatchObject({ 'tip-place': 'top-right' });
        expect(particle.getInheritanceTip().tip).toContain('ID: <br />Replace: ');

        element.querySelector('.icon .fa').remove();
        particle.enableInheritance();
        expect(element.className).toBe('particle g-inheriting');
        particle.setInheritance({});
        particle.disableInheritance();
        expect(element.classList.contains('g-inheriting')).toBe(false);
        expect(particle.addInheritanceTip(false)).toBe('');
    });

    it('cleanKlass tolerates a missing class name', () => {
        const particle = new Blocks.particle({ subtype: 'logo' });
        expect(particle.cleanKlass(undefined)).toBe('');
        expect(particle.cleanKlass('particle g-inheriting-attributes g-inheriting')).toBe('particle g-inheriting');
    });

    it('atoms render without a subtype and add their indicator without an icon', () => {
        const atom = new Blocks.atom({ id: 'atom-1', title: 'Script' });
        const element = atom.block[0];
        expect(element.hasAttribute('data-lm-blocksubtype')).toBe(false);
        expect(element.querySelector('.font-small').textContent).toBe('atom');
        element.querySelector('.title').remove();
        atom.updateTitle('Renamed');
        expect(atom.getTitle()).toBe('Renamed');

        element.innerHTML = '';
        atom.emit('changed', true);
        expect(element.classList.contains('block-has-changes')).toBe(true);
        expect(element.querySelector('.changes-indicator')).toBeNull();
    });

    it('an atoms section without atoms also drops its rows from the builder', () => {
        const builder = new Builder([{ id: 'atoms', type: 'atoms', children: [
            { id: 'grid-a', type: 'grid', children: [{ id: 'block-a', type: 'block', children: [] }] }
        ] }]);
        builder.load();
        expect(builder.map.atoms).toBeUndefined();
        expect(builder.map['grid-a']).toBeUndefined();
        expect(builder.map['block-a']).toBeUndefined();
        expect(document.querySelector('[data-lm-id="grid-a"]')).toBeNull();
        expect(document.querySelector('.atoms-notice')).not.toBeNull();
    });

    it('atoms and offcanvas sections default their id to their type', () => {
        const atoms = new Blocks.atoms({});
        atoms.id = null;
        expect(atoms.getId()).toBe('atoms');
        const offcanvas = new Blocks.offcanvas({});
        offcanvas.id = null;
        expect(offcanvas.getId()).toBe('offcanvas');
    });
});

describe('lm/blocks: sections', () => {
    beforeEach(() => setup());

    it('a nested inheriting section shows the lock without the outline name', () => {
        const builder = new Builder([{ id: 's1', type: 'section', subtype: 'main', children: [
            { id: 'g1', type: 'grid', children: [{ id: 'b1', type: 'block', children: [
                { id: 's2', type: 'section', subtype: 'inner', inherit: { outline: 'home', include: [] } }
            ] }] }
        ] }]);
        builder.load();
        const inner = document.querySelector('[data-lm-id="s2"]');
        expect(inner.className).toBe('section g-inheriting');
        expect(inner.querySelector(':scope > .g-inherit .g-inherit-content').textContent.trim()).toBe('');
        builder.get('s2').setInheritance({ outline: 'home' });
        expect(builder.get('s2').getInheritanceTip().tip).toMatch(/Replace: $/);
    });

    it('enableInheritance without includes or header adds only the class', () => {
        const section = new Blocks.section({ type: 'section', subtype: 'main' });
        const element = section.block[0];
        element.querySelector('.section-header').remove();
        section.setInheritance({ outline: 'home', include: [] });
        section.enableInheritance();
        expect(element.className).toBe('section g-inheriting');
        expect(element.querySelector('.g-inherit')).toBeNull();
        section.refreshInheritance();
        expect(element.querySelector('.g-inherit')).toBeNull();
        expect(section.addInheritanceTip(false)).toMatchObject({ 'tip-offset': -2 });
        expect(section.cleanKlass(undefined)).toBe('');
    });

    it('adopt accepts nodes and ignores empty input', () => {
        const section = new Blocks.section({ type: 'section', subtype: 'main' });
        const builder = new Builder();
        section.options.builder = builder;
        section.emit('done');
        const child = document.createElement('div');
        section.adopt(child);
        expect(section.block[0].querySelector('.row').lastElementChild).toBe(child);
        section.adopt(null);
        expect(section.block[0].querySelector('.row').lastElementChild).toBe(child);
        expect(section.getParent()).toBeNull();
    });
});
