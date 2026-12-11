<?= $this->extend('layouts/student_layout') ?>
<?= $this->section('content') ?>
<?php
/**
 * Folders inside a repository ("All files" + year levels) or inside a year level (subjects).
 * Each folder: url, name, meta, color (c1–c8), kind (all | year | subject), tab, big, files.
 */
$all     = array_values(array_filter($folders, static fn ($f) => ($f['kind'] ?? '') === 'all'));
$others  = array_values(array_filter($folders, static fn ($f) => ($f['kind'] ?? '') !== 'all'));
$isYears = ($others[0]['kind'] ?? '') === 'year';

// One folder card. Paper sheets peek out of the folder: one per file, up to three.
$card = static function (array $f): string {
    $files  = (int) ($f['files'] ?? 0);
    $empty  = $files === 0;
    $papers = min(3, $files);
    $kind   = $f['kind'] ?? 'subject';
    ob_start(); ?>
    <a href="<?= esc($f['url'], 'attr') ?>" class="fcard <?= esc($f['color'], 'attr') ?> is-<?= esc($kind, 'attr') ?><?= $empty ? ' is-empty' : '' ?>"
       data-papers="<?= $papers ?>">
        <span class="fcard-tab"><?= esc($f['tab'] ?? '') ?></span>
        <span class="fcard-back" aria-hidden="true"></span>
        <span class="fcard-papers" aria-hidden="true"><i></i><i></i><i></i></span>
        <span class="fcard-front">
            <?php if ($kind === 'all'): ?>
                <span class="fcard-icon" aria-hidden="true"><i class="fa-solid fa-layer-group"></i></span>
            <?php elseif (($f['big'] ?? '') !== ''): ?>
                <span class="fcard-big" aria-hidden="true"><?= esc($f['big']) ?></span>
            <?php else: ?>
                <span class="fcard-icon" aria-hidden="true"><i class="fa-solid fa-book"></i></span>
            <?php endif; ?>
            <span class="fcard-name"><?= esc($f['name']) ?></span>
            <span class="fcard-meta"><?= esc($f['meta']) ?></span>
            <span class="fcard-foot">
                <?php if ($empty): ?>
                    <span class="fcard-empty">Empty for now</span>
                <?php else: ?>
                    <span class="fcard-open">Open <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                <?php endif; ?>
            </span>
        </span>
    </a>
    <?php return ob_get_clean();
};
?>

<?php if ($folders === []): ?>
    <div class="lib-empty">
        <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
        <p><?= esc($emptyText) ?></p>
    </div>
<?php else: ?>
    <?php if ($all !== []): ?>
        <section class="fgroup" aria-label="Every file">
            <ul class="folder-grid fgrid fgrid-feature">
                <?php foreach ($all as $f): ?><li><?= $card($f) ?></li><?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($others !== []): ?>
        <section class="fgroup" aria-labelledby="fgroupTitle">
            <h2 class="fgroup-title" id="fgroupTitle">
                <?= $isYears ? 'By year level' : 'Subjects' ?>
                <span><?= $isYears ? 'Pick your year to see its subjects' : count($others) . ' ' . (count($others) === 1 ? 'folder' : 'folders') ?></span>
            </h2>
            <ul class="folder-grid fgrid">
                <?php foreach ($others as $f): ?><li><?= $card($f) ?></li><?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?= $this->endSection() ?>
