<?= $this->extend('layouts/council_layout') ?>
<?= $this->section('content') ?>

<!-- Filters first, then the stat cards -->
<?= partial('partials/filters', [
    'action'       => 'repository',
    'filters'      => $filters,
    'repositories' => $repositories,
    'yearLevels'   => $yearLevels,
    'fileTypes'    => $fileTypes,
    'statuses'     => $statuses,
    'fields'       => ['q', 'repository', 'year_level', 'file_type', 'status', 'sort'],
    'sorts'        => ['newest' => 'Newest First', 'oldest' => 'Oldest First', 'title' => 'Title (A–Z)'],
]) ?>

<section class="stat-row" aria-label="Summary">
    <?= partial('partials/stat_card', [
        'label' => 'All Files', 'icon' => 'fa-folder',
        'value' => stat_value($stats['total']),
        'note'  => 'Across ' . number_format($stats['repositories']) . ' ' . ($stats['repositories'] === 1 ? 'repository' : 'repositories'),
    ]) ?>
    <?= partial('partials/stat_card', [
        'label' => 'Published', 'icon' => 'fa-square-check',
        'value' => stat_value($stats['published']),
        'note'  => 'Live for students',
    ]) ?>
    <?= partial('partials/stat_card', [
        'label' => 'Storage Used', 'icon' => 'fa-hard-drive',
        'value' => format_bytes($stats['storage']),
        'note'  => 'Total size of all files',
    ]) ?>
    <?= partial('partials/stat_card', [
        'label' => 'Old Materials', 'icon' => 'fa-clock-rotate-left',
        'value' => stat_value($stats['old']),
        'note'  => 'Uploaded over a year ago',
    ]) ?>
</section>

<section class="sc-card panel">
    <h2 class="panel-title">All Materials</h2>
    <p class="panel-sub">Showing <?= number_format(count($materials)) ?> of <?= number_format($stats['total']) ?> files<?= $filters['status'] === 'archived' ? ' (archived files are not counted)' : '' ?></p>

    <div class="table-wrap">
        <table class="sc-table repo-table">
            <thead>
                <tr><th>File</th><th>Repository</th><th>Year Level</th><th>Type</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
                <?php if ($materials === []): ?>
                    <tr><td colspan="6" class="empty-cell">
                        <?= array_filter($filters, static fn ($v, $k) => $k !== 'sort' && $v !== '', ARRAY_FILTER_USE_BOTH) ? 'No materials match these filters.' : 'No materials in the repository yet.' ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($materials as $m): $step = submission_step($m['status']); $icon = file_icon($m['fileType']); ?>
                    <tr>
                        <td>
                            <span class="file-name" data-kind="<?= $icon['kind'] ?>"><i class="<?= $icon['class'] ?>" aria-hidden="true"></i><?= esc($m['fileName']) ?></span>
                            <?php if ($m['missing']): ?>
                                <p class="small-line file-missing"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> File missing on the server</p>
                            <?php endif; ?>
                        </td>
                        <td><?= esc($m['repository']) ?></td>
                        <td><?= esc($m['yearLevel']) ?></td>
                        <td><?= esc(strtoupper($m['fileType'])) ?></td>
                        <td><span class="pill <?= $step['class'] ?>"><?= esc($step['label']) ?></span></td>
                        <td class="num">
                            <?php if (! $m['missing']): ?>
                                <?php if ($m['fileType'] === 'link'): ?>
                                    <a href="<?= esc($m['viewUrl'], 'attr') ?>" class="sc-btn sc-btn-outline sc-btn-xs" target="_blank" rel="noopener">Open link<span class="visually-hidden"> <?= esc($m['fileName']) ?> (new tab)</span></a>
                                <?php else: ?>
                                    <a href="<?= esc($m['viewUrl'], 'attr') ?>" class="sc-btn sc-btn-outline sc-btn-xs"
                                       <?= file_preview_attrs($m['viewUrl'], $m['fileName'], $m['fileType'], $m['repository'] . ' · ' . $m['yearLevel'], $step['label'], $m['details'] ?? null) ?>>View<span class="visually-hidden"> <?= esc($m['fileName']) ?></span></a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>
