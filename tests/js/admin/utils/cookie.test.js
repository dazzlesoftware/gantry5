import { describe, expect, it, vi } from 'vitest';
import Cookie from '@admin/utils/cookie.js';

describe('utils/cookie', () => {
    it('writes JSON values for a year on the parent domain', () => {
        const writes = [];
        const setter = vi.spyOn(document, 'cookie', 'set').mockImplementation((value) => writes.push(value));
        vi.spyOn(window, 'location', 'get').mockReturnValue({ host: 'admin.example.com' });
        vi.spyOn(Date.prototype, 'getTime').mockReturnValue(0);

        Cookie.write('genesis-collapsed', { 'card-1': true });

        expect(setter).toHaveBeenCalledTimes(1);
        expect(writes[0]).toBe('genesis-collapsed={"card-1":true}; expires=Fri, 01 Jan 1971 00:00:00 GMT; domain=.example.com; path=/;');
    });

    it('uses the full host for IPv4 addresses', () => {
        const writes = [];
        vi.spyOn(document, 'cookie', 'set').mockImplementation((value) => writes.push(value));
        vi.spyOn(window, 'location', 'get').mockReturnValue({ host: '192.168.1.20' });

        Cookie.write('mode', 'list');

        expect(writes[0]).toContain('domain=.192.168.1.20;');
        expect(writes[0].startsWith('mode="list"; expires=')).toBe(true);
    });

    it('leaves the port out of the cookie domain (regression)', () => {
        const writes = [];
        vi.spyOn(document, 'cookie', 'set').mockImplementation((value) => writes.push(value));
        vi.spyOn(window, 'location', 'get').mockReturnValue({ host: 'admin.example.com:8080' });
        Cookie.write('mode', 'list');
        expect(writes[0]).toContain('; domain=.example.com; path=/;');

        vi.spyOn(window, 'location', 'get').mockReturnValue({ host: '192.168.1.20:8443' });
        Cookie.write('mode', 'list');
        expect(writes[1]).toContain('; domain=.192.168.1.20; path=/;');
    });

    it('reads and decodes JSON cookies, escaping regex characters in the name', () => {
        vi.spyOn(document, 'cookie', 'get').mockReturnValue('other=1; genesis_files_mode=%22grid%22; a.b=%7B%22x%22%3A1%7D');
        expect(Cookie.read('genesis_files_mode')).toBe('grid');
        expect(Cookie.read('a.b')).toEqual({ x: 1 });
        expect(Cookie.read('a*b')).toBeNull();
        expect(Cookie.read('missing')).toBeNull();
    });

    it('round-trips through the real jsdom cookie jar on localhost', () => {
        document.cookie = 'genesis-collapsed=' + encodeURIComponent(JSON.stringify({ c: false })) + '; path=/';
        expect(Cookie.read('genesis-collapsed')).toEqual({ c: false });
    });
});
