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
    const image = q('[data-preview-image]');
    const none = q('[data-preview-none]');
    const meta = q('[data-preview-meta]');
    let opener = null;

    function openPreview(btn) {
        const d = btn.dataset;
        opener = btn;

        badge.textContent = d.badge;
        badge.className = 'file-badge ' + d.color;
        title.textContent = d.title;
        path.textContent = d.path;
        meta.textContent = d.meta;
        download.href = d.downloadUrl;

        frame.hidden = d.kind !== 'pdf';
        image.hidden = d.kind !== 'image';
        none.hidden = d.kind === 'pdf' || d.kind === 'image';

        if (d.kind === 'pdf') {
            frame.title = 'Preview of ' + d.title;
            frame.src = d.viewUrl;
        } else if (d.kind === 'image') {
            image.alt = d.title;
            image.src = d.viewUrl;
        }

        modal.showModal();
    }

    function resetPreview() {
        frame.removeAttribute('src');
        image.removeAttribute('src');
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

/* "Share your notes" form: open/close, school-email check, chosen file name, no double submit. */
(function () {
    'use strict';

    const dialog = document.getElementById('libShare');
    if (!dialog) return;

    const form = dialog.querySelector('form');
    const email = dialog.querySelector('[data-domain]');
    const fileInput = dialog.querySelector('[data-share-file]');
    const fileName = dialog.querySelector('[data-share-file-name]');
    const submit = dialog.querySelector('[data-share-submit]');
    let opener = null;

    function open(btn) {
        opener = btn || null;
        // Close the phone sidebar if the button was inside it
        const side = document.getElementById('libSide');
        if (side && side.classList.contains('open')) document.querySelector('.lib-menu-btn').click();
        dialog.showModal();
        const first = dialog.querySelector('input:not([type="hidden"]):not([tabindex="-1"])');
        if (first && !first.value) first.focus();
    }

    document.querySelectorAll('[data-share-open]').forEach((btn) => {
        btn.addEventListener('click', () => open(btn));
    });
    dialog.querySelectorAll('[data-share-close]').forEach((btn) => {
        btn.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { if (opener) opener.focus(); });

    // Opened from the landing page (?share=1) or after an error: show it straight away
    if (dialog.hasAttribute('data-autoopen')) open(null);

    // Only school G Suite addresses (any letter case)
    const domain = (email.dataset.domain || '').toLowerCase();
    function checkEmail() {
        const v = email.value.trim().toLowerCase();
        email.setCustomValidity(v === '' || v.endsWith(domain) ? '' : 'Use your school G Suite email ending in ' + domain);
    }
    email.addEventListener('input', checkEmail);
    checkEmail();

    fileInput.addEventListener('change', () => {
        const f = fileInput.files[0];
        fileName.textContent = f ? f.name : 'Choose a file';
        const title = dialog.querySelector('#shareTitle');
        if (f && title && !title.value) title.value = f.name.replace(/\.[^.]+$/, '');
    });

    form.addEventListener('submit', () => {
        submit.disabled = true;
        submit.textContent = 'Sending…';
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
