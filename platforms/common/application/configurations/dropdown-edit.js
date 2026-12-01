import __module0 from '../utils/dom.js';
import __module1 from '../utils/request.js';
import __module2 from '../ui/index.js';
import __module3 from '../utils/get-ajax-suffix.js';
import __module4 from '../utils/get-ajax-url.js';
import __module5 from '../utils/history.js';

"use strict";

let dom = __module0,
    request = __module1,
    modal = __module2.modal,
    getAjaxSuffix = __module3,
    parseAjaxURI = __module4.parse,
    History = __module5;

let guid = function() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
    }
    return Date.now().toString(36) + Math.random().toString(36).slice(2);
};

let refreshWordpressLinks = function(title, value) {
    if (window.GENESIS_PLATFORM !== 'wordpress') { return; }

    let replacement = title.replace(/[^a-z\d_-\s]/i, '_').toLowerCase(),
        currentURI = History.getPageUrl(),
        parsedURI = new URL(currentURI, window.location.href),
        currentView = parsedURI.searchParams.get('view') || '';

    document.querySelectorAll('[href*="/' + CSS.escape(value) + '/"]').forEach(function(link) {
        link.href = link.href.replace('/' + value + '/', '/' + replacement + '/');
    });

    currentView = currentView.replace('/' + value + '/', '/' + replacement + '/');
    parsedURI.searchParams.set('view', currentView);
    History.replaceState({ uuid: guid(), doNothing: true }, document.title, parsedURI.toString());
};

dom.ready(function() {
    let body = document.body;

    dom.delegate(body, 'keydown', '.config-select-wrap [data-title-edit]', function(event, editButton) {
        if (event.keyCode !== 32 && event.keyCode !== 13) { return; }
        event.preventDefault();
        editButton.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    });

    dom.delegate(body, 'mousedown', '.config-select-wrap [data-title-edit]', function(event, editButton) {
        let wrapper = editButton.parentElement,
            selectized = wrapper && wrapper.querySelector('.g-selectize-control'),
            select = wrapper && wrapper.querySelector('select'),
            editable = wrapper && wrapper.querySelector('[data-title-editable]');

        if (!selectized || !select || !editable) { return; }

        if (!editable.gConfEditAttached) {
            editable.gConfEditAttached = true;
            editable.addEventListener('genesis:title-edit-end', function(titleEvent) {
                // An event without detail carries no new title: treat it as canceled
                // instead of renaming the outline to an empty title.
                let detail = titleEvent.detail || { canceled: true },
                    title = String(detail.title || '').trim(),
                    original = detail.original,
                    canceled = detail.canceled;

                let finish = function() {
                    selectized.style.display = 'inline-block';
                    editable.style.display = 'none';
                    editable.removeAttribute('contenteditable');
                };

                if (canceled || title === original) {
                    finish();
                    return;
                }

                editButton.classList.add('disabled', 'fa-spin-fast', 'fa-spinner');
                editButton.classList.remove('fa-pencil');

                let href = editable.getAttribute('data-g-config-href'),
                    value = select.value;

                request('post', parseAjaxURI(href + getAjaxSuffix()), { title: title }, function(error, response) {
                    let bodyResponse = response && response.body;
                    if (!bodyResponse || !bodyResponse.success) {
                        modal.open({
                            content: bodyResponse ? (bodyResponse.html || bodyResponse.message || bodyResponse) : (error ? error.message : 'Unable to rename outline.'),
                            afterOpen: function(container) {
                                container = modal.element(container);
                                if (bodyResponse && !bodyResponse.html && !bodyResponse.message && container) {
                                    container.style.width = '90%';
                                }
                            }
                        });
                        editable.setAttribute('data-title-editable', original);
                        editable.textContent = original;
                    } else {
                        let selectize = select.selectizeInstance,
                            data = selectize && selectize.Options[value];

                        if (selectize && data) {
                            data[selectize.options.labelField] = title;
                            selectize.updateOption(value, data);
                        }
                        refreshWordpressLinks(title, value);
                    }

                    finish();
                    editButton.classList.remove('disabled', 'fa-spin-fast', 'fa-spinner');
                    editButton.classList.add('fa-pencil');
                });
            });
        }

        editable.style.width = selectized.getBoundingClientRect().width + 'px';
        editable.style.display = 'inline-block';
        selectized.style.display = 'none';
    });
});

export default {};
