/* NEXUS · Student library: sidebar (phones), account menu, sort, list/grid toggle, file preview. */
(function () {
    'use strict';

    // ---- Sidebar (slides in below 960px) -----------------------------------
    const side = document.getElementById('libSide');
    const menuBtn = document.querySelector('.lib-menu-btn');
    const scrim = document.querySelector('.lib-scrim');

    function setSide(open) {
        side.classList.toggle('open', open);
        scrim.hidden = !open;
        menuBtn.setAttribute('aria-expanded', String(open));
    }

    if (side && menuBtn && scrim) {
        menuBtn.addEventListener('click', () => setSide(!side.classList.contains('open')));
        scrim.addEventListener('click', () => setSide(false));
    }

    // ---- Account menu ----------------------------------------------------
    const avatar = document.querySelector('.lib-avatar');
    const userMenu = document.getElementById('libUserMenu');

    function setMenu(open) {
        userMenu.hidden = !open;
        avatar.setAttribute('aria-expanded', String(open));
    }

    if (avatar && userMenu) {
        avatar.addEventListener('click', (e) => {
            e.stopPropagation();
            setMenu(userMenu.hidden);
        });
        document.addEventListener('click', (e) => {
            if (!userMenu.hidden && !userMenu.contains(e.target)) setMenu(false);
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (userMenu && !userMenu.hidden) { setMenu(false); avatar.focus(); }
        if (side && side.classList.contains('open')) { setSide(false); menuBtn.focus(); }
    });

    // Disabled "Share your notes" links (no form URL set yet)
    document.querySelectorAll('a[aria-disabled="true"]').forEach((a) => {
        a.addEventListener('click', (e) => e.preventDefault());
    });

    // ---- Sort: apply as soon as it changes --------------------------------
    document.querySelectorAll('[data-autosubmit]').forEach((el) => {
        el.addEventListener('change', () => el.form.submit());
    });

    // ---- List / grid layout (remembered on this device) ------------------
    const files = document.querySelector('[data-files]');
    const layoutBtns = document.querySelectorAll('[data-layout]');
    const LAYOUT_KEY = 'nexus.library.layout';

    function setLayout(layout) {
        if (!files) return;
        files.classList.toggle('is-list', layout === 'list');
        files.classList.toggle('is-grid', layout === 'grid');
        layoutBtns.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.layout === layout)));
    }

    if (files) {
        let saved = 'list';
        try { saved = localStorage.getItem(LAYOUT_KEY) || 'list'; } catch (e) { /* storage blocked */ }
        setLayout(saved === 'grid' ? 'grid' : 'list');

        layoutBtns.forEach((b) => b.addEventListener('click', () => {
            setLayout(b.dataset.layout);
            try { localStorage.setItem(LAYOUT_KEY, b.dataset.layout); } catch (e) { /* storage blocked */ }
        }));
    }

    // ---- File preview pop-up ---------------------------------------------
    const modal = document.getElementById('libPreview');
    if (!modal) return;

    const q = (sel) => modal.querySelector(sel);
    const badge = q('[data-preview-badge]');
    const title = q('[data-preview-title]');
    const path = q('[data-preview-path]');
    const download = q('[data-preview-download]');
    const frame = q('[data-preview-frame]');
    const none = q('[data-preview-none]');
    const meta = q('[data-preview-meta]');
    const previewSide = q('[data-preview-side]');
    const reportBtn = q('[data-preview-report]');
    let opener = null;

    // "Report" in the header: opens the report dialog for the file on show (signed-in students only)
    if (reportBtn) {
        reportBtn.addEventListener('click', () => {
            if (opener && window.nexusOpenReport) {
                window.nexusOpenReport(opener.dataset.reportUrl, opener.dataset.title, reportBtn);
            }
        });
    }

    // Right-hand details: who shared it, when, where it lives, hearts / saves, the description.
    // textContent only: titles and descriptions are typed by people.
    function renderSide(json) {
        if (!previewSide) return;
        previewSide.replaceChildren();
        let info = null;
        try { info = json ? JSON.parse(json) : null; } catch (e) { info = null; }
        previewSide.hidden = !info;
        if (!info) return;

        const el = (tag, cls, text) => {
            const n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text !== undefined) n.textContent = text;
            return n;
        };

        const h = el('h3', 'lib-side-title', 'About this file');
        previewSide.append(h);

        const dl = el('dl', 'lib-preview-facts');
        (info.facts || []).forEach(([k, v]) => {
            if (v === '' || v === null || v === undefined) return;
            dl.append(el('dt', '', k), el('dd', '', String(v)));
        });
        previewSide.append(dl);

        if (info.description) {
            previewSide.append(el('h3', 'lib-side-title', 'Description'));
            previewSide.append(el('p', 'lib-preview-desc', info.description));
        }

        previewSide.append(el('p', 'lib-preview-credit', info.contributor
            ? 'Shared by a fellow student and checked by the Student Council.'
            : 'Added by the CICS Student Council.'));
    }

    function openPreview(btn) {
        const d = btn.dataset;
        opener = btn;

        badge.textContent = d.badge;
        badge.className = 'file-badge ' + d.color;
        title.textContent = d.title;
        path.textContent = d.path;
        meta.textContent = d.meta;
        download.href = d.downloadUrl;
        if (reportBtn) reportBtn.hidden = !d.reportUrl || !document.getElementById('libReport');
        renderSide(d.info);

        // Every previewable type (pictures too) loads the viewer page (data-view-url) in the frame:
        // it draws the uploader's SR code watermark on each page
        const inFrame = ['pdf', 'image', 'office', 'docx', 'pptx', 'text'].includes(d.kind);
        frame.hidden = !inFrame;
        none.hidden = inFrame;

        if (inFrame) {
            frame.title = 'Preview of ' + d.title;
            frame.src = d.viewUrl;
        }

        modal.showModal();
    }

    function resetPreview() {
        frame.removeAttribute('src');
        if (opener) opener.focus();
    }

    document.querySelectorAll('[data-preview]').forEach((btn) => {
        btn.addEventListener('click', () => openPreview(btn));
    });

    q('[data-preview-close]').addEventListener('click', () => modal.close());
    modal.addEventListener('close', resetPreview);
    // Click on the dimmed backdrop closes it
    modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.close();
    });
})();

/* "Share your notes" dialog: open/close. Signed in: the upload form (chosen file name, no double submit).
   Guests: "Create account" / "I have an account" links that bring them back to the form after signing in. */
(function () {
    'use strict';

    const dialog = document.getElementById('libShare');
    if (!dialog) return;

    const form = dialog.querySelector('form');
    const go = dialog.querySelector('[data-share-go]');
    let opener = null;

    function open(btn) {
        opener = btn || null;
        // Close the phone sidebar if the button was inside it
        const side = document.getElementById('libSide');
        if (side && side.classList.contains('open')) document.querySelector('.lib-menu-btn').click();
        dialog.showModal();
        if (go) go.focus();
    }

    document.querySelectorAll('[data-share-open]').forEach((btn) => {
        btn.addEventListener('click', () => open(btn));
    });
    dialog.querySelectorAll('[data-share-close]').forEach((btn) => {
        btn.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { if (opener) opener.focus(); });

    // Opened from the landing page (?share=1), after signing in, or after an error: show it straight away
    if (dialog.hasAttribute('data-autoopen')) open(null);

    if (!form) return;

    const fileInput = form.querySelector('[data-share-file]');
    const fileName = form.querySelector('[data-share-file-name]');
    const submit = form.querySelector('[data-share-submit]');

    fileInput.addEventListener('change', () => {
        const f = fileInput.files[0];
        fileName.textContent = f ? f.name : 'Choose a file';
        const title = form.querySelector('#shareTitle');
        if (f && title && !title.value) title.value = f.name.replace(/\.[^.]+$/, '');
    });

    form.addEventListener('submit', () => {
        submit.disabled = true;
        submit.textContent = 'Sending…';
    });
})();

/* Like + Save: sent in the background, the button updates in place.
   The CSRF token changes after every POST, so the new one is copied into every form on the page. */
(function () {
    'use strict';

    const forms = document.querySelectorAll('form[data-react]');
    if (!forms.length) return;

    function setToken(token) {
        if (!token) return;
        document.querySelectorAll('input[name="csrf_test_name"]').forEach((input) => { input.value = token; });
    }

    forms.forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = form.querySelector('button');
            if (btn.disabled) return;
            btn.disabled = true;

            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                if (res.status === 429) { // guest liking too fast: say so on the button, keep the page
                    const busy = await res.json().catch(() => ({}));
                    setToken(busy.csrf);
                    btn.title = busy.error || 'Too many likes at once. Wait a minute and try again.';
                    return;
                }
                if (res.redirected || !res.ok) { form.submit(); return; } // e.g. signed out meanwhile
                const data = await res.json();
                setToken(data.csrf);

                const kind = form.dataset.react;
                const icon = btn.querySelector('i');
                const title = (btn.getAttribute('aria-label') || '').replace(/^(Unlike|Like|Remove from saved|Save) /, '');
                btn.setAttribute('aria-pressed', String(data.on));
                icon.classList.toggle('fa-solid', data.on);
                icon.classList.toggle('fa-regular', !data.on);

                if (kind === 'like') {
                    btn.querySelector('[data-react-count]').textContent = data.likes;
                    btn.title = data.on ? 'Unlike' : 'Like';
                    btn.setAttribute('aria-label', btn.title + ' ' + title);
                } else {
                    btn.title = data.on ? 'Remove from saved' : 'Save';
                    btn.setAttribute('aria-label', btn.title + ' ' + title);
                }

                if (data.on) {
                    btn.classList.remove('is-popping');
                    void btn.offsetWidth; // restart the pop animation
                    btn.classList.add('is-popping');
                }
            } catch (err) {
                form.submit(); // network trouble: fall back to a normal post
            } finally {
                btn.disabled = false;
            }
        });
    });
})();

/* Category folders: open fully on click, then the section page circles in from the click point
   with its edge in the folder's colour
   (same reveal as the landing page → login; the student layout reads 'nexusWipe' on arrival). */
(function () {
    'use strict';

    const OPEN_MS = 380; // matches .cat-card.is-opening .cat-front in student.css
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-folder-open]').forEach((card) => {
        card.addEventListener('click', (e) => {
            // Let new-tab / new-window clicks behave normally
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            e.preventDefault();

            // Circle origin: the click point, or the card's centre for keyboard (Enter)
            const r = card.getBoundingClientRect();
            const x = e.clientX || r.left + r.width / 2;
            const y = e.clientY || r.top + r.height / 2;
            // The folder's colour goes along so the next page's circle edge matches it
            const color = getComputedStyle(card).getPropertyValue('--f').trim();
            try {
                sessionStorage.setItem('nexusWipe', JSON.stringify({ x: x / innerWidth, y: y / innerHeight, color }));
            } catch (err) { /* storage blocked: the page just appears normally */ }

            if (reduce) { window.location.href = card.href; return; }

            card.classList.add('is-opening');
            setTimeout(() => { window.location.href = card.href; }, OPEN_MS);
        });
    });

    // Coming back with the Back button: close the folder again
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) document.querySelectorAll('.cat-card.is-opening').forEach((c) => c.classList.remove('is-opening'));
    });

    // ---- Intro: hero stat numbers count up (only when the library intro plays) ----
    if (document.documentElement.classList.contains('lib-intro')) {
        document.querySelectorAll('.home-stat dd').forEach((dd, i) => {
            const text = dd.textContent.trim();
            if (!/^[\d,]+$/.test(text)) return; // e.g. "Free" stays as it is
            const target = parseInt(text.replace(/,/g, ''), 10);
            if (!target) return;

            const DELAY = 900 + i * 80, DURATION = 900;
            dd.textContent = '0';
            setTimeout(() => {
                const start = performance.now();
                const tick = (now) => {
                    const t = Math.min(1, (now - start) / DURATION);
                    const eased = 1 - Math.pow(1 - t, 3); // ease-out
                    dd.textContent = Math.round(target * eased).toLocaleString('en-US');
                    if (t < 1) requestAnimationFrame(tick);
                };
                requestAnimationFrame(tick);
            }, DELAY);
        });
    }
})();

/* Save (bookmark) as a guest: a warning that saving needs an account, with Sign in / Create account.
   Without JavaScript the bookmark is a plain link to the sign-in page. */
(function () {
    'use strict';

    const dialog = document.getElementById('libSaveSignin');
    if (!dialog) return;

    const titleEl = dialog.querySelector('[data-save-title]');
    const go = dialog.querySelector('[data-save-go]');
    let opener = null;

    document.querySelectorAll('[data-save-signin]').forEach((link) => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            opener = link;
            titleEl.textContent = link.dataset.title || 'this material';
            dialog.showModal();
            if (go) go.focus();
        });
    });

    dialog.querySelectorAll('[data-save-close]').forEach((btn) => btn.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { if (opener) opener.focus(); });
})();

/* My submissions: All / In review / Published / Returned tabs (filters the cards on the page). */
(function () {
    'use strict';

    const tabs = document.querySelector('[data-sub-tabs]');
    if (!tabs) return;

    const cards = document.querySelectorAll('[data-sub-state]');
    const empty = document.querySelector('[data-sub-empty]');

    tabs.querySelectorAll('[data-sub-filter]').forEach((tab) => {
        tab.addEventListener('click', () => {
            const filter = tab.dataset.subFilter;
            tabs.querySelectorAll('[data-sub-filter]').forEach((t) => {
                t.classList.toggle('is-active', t === tab);
                t.setAttribute('aria-pressed', String(t === tab));
            });

            let shown = 0;
            cards.forEach((card) => {
                const show = filter === 'all' || card.dataset.subState === filter;
                card.hidden = !show;
                if (show) shown++;
            });
            if (empty) empty.hidden = shown > 0;
        });
    });
})();

/* Change password: account menu → dialog (reopens by itself after a mistake). */
(function () {
    'use strict';

    const dialog = document.getElementById('libPassword');
    if (!dialog) return;

    const opener = document.querySelector('[data-password-open]');

    function open() {
        const menu = document.getElementById('libUserMenu');
        if (menu && !menu.hidden) {
            menu.hidden = true;
            document.querySelector('.lib-avatar')?.setAttribute('aria-expanded', 'false');
        }
        if (!dialog.open) dialog.showModal();
        dialog.querySelector('#libPwCurrent')?.focus();
    }

    opener?.addEventListener('click', open);
    dialog.querySelectorAll('[data-password-close]').forEach((btn) => btn.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { if (opener && opener.isConnected) document.querySelector('.lib-avatar')?.focus(); });

    dialog.querySelector('[data-password-show]')?.addEventListener('change', (e) => {
        dialog.querySelectorAll('input[name$="password"]').forEach((i) => { i.type = e.target.checked ? 'text' : 'password'; });
    });

    if (dialog.hasAttribute('data-autoopen')) open();
})();

/* Report a problem with a file: flag buttons (next to Like / Save) and the preview's Report button
   open #libReport. Sent in the background; the dialog then says thanks.
   Without JavaScript the flag does nothing (the dialog needs a script to know which file). */
(function () {
    'use strict';

    const dialog = document.getElementById('libReport');
    if (!dialog) return;

    const form = dialog.querySelector('[data-report-form]');
    const titleEl = dialog.querySelector('[data-report-title]');
    const fields = dialog.querySelector('[data-report-fields]');
    const done = dialog.querySelector('[data-report-done]');
    const message = dialog.querySelector('[data-report-message]');
    const error = dialog.querySelector('[data-report-error]');
    const submit = dialog.querySelector('[data-report-submit]');
    const cancel = dialog.querySelector('[data-report-cancel]');
    const details = dialog.querySelector('textarea[name="details"]');
    const optional = dialog.querySelector('[data-report-optional]');
    let opener = null;

    function setToken(token) {
        if (!token) return;
        document.querySelectorAll('input[name="csrf_test_name"]').forEach((input) => { input.value = token; });
    }

    function showError(text) {
        error.textContent = text;
        error.hidden = !text;
    }

    function open(url, title, from) {
        if (!url) return;
        opener = from || null;
        form.reset();
        form.action = url;
        titleEl.textContent = title || 'this file';
        fields.hidden = false;
        done.hidden = true;
        submit.hidden = false;
        submit.disabled = false;
        submit.textContent = 'Send report';
        cancel.textContent = 'Cancel';
        optional.hidden = false;
        details.required = false;
        showError('');
        dialog.showModal();
        const first = dialog.querySelector('input[name="reason"]');
        if (first) first.focus();
    }
    window.nexusOpenReport = open;

    document.querySelectorAll('[data-report]').forEach((btn) => {
        btn.addEventListener('click', () => open(btn.dataset.reportUrl, btn.dataset.title, btn));
    });

    // "Something else" needs a few words
    form.addEventListener('change', (e) => {
        if (e.target.name !== 'reason') return;
        const other = e.target.value === 'other';
        details.required = other;
        optional.hidden = other;
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (submit.disabled) return;
        submit.disabled = true;
        submit.textContent = 'Sending…';
        showError('');

        try {
            const res = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (res.redirected) { form.submit(); return; } // e.g. signed out meanwhile: the server sends them to sign in
            const data = await res.json().catch(() => ({}));
            setToken(data.csrf);

            if (!res.ok) {
                showError(data.error || 'Your report was not sent. Please try again.');
                return;
            }

            message.textContent = data.message || 'Thanks for the report.';
            fields.hidden = true;
            done.hidden = false;
            submit.hidden = true;
            cancel.textContent = 'Close';
            cancel.focus();
        } catch (err) {
            showError('Your report was not sent (no connection?). Please try again.');
        } finally {
            submit.disabled = false;
            submit.textContent = 'Send report';
        }
    });

    dialog.querySelectorAll('[data-report-close]').forEach((btn) => btn.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { if (opener) opener.focus(); });
})();
