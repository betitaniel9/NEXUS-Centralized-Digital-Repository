/* =========================================================
   NEXUS · SC side: page changes without a full reload
   Links, filters, tabs and form posts (approve, upload, …) are fetched in the background;
   only the parts of the page that change are swapped in:
     [data-sc-region] (main content, dialogs, page scripts, flash message), sidebar nav, titles.
   Other scripts re-run their page setup on the 'sc:page' event.
   Anything unusual (another layout, a new script, an error, a download) falls back to a normal load.
   Opt out on a link or form with data-no-swap.
   ========================================================= */
(function () {
    'use strict';

    if (!window.fetch || !window.DOMParser || !history.pushState) return;

    const parser = new DOMParser();
    const bar = document.createElement('div');
    bar.className = 'sc-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.append(bar);

    // "Loading…" pill over the content (shows only when a load takes a moment, see council.css)
    const pill = document.createElement('div');
    pill.className = 'sc-loading-pill';
    pill.setAttribute('role', 'status');
    pill.innerHTML = '<span class="sc-loading-dot" aria-hidden="true"></span><span>Loading…</span>';
    document.body.append(pill);

    let busy = null; // AbortController of the request in flight
    let barTimer = 0;

    // After a swap: rows, cards and list items ease in one after another, so it is clear the content changed
    const ARRIVE = 'tbody > tr, .task-list > li, .line-list > li, .activity-list > li, .age-list > li, .pipe-list > li, .hbar-list > li, .fgrid > *, .action-row > *, .rail-list > li, .empty-state';
    function arrive() {
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const main = document.getElementById('scContent');
        if (!main) return;
        main.classList.remove('sc-arrive');
        void main.offsetWidth; // restart the animation
        main.classList.add('sc-arrive');
        let i = 0;
        main.querySelectorAll(ARRIVE).forEach(el => {
            if (el.offsetParent === null) return; // hidden (other tab, closed panel)
            el.style.setProperty('--sc-i', Math.min(i++, 14));
            el.classList.add('sc-in');
            el.addEventListener('animationend', () => el.classList.remove('sc-in'), { once: true });
        });
        setTimeout(() => main.classList.remove('sc-arrive'), 700);
    }

    const sameOrigin = url => url.origin === location.origin;
    const stripVersion = src => (src || '').split('?')[0];

    function loading(on) {
        clearTimeout(barTimer);
        document.documentElement.classList.toggle('sc-loading', on);
        document.getElementById('scContent')?.setAttribute('aria-busy', String(on));
        pill.classList.toggle('is-on', on);
        if (on) {
            bar.className = 'sc-progress is-on';
        } else {
            bar.className = 'sc-progress is-done';
            barTimer = setTimeout(() => { bar.className = 'sc-progress'; }, 300);
        }
    }

    // A <script> put in with innerHTML does not run: swap each one for a fresh copy (in place,
    // so document.currentScript and its neighbours are right for scripts that use them)
    function runScripts(root) {
        root.querySelectorAll('script').forEach(old => {
            if (old.type && old.type !== 'text/javascript' && old.type !== 'module') return; // JSON data blocks
            const s = document.createElement('script');
            [...old.attributes].forEach(a => s.setAttribute(a.name, a.value));
            s.textContent = old.textContent;
            old.replaceWith(s);
        });
    }

    // Stylesheets the new page needs that this one has not loaded yet (e.g. dialog styles)
    function addStyles(doc) {
        const have = new Set([...document.querySelectorAll('link[rel="stylesheet"]')].map(l => stripVersion(l.href)));
        const waits = [];
        doc.querySelectorAll('link[rel="stylesheet"]').forEach(l => {
            if (have.has(stripVersion(l.href))) return;
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = l.href;
            waits.push(new Promise(done => { link.onload = link.onerror = done; }));
            document.head.append(link);
        });
        return Promise.all(waits);
    }

    // The new page must use this layout and the same external scripts, or it needs a real load
    function canSwap(doc) {
        if (!doc.getElementById('scContent')) return false;
        const src = d => [...d.querySelectorAll('body > script[src]')].map(s => stripVersion(s.getAttribute('src'))).filter(Boolean).sort().join('|');
        return src(doc) === src(document);
    }

    async function swap(doc, url, opts) {
        await addStyles(doc);

        document.dispatchEvent(new CustomEvent('sc:leave')); // page scripts drop their page-wide listeners
        document.title = doc.title;
        document.querySelectorAll('[data-sc-region]').forEach(region => {
            const next = doc.getElementById(region.id);
            region.innerHTML = next ? next.innerHTML : '';
        });

        // Sidebar: active page + badges; topbar title
        const nav = document.querySelector('.sc-nav');
        const newNav = doc.querySelector('.sc-nav');
        if (nav && newNav) nav.innerHTML = newNav.innerHTML;
        const title = document.querySelector('.sc-topbar-title');
        const newTitle = doc.querySelector('.sc-topbar-title');
        if (title && newTitle) title.textContent = newTitle.textContent;

        // CSRF tokens change after every post: refresh the ones outside the swapped parts (Log out)
        const token = doc.querySelector('input[name="csrf_test_name"]');
        if (token) document.querySelectorAll('input[name="csrf_test_name"]').forEach(i => { i.value = token.value; });

        // Lists the old page moved to <body> (users page ⋮ menus)
        document.querySelectorAll('body > [data-row-menu-list]').forEach(el => el.remove());

        // Close the phone menu after picking a page
        const sidebar = document.getElementById('scSidebar');
        if (sidebar?.classList.contains('open')) document.querySelector('.sc-menu-btn')?.click();

        if (opts.push) history.pushState({ sc: true }, '', url);
        else if (opts.replace) history.replaceState({ sc: true }, '', url);

        document.querySelectorAll('[data-sc-region]').forEach(runScripts);
        document.dispatchEvent(new CustomEvent('sc:page', { detail: { soft: opts.samePage } }));
        arrive();

        if (opts.samePage) {
            // Filters / tabs on the same page: stay where you were, and keep focus on the same control
            window.scrollTo(0, opts.scrollY);
            if (opts.focusId) document.getElementById(opts.focusId)?.focus({ preventScroll: true });
        } else if (opts.scrollY != null) {
            window.scrollTo(0, opts.scrollY);
        } else {
            window.scrollTo(0, 0);
            document.getElementById('scContent')?.focus({ preventScroll: true });
        }
    }

    /**
     * Fetches url (GET, or a POST with body) and swaps it in. Falls back to a normal page load
     * whenever the answer can't be swapped.
     */
    async function go(url, { method = 'GET', body = null, push = true, scrollY = null, focusId = null } = {}) {
        busy?.abort();
        const ctrl = new AbortController();
        busy = ctrl;
        loading(true);
        document.documentElement.classList.toggle('sc-soft', new URL(url, location.href).pathname === location.pathname);

        try {
            const res = await fetch(url, {
                method,
                body,
                signal: ctrl.signal,
                credentials: 'same-origin',
                headers: { 'X-Sc-Nav': '1' },
            });
            const type = res.headers.get('Content-Type') || '';
            const finalUrl = new URL(res.url || url, location.href);

            if (!type.includes('text/html') || !sameOrigin(finalUrl)) {
                location.assign(finalUrl.href); // file, download, other site
                return;
            }

            const doc = parser.parseFromString(await res.text(), 'text/html');
            if (ctrl !== busy) return; // a newer click won
            if (!canSwap(doc)) {
                // Another layout (login page, student library, error page). After a post the server
                // already acted, so just show where it ended up.
                location.assign(finalUrl.href);
                return;
            }

            const samePage = finalUrl.pathname === location.pathname;
            await swap(doc, finalUrl.href, {
                push: push && finalUrl.href !== location.href,
                replace: !push || finalUrl.href === location.href,
                samePage: samePage && scrollY == null,
                scrollY: samePage && scrollY == null ? window.scrollY : scrollY,
                focusId,
            });
        } catch (err) {
            if (err.name === 'AbortError') return;
            // Network trouble or a script error: do it the normal way
            if (method === 'GET') location.assign(url);
            else location.reload();
        } finally {
            if (ctrl === busy) {
                busy = null;
                loading(false);
            }
        }
    }

    /* ---------- Links ---------- */
    document.addEventListener('click', e => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest('a[href]');
        if (!a || a.target && a.target !== '_self' || a.hasAttribute('download') || a.closest('[data-no-swap]')) return;
        if (a.getAttribute('aria-disabled') === 'true' || a.classList.contains('is-disabled')) return;

        const url = new URL(a.href, location.href);
        if (!sameOrigin(url) || /\/(council\/files|student|logout)(\/|$)/.test(url.pathname)) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return; // in-page anchor

        e.preventDefault();
        go(url.href, { focusId: a.id || null });
    });

    /* ---------- Forms (filters = GET, actions = POST) ---------- */
    document.addEventListener('submit', e => {
        if (e.defaultPrevented) return; // a page script stopped it (validation, confirm())
        const form = e.target;
        if (form.closest('[data-no-swap]') || (form.target && form.target !== '_self')) return;

        const action = new URL(form.getAttribute('action') || location.href, location.href);
        if (!sameOrigin(action) || /\/logout$/.test(action.pathname)) return; // Log out: real load

        const method = (form.getAttribute('method') || 'get').toLowerCase();
        const data = new FormData(form, e.submitter || undefined);
        e.preventDefault();

        // A dialog that sent the form closes right away; the page behind shows the result
        const dialog = form.closest('dialog');

        if (method === 'get') {
            action.search = new URLSearchParams([...data].filter(([, v]) => typeof v === 'string' && v !== '')).toString();
            go(action.href, { focusId: document.activeElement?.id || null }).finally(() => dialog?.open && dialog.close());
        } else {
            go(action.href, { method: 'POST', body: data, scrollY: window.scrollY }).finally(() => dialog?.open && dialog.close());
        }
    });

    /* ---------- Back / forward ---------- */
    history.replaceState({ sc: true }, '', location.href);
    window.addEventListener('popstate', e => {
        if (e.state && e.state.sc) go(location.href, { push: false });
    });
})();
