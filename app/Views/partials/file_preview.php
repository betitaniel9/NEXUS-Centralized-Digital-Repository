<?php
/**
 * File preview pop-up for the SC pages (same idea as the student library's preview).
 * Opened by council.js from any element with data-file-preview:
 *   data-title, data-path, data-type (badge text, e.g. PDF), data-kind (badge colour, from file_icon()),
 *   data-url (viewer page; ?embed=1 is added), data-download (download URL), data-meta (footer line),
 *   data-details (optional JSON: person, facts, description, note, history → the side panel).
 * Links keep their href, so Ctrl / middle click still opens the file in a new tab.
 */
?>
<dialog class="fp-modal" id="filePreview" aria-labelledby="filePreviewTitle">
    <header class="fp-head">
        <span class="fp-badge" data-fp="type" aria-hidden="true"></span>
        <div class="fp-titles">
            <h2 id="filePreviewTitle" data-fp="title"></h2>
            <p data-fp="path"></p>
        </div>
        <a href="#" class="sc-btn sc-btn-outline sc-btn-sm fp-newtab" data-fp="newtab" target="_blank" rel="noopener" title="Open in a new tab">
            <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i><span class="visually-hidden">Open in a new tab</span>
        </a>
        <a href="#" class="sc-btn sc-btn-sm" data-fp="download">
            <i class="fa-solid fa-download" aria-hidden="true"></i> Download
        </a>
        <button type="button" class="fp-close" data-fp-close aria-label="Close preview">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </header>
    <div class="fp-main">
        <div class="fp-body">
            <div class="fp-loading" data-fp="loading">
                <span class="fp-spinner" aria-hidden="true"></span>
                <span>Loading preview…</span>
            </div>
            <iframe data-fp="frame" title="File preview"></iframe>
        </div>
        <!-- Who shared it + file facts + review so far (filled by council.js from data-details) -->
        <aside class="fp-side" data-fp="side" aria-label="File details" hidden></aside>
    </div>
    <footer class="fp-foot" data-fp="meta"></footer>
</dialog>
