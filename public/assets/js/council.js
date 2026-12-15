/* =========================================================
   NEXUS · Student Council (SC) side
   ========================================================= */
(function () {
    'use strict';

    /* ---------- Phone / tablet: slide-in sidebar ---------- */
    const sidebar = document.getElementById('scSidebar');
    const menuBtn = document.querySelector('.sc-menu-btn');
    const scrim = document.querySelector('.sc-scrim');

    function setMenu(open) {
        sidebar.classList.toggle('open', open);
        scrim.hidden = !open;
        menuBtn.setAttribute('aria-expanded', String(open));
        menuBtn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    }

    if (sidebar && menuBtn && scrim) {
        menuBtn.addEventListener('click', () => setMenu(!sidebar.classList.contains('open')));
        scrim.addEventListener('click', () => setMenu(false));
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                setMenu(false);
                menuBtn.focus();
            }
        });
    }

    /* ---------- Filter bar: apply as soon as a dropdown changes ---------- */
    // (one listener for the whole document, so it keeps working after council-nav.js swaps the page;
    //  requestSubmit() fires "submit", which council-nav.js turns into a fetch instead of a reload)
    document.addEventListener('change', e => {
        const select = e.target.closest && e.target.closest('select[data-autosubmit]');
        if (select && select.form) select.form.requestSubmit();
    });

    /* ---------- File preview pop-up (partials/file_preview.php) ----------
       Any [data-file-preview] opens it. One listener for the whole document, so buttons added by
       a page swap work too. Ctrl / Shift / middle click on a link still opens a new tab. */
    /* ---------- Change password (sidebar button → #pwModal, which lives in the swapped #scModals) ---------- */
    const pwDialog = () => document.getElementById('pwModal');
    function openPassword() {
        const d = pwDialog();
        if (!d || d.open) return;
        const back = d.querySelector('[data-pw-back]');
        if (back) back.value = location.href; // come back to this page afterwards
        // Close the phone menu first
        const sidebar = document.getElementById('scSidebar');
        if (sidebar && sidebar.classList.contains('open')) document.querySelector('.sc-menu-btn')?.click();
        d.showModal();
        d.querySelector('#pwCurrent')?.focus();
    }
    document.addEventListener('click', e => {
        if (e.target.closest('[data-pw-open]')) { e.preventDefault(); openPassword(); return; }
        const d = pwDialog();
        if (!d || !d.open) return;
        if (e.target.closest('[data-pw-close]') || e.target === d) d.close();
    });
    document.addEventListener('change', e => {
        if (!e.target.matches('[data-pw-show]')) return;
        pwDialog()?.querySelectorAll('input[name$="password"]').forEach(i => { i.type = e.target.checked ? 'text' : 'password'; });
    });
    // After a mistake the page comes back with the dialog marked to reopen
    const reopenPassword = () => { if (pwDialog()?.hasAttribute('data-autoopen')) openPassword(); };
    reopenPassword();
    document.addEventListener('sc:page', reopenPassword);

    /* Side panel of the "View file" pop-up: who shared the file, its facts, their note, the review so far.
       Built with textContent only (names, notes and remarks are typed by people). */
    function renderSide(side, json) {
        if (!side) return;
        side.replaceChildren();
        let d = null;
        try { d = json ? JSON.parse(json) : null; } catch (e) { d = null; }
        side.hidden = !d;
        if (!d) return;

        const el = (tag, cls, text) => {
            const n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text !== undefined && text !== null) n.textContent = text;
            return n;
        };
        const section = (title, icon) => {
            const s = el('section', 'fp-side-sec');
            const h = el('h3');
            const i = el('i', 'fa-solid ' + icon);
            i.setAttribute('aria-hidden', 'true');
            h.append(i, ' ' + title);
            s.append(h);
            side.append(s);
            return s;
        };
        const list = (pairs) => {
            const dl = el('dl', 'fp-facts');
            pairs.filter(p => p[1] !== '' && p[1] !== null && p[1] !== undefined).forEach(([k, v]) => {
                dl.append(el('dt', '', k), el('dd', '', String(v)));
            });
            return dl;
        };

        const p = d.person;
        if (p) {
            const s = section('Shared by', 'fa-user');
            const card = el('div', 'fp-person');
            card.append(el('span', 'fp-avatar', p.initials || '?'));
            const who = el('div', 'fp-person-text');
            who.append(el('strong', '', p.name), el('span', '', p.email));
            card.append(who);
            s.append(card);
            if (p.status && p.status !== 'active') s.append(el('p', 'fp-flag', 'Account ' + p.status));
            s.append(list([
                ['SR code', p.srCode],
                ['Role', p.roles],
                ['Joined', p.joined],
            ]));
            const counts = el('div', 'fp-counts');
            [['Shared', p.shared], ['Published', p.published], ['Returned', p.returned]].forEach(([k, v]) => {
                const c = el('div', 'fp-count');
                c.append(el('strong', '', String(v ?? 0)), el('span', '', k));
                counts.append(c);
            });
            s.append(counts);
        }

        if (Array.isArray(d.facts) && d.facts.length) {
            section('File', 'fa-file-lines').append(list(d.facts));
        }

        if (d.description || d.note) {
            const s = section('About this file', 'fa-message');
            if (d.description) s.append(el('p', 'fp-text', d.description));
            if (d.note) {
                const q = el('blockquote', 'fp-note');
                q.append(el('span', 'fp-note-label', 'Note to the reviewers'), el('p', '', d.note));
                s.append(q);
            }
        }

        const s = section('Review so far', 'fa-route');
        if (Array.isArray(d.history) && d.history.length) {
            const ol = el('ol', 'fp-history');
            d.history.forEach(h => {
                const li = el('li', h.decision === 'Approved' ? 'is-ok' : 'is-back');
                li.append(el('strong', '', h.stage + ' · ' + h.decision));
                li.append(el('span', '', h.by + (h.at ? ' · ' + h.at : '')));
                if (h.remarks) li.append(el('p', '', h.remarks));
                ol.append(li);
            });
            s.append(ol);
        } else {
            s.append(el('p', 'fp-text fp-muted', 'No decisions yet: this is the first review.'));
        }
    }

    const fp = document.getElementById('filePreview');
    if (fp) {
        const part = name => fp.querySelector('[data-fp="' + name + '"]');
        const frame = part('frame');
        const loadingBox = part('loading');
        let opener = null;

        const embedUrl = url => url + (url.includes('?') ? '&' : '?') + 'embed=1';

        document.addEventListener('click', e => {
            const btn = e.target.closest('[data-file-preview]');
            if (!btn || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
            const d = btn.dataset;
            if (!d.url) return;
            e.preventDefault();
            opener = btn;

            part('title').textContent = d.title || 'File';
            part('path').textContent = d.path || '';
            part('meta').textContent = d.meta || '';
            part('type').textContent = (d.type || 'File').toUpperCase();
            part('type').dataset.kind = d.kind || 'other';
            part('newtab').href = d.url;
            const dl = part('download');
            dl.hidden = !d.download;
            if (d.download) dl.href = d.download;

            renderSide(part('side'), d.details);

            loadingBox.hidden = false;
            frame.classList.remove('is-ready');
            frame.title = 'Preview of ' + (d.title || 'file');
            frame.src = embedUrl(d.url);

            if (!fp.open) fp.showModal();
        });

        frame.addEventListener('load', () => {
            if (!frame.getAttribute('src')) return;
            loadingBox.hidden = true;
            frame.classList.add('is-ready');
        });

        fp.querySelector('[data-fp-close]').addEventListener('click', () => fp.close());
        fp.addEventListener('click', e => { if (e.target === fp) fp.close(); }); // dimmed backdrop
        fp.addEventListener('close', () => {
            frame.removeAttribute('src'); // stop loading / free the viewer
            if (opener && document.contains(opener)) opener.focus();
            opener = null;
        });
        // A page swap (council-nav.js) closes it
        document.addEventListener('sc:leave', () => { if (fp.open) fp.close(); });
    }

    /* ---------- Submissions: tabs + detail panel (set up again after each page swap) ---------- */
    initSubmissions();
    document.addEventListener('sc:page', initSubmissions);

    function initSubmissions() {
        const dataEl = document.getElementById('subData');
        if (!dataEl) return;

        let details = {};
        try {
            details = JSON.parse(dataEl.textContent) || {};
        } catch (e) { /* leave empty */ }

        const rows = Array.from(document.querySelectorAll('.sub-row'));
        const tabs = Array.from(document.querySelectorAll('.sc-tab'));
        const filterEmpty = document.querySelector('.filter-empty');
        const panel = document.getElementById('subDetail');
        const emptyView = panel.querySelector('.detail-empty');
        const bodyView = panel.querySelector('.detail-body');
        const field = name => panel.querySelector('[data-d="' + name + '"]');

        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                const filter = tab.dataset.filter;

                tabs.forEach(t => {
                    const on = t === tab;
                    t.classList.toggle('active', on);
                    t.setAttribute('aria-selected', String(on));
                });

                let shown = 0;
                rows.forEach(row => {
                    const show = filter === 'all' || row.dataset.group === filter;
                    row.hidden = !show;
                    if (show) shown++;
                });

                if (filterEmpty) filterEmpty.hidden = shown > 0 || rows.length === 0;
            });
        });

        function showDetail(row) {
            const d = details[row.dataset.index];
            if (!d) return;

            rows.forEach(r => r.classList.toggle('selected', r === row));

            const step = field('step');
            step.textContent = d.stepLabel;
            step.className = 'pill ' + d.stepClass;

            ['title', 'student', 'submitted', 'repository', 'yearLevel'].forEach(key => {
                field(key).textContent = d[key] || '—';
            });

            const list = field('tracking');
            list.replaceChildren();
            (d.tracking || []).forEach(item => {
                const li = document.createElement('li');
                li.className = item.state || 'todo';

                const name = document.createElement('span');
                name.className = 'step-name';
                name.textContent = item.step;

                const note = document.createElement('span');
                note.className = 'step-note';
                note.textContent = item.note || '';

                li.append(name, note);
                list.append(li);
            });

            // View File: the preview pop-up; a Drive link opens in a new tab (Google can't be shown inside the page)
            const fileLink = field('fileUrl');
            const isLink = d.fileType === 'link';
            if (d.fileUrl) {
                fileLink.href = d.fileUrl;
                fileLink.removeAttribute('aria-disabled');
            } else {
                fileLink.removeAttribute('href');
                fileLink.setAttribute('aria-disabled', 'true');
            }
            fileLink.textContent = isLink ? 'Open link' : 'View File';
            if (isLink || !d.fileUrl) {
                fileLink.target = '_blank';
                fileLink.rel = 'noopener';
                fileLink.removeAttribute('data-file-preview');
            } else {
                fileLink.removeAttribute('target');
                Object.assign(fileLink.dataset, {
                    filePreview: '',
                    url: d.fileUrl,
                    download: d.downloadUrl || '',
                    title: d.title,
                    path: d.repository + ' · ' + d.yearLevel,
                    type: d.fileType || 'File',
                    kind: d.fileKind || 'other',
                    meta: 'Submitted by ' + d.student + ' · ' + d.submitted,
                });
            }

            emptyView.hidden = true;
            bodyView.hidden = false;
        }

        rows.forEach(row => {
            row.addEventListener('click', () => showDetail(row));
            row.addEventListener('keydown', e => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    showDetail(row);
                }
            });
        });

        // Open the first submission by default (matches the design)
        if (rows.length) showDetail(rows[0]);
    }
})();
