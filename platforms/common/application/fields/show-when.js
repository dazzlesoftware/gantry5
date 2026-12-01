'use strict';

// Conditional field display for blueprint fields with `show_when`:
//
//   show_when: {field: content.source, value: manual}
//   show_when: {field: content.source, not: manual, capability: categories}
//
// `capability` checks the provider description on the Content Source select
// (data-content-providers), so a particle only shows the filters supported
// by the selected content provider. Order By options the provider does not
// support are disabled.

const list = (value) => (value === undefined || value === null ? [] : [].concat(value).map(String));

const findField = (scope, name) => Array.from(scope.querySelectorAll('[name]')).find((element) => element.getAttribute('name') === name);

const scopeOf = (element) => element.closest('form') || element.closest('[data-g-particle-settings], .g5-content, .g-content') || document;

const providersOf = (source) => {
    if (!source || !source.hasAttribute('data-content-providers')) { return null; }
    if (!source.genesisProviders) {
        try {
            source.genesisProviders = JSON.parse(source.getAttribute('data-content-providers')) || {};
        } catch (error) {
            source.genesisProviders = {};
        }
    }
    return source.genesisProviders;
};

const isVisible = (rule, source) => {
    const value = String(source.value || '');

    if (rule.value !== undefined && !list(rule.value).includes(value)) { return false; }
    if (rule.not !== undefined && list(rule.not).includes(value)) { return false; }

    if (rule.capability !== undefined) {
        const providers = providersOf(source);
        const provider = providers && providers[value];
        const capabilities = (provider && provider.capabilities) || [];
        if (!list(rule.capability).every((capability) => capabilities.includes(capability))) { return false; }
    }

    return true;
};

const updateOrdering = (scope) => {
    scope.querySelectorAll('select[data-content-ordering]').forEach((select) => {
        const source = findField(scopeOf(select), select.getAttribute('data-content-ordering'));
        const providers = providersOf(source);
        const provider = providers && source ? providers[source.value] : null;
        if (!provider || !provider.orderings) { return; }

        const supported = Object.keys(provider.orderings);
        Array.from(select.options).forEach((option) => {
            option.disabled = !supported.includes(option.value);
            option.hidden = option.disabled;
        });
        if (select.selectedOptions[0] && select.selectedOptions[0].disabled && supported.length) {
            select.value = supported[0];
        }
    });
};

const update = (scope = document) => {
    scope.querySelectorAll('[data-show-when]').forEach((wrapper) => {
        let rule;
        try {
            rule = JSON.parse(wrapper.getAttribute('data-show-when'));
        } catch (error) {
            return;
        }

        const source = rule && rule.field ? findField(scopeOf(wrapper), rule.field) : null;
        // Without the controlling field (e.g. it is not overridden here) keep the field visible.
        const visible = !source || isVisible(rule, source);

        wrapper.hidden = !visible;
        wrapper.style.display = visible ? '' : 'none';
    });

    updateOrdering(scope);
};

document.addEventListener('change', (event) => {
    const target = event.target;
    if (target instanceof Element && target.hasAttribute('name')) {
        update(scopeOf(target));
    }
});

// Particle settings are loaded into modals and the layout manager on demand.
const observer = new MutationObserver((mutations) => {
    if (mutations.some((mutation) => Array.from(mutation.addedNodes).some((node) => node instanceof Element && (node.matches('[data-show-when]') || node.querySelector('[data-show-when]'))))) {
        update();
    }
});

const start = () => {
    update();
    observer.observe(document.body, { childList: true, subtree: true });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}

export default { update };
