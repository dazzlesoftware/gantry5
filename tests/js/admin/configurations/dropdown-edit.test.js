import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, flush, formBody, mockFetch } from '../../helpers.js';

let Selectize;

const page = () => {
    adminContainer(`
        <a id="link" href="/admin.php?page=layout&view=configurations/home/styles">Styles</a>
        <div class="config-select-wrap">
            <select id="configuration-selector"><option value="home" selected>Home</option><option value="blog">Blog</option></select>
            <span data-title-editable="Home" data-g-config-href="/outline/home/rename" style="display:none">Home</span>
            <i data-title-edit class="fa fa-pencil"></i>
        </div>`);
    Selectize.initialize([document.querySelector('#configuration-selector')]);
};

const parts = () => {
    const wrap = document.querySelector('.config-select-wrap');
    return {
        button: wrap.querySelector('[data-title-edit]'),
        editable: wrap.querySelector('[data-title-editable]'),
        control: wrap.querySelector('.g-selectize-control'),
        select: wrap.querySelector('select')
    };
};

const startEditing = () => parts().button.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
const endEdit = (detail) => parts().editable.dispatchEvent(new CustomEvent('genesis:title-edit-end', { bubbles: true, detail }));

beforeAll(async () => {
    adminContainer();
    Selectize = (await import('@admin/ui/selectize.js')).default;
    await import('@admin/configurations/dropdown-edit.js');
});

beforeEach(() => {
    page();
});

describe('outline selector inline rename', () => {
    it('swaps the selector for the editable title on mousedown and keyboard', () => {
        const { control, editable, button } = parts();
        expect(control).not.toBeNull();
        startEditing();
        expect(editable.style.display).toBe('inline-block');
        expect(control.style.display).toBe('none');

        editable.style.display = 'none';
        const event = new KeyboardEvent('keydown', { keyCode: 13, bubbles: true, cancelable: true });
        button.dispatchEvent(event);
        expect(event.defaultPrevented).toBe(true);
        expect(editable.style.display).toBe('inline-block');

        editable.style.display = 'none';
        button.dispatchEvent(new KeyboardEvent('keydown', { keyCode: 65, bubbles: true }));
        expect(editable.style.display).toBe('none');
    });

    it('restores the selector without a request when the edit is cancelled', async () => {
        const fetch = mockFetch();
        startEditing();
        endEdit({ title: 'Other', original: 'Home', canceled: true });
        await flush();
        expect(fetch).not.toHaveBeenCalled();
        expect(parts().control.style.display).toBe('inline-block');
        expect(parts().editable.hasAttribute('contenteditable')).toBe(false);
    });

    it('does not send an empty rename for an edit-end event without detail (regression)', async () => {
        const fetch = mockFetch();
        startEditing();
        endEdit(null);
        await flush();
        expect(fetch).not.toHaveBeenCalled();
        expect(parts().control.style.display).toBe('inline-block');
        expect(parts().editable.style.display).toBe('none');
    });

    it('renames the outline and updates the selectize option label', async () => {
        const fetch = mockFetch(() => ({ success: true }));
        startEditing();
        endEdit({ title: ' Landing ', original: 'Home', canceled: false });
        expect(parts().button.classList.contains('fa-spinner')).toBe(true);
        await flush();

        expect(fetch.calls[0]).toMatchObject({ url: '/outline/home/rename', method: 'POST' });
        expect(formBody(fetch.calls[0].body)).toEqual({ title: 'Landing' });
        const instance = parts().select.selectizeInstance;
        expect(instance.Options.home[instance.options.labelField]).toBe('Landing');
        expect(parts().button.classList.contains('fa-pencil')).toBe(true);
        expect(parts().button.classList.contains('fa-spinner')).toBe(false);
        expect(parts().control.style.display).toBe('inline-block');
    });

    it('rewrites WordPress links that contain the old outline id', async () => {
        window.GENESIS_PLATFORM = 'wordpress';
        window.history.replaceState({}, '', '/wp-admin/themes.php?page=layout&view=configurations/home/styles');
        mockFetch(() => ({ success: true }));
        startEditing();
        endEdit({ title: 'My Blog', original: 'Home', canceled: false });
        await flush();

        // The new id is the lower-cased title (letters, digits, "_", "-" and whitespace are kept).
        expect(document.querySelector('#link').getAttribute('href')).toContain('/my blog/');
        expect(new URL(window.location.href).searchParams.get('view')).toBe('configurations/my blog/styles');
    });

    it('restores the original title and reports a failed rename', async () => {
        mockFetch(() => ({ success: false, message: 'Rename failed' }));
        startEditing();
        parts().editable.textContent = 'Typed';
        endEdit({ title: 'Typed', original: 'Home', canceled: false });
        await flush();
        expect(parts().editable.textContent).toBe('Home');
        expect(parts().editable.getAttribute('data-title-editable')).toBe('Home');
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Rename failed');
        vi.restoreAllMocks();
    });

    it('ignores wrappers without a selectize control', () => {
        adminContainer('<div class="config-select-wrap"><span data-title-editable="x"></span><i data-title-edit></i></div>');
        startEditing();
        expect(parts().editable.style.display).toBe('');
    });
});

describe('outline selector inline rename edge cases', () => {
    it('restores the title and widens the modal for a raw server response', async () => {
        mockFetch(() => new Response('Fatal error', { status: 500, headers: { 'content-type': 'text/html' } }));
        startEditing();
        parts().editable.textContent = 'Broken';
        endEdit({ title: 'Broken', original: 'Home' });
        await flush();
        const content = document.querySelector('.genesis-dialog .genesis-content');
        expect(content.textContent).toContain('Fatal error');
        expect(content.style.width).toBe('90%');
        expect(parts().editable.textContent).toBe('Home');
        expect(parts().editable.getAttribute('data-title-editable')).toBe('Home');
    });

    it('does nothing for an edit button without a selector next to it', () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<div class="config-select-wrap" id="bare"><i data-title-edit></i></div>');
        const button = document.querySelector('#bare [data-title-edit]');
        button.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        expect(button.classList.contains('disabled')).toBe(false);
    });
});
