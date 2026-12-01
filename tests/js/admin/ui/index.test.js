import { describe, expect, it } from 'vitest';
import ui from '@admin/ui/index.js';
import modal from '@admin/ui/modal.js';
import toastr from '@admin/ui/toastr.js';
import Selectize from '@admin/ui/selectize.js';
import loadCollapsed from '@admin/ui/collapse.js';
import togglers from '@admin/ui/togglers.js';

describe('ui/index', () => {
    it('exposes the shared UI singletons used across the admin', () => {
        expect(ui.modal).toBe(modal);
        expect(ui.toastr).toBe(toastr);
        expect(ui.selectize).toBe(Selectize);
        expect(ui.collapse).toBe(loadCollapsed);
        expect(ui.togglers).toBe(togglers);
        expect(typeof ui.modal.open).toBe('function');
        expect(typeof ui.toastr.success).toBe('function');
    });
});
