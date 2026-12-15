/* =========================================================
   NEXUS · Technical Committee workspace
   Dialogs (Review, My sections, Semester review) + review panel + file preview
   ========================================================= */
(function () {
    'use strict';

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    /* ---------------------------------------------------------
       Dialogs
       <dialog class="sc-modal" id="x">               the dialog
       [data-modal-open="x"] [data-payload='{...}']   opens it, filling values from the payload
       [data-modal-close]                             closes the dialog it is in
       [data-fill="key"]        → textContent
       [data-fill-value="key"]  → input/select value
       [data-fill-action="key"] → form action
       [data-fill-href="key"]   → link href (disabled when empty)
       [data-submit-form="formId"] → submits that form (used by confirm steps)
       --------------------------------------------------------- */
    let payload = {};

    function fill(dialog, data) {
        $$('form', dialog).forEach(f => f.reset());

        $$('[data-fill]', dialog).forEach(el => {
            el.textContent = data[el.dataset.fill] ?? '';
        });
        $$('[data-fill-value]', dialog).forEach(el => {
            el.value = data[el.dataset.fillValue] ?? '';
        });
        $$('[data-fill-action]', dialog).forEach(el => {
            if (data[el.dataset.fillAction]) el.action = data[el.dataset.fillAction];
        });
        $$('[data-fill-href]', dialog).forEach(el => {
            const href = data[el.dataset.fillHref];
            if (href) {
                el.href = href;
                el.removeAttribute('aria-disabled');
            } else {
                el.removeAttribute('href');
                el.setAttribute('aria-disabled', 'true');
            }
        });
    }

    function openModal(id, data) {
        const dialog = document.getElementById(id);
        if (!dialog) return null;

        if (data) {
            payload = data;
            fill(dialog, data);
        }

        if (!dialog.open) dialog.showModal();
        dialog.dispatchEvent(new CustomEvent('modal:open', { detail: payload }));
        return dialog;
    }

    function closeModal(dialog) {
        if (dialog && dialog.open) dialog.close();
    }

    document.addEventListener('click', e => {
        const opener = e.target.closest('[data-modal-open]');
        if (opener && !opener.disabled) {
            let data = null;
            if (opener.dataset.payload) {
                try { data = JSON.parse(opener.dataset.payload); } catch (err) { data = {}; }
            }
            openModal(opener.dataset.modalOpen, data);
            return;
        }

        const closer = e.target.closest('[data-modal-close]');
        if (closer) {
            closeModal(closer.closest('dialog'));
            return;
        }

        const submitter = e.target.closest('[data-submit-form]');
        if (submitter) {
            const form = document.getElementById(submitter.dataset.submitForm);
            if (form) {
                submitter.disabled = true;
                form.requestSubmit(); // already validated before the confirm step opened (fires "submit" for council-nav.js)
            }
        }
    });

    /* ---------------------------------------------------------
       Page setup: runs on load and again after council-nav.js swaps in a new page.
       Listeners on document made here use `signal`, so the previous page's ones are removed.
       --------------------------------------------------------- */
    let pageListeners = null;

    function initPage() {
        pageListeners?.abort();
        pageListeners = new AbortController();
        const signal = pageListeners.signal;

        // Click on the dimmed backdrop closes the dialog
        $$('dialog.sc-modal').forEach(dialog => {
            dialog.addEventListener('click', e => {
                if (e.target === dialog) closeModal(dialog);
            });
        });

        // Result pop-ups rendered by the server open by themselves
        $$('dialog[data-autoopen]').forEach(d => { if (!d.open) d.showModal(); });

        /* ---------------------------------------------------------
           Review page
           --------------------------------------------------------- */
        const reviewData = $('#reviewData');
        if (reviewData) {
            let data = { items: {}, checkCount: 0 };
            try { data = JSON.parse(reviewData.textContent) || data; } catch (e) { /* empty */ }

            const panel = $('#reviewPanel');
            const rows = $$('.queue-row');
            const checks = $$('.check-item', panel);
            const acceptBtn = $('[data-action="accept"]', panel);
            const allChecked = $('[data-r="allChecked"]', panel);
            let current = null;

            function updateChecks() {
                const done = checks.filter(c => c.checked).length;
                const complete = done === checks.length && checks.length > 0;
                acceptBtn.disabled = !complete;
                allChecked.hidden = !complete;
                $('[data-r="progress"]', panel).textContent = complete
                    ? 'All checks complete · Ready to accept'
                    : done + ' of ' + checks.length + ' checks complete';
            }

            function select(row) {
                current = data.items[row.dataset.index];
                if (!current) return;

                rows.forEach(r => r.classList.toggle('selected', r === row));
                ['title', 'student', 'submitted', 'daysWaiting', 'section', 'yearLevel', 'subject', 'fileType', 'fileSize'].forEach(k => {
                    const el = $('[data-r="' + k + '"]', panel);
                    if (el) el.textContent = current[k] || '—';
                });
                $('[data-r="daysWaiting"]', panel).classList.toggle('pill-soft-amber', !!current.late);
                $('[data-r="daysWaiting"]', panel).classList.toggle('pill-gray', !current.late);

                checks.forEach(c => { c.checked = false; });
                updateChecks();

                $('.detail-empty', panel).hidden = true;
                $('.detail-body', panel).hidden = false;
            }

            rows.forEach(row => {
                row.addEventListener('click', () => select(row));
                row.addEventListener('keydown', e => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        select(row);
                    }
                });
            });
            checks.forEach(c => c.addEventListener('change', updateChecks));

            panel.addEventListener('click', e => {
                const btn = e.target.closest('[data-action]');
                if (!btn || !current) return;
                const action = btn.dataset.action;
                if (action === 'preview') openModal('previewModal', current);
                if (action === 'return') openModal('returnModal', current);
                if (action === 'accept' && !btn.disabled) openModal('acceptModal', current);
            });

            if (rows.length) select(rows[0]);
        }

        /* ---------- File preview (PDF via pdf.js, images inline) ---------- */
        const preview = $('#previewModal');
        if (preview) {
            const PDFJS = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
            const WORKER = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
            const pv = name => $('[data-pv="' + name + '"]', preview);
            const stage = pv('stage');
            let pdf = null;
            let pageNo = 1;
            let zoom = 1;
            let mode = 'none';
            let loadToken = 0;
            let pdfjsReady = null;
            let mark = ''; // uploader's SR code, drawn faintly in the middle of each page

            // PDF page: the code is drawn onto the canvas itself
            function stampCanvas(canvas) {
                if (!mark) return;
                const ctx = canvas.getContext('2d');
                const w = canvas.width, h = canvas.height;
                ctx.save();
                ctx.setTransform(1, 0, 0, 1, 0, 0);
                ctx.translate(w / 2, h / 2);
                ctx.rotate(-Math.PI / 6);
                ctx.font = '700 ' + Math.round(Math.min(w, h) * 0.14) + 'px "Space Grotesk", system-ui, sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = 'rgba(12, 51, 71, 0.16)';
                ctx.fillText(mark, 0, 0);
                ctx.restore();
            }

            // Picture: sized from the figure each time it's drawn / zoomed
            function fitImageMark() {
                const fig = stage.querySelector('.viewer-figure');
                const m = fig && fig.querySelector('.viewer-mark');
                if (m) m.style.fontSize = Math.max(14, Math.min(fig.clientWidth, fig.clientHeight) * 0.14) + 'px';
            }

            function loadPdfJs() {
                if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
                pdfjsReady = pdfjsReady || new Promise((resolve, reject) => {
                    const s = document.createElement('script');
                    s.src = PDFJS;
                    s.onload = () => {
                        window.pdfjsLib.GlobalWorkerOptions.workerSrc = WORKER;
                        resolve(window.pdfjsLib);
                    };
                    s.onerror = reject;
                    document.head.append(s);
                });
                return pdfjsReady;
            }

            function message(text) {
                stage.replaceChildren();
                const p = document.createElement('p');
                p.className = 'viewer-msg';
                p.textContent = text;
                stage.append(p);
            }

            function setControls() {
                const pages = mode === 'pdf' ? pdf.numPages : (mode === 'image' ? 1 : 0);
                pv('page').textContent = pages ? pageNo : '—';
                pv('pages').textContent = pages || '—';
                pv('zoom').textContent = Math.round(zoom * 100) + '%';
                pv('prev').disabled = mode !== 'pdf' || pageNo <= 1;
                pv('next').disabled = mode !== 'pdf' || pageNo >= pages;
                pv('zoomIn').disabled = mode === 'none' || zoom >= 2;
                pv('zoomOut').disabled = mode === 'none' || zoom <= 0.5;
                pv('pageInfo').textContent = mode === 'pdf' ? ' · ' + pdf.numPages + (pdf.numPages === 1 ? ' page' : ' pages') : '';
            }

            async function renderPdfPage() {
                const page = await pdf.getPage(pageNo);
                const fit = (stage.clientWidth - 32) / page.getViewport({ scale: 1 }).width;
                const viewport = page.getViewport({ scale: Math.max(fit, 0.1) * zoom });
                const ratio = window.devicePixelRatio || 1;
                const canvas = document.createElement('canvas');
                canvas.width = viewport.width * ratio;
                canvas.height = viewport.height * ratio;
                canvas.style.width = viewport.width + 'px';
                canvas.style.height = viewport.height + 'px';
                canvas.className = 'viewer-page-img';
                await page.render({
                    canvasContext: canvas.getContext('2d'),
                    viewport,
                    transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : null,
                }).promise;
                stampCanvas(canvas);
                stage.replaceChildren(canvas);
                setControls();
            }

            function renderImage() {
                const fig = stage.querySelector('.viewer-figure');
                if (fig) fig.style.width = (zoom * 100) + '%';
                fitImageMark();
                setControls();
            }

            function rerender() {
                if (mode === 'pdf') renderPdfPage();
                if (mode === 'image') renderImage();
            }

            preview.addEventListener('modal:open', async e => {
                const item = e.detail || {};
                const token = ++loadToken;
                pdf = null;
                pageNo = 1;
                zoom = 1;
                mode = 'none';
                mark = typeof item.watermark === 'string' ? item.watermark : '';
                setControls();

                const url = item.fileUrl;
                const type = (item.fileType || '').toLowerCase();

                if (!url) {
                    message('No file is attached to this submission.');
                    return;
                }

                if (['png', 'jpg', 'jpeg', 'gif', 'webp'].includes(type)) {
                    const img = document.createElement('img');
                    img.src = url;
                    img.alt = 'Preview of ' + (item.title || 'file');
                    img.addEventListener('load', fitImageMark);
                    const fig = document.createElement('div');
                    fig.className = 'viewer-figure';
                    fig.append(img);
                    if (mark) {
                        const m = document.createElement('div');
                        m.className = 'viewer-mark';
                        m.setAttribute('aria-hidden', 'true');
                        const span = document.createElement('span');
                        span.textContent = mark;
                        m.append(span);
                        fig.append(m);
                    }
                    stage.replaceChildren(fig);
                    mode = 'image';
                    renderImage();
                    return;
                }

                // Word / PowerPoint / Excel / text: the viewer page draws them (inside a frame)
                if (type !== 'pdf' && type !== 'link' && item.previewUrl) {
                    const frame = document.createElement('iframe');
                    frame.src = item.previewUrl + (item.previewUrl.includes('?') ? '&' : '?') + 'embed=1';
                    frame.title = 'Preview of ' + (item.title || 'file');
                    frame.className = 'viewer-frame';
                    stage.replaceChildren(frame);
                    return;
                }

                if (type !== 'pdf') {
                    message('Preview is not available for ' + (item.fileType || 'this file type') + '. Download the file to check it.');
                    return;
                }

                message('Loading preview…');
                try {
                    const lib = await loadPdfJs();
                    const doc = await lib.getDocument(url).promise;
                    if (token !== loadToken) return; // another file was opened meanwhile
                    pdf = doc;
                    mode = 'pdf';
                    await renderPdfPage();
                } catch (err) {
                    if (token === loadToken) message('The file could not be loaded. Try downloading it instead.');
                }
            });

            pv('prev').addEventListener('click', () => { if (pageNo > 1) { pageNo--; rerender(); } });
            pv('next').addEventListener('click', () => { if (pdf && pageNo < pdf.numPages) { pageNo++; rerender(); } });
            pv('zoomIn').addEventListener('click', () => { zoom = Math.min(2, zoom + 0.25); rerender(); });
            pv('zoomOut').addEventListener('click', () => { zoom = Math.max(0.5, zoom - 0.25); rerender(); });
        }

        /* ---------------------------------------------------------
           My sections
           --------------------------------------------------------- */
        const formatSize = bytes => {
            const units = ['B', 'KB', 'MB', 'GB'];
            let i = 0;
            while (bytes >= 1024 && i < units.length - 1) { bytes /= 1024; i++; }
            return (i === 0 ? bytes : bytes.toFixed(1)) + ' ' + units[i];
        };

        /* ---------- Add files (upload dialog) ----------
           1. the file  2. repository / year / subject (with a live "Library › … " path)  3. title
           A file can be dropped on the dialog's drop zone or anywhere on the page. */
        const uploadModal = $('#uploadModal');
        if (uploadModal) {
            const form = $('#uploadForm', uploadModal);
            const fileInput = $('[data-up-file]', uploadModal);
            const zone = $('[data-dropzone]', uploadModal);
            const titleInput = $('#uploadTitleInput', uploadModal);
            const fileError = $('[data-up="fileError"]', uploadModal);
            const accepted = (fileInput.getAttribute('accept') || '').split(',').map(e => e.trim().toLowerCase()).filter(Boolean);
            let autoTitle = '';

            function showError(msg) {
                fileError.textContent = msg || '';
                fileError.hidden = !msg;
            }

            function showFile() {
                const file = fileInput.files[0];
                $('.dropzone-empty', zone).hidden = !!file;
                $('.dropzone-file', zone).hidden = !file;
                zone.classList.toggle('has-file', !!file);
                if (!file) return;

                const ext = (file.name.split('.').pop() || '').toLowerCase();
                $('[data-up="name"]', zone).textContent = file.name;
                $('[data-up="meta"]', zone).textContent = ext.toUpperCase() + ' · ' + formatSize(file.size) + ' · ready';
                showError(accepted.length && !accepted.includes('.' + ext)
                    ? 'This file type cannot be uploaded. Choose one of: ' + accepted.join(' ').replace(/\./g, '').toUpperCase() + '.'
                    : '');

                // Suggest a title from the file name (unless one was typed)
                if (!titleInput.value || titleInput.value === autoTitle) {
                    autoTitle = file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').replace(/\s+/g, ' ').trim();
                    titleInput.value = autoTitle;
                }
            }

            function setFile(file) {
                const dt = new DataTransfer();
                dt.items.add(file);
                fileInput.files = dt.files;
                showFile();
            }

            function updatePath() {
                $$('[data-up-path]', uploadModal).forEach(select => {
                    const crumb = $('[data-up-crumb="' + select.dataset.upPath + '"]', uploadModal);
                    const opt = select.selectedOptions[0];
                    crumb.textContent = select.value ? opt.textContent
                        : select.dataset.upPath === 'section' ? 'Choose a repository'
                        : select.dataset.upPath === 'year' ? 'All years' : 'General';
                    crumb.classList.toggle('is-unset', select.dataset.upPath === 'section' && !select.value);
                });
            }

            uploadModal.addEventListener('modal:open', () => {
                form.reset();
                autoTitle = '';
                showError('');
                showFile();
                updatePath();
            });

            fileInput.addEventListener('change', showFile);
            $$('[data-up-path]', uploadModal).forEach(s => s.addEventListener('change', updatePath));

            // Drop zone inside the dialog
            ['dragenter', 'dragover'].forEach(type => zone.addEventListener(type, e => {
                e.preventDefault();
                zone.classList.add('is-over');
            }));
            ['dragleave', 'drop'].forEach(type => zone.addEventListener(type, () => zone.classList.remove('is-over')));
            zone.addEventListener('drop', e => {
                e.preventDefault();
                e.stopPropagation();
                if (e.dataTransfer.files[0]) setFile(e.dataTransfer.files[0]);
            });

            // Check before sending
            form.addEventListener('submit', e => {
                if (!fileInput.files[0]) {
                    e.preventDefault();
                    showError('Choose a file to upload.');
                    fileInput.focus();
                    return;
                }
                if (!fileError.hidden || !form.reportValidity()) {
                    e.preventDefault();
                    return;
                }
                const btn = $('button[type="submit"]', form);
                btn.disabled = true;
                btn.textContent = 'Uploading…';
            });

            // Drag a file anywhere on the page → the dialog opens with it
            const overlay = $('#dropOverlay');
            let depth = 0;
            const hasFiles = e => Array.from(e.dataTransfer?.types || []).includes('Files');

            document.addEventListener('dragenter', e => {
                if (!hasFiles(e) || uploadModal.open) return;
                depth++;
                if (overlay) overlay.hidden = false;
            }, { signal });
            document.addEventListener('dragleave', () => {
                if (uploadModal.open) return;
                depth = Math.max(0, depth - 1);
                if (depth === 0 && overlay) overlay.hidden = true;
            }, { signal });
            document.addEventListener('dragover', e => { if (hasFiles(e)) e.preventDefault(); }, { signal });
            document.addEventListener('drop', e => {
                if (!hasFiles(e)) return;
                e.preventDefault();
                depth = 0;
                if (overlay) overlay.hidden = true;
                const file = e.dataTransfer.files[0];
                if (!file) return;
                if (!uploadModal.open) openModal('uploadModal', null);
                setFile(file);
            }, { signal });
        }

        // Edit: save → confirm (details) or confirm (replacement); delete → confirm
        const editModal = $('#editModal');
        if (editModal) {
            const form = $('#editForm');
            const replaceInput = $('[data-replace-input]', editModal);
            const replaceName = $('[data-replace-name]', editModal);

            editModal.addEventListener('modal:open', () => {
                replaceName.textContent = '';
            });

            replaceInput.addEventListener('change', () => {
                const file = replaceInput.files[0];
                replaceName.textContent = file ? ' → ' + file.name : '';
            });

            editModal.addEventListener('click', e => {
                const step = e.target.closest('[data-step]');
                if (!step) return;

                if (step.dataset.step === 'delete') {
                    closeModal(editModal);
                    openModal('deleteModal', payload);
                    return;
                }

                if (!form.reportValidity()) return;

                const state = $('#editState', form);
                const next = Object.assign({}, payload, {
                    originalTitle: payload.title,
                    title: $('#editName', form).value,
                    section: $('#editSection', form).selectedOptions[0]?.textContent || payload.section,
                    yearLevel: $('#editYear', form).selectedOptions[0]?.textContent || payload.yearLevel,
                    type: $('#editType', form).value || payload.type,
                    stateLabel: state.selectedOptions[0]?.textContent || '',
                    replacement: replaceInput.files[0] ? replaceInput.files[0].name : '',
                });

                closeModal(editModal);
                // Keep the edit form's values: show the confirm step without refilling the form
                const confirmId = next.replacement ? 'replaceModal' : 'saveModal';
                const confirm = document.getElementById(confirmId);
                $$('[data-fill]', confirm).forEach(el => { el.textContent = next[el.dataset.fill] ?? ''; });
                confirm.showModal();
            });
        }
    }

    initPage();
    document.addEventListener('sc:page', initPage);
})();
