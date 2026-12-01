// Global test environment for the Genesis JavaScript unit tests.
//
// Only browser APIs that jsdom does not implement are filled in here. The
// modules under test are never mocked from this file.
import { afterEach, beforeEach, vi } from 'vitest';

// Admin pages always print these globals before the bundle runs
// (platforms/*/templates/partials/base.html.twig). ui/modal.js reads
// GENESIS_PLATFORM as a bare identifier, so it must exist on the window.
const adminGlobals = () => {
    window.GENESIS_PLATFORM = 'joomla';
    window.GENESIS_AJAX_URL = '/administrator/index.php?option=com_genesis&amp;view=%ajax%&amp;format=json';
    window.GENESIS_AJAX_CONF_URL = '/administrator/index.php?option=com_genesis&amp;view=configurations/default/%ajax%&amp;format=json';
    window.GENESIS_AJAX_SUFFIX = '';
};
adminGlobals();

// jsdom has no 2D canvas (it would need the native "canvas" package). The
// progress indicator (ui/progresser.js) only needs a drawing surface, so a
// recording context is enough to assert what was drawn.
const createContext2D = (canvas) => {
    const calls = [];
    const record = (name) => (...args) => { calls.push([name, ...args]); };
    return {
        canvas,
        calls,
        save: record('save'),
        restore: record('restore'),
        beginPath: record('beginPath'),
        arc: record('arc'),
        stroke: record('stroke'),
        clearRect: record('clearRect'),
        createLinearGradient: (...args) => {
            calls.push(['createLinearGradient', ...args]);
            const stops = [];
            return { stops, addColorStop: (offset, color) => stops.push([offset, color]) };
        },
        lineWidth: 1,
        lineCap: 'butt',
        strokeStyle: '#000'
    };
};
const contexts = new WeakMap();
HTMLCanvasElement.prototype.getContext = function getContext(type) {
    if (type !== '2d') return null;
    if (!contexts.has(this)) contexts.set(this, createContext2D(this));
    return contexts.get(this);
};

// Layout APIs jsdom leaves out.
if (!Element.prototype.scrollIntoView) Element.prototype.scrollIntoView = function scrollIntoView() {};
if (!document.elementFromPoint) document.elementFromPoint = () => null;

// matchMedia is used by the frontend menu, the "to top" button and the
// reduced-motion check in utils/dom-effects.js. Tests can flip `matches`
// with window.__setMediaMatches(true) and listeners are notified.
const mediaQueries = new Set();
let mediaMatches = false;
window.matchMedia = (query) => {
    const listeners = new Set();
    const mql = {
        media: query,
        get matches() { return mediaMatches; },
        onchange: null,
        addEventListener: (type, listener) => { if (type === 'change') listeners.add(listener); },
        removeEventListener: (type, listener) => { listeners.delete(listener); },
        addListener: (listener) => listeners.add(listener),
        removeListener: (listener) => listeners.delete(listener),
        dispatchEvent: () => true,
        _listeners: listeners
    };
    mediaQueries.add(mql);
    return mql;
};
window.__setMediaMatches = (value) => {
    mediaMatches = Boolean(value);
    mediaQueries.forEach((mql) => mql._listeners.forEach((listener) => listener({ matches: mediaMatches, media: mql.media })));
};

beforeEach(() => {
    adminGlobals();
    mediaMatches = false;
});

afterEach(() => {
    vi.useRealTimers();
});
