<?= $this->extend('layouts/student_layout') ?>
<?php
/**
 * My submissions (Contributors): every shared file with a step tracker
 * Committee review → Secretary / VP → President / Adviser → Published.
 *
 * @var list<array> $items Student::submissions()
 */
$stepIcon = static fn (string $state) => match ($state) {
    'done'     => 'fa-solid fa-check',
    'current'  => 'fa-solid fa-hourglass-half',
    'returned' => 'fa-solid fa-rotate-left',
    default    => '',
};
$stepText = static fn (string $state) => match ($state) {
    'done'     => 'done',
    'current'  => 'waiting here',
    'returned' => 'returned here',
    default    => 'not yet',
};
?>

<?= $this->section('toolbar') ?>
<button type="button" class="lib-btn lib-btn-primary lib-btn-sm" data-share-open>
    <i class="fa-solid fa-upload" aria-hidden="true"></i> Share more notes
</button>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php if ($items === []): ?>
    <div class="lib-empty">
        <i class="fa-regular fa-paper-plane" aria-hidden="true"></i>
        <p>You haven't shared any notes yet.</p>
        <button type="button" class="lib-btn lib-btn-primary" data-share-open>Share your notes</button>
    </div>
<?php else: ?>
    <?php
    $plural = static fn (int $n, string $one, string $many) => number_format($n) . ' ' . ($n === 1 ? $one : $many);
    $cards  = [
        ['Shared',     'fa-solid fa-paper-plane',     $stats['shared'],    'is-navy',  'Files you sent for review'],
        ['Published',  'fa-solid fa-circle-check',    $stats['published'], 'is-green', $stats['shared'] ? round($stats['published'] / $stats['shared'] * 100) . '% of your files are live' : ''],
        ['In review',  'fa-solid fa-hourglass-half',  $stats['review'],    'is-amber', 'Still moving through the steps'],
        ['Returned',   'fa-solid fa-rotate-left',     $stats['returned'],  'is-red',   $stats['returned'] ? 'Check the remarks below' : 'Nothing sent back'],
        ['Hearts',     'fa-solid fa-heart',           $stats['likes'],     'is-pink',  $stats['topTitle'] !== null ? 'Most liked: ' . $stats['topTitle'] . ' (' . $stats['topLikes'] . ')' : 'Hearts on your published files'],
        ['Saved',      'fa-solid fa-bookmark',        $stats['saves'],     'is-blue',  'Times students saved your files'],
    ];
    ?>
    <section class="sub-stats" aria-label="Your sharing at a glance">
        <?php foreach ($cards as [$label, $icon, $value, $tone, $note]): ?>
            <article class="sub-stat <?= $tone ?>">
                <span class="sub-stat-icon" aria-hidden="true"><i class="<?= $icon ?>"></i></span>
                <div>
                    <h2 class="sub-stat-label"><?= esc($label) ?></h2>
                    <p class="sub-stat-value"><?= number_format((int) $value) ?></p>
                    <?php if ($note !== ''): ?><p class="sub-stat-note"><?= esc($note) ?></p><?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <?php
    $tabs = [
        'all'       => ['All', $stats['shared']],
        'review'    => ['In review', $stats['review']],
        'published' => ['Published', $stats['published']],
        'returned'  => ['Returned', $stats['returned']],
    ];
    $callIcon = ['review' => 'fa-solid fa-hourglass-half', 'published' => 'fa-solid fa-circle-check', 'returned' => 'fa-solid fa-rotate-left'];
    ?>
    <div class="sub-tabs" role="group" aria-label="Show files" data-sub-tabs>
        <?php foreach ($tabs as $key => [$label, $n]): ?>
            <button type="button" class="sub-tab<?= $key === 'all' ? ' is-active' : '' ?>" data-sub-filter="<?= $key ?>"
                    aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>">
                <?= esc($label) ?> <span class="sub-tab-count"><?= (int) $n ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <ul class="subs" aria-label="Your shared files">
        <?php foreach ($items as $s): ?>
            <li class="sub is-<?= $s['state'] ?> <?= $s['color'] ?>" data-sub-state="<?= $s['state'] ?>">
                <!-- Header: file, where it goes, status -->
                <div class="sub-head">
                    <span class="file-badge sub-badge" aria-hidden="true"><?= esc($s['badge']) ?></span>
                    <div class="sub-main">
                        <h2 class="sub-title"><?= esc($s['title']) ?></h2>
                        <p class="visually-hidden"><?= esc($s['path']) ?></p>
                        <ul class="sub-where" aria-hidden="true">
                            <?php foreach ($s['where'] as $part): ?><li><?= esc($part) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="sub-side">
                        <span class="sub-pill <?= $s['pill'][1] ?>"><?= esc($s['pill'][0]) ?></span>
                        <span class="sub-date" title="<?= esc($s['sent'], 'attr') ?>">Sent <?= esc($s['sentAgo']) ?></span>
                    </div>
                </div>

                <!-- Progress through the approval steps -->
                <div class="sub-progress">
                    <div class="sub-progress-top">
                        <span>Review progress</span>
                        <span><?= $s['state'] === 'published' ? 'All steps done' : 'Step ' . (int) $s['stepNo'] . ' of ' . (int) $s['stepTotal'] ?></span>
                    </div>
                    <ol class="sub-track" aria-label="Review progress">
                        <?php foreach ($s['steps'] as $step): ?>
                            <li class="sub-step is-<?= $step['state'] ?>">
                                <span class="sub-dot" aria-hidden="true">
                                    <?php if ($stepIcon($step['state']) !== ''): ?><i class="<?= $stepIcon($step['state']) ?>"></i><?php endif; ?>
                                </span>
                                <span class="sub-step-label"><?= esc($step['label']) ?></span>
                                <span class="visually-hidden">(<?= $stepText($step['state']) ?>)</span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <!-- Where it is now (+ remarks when it was sent back) -->
                <div class="sub-callout is-<?= $s['state'] ?>">
                    <i class="<?= $callIcon[$s['state']] ?>" aria-hidden="true"></i>
                    <div>
                        <p class="sub-status"><?= esc($s['status']) ?></p>
                        <?php if ($s['remarks'] !== ''): ?>
                            <blockquote class="sub-remarks">
                                <strong>Remarks</strong>
                                <p><?= nl2br(esc($s['remarks'])) ?></p>
                            </blockquote>
                        <?php elseif ($s['state'] === 'review'): ?>
                            <p class="sub-hint">Each step updates here as soon as someone reviews it.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (! empty($s['note'])): ?>
                    <p class="sub-note"><i class="fa-regular fa-comment" aria-hidden="true"></i> <span>Your message: <?= esc($s['note']) ?></span></p>
                <?php endif; ?>

                <!-- Reach + actions -->
                <?php if ($s['state'] !== 'review'): ?>
                    <div class="sub-foot">
                        <?php if ($s['state'] === 'published'): ?>
                            <span class="sub-reach">
                                <span class="sub-reach-item is-likes" title="Hearts"><i class="fa-solid fa-heart" aria-hidden="true"></i> <?= $plural($s['likes'], 'heart', 'hearts') ?></span>
                                <span class="sub-reach-item is-saves" title="Saves"><i class="fa-solid fa-bookmark" aria-hidden="true"></i> <?= $plural($s['saves'], 'save', 'saves') ?></span>
                            </span>
                            <span class="sub-actions">
                                <?php if (! empty($s['file']) && in_array($s['file']['preview'], ['link', 'none'], true)): ?>
                                    <!-- A Drive link (or a type that can't be shown) opens in a new tab -->
                                    <a href="<?= esc($s['file']['viewUrl'], 'attr') ?>" class="lib-btn lib-btn-outline lib-btn-sm" target="_blank" rel="noopener">
                                        <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> Open<span class="visually-hidden"> <?= esc($s['title']) ?> (new tab)</span>
                                    </a>
                                <?php elseif (! empty($s['file'])): ?>
                                    <button type="button" class="lib-btn lib-btn-outline lib-btn-sm" data-preview
                                            data-title="<?= esc($s['file']['title'], 'attr') ?>"
                                            data-path="<?= esc($s['file']['path'], 'attr') ?>"
                                            data-badge="<?= esc($s['file']['badge'], 'attr') ?>"
                                            data-color="<?= $s['file']['color'] ?>"
                                            data-kind="<?= $s['file']['preview'] ?>"
                                            data-meta="<?= esc($s['file']['typeName'] . ' · ' . $s['file']['size'] . ' · Shared ' . $s['file']['added'], 'attr') ?>"
                                            data-view-url="<?= esc($s['file']['viewUrl'], 'attr') ?>"
                                            data-download-url="<?= esc($s['file']['downloadUrl'], 'attr') ?>">
                                        <i class="fa-regular fa-eye" aria-hidden="true"></i> Preview<span class="visually-hidden"> <?= esc($s['title']) ?></span>
                                    </button>
                                <?php endif; ?>
                                <a href="<?= esc($s['libraryUrl'], 'attr') ?>" class="lib-btn lib-btn-primary lib-btn-sm sub-open">
                                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Find it in the library
                                </a>
                            </span>
                        <?php else: ?>
                            <span class="sub-hint">Fix what the remarks ask for, then share it again as a new file.</span>
                            <span class="sub-actions">
                                <button type="button" class="lib-btn lib-btn-primary lib-btn-sm" data-share-open>
                                    <i class="fa-solid fa-upload" aria-hidden="true"></i> Share a fixed version
                                </button>
                            </span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        <li class="sub-empty" data-sub-empty hidden>No files here.</li>
    </ul>
<?php endif; ?>

<?= view('student/_preview') ?>

<?= $this->endSection() ?>
