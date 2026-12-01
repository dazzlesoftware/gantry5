import { afterEach, describe, expect, it } from 'vitest';
import translate from '@admin/utils/translate.js';

describe('utils/translate', () => {
    afterEach(() => {
        delete window.GenesisTranslate;
        delete window.GenesisT;
    });

    it('returns the key when no translator is registered', () => {
        expect(translate('GENESIS_PLATFORM_JS_LOADING')).toBe('GENESIS_PLATFORM_JS_LOADING');
    });

    it('uses GenesisTranslate and replaces every %s placeholder', () => {
        window.GenesisTranslate = (key) => ({ GREETING: 'Settings of %s applied to %s' })[key];
        expect(translate('GREETING', 'Logo')).toBe('Settings of Logo applied to Logo');
    });

    it('falls back to the legacy GenesisT translator', () => {
        window.GenesisT = (key) => `t:${key} %s`;
        expect(translate('KEY')).toBe('t:KEY ');
    });

    it('prefers GenesisTranslate over GenesisT and stringifies the result', () => {
        window.GenesisTranslate = () => 42;
        window.GenesisT = () => 'legacy';
        expect(translate('ANY')).toBe('42');
    });
});
