<dialog class="lib-modal" id="libPreview" aria-labelledby="libPreviewTitle">
    <header class="lib-modal-head">
        <span class="file-badge" data-preview-badge aria-hidden="true"></span>
        <div class="lib-modal-titles">
            <h2 id="libPreviewTitle" data-preview-title></h2>
            <p data-preview-path></p>
        </div>
        <a href="#" class="lib-btn lib-btn-primary" data-preview-download>Download</a>
        <button type="button" class="lib-icon-btn lib-modal-close" data-preview-close aria-label="Close preview">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </header>
    <div class="lib-modal-body">
        <div class="lib-preview-loading" data-preview-loading hidden>
            <span class="lib-spinner" aria-hidden="true"></span>
            <span>Loading preview…</span>
        </div>
        <iframe data-preview-frame title="File preview" hidden></iframe>
        <img data-preview-image alt="" hidden>
        <div class="lib-modal-none" data-preview-none hidden>
            <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
            <p>This file type can't be previewed here.</p>
            <p class="lib-muted">Download it to open it on your device.</p>
        </div>
    </div>
    <footer class="lib-modal-foot" data-preview-meta></footer>
</dialog>
