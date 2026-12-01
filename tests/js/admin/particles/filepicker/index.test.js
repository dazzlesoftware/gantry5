import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { click, fire, flush, formBody, html, installAnimate, jsonResponse, mockFetch, textResponse } from '../../../helpers.js';

// --- network boundary for uploads -------------------------------------------
class FakeXHR {
    constructor() {
        this.listeners = {};
        this.uploadListeners = {};
        this.headers = {};
        this.upload = { addEventListener: (type, listener) => { this.uploadListeners[type] = listener; } };
        this.status = 0;
        this.response = null;
        this.aborted = false;
        FakeXHR.instances.push(this);
    }
    open(method, url, async) { Object.assign(this, { method, url, async }); }
    setRequestHeader(name, value) { this.headers[name] = value; }
    addEventListener(type, listener) { this.listeners[type] = listener; }
    send(body) { this.body = body; }
    abort() { this.aborted = true; if (this.listeners.abort) this.listeners.abort(); }
    progress(loaded, total) { this.uploadListeners.progress({ lengthComputable: true, loaded, total }); }
    respond(status, response, responseText = '') {
        this.status = status;
        this.response = response;
        this.responseText = responseText;
        this.listeners.load();
    }
    fail() { this.listeners.error(); }
}
FakeXHR.instances = [];

const pickerHTML = `
<div class="g-bookmark"><h3 class="g-bookmark-title">Images</h3>
    <ul class="g-folders">
        <li data-folder='{"pathname":"images/"}' class="active">images</li>
        <li data-folder='{"pathname":"images/headers"}'>headers</li>
    </ul>
</div>
<div class="g-files col g-filemode-thumbnails">
    <ul class="g-list-labels"></ul>
    <ul>
        <li data-file='{"pathname":"images/a.png","isImage":true,"isInCustom":true}' data-file-url="gantry-media://images/a.png">
            <div class="g-thumb"><div style='background-image: url("/media/a.png")'></div></div>
            <span data-g-file-preview>p</span><span data-g-file-delete>d</span>
            <span data-file-uploadprogress></span>
        </li>
        <li data-file='{"pathname":"images/b.pdf","isImage":false,"isInCustom":false}' data-file-url="gantry-media://images/b.pdf">b</li>
    </ul>
</div>
<span data-files-mode="list">list</span><span data-files-mode="thumbnails" class="active">thumbnails</span>
<button data-upload>Upload</button>
<button data-select>Select</button>`;

const page = (value = 'old.png') => html(`
<div data-genesis-container>
    <input id="img" name="img" value="${value}">
    <a data-genesis-filepicker='{"field":"#img","filter":".(jpe?g|gif|png|svg)$"}'>pick</a>
</div>`);

const dialog = () => document.querySelector('.genesis-dialog:not(.genesis-closing) .genesis-content');
const files = () => dialog().querySelector('.g-files');
let animations;

const open = async (handler = () => ({ success: true, html: pickerHTML })) => {
    page();
    const fetchMock = mockFetch(handler);
    click(document.querySelector('[data-genesis-filepicker]'));
    await flush();
    return fetchMock;
};

const drop = (...fileList) => fire(files(), 'drop', { dataTransfer: { types: ['Files'], files: fileList } });

beforeAll(async () => {
    animations = installAnimate();
    page();
    await import('@admin/particles/filepicker/index.js');
});
afterAll(() => animations.uninstall());

beforeEach(() => {
    FakeXHR.instances.length = 0;
    vi.stubGlobal('XMLHttpRequest', FakeXHR);
});

describe('particles/filepicker browsing', () => {
    it('posts the field data to the filepicker view', async () => {
        const fetchMock = await open();
        expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=filepicker&format=json');
        expect(fetchMock.calls[0].method).toBe('POST');
        expect(formBody(fetchMock.calls[0].body)).toEqual({ field: '#img', filter: '.(jpe?g|gif|png|svg)$', value: 'old.png' });
        expect(dialog().querySelector('input[type="file"]').accept).toBe('.jpg,.jpeg,.gif,.png,.svg,.JPG,.JPEG,.GIF,.PNG,.SVG');
    });

    it('collapses and expands bookmark folders', async () => {
        await open();
        const title = dialog().querySelector('.g-bookmark-title');
        click(title);
        expect(dialog().querySelector('.g-folders').hidden).toBe(true);
        expect(dialog().querySelector('.g-bookmark').classList.contains('collapsed')).toBe(true);
        click(title);
        expect(dialog().querySelector('.g-folders').hidden).toBe(false);
    });

    it('loads a folder with its subfolders and files and marks it active', async () => {
        const fetchMock = await open((url, options) => (options.body && options.body.includes('subfolder')
            ? {
                success: true,
                subfolder: '<ul><li data-folder=\'{"pathname":"images/headers/2024"}\'>2024</li></ul>',
                files: '<ul class="g-list-labels"></ul><ul><li data-file=\'{"pathname":"images/headers/h.jpg"}\' data-file-url="h.jpg">h</li></ul>'
            }
            : { success: true, html: pickerHTML }));

        click(dialog().querySelector('[data-file-url$="a.png"]'));
        const folder = dialog().querySelectorAll('[data-folder]')[1];
        click(folder);
        await flush();

        const body = formBody(fetchMock.calls[1].body);
        expect(body).toMatchObject({ root: 'images/headers', value: 'gantry-media://images/a.png', subfolder: 'true', field: '#img' });
        expect(folder.classList.contains('active')).toBe(true);
        expect(dialog().querySelector('[data-folder]').classList.contains('active')).toBe(false);
        expect(folder.nextElementSibling.textContent).toBe('2024');
        expect(Array.from(files().querySelectorAll('[data-file]'), (file) => file.textContent)).toEqual(['h']);
    });

    it('opens the server error in a modal when a folder fails to load', async () => {
        await open((url, options) => (options.body && options.body.includes('subfolder')
            ? { success: false, message: 'Folder is not readable' }
            : { success: true, html: pickerHTML }));
        click(dialog().querySelectorAll('[data-folder]')[1]);
        await flush();
        expect(document.body.textContent).toContain('Folder is not readable');
    });

    it('selects a file and writes its URL into the field', async () => {
        await open();
        const events = [];
        const field = document.getElementById('img');
        ['input', 'change'].forEach((type) => field.addEventListener(type, () => events.push([type, field.value])));

        click(dialog().querySelector('[data-file-url$="b.pdf"]'));
        click(dialog().querySelector('[data-file-url$="a.png"]'));
        expect(dialog().querySelectorAll('[data-file].selected')).toHaveLength(1);
        click(dialog().querySelector('[data-select]'));
        expect(events).toEqual([['input', 'gantry-media://images/a.png'], ['change', 'gantry-media://images/a.png']]);
    });

    it('clears the field when nothing is selected', async () => {
        await open();
        click(dialog().querySelector('[data-select]'));
        expect(document.getElementById('img').value).toBe('');
    });

    it('previews image files in a modal', async () => {
        await open();
        click(dialog().querySelector('[data-g-file-preview]'));
        const images = document.querySelectorAll('.genesis-modal-filepreview img');
        expect(images[0].getAttribute('src')).toBe('/media/a.png');
        expect(dialog().querySelector('[data-file].selected')).toBeNull();
    });

    it('deletes custom files with a DELETE request and refreshes the folder', async () => {
        const fetchMock = await open((url, options) => (options.method === 'DELETE' ? { success: true } : { success: true, html: pickerHTML }));
        click(dialog().querySelector('[data-g-file-delete]'));
        await flush();
        const call = fetchMock.calls[1];
        expect(call.method).toBe('DELETE');
        expect(call.url).toBe(`/administrator/index.php?option=com_genesis&view=filepicker/${btoa(encodeURIComponent('images/a.png'))}&format=json`);
        const file = dialog().querySelector('[data-file-url$="a.png"]');
        expect(file.classList.contains('g-file-deleted')).toBe(true);
        await new Promise((resolve) => setTimeout(resolve, 230));
        expect(file.isConnected).toBe(false);
        // The refresh re-opens the active folder.
        expect(formBody(fetchMock.calls[2].body).root).toBe('images/');
    });

    it('switches between list and thumbnail mode and remembers it in a cookie', async () => {
        await open();
        const writes = [];
        const cookie = Object.getOwnPropertyDescriptor(Document.prototype, 'cookie');
        vi.spyOn(document, 'cookie', 'set').mockImplementation((value) => { writes.push(value); cookie.set.call(document, value); });

        click(dialog().querySelector('[data-files-mode="list"]'));
        animations.finishAll();
        await flush();
        animations.finishAll();
        await flush();
        expect(files().className).toBe('g-files col g-filemode-list');
        expect(writes[0]).toMatch(/^genesis_files_mode="list"; expires=/);
        expect(dialog().querySelector('[data-files-mode="list"]').classList.contains('active')).toBe(true);
        // The progress indicator of every file is redrawn at list size.
        expect(dialog().querySelector('[data-file-uploadprogress]').genesisProgresser.options.size).toBe(20);
    });
});

describe('particles/filepicker uploads', () => {
    const png = () => new File(['png'], 'Photo.PNG', { type: 'image/png' });

    it('uploads dropped files to the active folder and reports success', async () => {
        const fetchMock = await open();
        drop(png());
        const preview = files().querySelector('ul:not(.g-list-labels) > li:last-child');
        expect(preview.querySelector('.g-file-name').textContent).toBe('Photo.PNG');
        expect(preview.querySelector('.g-file-size').textContent).toBe('3 B');
        expect(preview.classList.contains('g-image-png')).toBe(true);

        const xhr = FakeXHR.instances[0];
        expect(xhr.method).toBe('POST');
        expect(xhr.url).toBe(`/administrator/index.php?option=com_genesis&view=filepicker/upload/${btoa(encodeURIComponent('images/Photo.PNG'))}&format=json`);
        expect(xhr.headers['X-Requested-With']).toBe('XMLHttpRequest');
        expect(xhr.body.get('file').name).toBe('Photo.PNG');

        xhr.progress(50, 100);
        expect(preview.querySelector('.g-file-progress-text').textContent).toBe('50%');

        xhr.respond(200, { finfo: { pathname: 'images/Photo.PNG' }, url: 'gantry-media://images/Photo.PNG' });
        expect(preview.querySelector('.g-file-progress-text i').className).toContain('fa-check');
        await new Promise((resolve) => setTimeout(resolve, 520));
        animations.finishAll();
        await flush();
        expect(preview.getAttribute('data-file-url')).toBe('gantry-media://images/Photo.PNG');
        expect(JSON.parse(preview.getAttribute('data-file'))).toEqual({ pathname: 'images/Photo.PNG' });
        expect(preview.classList.contains('g-file-uploading')).toBe(false);
        expect(preview.querySelector('[data-file-uploadprogress]')).toBeNull();

        await new Promise((resolve) => setTimeout(resolve, 650));
        expect(formBody(fetchMock.calls[fetchMock.calls.length - 1].body).root).toBe('images/');
    });

    it('rejects files that do not match the filter without uploading', async () => {
        await open();
        drop(new File(['x'], 'notes.txt', { type: 'text/plain' }));
        const preview = files().querySelector('ul:not(.g-list-labels) > li:last-child');
        expect(preview.classList.contains('g-file-error')).toBe(true);
        expect(preview.querySelector('.g-thumb').textContent).toBe('txt');
        expect(FakeXHR.instances).toHaveLength(0);
    });

    it('requires an active folder', async () => {
        await open();
        dialog().querySelectorAll('.g-folders .active').forEach((folder) => folder.classList.remove('active'));
        drop(png());
        expect(files().querySelector('li:last-child').classList.contains('g-file-error')).toBe(true);
        expect(FakeXHR.instances).toHaveLength(0);
    });

    it('marks the preview as failed on server and network errors', async () => {
        await open();
        drop(png(), png());
        FakeXHR.instances[0].respond(500, null, '{"error":{"message":"Too big"}}');
        FakeXHR.instances[1].fail();
        const previews = files().querySelectorAll('ul:not(.g-list-labels) > li.g-file-error');
        expect(previews).toHaveLength(2);
        expect(previews[0].querySelector('[data-file-uploadprogress]').title).toBe('Error');
    });

    it('highlights the drop zone only for file drags', async () => {
        await open();
        fire(files(), 'dragenter', { dataTransfer: { types: ['text/plain'] } });
        expect(files().classList.contains('g-file-dragover')).toBe(false);
        fire(files(), 'dragover', { dataTransfer: { types: ['Files'], dropEffect: 'none' } });
        expect(files().classList.contains('g-file-dragover')).toBe(true);
        fire(files(), 'dragleave', { dataTransfer: { types: ['Files'] } });
        expect(files().classList.contains('g-file-dragover')).toBe(false);
    });

    it('opens the native file dialog from the upload button and aborts uploads when closed', async () => {
        await open();
        const input = dialog().querySelector('input[type="file"]');
        const opened = vi.fn();
        input.addEventListener('click', opened);
        click(dialog().querySelector('[data-upload]'));
        expect(opened).toHaveBeenCalledOnce();

        drop(png());
        const xhr = FakeXHR.instances[0];
        const close = (await import('@admin/ui/modal.js')).default;
        close.close();
        document.querySelectorAll('.genesis-dialog.genesis-closing').forEach((element) => element.dispatchEvent(new Event('animationend')));
        expect(xhr.aborted).toBe(true);
        expect(input.isConnected).toBe(false);
    });
});

// --- additional scenarios ------------------------------------------------------

const pageWith = (attribute, value = 'old.png') => html(`
<div data-genesis-container>
    <input id="img" name="img" value="${value}">
    <a data-genesis-filepicker='${attribute}'>pick</a>
</div>`);

const openWith = async (attribute, handler = () => ({ success: true, html: pickerHTML }), value) => {
    pageWith(attribute, value);
    const fetchMock = mockFetch(handler);
    click(document.querySelector('[data-genesis-filepicker]'));
    await flush();
    return fetchMock;
};

const lastPreview = () => files().querySelector('ul:not(.g-list-labels) > li:last-child');
const lastDialogText = () => Array.from(document.querySelectorAll('.genesis-dialog')).pop().textContent;
const popoverContent = async (element) => (await import('@admin/ui/popover.js')).default.create(element).options.content;
const isSubfolderRequest = (options) => Boolean(options.body && options.body.includes('subfolder'));

describe('particles/filepicker options', () => {
    it('offers video extensions for the video filter and no restriction otherwise', async () => {
        await openWith('{"field":"#img","filter":".(mp4|webm|ogv|mov)$"}');
        expect(dialog().querySelector('input[type="file"]').accept).toBe('.mp4,.webm,.ogv,.mov,.MP4,.WEBM,.OGV,.MOV');

        await openWith('{"field":"#img"}');
        expect(dialog().querySelector('input[type="file"]').accept).toBe('');
    });

    it('uploads any file when there is no filter or the filter is not a valid pattern', async () => {
        await openWith('{"field":"#img"}');
        drop(new File(['x'], 'notes.txt', { type: 'text/plain' }));
        expect(FakeXHR.instances).toHaveLength(1);

        await openWith('{"field":"#img","filter":"(["}');
        drop(new File(['x'], 'notes.txt', { type: 'text/plain' }));
        expect(FakeXHR.instances).toHaveLength(2);
        expect(lastPreview().classList.contains('g-file-error')).toBe(false);
    });

    it('keeps a preset value until the dialog opens, then posts the current field value', async () => {
        const { default: FilePicker } = await import('@admin/particles/filepicker/index.js');
        pageWith('{"field":"#img","value":"preset.png"}');
        const picker = new FilePicker(document.querySelector('[data-genesis-filepicker]'));
        expect(picker.data.value).toBe('preset.png');

        const fetchMock = await openWith('{"field":"#img","value":"preset.png"}');
        expect(formBody(fetchMock.calls[0].body).value).toBe('old.png');
    });

    it('posts an empty value when the field selector does not match', async () => {
        const fetchMock = await openWith('{"field":"#missing"}');
        expect(formBody(fetchMock.calls[0].body)).toEqual({ field: '#missing', value: '' });
        click(dialog().querySelector('[data-file-url$="a.png"]'));
        click(dialog().querySelector('[data-select]'));
        // Nothing to write into: the dialog just closes.
        expect(document.querySelector('.genesis-dialog.genesis-closing')).not.toBeNull();
        expect(document.getElementById('img').value).toBe('old.png');
    });

    it('opens without field data when the attribute is empty', async () => {
        const fetchMock = await openWith('');
        expect(fetchMock.calls[0].method).toBe('POST');
        expect(document.querySelector('[data-genesis-filepicker]').GenesisFilePicker.data).toBe(false);
        click(dialog().querySelector('[data-select]'));
        expect(document.getElementById('img').value).toBe('old.png');
    });

    it('accepts a DOM node as field', async () => {
        const { default: FilePicker } = await import('@admin/particles/filepicker/index.js');
        pageWith('{}');
        const anchor = document.querySelector('[data-genesis-filepicker]');
        const picker = new FilePicker(anchor);
        expect(picker.getField()).toBeNull();
        picker.data.field = document.getElementById('img');
        expect(picker.getField()).toBe(document.getElementById('img'));
    });
});

describe('particles/filepicker browsing edge cases', () => {
    it('ignores bookmark titles that are not followed by a folder list', async () => {
        await open(() => ({ success: true, html: '<div class="g-bookmark" id="empty"><h3 class="g-bookmark-title">Empty</h3></div>' + pickerHTML }));
        click(dialog().querySelector('#empty .g-bookmark-title'));
        expect(dialog().querySelector('#empty').classList.contains('collapsed')).toBe(false);
    });

    it('replaces the previously loaded subfolder list and highlights parent folders', async () => {
        let round = 0;
        await open((url, options) => {
            if (!isSubfolderRequest(options)) return { success: true, html: pickerHTML };
            round++;
            const year = round === 1 ? '2024' : '2025';
            return { success: true, subfolder: `<ul><li data-folder='{"pathname":"images/headers/${year}"}'>${year}</li></ul>` };
        });
        const headers = dialog().querySelectorAll('[data-folder]')[1];
        click(headers);
        await flush();
        click(headers);
        await flush();
        expect(Array.from(dialog().querySelectorAll('.g-folders [data-folder]'), (folder) => folder.textContent)).toEqual(['images', 'headers', '2025']);

        const nested = dialog().querySelector('[data-folder*="2025"]');
        click(nested);
        await flush();
        expect(nested.classList.contains('active')).toBe(true);
        // The folder that owns the nested list is highlighted as well.
        expect(headers.classList.contains('active')).toBe(true);
    });

    it('empties the file list when the folder has no files', async () => {
        await open((url, options) => (isSubfolderRequest(options) ? { success: true } : { success: true, html: pickerHTML }));
        click(dialog().querySelectorAll('[data-folder]')[1]);
        await flush();
        expect(files().querySelectorAll('[data-file]')).toHaveLength(0);
        // Uploads still land in the (now empty) list.
        drop(new File(['png'], 'x.png', { type: 'image/png' }));
        expect(files().querySelectorAll('[data-file]')).toHaveLength(1);
    });

    it('reports folder errors from plain text responses, empty responses and HTTP errors', async () => {
        let reply;
        await open((url, options) => (isSubfolderRequest(options) ? reply() : { success: true, html: pickerHTML }));
        const folder = () => dialog().querySelectorAll('[data-folder]')[1];

        reply = () => textResponse('Server exploded');
        click(folder());
        await flush();
        expect(lastDialogText()).toContain('Server exploded');

        reply = () => textResponse('', 200);
        click(folder());
        await flush();
        expect(lastDialogText()).toContain('Request failed.');

        reply = () => textResponse('', 500);
        click(folder());
        await flush();
        expect(lastDialogText()).toContain('POST /administrator/index.php?option=com_genesis&view=filepicker&format=json 500');
    });

    it('does not preview non-image files or images without a thumbnail', async () => {
        await open(() => ({
            success: true,
            html: pickerHTML
                + '<ul><li data-file=\'{"isImage":true}\'><div class="g-thumb"><div></div></div><span data-g-file-preview id="nothumb">p</span></li>'
                + '<li data-file=\'{"isImage":false}\'><span data-g-file-preview id="pdf">p</span></li></ul>'
        }));
        click(dialog().querySelector('#nothumb'));
        click(dialog().querySelector('#pdf'));
        expect(document.querySelector('.genesis-modal-filepreview')).toBeNull();
    });

    it('does not delete files outside the custom folder', async () => {
        const fetchMock = await open(() => ({
            success: true,
            html: pickerHTML + '<ul><li data-file=\'{"pathname":"core/x.png","isInCustom":false}\'><span data-g-file-delete id="core">d</span></li></ul>'
        }));
        click(dialog().querySelector('#core'));
        await flush();
        expect(fetchMock.calls).toHaveLength(1);
    });

    it('reports delete failures and keeps the file', async () => {
        let reply;
        await open((url, options) => (options.method === 'DELETE' ? reply() : { success: true, html: pickerHTML }));
        const remove = async () => {
            click(dialog().querySelector('[data-g-file-delete]'));
            await flush();
        };

        reply = () => ({ success: false, message: 'Permission denied' });
        await remove();
        expect(lastDialogText()).toContain('Permission denied');

        reply = () => jsonResponse({ success: false, html: '<p>Locked file</p>' });
        await remove();
        expect(lastDialogText()).toContain('Locked file');

        reply = () => textResponse('Gateway timeout text');
        await remove();
        expect(lastDialogText()).toContain('Gateway timeout text');

        reply = () => textResponse('', 200);
        await remove();
        expect(lastDialogText()).toContain('Request failed.');

        reply = () => textResponse('', 403);
        await remove();
        expect(lastDialogText()).toMatch(/^DELETE .* 403$/m);

        expect(document.querySelector('[data-file-url$="a.png"]').classList.contains('g-file-deleted')).toBe(false);
    });

    it('does not select files that are uploading or failed', async () => {
        await open();
        drop(new File(['x'], 'bad.txt', { type: 'text/plain' }));
        drop(new File(['png'], 'up.png', { type: 'image/png' }));
        const [failed, uploading] = Array.from(files().querySelectorAll('ul:not(.g-list-labels) > li')).slice(-2);
        click(failed);
        click(uploading);
        expect(files().querySelectorAll('.selected')).toHaveLength(0);
    });

    it('does nothing when the active files mode is clicked again', async () => {
        await open();
        const writes = [];
        vi.spyOn(document, 'cookie', 'set').mockImplementation((value) => { writes.push(value); });
        click(dialog().querySelector('[data-files-mode="thumbnails"]'));
        expect(writes).toHaveLength(0);
        expect(files().className).toBe('g-files col g-filemode-thumbnails');
    });

    it('redraws progress rings at thumbnail size and keeps failed uploads red when switching modes', async () => {
        await open();
        drop(new File(['x'], 'bad.txt', { type: 'text/plain' }));
        const failed = lastPreview().querySelector('[data-file-uploadprogress]');

        const switchTo = async (mode) => {
            click(dialog().querySelector(`[data-files-mode="${mode}"]`));
            animations.finishAll();
            await flush();
            animations.finishAll();
            await flush();
        };
        await switchTo('list');
        expect(failed.genesisProgresser.options.thickness).toBe(10);
        expect(failed.genesisProgresser.options.fill.color).toBe('#D84747');

        await switchTo('thumbnails');
        expect(files().className).toBe('g-files col g-filemode-thumbnails');
        expect(failed.genesisProgresser.options.thickness).toBe(25);
        expect(dialog().querySelector('[data-file-url$="a.png"] [data-file-uploadprogress]').genesisProgresser.options.size).toBe(50);
    });

    it('logs animation failures other than aborts and still finishes the switch', async () => {
        await open();
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const original = Element.prototype.animate;
        Element.prototype.animate = function animate() {
            const failure = Object.assign(new Error('boom'), { name: 'InvalidStateError' });
            return { finished: Promise.reject(failure), cancel: vi.fn() };
        };
        try {
            click(dialog().querySelector('[data-files-mode="list"]'));
            await flush();
        } finally {
            Element.prototype.animate = original;
        }
        expect(warn).toHaveBeenCalledWith('File picker animation failed.', expect.objectContaining({ message: 'boom' }));
        expect(files().className).toBe('g-files col g-filemode-list');
    });

    it('skips the uploader when the response has no file area', async () => {
        await open(() => ({ success: true, html: '<button data-select>Select</button>' }));
        expect(dialog().querySelector('input[type="file"]')).toBeNull();
        click(dialog().querySelector('[data-select]'));
        expect(document.getElementById('img').value).toBe('');
    });
});

describe('particles/filepicker upload edge cases', () => {
    it('removes the "no files" placeholder and describes files without an extension', async () => {
        await open(() => ({ success: true, html: pickerHTML.replace('<ul>\n        <li data-file=', '<ul><li class="no-files-found">No files</li>\n        <li data-file=') }));
        expect(files().querySelector('.no-files-found')).not.toBeNull();
        drop(new File([], 'README'));
        expect(files().querySelector('.no-files-found')).toBeNull();
        const preview = lastPreview();
        expect(preview.querySelector('.g-thumb').textContent).toBe('-');
        expect(preview.querySelector('.g-file-size').textContent).toBe('0 B');
        expect(preview.classList.contains('g-image--')).toBe(true);
    });

    it('formats larger file sizes in KB and MB', async () => {
        await openWith('{"field":"#img"}');
        drop(new File([new Uint8Array(2048)], 'a.bin'));
        expect(lastPreview().querySelector('.g-file-size').textContent).toBe('2.00 KB');
        drop(new File([new Uint8Array(1024 * 1024 * 1.5)], 'b.bin'));
        expect(lastPreview().querySelector('.g-file-size').textContent).toBe('1.50 MB');
    });

    it('shows image previews read from the dropped file', async () => {
        await open();
        drop(new File(['png'], 'thumb.png', { type: 'image/png' }));
        const preview = lastPreview();
        expect(preview.querySelector('.g-thumb').classList.contains('g-image-png')).toBe(true);
        await vi.waitFor(() => expect(preview.querySelector('[data-upload-thumbnail] > div').style.backgroundImage).toMatch(/data:image\/png;base64,/));
    });

    it('ignores uploads when the file area has no preview list', async () => {
        await open(() => ({ success: true, html: pickerHTML.replace(/<ul>\s*<li data-file=[\s\S]*?<\/ul>/, '') }));
        expect(files().querySelector('ul:not(.g-list-labels)')).toBeNull();
        drop(new File(['png'], 'x.png', { type: 'image/png' }));
        expect(FakeXHR.instances).toHaveLength(0);
        expect(files().querySelectorAll('[data-file]')).toHaveLength(0);
    });

    it('uploads files chosen in the native file dialog', async () => {
        await open();
        const input = dialog().querySelector('input[type="file"]');
        const chosen = new File(['png'], 'chosen.png', { type: 'image/png' });
        Object.defineProperty(input, 'files', { configurable: true, value: [chosen] });
        fire(input, 'change');
        expect(FakeXHR.instances).toHaveLength(1);
        expect(FakeXHR.instances[0].body.get('file').name).toBe('chosen.png');
        expect(lastPreview().querySelector('.g-file-name').textContent).toBe('chosen.png');
    });

    it('ignores drags and drops without file data', async () => {
        await open();
        fire(files(), 'dragenter', { dataTransfer: {} });
        expect(files().classList.contains('g-file-dragover')).toBe(false);
        fire(files(), 'dragover', { dataTransfer: { types: ['Files'] } });
        fire(files(), 'drop');
        expect(files().classList.contains('g-file-dragover')).toBe(false);
        fire(files(), 'drop', { dataTransfer: { types: ['Files'] } });
        expect(FakeXHR.instances).toHaveLength(0);
    });

    it('ignores progress events without a known total', async () => {
        await open();
        drop(new File(['png'], 'p.png', { type: 'image/png' }));
        FakeXHR.instances[0].uploadListeners.progress({ lengthComputable: false, loaded: 10, total: 0 });
        expect(lastPreview().querySelector('.g-file-progress-text').textContent).toBe('0%');
    });

    it('uses small progress rings in list mode for progress, errors and success', async () => {
        await open();
        files().classList.replace('g-filemode-thumbnails', 'g-filemode-list');
        drop(new File(['png'], 'ok.png', { type: 'image/png' }), new File(['png'], 'ko.png', { type: 'image/png' }));
        const [ok, ko] = Array.from(files().querySelectorAll('ul:not(.g-list-labels) > li')).slice(-2);
        expect(ok.querySelector('[data-file-uploadprogress]').genesisProgresser.options.size).toBe(20);

        FakeXHR.instances[0].respond(200, { finfo: {}, url: 'u' });
        FakeXHR.instances[1].respond(500, { html: '<b>Disk full</b>' });
        expect(ok.querySelector('[data-file-uploadprogress]').genesisProgresser.options.thickness).toBe(10);
        expect(ko.querySelector('[data-file-uploadprogress]').genesisProgresser.options.thickness).toBe(10);
        expect(await popoverContent(ko.querySelector('[data-file-uploadprogress]'))).toBe('<b>Disk full</b>');
    });

    it('explains failed uploads from the server message, raw text or a generic message', async () => {
        await open();
        const uploads = ['m', 'text', 'empty', 'null', 'throws'].map((name) => new File(['png'], name + '.png', { type: 'image/png' }));
        drop(...uploads);
        const [message, text, empty, nullBody, throws] = FakeXHR.instances;
        message.respond(400, { message: 'Bad name' });
        text.respond(502, null, 'Bad gateway');
        empty.respond(500, null, '');
        nullBody.respond(500, null, 'null');
        // Browsers throw when responseText is read on a JSON response.
        throws.status = 500;
        Object.defineProperty(throws, 'responseText', { get() { throw new Error('InvalidStateError'); } });
        throws.listeners.load();

        const previews = Array.from(files().querySelectorAll('ul:not(.g-list-labels) > li')).slice(-5);
        const contents = await Promise.all(previews.map((preview) => popoverContent(preview.querySelector('[data-file-uploadprogress]'))));
        expect(contents).toEqual(['Bad name', 'Bad gateway', 'Upload failed.', 'Upload failed.', 'Upload failed.']);
        previews.forEach((preview) => expect(preview.classList.contains('g-file-error')).toBe(true));
    });

    it('treats a successful status without file info as a failure', async () => {
        await open();
        drop(new File(['png'], 'x.png', { type: 'image/png' }));
        FakeXHR.instances[0].respond(200, { success: true, message: 'No file info' });
        expect(lastPreview().classList.contains('g-file-error')).toBe(true);
        expect(await popoverContent(lastPreview().querySelector('[data-file-uploadprogress]'))).toBe('No file info');
    });
});

describe('particles/filepicker without a file area', () => {
    it('reuses the picker instance and tears down cleanly when there is no uploader', async () => {
        const fetchMock = await open(() => ({ success: true, html: '<button data-select>Select</button>' }));
        const anchor = document.querySelector('[data-genesis-filepicker]');
        const picker = anchor.GenesisFilePicker;
        (await import('@admin/ui/modal.js')).default.close();
        document.querySelectorAll('.genesis-dialog.genesis-closing').forEach((element) => element.dispatchEvent(new Event('animationend')));
        expect(picker.uploader).toBeUndefined();

        click(anchor);
        await flush();
        expect(anchor.GenesisFilePicker).toBe(picker);
        expect(fetchMock.calls).toHaveLength(2);
    });

    it('still browses folders when the response has no file area', async () => {
        const fetchMock = await open((url, options) => (isSubfolderRequest(options)
            ? { success: true, files: '<ul><li data-file>x</li></ul>' }
            : { success: true, html: '<ul class="g-folders"><li data-folder=\'{"pathname":"a/"}\'>a</li></ul>' }));
        const folder = dialog().querySelector('[data-folder]');
        click(folder);
        await flush();
        expect(formBody(fetchMock.calls[1].body)).toMatchObject({ root: 'a/', value: 'false' });
        expect(folder.classList.contains('active')).toBe(true);
        expect(dialog().querySelector('[data-file]')).toBeNull();
    });

    it('toggles bookmark folder lists that are not wrapped in a bookmark', async () => {
        await open(() => ({ success: true, html: '<h3 class="g-bookmark-title">T</h3><ul class="g-folders"></ul>' }));
        click(dialog().querySelector('.g-bookmark-title'));
        expect(dialog().querySelector('.g-folders').hidden).toBe(true);
    });

    it('keeps the files area when a folder without files is loaded into a list-less area', async () => {
        await open((url, options) => (isSubfolderRequest(options)
            ? { success: true }
            : { success: true, html: '<ul class="g-folders"><li data-folder=\'{"pathname":"a/"}\'>a</li></ul><div class="g-files"><ul class="g-list-labels"></ul></div>' }));
        click(dialog().querySelector('[data-folder]'));
        await flush();
        expect(files().innerHTML).toBe('<ul class="g-list-labels"></ul>');
        drop(new File(['png'], 'x.png', { type: 'image/png' }));
        expect(FakeXHR.instances).toHaveLength(0);
    });

    it('does not refresh after a delete when no folder is active', async () => {
        const fetchMock = await open((url, options) => (options.method === 'DELETE' ? { success: true } : { success: true, html: pickerHTML }));
        dialog().querySelectorAll('.active[data-folder]').forEach((folder) => folder.classList.remove('active'));
        click(dialog().querySelector('[data-g-file-delete]'));
        await flush();
        await new Promise((resolve) => setTimeout(resolve, 230));
        expect(fetchMock.calls.map((call) => call.method)).toEqual(['POST', 'DELETE']);
    });

    it('does not log aborted animations', async () => {
        await open();
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const original = Element.prototype.animate;
        Element.prototype.animate = function animate() {
            return { finished: Promise.reject(Object.assign(new Error('aborted'), { name: 'AbortError' })), cancel: vi.fn() };
        };
        try {
            click(dialog().querySelector('[data-files-mode="list"]'));
            await flush();
        } finally {
            Element.prototype.animate = original;
        }
        expect(warn).not.toHaveBeenCalled();
        expect(files().className).toBe('g-files col g-filemode-list');
    });
});
