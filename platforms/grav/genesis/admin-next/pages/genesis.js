/**
 * Genesis page of Admin2 (Grav 2): opens the Genesis administration.
 *
 * Admin2 is an application of its own that talks to the Grav API with a token, so it cannot host the server
 * rendered Genesis administration. This page asks the API for a short-lived, single-use handoff ticket
 * (POST /api/v1/genesis/handoff, sent with Admin2's token) and posts it to the Genesis administration
 * ({admin route}/genesis/handoff), which opens a Genesis session for the same account and shows the administration.
 *
 * `?return=<address inside the Genesis administration>` opens that address instead of the default outline.
 * After a failed handoff (`?genesis_error=1`) the page does not try again by itself.
 */

const TAG = window.__GRAV_PAGE_TAG || 'grav-genesis--page';

class GenesisAdminPage extends HTMLElement {
    constructor() {
        super();
        this.attachShadow({ mode: 'open' });
        this._started = false;
    }

    connectedCallback() {
        const params = new URLSearchParams(window.location.search);
        this._return = params.get('return') || '';
        if (params.get('genesis_error')) {
            this._render('The Genesis administration could not be opened. Please try again.', true);
            return;
        }
        this._render('Opening the Genesis administration…', false);
        this._open();
    }

    async _open() {
        if (this._started) return;
        this._started = true;

        const server = window.__GRAV_API_SERVER_URL || '';
        const prefix = window.__GRAV_API_PREFIX || '/api/v1';
        const token = window.__GRAV_API_TOKEN || '';

        try {
            const response = await fetch(`${server}${prefix}/genesis/handoff`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(token ? { Authorization: `Bearer ${token}` } : {}),
                },
                body: '{}',
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok || !json.data || !json.data.action || !json.data.ticket) {
                const message = (json && (json.detail || json.message)) || `The Genesis administration could not be opened (${response.status}).`;
                this._render(message, true);
                this._started = false;
                return;
            }
            await this._settled();
            this._submit(json.data.action, json.data.ticket);
        } catch (error) {
            this._render('The Genesis administration could not be opened: the site did not answer.', true);
            this._started = false;
        }
    }

    /**
     * Lets Admin2 finish loading first: leaving while it still fetches its modules cancels those requests,
     * which some browsers (WebKit) report as errors.
     */
    async _settled() {
        if (document.readyState !== 'complete') {
            await new Promise((resolve) => window.addEventListener('load', resolve, { once: true }));
        }
        await new Promise((resolve) => setTimeout(resolve, 300));
    }

    /** A real form post: the browser leaves Admin2 for the Genesis administration. */
    _submit(action, ticket) {
        const form = document.createElement('form');
        form.method = 'post';
        form.action = action;
        form.hidden = true;
        for (const [name, value] of Object.entries({ ticket, return: this._return })) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        }
        document.body.appendChild(form);
        form.submit();
    }

    _render(message, failed) {
        const root = this.shadowRoot;
        root.innerHTML = '';

        const style = document.createElement('style');
        style.textContent = `
            :host { display: block; padding: 2rem 1rem; font: inherit; color: inherit; }
            .box { max-width: 36rem; margin: 0 auto; text-align: center; }
            h2 { font-size: 1.25rem; margin: 0 0 .75rem; }
            p { margin: 0 0 1rem; }
            button { font: inherit; padding: .5rem 1rem; border-radius: .375rem; border: 1px solid currentColor; background: transparent; color: inherit; cursor: pointer; }
        `;
        root.appendChild(style);

        const box = document.createElement('div');
        box.className = 'box';
        box.setAttribute('role', failed ? 'alert' : 'status');

        const title = document.createElement('h2');
        title.textContent = 'Genesis';
        const text = document.createElement('p');
        text.textContent = message;
        box.append(title, text);

        if (failed) {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.textContent = 'Open the Genesis administration';
            retry.addEventListener('click', () => {
                this._render('Opening the Genesis administration…', false);
                this._open();
            });
            box.appendChild(retry);
        }

        root.appendChild(box);
    }
}

if (!customElements.get(TAG)) {
    customElements.define(TAG, GenesisAdminPage);
}
