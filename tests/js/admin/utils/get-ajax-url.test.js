import { describe, expect, it } from 'vitest';
import getAjaxURL from '@admin/utils/get-ajax-url.js';
import getAjaxSuffix from '@admin/utils/get-ajax-suffix.js';

describe('utils/get-ajax-suffix', () => {
    it('returns the platform suffix or an empty string', () => {
        expect(getAjaxSuffix()).toBe('');
        window.GENESIS_AJAX_SUFFIX = '.json';
        expect(getAjaxSuffix()).toBe('.json');
        delete window.GENESIS_AJAX_SUFFIX;
        expect(getAjaxSuffix()).toBe('');
    });
});

describe('utils/get-ajax-url', () => {
    it('replaces %ajax% in the global template and decodes HTML entities', () => {
        expect(getAjaxURL.global('filepicker'))
            .toBe('/administrator/index.php?option=com_genesis&view=filepicker&format=json');
    });

    it('replaces every occurrence and supports a custom placeholder', () => {
        window.GENESIS_AJAX_URL = '/a/%ajax%/b/%ajax%?x=%v%';
        expect(getAjaxURL.global('icons')).toBe('/a/icons/b/icons?x=%v%');
        expect(getAjaxURL.global('7', '%v%')).toBe('/a/%ajax%/b/%ajax%?x=7');
    });

    it('builds configuration URLs from the outline template', () => {
        expect(getAjaxURL.config('default/layout/particle/logo-1234'))
            .toBe('/administrator/index.php?option=com_genesis&view=configurations/default/default/layout/particle/logo-1234&format=json');
    });

    it('returns an empty string when the template is missing', () => {
        delete window.GENESIS_AJAX_URL;
        expect(getAjaxURL.global('x')).toBe('');
    });

    it('rewrites themes.php to admin-ajax.php on WordPress', () => {
        window.GENESIS_PLATFORM = 'wordpress';
        expect(getAjaxURL.parse('/wp-admin/themes.php?page=layout&view=x'))
            .toBe('/wp-admin/admin-ajax.php?page=layout&view=x');
        expect(getAjaxURL.parse('/wp-admin/THEMES.PHP')).toBe('/wp-admin/admin-ajax.php');
    });

    it('moves the Grav suffix before the query string and strips it from the nonce', () => {
        window.GENESIS_PLATFORM = 'grav';
        window.GENESIS_AJAX_SUFFIX = '.json';
        expect(getAjaxURL.parse('/admin/genesis?view=icons&nonce=abc123.json'))
            .toBe('/admin/genesis.json?view=icons&nonce=abc123');
    });

    it('leaves Grav URLs alone when they do not end with the suffix', () => {
        window.GENESIS_PLATFORM = 'grav';
        window.GENESIS_AJAX_SUFFIX = '.json';
        expect(getAjaxURL.parse('/admin/genesis?view=icons')).toBe('/admin/genesis?view=icons');
        window.GENESIS_AJAX_SUFFIX = '';
        expect(getAjaxURL.parse('/admin/genesis?view=icons.json')).toBe('/admin/genesis?view=icons.json');
    });

    it('returns other platform URLs unchanged and tolerates empty input', () => {
        expect(getAjaxURL.parse('/administrator/index.php?view=x')).toBe('/administrator/index.php?view=x');
        expect(getAjaxURL.parse(null)).toBe('');
    });
});
