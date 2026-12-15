<dialog class="lib-modal" id="libPreview" aria-labelledby="libPreviewTitle">
    <header class="lib-modal-head">
        <span class="file-badge" data-preview-badge aria-hidden="true"></span>
        <div class="lib-modal-titles">
            <h2 id="libPreviewTitle" data-preview-title></h2>
            <p data-preview-path></p>
        </div>
        <!-- Shown when the file's View button carries data-report-url (signed-in students) -->
        <button type="button" class="lib-btn lib-btn-outline lib-preview-report" data-preview-report hidden
                title="Report a problem with this file" aria-haspopup="dialog">
            <i class="fa-regular fa-flag" aria-hidden="true"></i><span>Report</span>
        </button>
        <a href="#" class="lib-btn lib-btn-primary" data-preview-download>Download</a>
        <button type="button" class="lib-icon-btn lib-modal-close" data-preview-close aria-label="Close preview">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </header>
    <div class="lib-modal-main">
        <div class="lib-modal-body">
            <div class="lib-preview-loading" data-preview-loading hidden>
                <span class="lib-spinner" aria-hidden="true"></span>
                <span>Loading preview…</span>
            </div>
            <iframe data-preview-frame title="File preview" hidden></iframe>
            <div class="lib-modal-none" data-preview-none hidden>
                <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
                <p>This file type can't be previewed here.</p>
                <p class="lib-muted">Download it to open it on your device.</p>
            </div>
        </div>
        <!-- File details (filled by student.js from the button's data-info) -->
        <aside class="lib-preview-side" data-preview-side aria-label="File details" hidden></aside>
    </div>
    <footer class="lib-modal-foot" data-preview-meta></footer>
</dialog>
