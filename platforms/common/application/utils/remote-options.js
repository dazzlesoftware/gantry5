import __module0 from './get-ajax-url.js';
import __module1 from './get-ajax-suffix.js';

'use strict';

// Asynchronous option loading for selectize fields.
//
// A field opts in with `remote` in its data-selectize options:
//   { "remote": { "view": "content/search", "params": { "taxonomy": "category" },
//                 "source": "<name of the field holding the content source>" } }
// Options are searched as the user types, and the titles of already selected
// values are resolved once on initialization.

const { global: getAjaxURL, parse: parseAjaxURI } = __module0;
const getAjaxSuffix = __module1;

const findSourceValue = (input, remote) => {
    if (!remote.source) { return ''; }

    const form = input.closest('form') || document;
    const field = Array.from(form.querySelectorAll('[name]')).find((element) => element.getAttribute('name') === remote.source);

    return field ? String(field.value || '') : '';
};

const buildURL = (input, remote, params) => {
    const url = new URL(parseAjaxURI(getAjaxURL(remote.view) + getAjaxSuffix()), window.location.href);
    const source = findSourceValue(input, remote);

    Object.entries(Object.assign({}, remote.params || {}, params)).forEach(([key, value]) => {
        url.searchParams.set(key, value);
    });
    if (source) { url.searchParams.set('source', source); }

    return url.toString();
};

const fetchOptions = async (input, remote, params) => {
    const response = await fetch(buildURL(input, remote, params), {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    });

    if (!response.ok) { throw new Error(`Remote options request failed with status ${response.status}`); }

    const json = await response.json();
    const body = json && json.data && !json.items ? (Array.isArray(json.data) ? json.data[0] : json.data) : json;

    return (body && body.items) || [];
};

// Returns a selectize `load` callback.
const remoteLoader = (input, remote) => function(query, callback) {
    if (!query || query.length < (remote.minLength || 2)) { return callback(); }

    fetchOptions(input, remote, { q: query })
        .then((items) => callback(items))
        .catch((error) => {
            // Keep the field usable (no results) but say why the search failed.
            console.warn('Genesis: searching options failed.', error);
            callback();
        });
};

// Replaces the raw ids of selected values with their titles.
const resolveSelected = (input, remote, instance) => {
    const ids = String(input.value || '').split(',').map((id) => id.trim()).filter(Boolean);
    if (!ids.length || !instance) { return; }

    fetchOptions(input, remote, { ids: ids.join(',') })
        .then((items) => {
            // Registered options live in `Options`; `options` holds the settings.
            const registered = instance.Options || instance.options;
            items.forEach((item) => {
                if (instance.updateOption && registered && registered[item.value]) {
                    instance.updateOption(item.value, item);
                } else if (instance.addOption) {
                    instance.addOption(item);
                }
            });
            if (instance.refreshItems) { instance.refreshItems(); }
        })
        .catch((error) => {
            // The selected values stay visible as ids; say why their titles are missing.
            console.warn('Genesis: loading the titles of selected options failed.', error);
        });
};

export default { remoteLoader, resolveSelected };
