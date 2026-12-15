<?= $this->extend('layouts/council_layout') ?>
<?php
/**
 * Reports (every council role): problems students flagged on library files.
 * Tabs Open / Resolved / Dismissed / All; View opens the file pop-up (partials/file_preview, in the layout);
 * Resolve / Dismiss ask for a short note (#reportModal).
 *
 * @var list<array> $reports Reports::index()
 * @var string      $status  open | resolved | dismissed | all
 * @var array       $counts  status => count
 */
$tabs = ['open' => 'Open', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed', 'all' => 'All'];
$counts['all'] = array_sum($counts);
$statusPill = ['open' => 'pill-red', 'resolved' => 'pill-green', 'dismissed' => 'pill-gray'];
?>
<?= $this->section('content') ?>

<section class="sc-card panel">
    <div class="rp-head">
        <div>
            <h2 class="panel-title">Reports from students</h2>
            <p class="panel-sub">Students flag files that won't open, have wrong details, or shouldn't be shared. Fix the file (or leave it), then mark the report.</p>
        </div>
        <nav class="rp-tabs" aria-label="Report status">
            <?php foreach ($tabs as $key => $label): ?>
                <a href="<?= base_url('reports' . ($key === 'open' ? '' : '?status=' . $key)) ?>"
                   class="rp-tab<?= $status === $key ? ' active' : '' ?>"<?= $status === $key ? ' aria-current="page"' : '' ?>>
                    <?= esc($label) ?> <span class="rp-tab-count"><?= number_format($counts[$key] ?? 0) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <?php if ($reports === []): ?>
        <p class="empty-state">
            <i class="fa-regular fa-flag" aria-hidden="true"></i>
            <?= $status === 'open' ? 'No open reports. Nothing needs looking at right now.' : 'No reports here yet.' ?>
        </p>
    <?php else: ?>
        <ul class="rp-list">
            <?php foreach ($reports as $i => $r): $f = $r['file']; $icon = file_icon($f['fileType']); ?>
                <li class="rp-item is-<?= esc($r['status'], 'attr') ?>" style="--i: <?= (int) $i ?>">
                    <div class="rp-reason">
                        <span class="rp-reason-icon" aria-hidden="true"><i class="<?= esc($r['reasonIcon'], 'attr') ?>"></i></span>
                        <div>
                            <p class="rp-reason-text">
                                <?= esc($r['reason']) ?>
                                <span class="pill <?= $statusPill[$r['status']] ?? 'pill-gray' ?>"><?= esc(ucfirst($r['status'])) ?></span>
                            </p>
                            <p class="small-line">
                                <strong><?= esc($r['reporter']) ?></strong>
                                <?php if ($r['email'] !== '' && $r['email'] !== $r['reporter']): ?><span class="muted">· <?= esc($r['email']) ?></span><?php endif; ?>
                                <span class="muted">· <time datetime="<?= esc($r['at'], 'attr') ?>" title="<?= esc($r['at'], 'attr') ?>"><?= esc(short_date($r['at'])) ?></time></span>
                            </p>
                        </div>
                    </div>

                    <?php if ($r['details'] !== ''): ?>
                        <blockquote class="rp-details"><?= nl2br(esc($r['details'])) ?></blockquote>
                    <?php endif; ?>

                    <div class="rp-file">
                        <span class="file-name" data-kind="<?= $icon['kind'] ?>"><i class="<?= $icon['class'] ?>" aria-hidden="true"></i><?= esc($f['fileName']) ?></span>
                        <span class="small-line muted"><?= esc($f['where']) ?></span>
                        <?php if ($r['archived']): ?><span class="pill pill-gray">Archived</span><?php endif; ?>
                        <?php if ($f['missing']): ?>
                            <span class="small-line file-missing"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> File missing on the server</span>
                        <?php endif; ?>
                        <?php if ($r['othersOpen'] > 0): ?>
                            <span class="pill pill-amber"><?= $r['othersOpen'] ?> more open <?= $r['othersOpen'] === 1 ? 'report' : 'reports' ?> on this file</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($r['status'] !== 'open'): ?>
                        <p class="rp-handled small-line">
                            <i class="fa-solid <?= $r['status'] === 'resolved' ? 'fa-circle-check' : 'fa-circle-minus' ?>" aria-hidden="true"></i>
                            <?= esc(ucfirst($r['status'])) ?><?= $r['handler'] !== '' ? ' by ' . esc($r['handler']) : '' ?><?= $r['handledAt'] !== '' ? ' · ' . esc(short_date($r['handledAt'])) : '' ?><?= $r['note'] !== '' ? ': ' : '' ?>
                            <?php if ($r['note'] !== ''): ?><span class="rp-note"><?= esc($r['note']) ?></span><?php endif; ?>
                        </p>
                    <?php endif; ?>

                    <div class="rp-actions">
                        <?php if (! $f['missing']): ?>
                            <?php if ($f['fileType'] === 'link'): ?>
                                <a href="<?= esc($f['viewUrl'], 'attr') ?>" class="sc-btn sc-btn-outline sc-btn-sm" target="_blank" rel="noopener">Open link<span class="visually-hidden"> <?= esc($f['fileName']) ?> (new tab)</span></a>
                            <?php else: ?>
                                <a href="<?= esc($f['viewUrl'], 'attr') ?>" class="sc-btn sc-btn-outline sc-btn-sm"
                                   <?= file_preview_attrs($f['viewUrl'], $f['fileName'], $f['fileType'], $f['where'], 'Reported: ' . $r['reason'], $f['details']) ?>>View file<span class="visually-hidden"> <?= esc($f['fileName']) ?></span></a>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($r['status'] === 'open'): ?>
                            <button type="button" class="sc-btn sc-btn-sm" data-report-open="resolve"
                                    data-action="<?= base_url('reports/' . $r['id'] . '/resolve') ?>" data-title="<?= esc($f['fileName'], 'attr') ?>"
                                    data-reason="<?= esc($r['reason'], 'attr') ?>">
                                <i class="fa-solid fa-check" aria-hidden="true"></i> Resolve
                            </button>
                            <button type="button" class="sc-btn sc-btn-outline sc-btn-sm" data-report-open="dismiss"
                                    data-action="<?= base_url('reports/' . $r['id'] . '/dismiss') ?>" data-title="<?= esc($f['fileName'], 'attr') ?>"
                                    data-reason="<?= esc($r['reason'], 'attr') ?>">
                                Dismiss
                            </button>
                        <?php else: ?>
                            <form method="post" action="<?= base_url('reports/' . $r['id'] . '/reopen') ?>" class="rp-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="tab" value="<?= esc($status, 'attr') ?>">
                                <button type="submit" class="sc-btn sc-btn-outline sc-btn-sm">Reopen</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>

<?= $this->section('modals') ?>
<!-- Resolve / Dismiss a report -->
<dialog class="sc-modal" id="reportModal" aria-labelledby="reportModalTitle">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="tab" value="<?= esc($status, 'attr') ?>">
        <div class="modal-head">
            <div>
                <h2 id="reportModalTitle" data-fill="heading">Resolve report</h2>
                <p class="modal-sub" data-fill="title"></p>
            </div>
            <button type="button" class="modal-x" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <p class="modal-hint">Reported: <span data-fill="reason"></span></p>
            <div class="form-field">
                <label for="reportNote" data-fill="label">What was done?</label>
                <textarea id="reportNote" name="note" rows="3" maxlength="<?= \App\Controllers\Reports::MAX_NOTE ?>"></textarea>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-close>Cancel</button>
            <button type="submit" class="sc-btn" data-fill="submit">Mark resolved</button>
        </div>
    </form>
</dialog>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    // Resolve / Dismiss pop-up: fill from the button, then open. Dismissing needs a reason.
    (function () {
        const dialog = document.getElementById('reportModal');
        if (!dialog) return;
        const form = dialog.querySelector('form');
        const note = dialog.querySelector('textarea');
        const fill = (key, text) => { dialog.querySelector('[data-fill="' + key + '"]').textContent = text; };
        const words = {
            resolve: ['Resolve report', 'What was done? (optional)', 'Mark resolved', 'e.g. Replaced the file with a clearer scan.'],
            dismiss: ['Dismiss report', 'Why is nothing changing?', 'Dismiss report', 'e.g. The file opens fine; the student was offline.'],
        };
        let opener = null;

        document.querySelectorAll('[data-report-open]').forEach(btn => {
            btn.addEventListener('click', () => {
                const kind = btn.dataset.reportOpen;
                const [heading, label, submit, hint] = words[kind];
                form.reset();
                form.action = btn.dataset.action;
                fill('heading', heading);
                fill('title', btn.dataset.title || '');
                fill('reason', btn.dataset.reason || '');
                fill('label', label);
                fill('submit', submit);
                note.required = kind === 'dismiss';
                note.placeholder = hint;
                form.querySelector('button[type="submit"]').disabled = false;
                opener = btn;
                dialog.showModal();
                note.focus();
            });
        });

        dialog.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
        dialog.addEventListener('close', () => { if (opener) opener.focus(); });
        form.addEventListener('submit', () => {
            const btn = form.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.textContent = 'Saving…';
        });
    })();
</script>
<?= $this->endSection() ?>
