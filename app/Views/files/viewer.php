<?php
/**
 * View a material in the browser without downloading it.
 * - pdf    → drawn page by page with PDF.js (works even when the browser is set to download PDFs)
 * - office → Word / PowerPoint / Excel converted to PDF by LibreOffice (PreviewConverter), then PDF.js
 * - docx / pptx → drawn in the browser (docx-preview / pptx-preview) when LibreOffice isn't installed
 * - image  → <img>;  text → plain text
 * - none / missing → a short message (Download stays in the top bar / pop-up header, never in the middle)
 *
 * @var string $title, $fileName, $ext
 * @var string $kind        pdf | office | docx | pptx | image | text | none | missing
 * @var string $rawUrl      returns the file's bytes
 * @var string $pdfUrl      returns the PDF version of an Office file
 * @var string $downloadUrl downloads the file
 * @var bool   $embed       true inside a preview pop-up (no top bar: the pop-up has its own Download)
 */
$usesPdfJs = $kind === 'pdf' || $kind === 'office';
$scripted  = $usesPdfJs || in_array($kind, ['docx', 'pptx', 'text'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title) ?> | NEXUS viewer</title>
    <?= view('partials/favicon') ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body {
            display: flex;
            flex-direction: column;
            background: #e9ecef;
            color: #1d2a33;
            font-family: "Space Grotesk", system-ui, sans-serif;
        }
        [hidden] { display: none !important; }

        .vw-bar {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 16px;
            background: #0C3347;
            border-bottom: 3px solid #2c9be0;
            color: #fff;
        }
        .vw-badge {
            flex: none;
            padding: 3px 8px;
            border-radius: 6px;
            background: rgba(255, 255, 255, .15);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .4px;
        }
        .vw-title { min-width: 0; flex: 1; }
        .vw-title strong, .vw-title span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .vw-title strong { font-size: 15px; }
        .vw-title span { font-size: 12px; opacity: .75; }
        .vw-pages { flex: none; font-size: 12px; opacity: .8; }
        .vw-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            background: #fff;
            color: #0C3347;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }
        .vw-btn:hover { background: #e8f2f8; }
        .vw-btn:focus-visible { outline: 2px solid #4cc7f2; outline-offset: 2px; }

        .vw-stage { position: relative; flex: 1; min-height: 0; overflow: auto; }

        /* PDF.js pages */
        .vw-pdf { display: flex; flex-direction: column; align-items: center; gap: 16px; padding: 20px 12px; }
        .vw-pdf canvas { display: block; max-width: 100%; height: auto; background: #fff; box-shadow: 0 6px 24px rgba(0,0,0,.15); }

        .vw-figure { position: relative; display: block; width: fit-content; max-width: min(100% - 24px, 1200px); margin: 24px auto; box-shadow: 0 6px 24px rgba(0,0,0,.18); background: #fff; }
        .vw-image { display: block; max-width: 100%; }

        /* Watermark: the uploader's SR code, faint, in the middle of each page / picture / slide.
           Can't be clicked or selected, so it never gets in the way of reading. */
        .vw-mark {
            position: absolute;
            inset: 0;
            z-index: 5;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            pointer-events: none;
            user-select: none;
            -webkit-user-select: none;
        }
        .vw-mark.is-fixed { position: fixed; font-size: 14vmin; }
        .vw-mark span {
            transform: rotate(-30deg);
            color: rgba(12, 51, 71, .16);
            font-family: "Space Grotesk", system-ui, sans-serif;
            font-weight: 700;
            letter-spacing: .04em;
            white-space: nowrap;
            text-shadow: 0 0 1px rgba(255, 255, 255, .35);
        }
        @media print { .vw-mark span { color: rgba(0, 0, 0, .12); } }

        .vw-text {
            max-width: 900px;
            margin: 20px auto;
            padding: 24px 28px;
            background: #fff;
            box-shadow: 0 6px 24px rgba(0,0,0,.12);
            font: 13px/1.6 ui-monospace, Consolas, monospace;
            white-space: pre-wrap;
            word-break: break-word;
        }

        /* docx-preview draws white pages; centre them */
        .vw-doc { padding: 20px 0; }
        .vw-doc .docx-wrapper { background: transparent !important; padding: 0 !important; }
        .vw-doc .docx-wrapper > section.docx { margin: 0 auto 20px !important; box-shadow: 0 6px 24px rgba(0,0,0,.15) !important; max-width: calc(100% - 24px); }

        /* pptx-preview */
        .vw-slides { display: flex; justify-content: center; padding: 20px 12px; }

        .vw-msg {
            position: absolute;
            inset: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 24px;
            color: #4b5862;
            text-align: center;
        }
        .vw-msg i { font-size: 38px; color: #0C3347; opacity: .7; }
        .vw-msg p { margin: 0; max-width: 400px; line-height: 1.5; }
        .vw-msg small { color: #7a8690; }
        .vw-spin {
            width: 34px;
            height: 34px;
            border: 3px solid #cfd8de;
            border-top-color: #1d86c2;
            border-radius: 50%;
            animation: vw-spin .8s linear infinite;
        }
        @keyframes vw-spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .vw-spin { animation-duration: 2s; } }
    </style>
</head>
<body>
    <?php if (! $embed): ?>
        <header class="vw-bar">
            <span class="vw-badge"><?= esc($ext) ?></span>
            <div class="vw-title">
                <strong><?= esc($title) ?></strong>
                <?php if ($fileName !== '' && $fileName !== $title): ?><span><?= esc($fileName) ?></span><?php endif; ?>
            </div>
            <span class="vw-pages" id="pageCount" hidden></span>
            <?php if ($kind !== 'missing'): ?>
                <a class="vw-btn" href="<?= esc($downloadUrl, 'attr') ?>"><i class="fa-solid fa-download" aria-hidden="true"></i> Download</a>
            <?php endif; ?>
        </header>
    <?php endif; ?>

    <main class="vw-stage" id="stage">
        <?php if ($scripted): ?>
            <div class="vw-msg" id="loading" role="status">
                <span class="vw-spin" aria-hidden="true"></span>
                <p>Opening <?= esc($title) ?>…</p>
                <?php if ($kind === 'office'): ?><small>Large files can take a few seconds the first time.</small><?php endif; ?>
            </div>
            <div id="out" class="<?= match ($kind) { 'docx' => 'vw-doc', 'pptx' => 'vw-slides', 'text' => '', default => 'vw-pdf' } ?>"></div>
            <div class="vw-msg" id="failed" hidden>
                <i class="fa-regular fa-face-frown" aria-hidden="true"></i>
                <p>This file couldn't be shown here.</p>
                <small>Use the Download button above to open it on your device.</small>
            </div>

        <?php elseif ($kind === 'image'): ?>
            <figure class="vw-figure" data-mark-host>
                <img class="vw-image" src="<?= esc($rawUrl, 'attr') ?>" alt="<?= esc($title, 'attr') ?>">
            </figure>

        <?php elseif ($kind === 'missing'): ?>
            <div class="vw-msg">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <p>This file is missing on the server. Ask the Technical Committee to upload it again.</p>
            </div>

        <?php else: ?>
            <div class="vw-msg">
                <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
                <p><?= esc($ext) ?> files can't be previewed here.</p>
                <small>Use the Download button above to open it on your device.</small>
            </div>
        <?php endif; ?>
    </main>

    <!-- Watermark: the uploader's SR code in the middle of every page (PDF pages are stamped on the canvas,
         Word pages / slides / pictures get an overlay, plain text a fixed one over the whole view) -->
    <script>
        window.vwMark = (function () {
            const text = <?= json_encode((string) ($watermark ?? '')) ?>;
            const COLOR = 'rgba(12, 51, 71, 0.16)';
            const ANGLE = -Math.PI / 6; // -30°
            const SIZE = 0.14;          // of the page's shorter side

            const sizer = 'ResizeObserver' in window
                ? new ResizeObserver(entries => entries.forEach(e => fit(e.target)))
                : null;

            function fit(host) {
                const mark = host.querySelector(':scope > .vw-mark');
                if (mark) mark.style.fontSize = Math.max(16, Math.min(host.clientWidth, host.clientHeight) * SIZE) + 'px';
            }

            function overlay(fixed) {
                const mark = document.createElement('div');
                mark.className = 'vw-mark' + (fixed ? ' is-fixed' : '');
                mark.setAttribute('aria-hidden', 'true');
                const span = document.createElement('span');
                span.textContent = text;
                mark.append(span);
                return mark;
            }

            return {
                text,
                // Draws the code onto a rendered PDF page (part of the picture itself)
                canvas(canvas) {
                    if (!text) return;
                    const ctx = canvas.getContext('2d');
                    const w = canvas.width, h = canvas.height;
                    ctx.save();
                    ctx.setTransform(1, 0, 0, 1, 0, 0);
                    ctx.translate(w / 2, h / 2);
                    ctx.rotate(ANGLE);
                    ctx.font = '700 ' + Math.round(Math.min(w, h) * SIZE) + 'px "Space Grotesk", system-ui, sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillStyle = COLOR;
                    ctx.fillText(text, 0, 0);
                    ctx.restore();
                },
                // Overlay on one page / slide / picture
                host(el) {
                    if (!text || el.querySelector(':scope > .vw-mark')) return;
                    if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
                    el.append(overlay(false));
                    fit(el);
                    if (sizer) sizer.observe(el);
                },
                // One mark over the whole view (content without pages)
                fixed() {
                    if (text && !document.querySelector('.vw-mark.is-fixed')) document.body.append(overlay(true));
                },
            };
        })();
        document.querySelectorAll('[data-mark-host]').forEach(el => window.vwMark.host(el));
    </script>

    <?php if ($scripted): ?>
        <?php if ($usesPdfJs): ?>
            <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
        <?php elseif ($kind === 'docx'): ?>
            <script src="https://cdn.jsdelivr.net/npm/jszip@3.10.1/dist/jszip.min.js"></script>
            <script src="https://cdn.jsdelivr.net/npm/docx-preview@0.3.5/dist/docx-preview.min.js"></script>
        <?php elseif ($kind === 'pptx'): ?>
            <script src="https://cdn.jsdelivr.net/npm/pptx-preview@1.0.7/dist/pptx-preview.umd.js"></script>
        <?php endif; ?>
        <script>
            (function () {
                const kind = <?= json_encode($kind) ?>;
                const url = <?= json_encode($kind === 'office' ? $pdfUrl : $rawUrl) ?>;
                const out = document.getElementById('out');
                const loading = document.getElementById('loading');
                const failed = document.getElementById('failed');
                const pageCount = document.getElementById('pageCount');

                function fail(err) {
                    console.error('NEXUS viewer:', err);
                    loading.hidden = true;
                    out.hidden = true;
                    failed.hidden = false;
                }

                function getBytes() {
                    return fetch(url, { credentials: 'same-origin' })
                        .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.arrayBuffer(); });
                }

                // PDF.js: draw every page, one after another, sharp on high-DPI screens
                async function showPdf(buf) {
                    const lib = window.pdfjsLib;
                    if (!lib) throw new Error('PDF.js did not load');
                    lib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

                    const pdf = await lib.getDocument({ data: buf }).promise;
                    if (pageCount) {
                        pageCount.textContent = pdf.numPages + (pdf.numPages === 1 ? ' page' : ' pages');
                        pageCount.hidden = false;
                    }

                    const ratio = window.devicePixelRatio || 1;
                    const maxWidth = Math.min(out.clientWidth - 24, 1000);

                    for (let n = 1; n <= pdf.numPages; n++) {
                        const page = await pdf.getPage(n);
                        const base = page.getViewport({ scale: 1 });
                        const scale = maxWidth / base.width;
                        const viewport = page.getViewport({ scale: scale * ratio });

                        const canvas = document.createElement('canvas');
                        canvas.width = Math.floor(viewport.width);
                        canvas.height = Math.floor(viewport.height);
                        canvas.style.width = Math.floor(viewport.width / ratio) + 'px';
                        canvas.setAttribute('aria-label', 'Page ' + n + ' of ' + pdf.numPages);
                        out.append(canvas);

                        await page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise;
                        window.vwMark.canvas(canvas);
                        if (n === 1) loading.hidden = true; // show the first page as soon as it's ready
                    }
                }

                // Slides: the library's slide boxes (or anything slide-sized), outermost only
                function markSlides(width, height) {
                    let slides = Array.from(out.querySelectorAll('[class*="slide-wrapper"]'));
                    if (!slides.length) {
                        slides = Array.from(out.querySelectorAll('div')).filter(el =>
                            Math.abs(el.offsetWidth - width) < 6 && Math.abs(el.offsetHeight - height) < 6);
                    }
                    slides = slides.filter(el => !slides.some(other => other !== el && other.contains(el)));
                    if (slides.length) slides.forEach(s => window.vwMark.host(s));
                    else window.vwMark.fixed();
                }

                getBytes()
                    .then(buf => {
                        if (kind === 'pdf' || kind === 'office') return showPdf(buf);

                        if (kind === 'text') {
                            const pre = document.createElement('pre');
                            pre.className = 'vw-text';
                            pre.textContent = new TextDecoder('utf-8').decode(buf);
                            out.append(pre);
                            window.vwMark.fixed(); // no pages: one mark over the view
                            return;
                        }

                        if (kind === 'docx') {
                            if (!window.docx) throw new Error('docx-preview did not load');
                            return window.docx.renderAsync(buf, out, null, { inWrapper: true }).then(() => {
                                const pages = out.querySelectorAll('section.docx');
                                if (pages.length) pages.forEach(p => window.vwMark.host(p));
                                else window.vwMark.fixed();
                            });
                        }

                        if (!window.pptxPreview) throw new Error('pptx-preview did not load');
                        const width = Math.min(out.clientWidth - 24, 1100);
                        const height = Math.round(width * 9 / 16);
                        const viewer = window.pptxPreview.init(out, { width: width, height: height, mode: 'list' });
                        return Promise.resolve(viewer.preview(buf)).then(() => markSlides(width, height));
                    })
                    .then(() => { loading.hidden = true; })
                    .catch(fail);
            })();
        </script>
    <?php endif; ?>
</body>
</html>
