<?= $this->extend('layouts/council_layout') ?>
<?= $this->section('content') ?>
<?php
$status   = $filters['status'] ?? '';
$repoName = $repository['name'] ?? 'All repositories';

// Current page state as a query string; $url(['year_level' => '2']) changes one part of it
$current = [
    'repository' => $filters['repository'] ?? '',
    'year_level' => $filters['year_level'] ?? '',
    'q'          => $filters['q'] ?? '',
    'status'     => $status,
    'sort'       => ($filters['sort'] ?? 'newest') === 'newest' ? '' : $filters['sort'],
];
$url = static function (array $change) use ($current): string {
    $query = http_build_query(array_filter($change + $current, static fn ($v) => (string) $v !== ''));

    return base_url('my-sections') . ($query === '' ? '' : '?' . $query);
};

// Stat cards double as quick status filters (counts are for the chosen repository)
$cards = [
    ''         => ['All files', 'fa-folder',            $stats['total'],    $repository === null ? 'In every repository' : 'In ' . $repoName],
    'active'   => ['Published', 'fa-circle-check',      $stats['active'],   'Live in the student library'],
    'review'   => ['In review', 'fa-hourglass-half',    $stats['review'],   'With the Secretary / VP or President / Adviser'],
    'returned' => ['Returned',  'fa-rotate-left',       $stats['returned'], 'Sent back with remarks'],
];

// The year level picked in the filters ('' = every year level)
$yearName = '';
foreach ($yearLevels as $y) {
    if ((string) $y['id'] === ($filters['year_level'] ?? '')) {
        $yearName = $y['name'];
    }
}
?>

<?php
$icons      = config('Nexus')->sectionIcons;
$repoIcon   = static fn (string $name) => $icons[$name] ?? 'fa-solid fa-folder';
$allFiles   = array_sum(array_map(static fn ($s) => (int) $s['files'], $assignedSections));
$hasFilters = ($filters['q'] ?? '') !== '' || ($filters['year_level'] ?? '') !== '' || $status !== '';
?>

<div class="lib-layout">
    <!-- ============ Left rail: where files live ============ -->
    <aside class="lib-rail" aria-label="Library structure">
        <section class="sc-card rail-card">
            <div class="rail-head">
                <h2>Repositories</h2>
                <button type="button" class="rail-add" data-modal-open="addRepoModal" title="New repository">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i><span class="visually-hidden">New repository</span>
                </button>
            </div>
            <p class="rail-sub">The folders students see in the library</p>

            <ul class="rail-list">
                <li>
                    <a href="<?= $url(['repository' => '', 'year_level' => '']) ?>" class="rail-link<?= $repository === null ? ' is-current' : '' ?>"<?= $repository === null ? ' aria-current="true"' : '' ?>>
                        <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                        <span>All repositories</span>
                        <em><?= number_format($allFiles) ?></em>
                    </a>
                </li>
                <?php foreach ($assignedSections as $s): $isCurrent = (string) $s['id'] === (string) ($filters['repository'] ?? ''); ?>
                    <li>
                        <a href="<?= $url(['repository' => $s['id'], 'year_level' => '']) ?>" class="rail-link<?= $isCurrent ? ' is-current' : '' ?>"<?= $isCurrent ? ' aria-current="true"' : '' ?>>
                            <i class="<?= esc($repoIcon($s['name']), 'attr') ?>" aria-hidden="true"></i>
                            <span><?= esc($s['name']) ?></span>
                            <em><?= (int) $s['files'] ?><span class="visually-hidden"> <?= (int) $s['files'] === 1 ? 'file' : 'files' ?></span></em>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($assignedSections === []): ?>
                <p class="empty-state empty-sm">No repositories yet. Add one, or run <code>php spark db:seed LibraryStructureSeeder</code>.</p>
            <?php endif; ?>
        </section>

        <section class="sc-card rail-card">
            <div class="rail-head">
                <h2>Subjects</h2>
                <button type="button" class="rail-add" data-modal-open="addSubjectModal" title="Add subject">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i><span class="visually-hidden">Add subject</span>
                </button>
            </div>
            <p class="rail-sub">Sub-folders inside each year level</p>
            <?php if ($subjects === []): ?>
                <p class="empty-state empty-sm">No subjects yet. Files without one go to “General”.</p>
            <?php else: ?>
                <p class="chip-row">
                    <?php foreach ($subjects as $s): ?><span class="chip"><?= esc($s['name']) ?></span><?php endforeach; ?>
                </p>
            <?php endif; ?>
        </section>

        <?php if ($semester !== null): $pct = $semester['tasksTotal'] ? (int) round($semester['tasksDone'] / $semester['tasksTotal'] * 100) : 0; ?>
            <a href="<?= base_url('semester-review') ?>" class="sc-card rail-card rail-semester">
                <span class="rail-semester-top">
                    <strong>Semester review</strong>
                    <span><?= $pct ?>%</span>
                </span>
                <span class="hbar-track progress"><span class="hbar-fill" style="--w: <?= $pct ?>%"></span></span>
                <span class="rail-sub">
                    <?= (int) $semester['reviewed'] ?> of <?= (int) $semester['sections'] ?> repositories checked
                    · <?= (int) $semester['brokenLeft'] ?> missing files · <?= (int) $semester['oldLeft'] ?> old files
                </span>
                <span class="rail-semester-go">Open semester review <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
            </a>
        <?php endif; ?>
    </aside>

    <!-- ============ Main: the files in the chosen repository ============ -->
    <div class="lib-main">
        <section class="sc-card repo-head" aria-labelledby="repoName">
            <span class="repo-head-icon" aria-hidden="true"><i class="<?= esc($repository === null ? 'fa-solid fa-layer-group' : $repoIcon($repository['name']), 'attr') ?>"></i></span>
            <div class="repo-head-text">
                <p class="repo-head-crumb">
                    Student library <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    <?= esc($repository === null ? 'Every repository' : 'Repository') ?>
                </p>
                <h2 id="repoName"><?= esc($repoName) ?></h2>
                <p><?= esc($repository === null
                    ? 'Showing files from every repository. Pick one on the left to add to it or change its details.'
                    : ($repository['description'] !== '' ? $repository['description'] : 'No description yet. Add one so students know what is inside.')) ?></p>
            </div>
            <div class="repo-head-actions">
                <?php if ($repository !== null): ?>
                    <button type="button" class="sc-btn sc-btn-outline sc-btn-sm" data-modal-open="editRepoModal"
                            data-payload="<?= esc(json_encode([
                                'name'        => $repository['name'],
                                'description' => $repository['description'],
                                'updateUrl'   => $repository['updateUrl'],
                            ]), 'attr') ?>">
                        <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit details
                    </button>
                    <?php if ($repository['files'] > 0): ?>
                        <!-- A repository with files can't be deleted (the server refuses too) -->
                        <button type="button" class="sc-btn sc-btn-danger-outline sc-btn-sm" disabled aria-describedby="repoDeleteWhy"
                                title="Has <?= number_format($repository['files']) ?> files. Move or delete them first.">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i> Delete
                        </button>
                        <span class="visually-hidden" id="repoDeleteWhy">
                            Has <?= number_format($repository['files']) ?> <?= $repository['files'] === 1 ? 'file' : 'files' ?>. Move or delete them to delete this repository.
                        </span>
                    <?php else: ?>
                        <button type="button" class="sc-btn sc-btn-danger-outline sc-btn-sm" data-modal-open="deleteRepoModal"
                                data-payload="<?= esc(json_encode(['name' => $repository['name'], 'deleteUrl' => $repository['deleteUrl']]), 'attr') ?>">
                            <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                        </button>
                    <?php endif; ?>
                <?php endif; ?>
                <button type="button" class="sc-btn sc-btn-lg" data-modal-open="uploadModal">
                    <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> <?= $repository === null ? 'Add files' : 'Add a file here' ?>
                </button>
            </div>
        </section>

        <!-- Status tabs (counts are for the chosen repository) -->
        <nav class="status-tabs" aria-label="Filter by status">
            <?php foreach ($cards as $key => [$label, $icon, $value, $note]): ?>
                <a href="<?= $url(['status' => $key]) ?>" class="status-tab status-<?= $key === '' ? 'all' : $key ?><?= $status === $key ? ' is-current' : '' ?>"
                   title="<?= esc($note, 'attr') ?>"<?= $status === $key ? ' aria-current="true"' : '' ?>>
                    <i class="fa-solid <?= $icon ?>" aria-hidden="true"></i>
                    <span><?= esc($label) ?></span>
                    <em><?= stat_value($value) ?></em>
                </a>
            <?php endforeach; ?>
        </nav>

        <?= partial('partials/filters', [
            'action'     => 'my-sections',
            'filters'    => $filters,
            'yearLevels' => $yearLevels,
            'fields'     => ['q', 'year_level', 'sort'],
            'labels'     => ['q' => 'Search', 'year_level' => 'Year level', 'sort' => 'Sort by'],
            'sorts'      => ['newest' => 'Newest first', 'oldest' => 'Oldest first', 'title' => 'Title (A–Z)'],
            'hidden'     => ['repository' => $current['repository'], 'status' => $status],
        ]) ?>

        <section class="sc-card panel">
            <h2 class="panel-title"><?= esc($repoName) ?><?= $yearName !== '' ? ' · ' . esc($yearName) : '' ?></h2>
            <p class="panel-sub">
                <?= count($materials) ?> <?= count($materials) === 1 ? 'file' : 'files' ?><?= $yearName === '' ? ' from every year level' : '' ?>
            </p>

            <?php if ($materials === [] && $hasFilters): ?>
                <p class="empty-state">
                    <i class="fa-solid fa-filter-circle-xmark" aria-hidden="true"></i>
                    No files match these filters<?= $yearName !== '' ? ' in ' . esc($yearName) : '' ?>.
                </p>
            <?php elseif ($materials === []): ?>
                <!-- Empty repository: opens Add files (a file can also be dropped anywhere on the page) -->
                <button type="button" class="drop-empty" data-modal-open="uploadModal">
                    <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                    <strong>No files here yet</strong>
                    <span>Drag a file onto this page, or click to add the first one.</span>
                </button>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="sc-table lib-table">
                        <thead>
                            <tr><th>File</th><th>Where students find it</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($materials as $m): $st = review_pill($m['status']); $icon = file_icon($m['fileType']); $isLink = $m['fileType'] === 'link'; ?>
                                <tr>
                                    <td>
                                        <span class="file-name" data-kind="<?= $icon['kind'] ?>"><i class="<?= $icon['class'] ?>" aria-hidden="true"></i><?= esc($m['title']) ?></span>
                                        <span class="cell-meta">
                                            <?= esc($isLink ? 'Drive link' : (strtoupper((string) $m['fileType']) ?: 'File')) ?><?= ! $isLink && $m['fileSize'] ? ' · ' . format_bytes($m['fileSize']) : '' ?><?= $m['mine'] ? ' · uploaded by you' : '' ?>
                                        </span>
                                        <?php if ($m['fileMissing']): ?>
                                            <p class="small-line file-missing"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> File missing on the server. Use Edit to upload it again.</p>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="lib-path">
                                            <span><?= esc($m['section']) ?></span>
                                            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                            <span><?= esc($m['yearLevel']) ?></span>
                                            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                            <span><?= esc($m['subject']) ?></span>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="pill <?= $st['class'] ?>"><?= esc($st['label']) ?></span>
                                        <?php if ($st['label'] === 'Returned' && $m['returnNote']): ?>
                                            <p class="small-line muted return-note"><?= esc($m['returnNote']) ?></p>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num">
                                        <span class="row-actions">
                                            <?php if (! $m['fileMissing']): ?>
                                                <?php if ($isLink): ?>
                                                    <a href="<?= esc($m['fileUrl'], 'attr') ?>" class="sc-btn sc-btn-outline sc-btn-xs" target="_blank" rel="noopener">Open link<span class="visually-hidden"> <?= esc($m['title']) ?> (new tab)</span></a>
                                                <?php else: ?>
                                                    <a href="<?= esc($m['fileUrl'], 'attr') ?>" class="sc-btn sc-btn-outline sc-btn-xs"
                                                       <?= file_preview_attrs($m['fileUrl'], $m['title'], $m['fileType'], $m['section'] . ' · ' . $m['yearLevel'] . ' · ' . $m['subject'], review_pill($m['status'])['label'] . ($m['fileSize'] ? ' · ' . format_bytes($m['fileSize']) : ''), $m['details']) ?>>View<span class="visually-hidden"> <?= esc($m['title']) ?></span></a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <button type="button" class="sc-btn sc-btn-xs" data-modal-open="editModal"
                                                    data-payload="<?= esc(json_encode([
                                                        'title'       => $m['title'],
                                                        'current'     => $m['fileName'],
                                                        'section'     => $m['section'],
                                                        'sectionId'   => $m['sectionId'],
                                                        'yearLevel'   => $m['yearLevel'],
                                                        'yearLevelId' => $m['yearLevelId'],
                                                        'type'        => $m['fileType'],
                                                        'updateUrl'   => $m['updateUrl'],
                                                        'deleteUrl'   => $m['deleteUrl'],
                                                    ]), 'attr') ?>">Edit<span class="visually-hidden"> <?= esc($m['title']) ?></span></button>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($pageCount > 1): ?>
                <div class="pager">
                    <span>Page <?= (int) $page ?> of <?= (int) $pageCount ?></span>
                    <div>
                        <a class="sc-btn sc-btn-outline sc-btn-sm<?= $page <= 1 ? ' is-disabled' : '' ?>"
                           href="<?= current_url() . '?' . http_build_query(['page' => $page - 1] + $filters) ?>">Previous</a>
                        <a class="sc-btn sc-btn-sm<?= $page >= $pageCount ? ' is-disabled' : '' ?>"
                           href="<?= current_url() . '?' . http_build_query(['page' => $page + 1] + $filters) ?>">Next</a>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<!-- Shown while a file is dragged over the page -->
<div class="drop-overlay" id="dropOverlay" hidden aria-hidden="true">
    <div>
        <i class="fa-solid fa-cloud-arrow-up"></i>
        <strong>Drop to add this file</strong>
        <span><?= esc($repository === null ? 'You will choose where it goes next' : 'It will go into ' . $repoName) ?></span>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('modals') ?>
<?php
// $selected preselects an option (the open repository / year level in the upload form)
$optionList = static fn (array $rows, string $placeholder, string $selected = '') => '<option value="">' . $placeholder . '</option>' . implode('', array_map(
    static fn ($r) => '<option value="' . esc($r['id']) . '"' . ((string) $r['id'] === $selected ? ' selected' : '') . '>' . esc($r['name']) . '</option>', $rows));
$sectionOptions = static fn (string $placeholder, string $selected = '') => $optionList($repositories, $placeholder, $selected);
$yearOptions    = static fn (string $selected = '') => $optionList($yearLevels, 'All years (not year-specific)', $selected);
$typeOptions = '<option value="">Choose type</option>' . implode('', array_map(
    fn ($t) => '<option value="' . esc($t) . '">' . esc($t) . '</option>', $resourceTypes));
$subjectOptions = '<option value="">General (no subject)</option>' . implode('', array_map(
    fn ($s) => '<option value="' . esc($s['id']) . '">' . esc($s['name']) . '</option>', $subjects));
$acceptExt = implode(',', array_map(fn ($e) => '.' . $e, $allowedExt));
$extLabel  = strtoupper(implode(', ', $allowedExt)) . ' · max ' . $maxMb . ' MB';
?>

<!-- Add files (upload) -->
<dialog class="sc-modal modal-lg upload-modal" id="uploadModal" aria-labelledby="uploadTitle">
    <form method="post" action="<?= base_url('my-sections/upload') ?>" enctype="multipart/form-data" id="uploadForm">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="uploadTitle">Add a file to the library</h2>
                <p class="modal-sub">Three quick steps. Students see it after the Secretary / VP and then the President / Adviser approve it.</p>
            </div>
            <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>

        <div class="modal-body">
            <!-- 1. The file -->
            <fieldset class="up-step">
                <legend><span class="up-num">1</span> Choose the file</legend>

                <div>
                    <label class="dropzone" data-dropzone>
                        <input type="file" name="file" class="visually-hidden"
                               accept="<?= esc($acceptExt, 'attr') ?>" data-up-file data-fill-title="uploadTitleInput">
                        <span class="dropzone-empty">
                            <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                            <strong>Drag a file here, or <u>browse</u></strong>
                            <span><?= esc($extLabel) ?></span>
                        </span>
                        <span class="dropzone-file" hidden>
                            <i class="fa-regular fa-file" aria-hidden="true"></i>
                            <span>
                                <strong data-up="name"></strong>
                                <span data-up="meta"></span>
                            </span>
                            <span class="sc-btn sc-btn-outline sc-btn-xs">Change</span>
                        </span>
                    </label>
                    <p class="up-error" data-up="fileError" role="alert" hidden></p>
                </div>
            </fieldset>

            <!-- 2. Where it goes -->
            <fieldset class="up-step">
                <legend><span class="up-num">2</span> Where should students find it?</legend>

                <div class="form-field">
                    <label for="uploadSection">Repository</label>
                    <select id="uploadSection" name="section_id" required data-up-path="section"><?= $sectionOptions('Choose a repository', (string) ($filters['repository'] ?? '')) ?></select>
                    <?php if ($repositories === []): ?>
                        <p class="note note-warn"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>The repositories have not been set up yet. Ask the admin to run the library seeder.</p>
                    <?php endif; ?>
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="uploadYear">Year level</label>
                        <select id="uploadYear" name="year_level_id" data-up-path="year"><?= $yearOptions((string) ($filters['year_level'] ?? '')) ?></select>
                    </div>
                    <div class="form-field">
                        <label for="uploadSubject">Subject</label>
                        <select id="uploadSubject" name="subject_id" data-up-path="subject"><?= $subjectOptions ?></select>
                    </div>
                </div>

                <p class="up-path">
                    <i class="fa-solid fa-folder-tree" aria-hidden="true"></i>
                    <span>Library</span>
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    <strong data-up-crumb="section">Choose a repository</strong>
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    <strong data-up-crumb="year">All years</strong>
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    <strong data-up-crumb="subject">General</strong>
                </p>
            </fieldset>

            <!-- 3. Title -->
            <fieldset class="up-step">
                <legend><span class="up-num">3</span> Give it a clear title</legend>
                <div class="form-field">
                    <label for="uploadTitleInput" class="visually-hidden">Title</label>
                    <input type="text" id="uploadTitleInput" name="title" required maxlength="255" placeholder="e.g. Data Structures – Midterm Reviewer">
                    <span class="muted field-help">Students search by this. It is filled in from the file name; change it if that is unclear.</span>
                </div>
            </fieldset>

            <!-- What happens after -->
            <div class="up-next">
                <span class="up-next-label">After you add it</span>
                <ol>
                    <li class="is-done"><i class="fa-solid fa-check" aria-hidden="true"></i> You add it</li>
                    <li><i class="fa-solid fa-signature" aria-hidden="true"></i> Secretary / VP</li>
                    <li><i class="fa-solid fa-stamp" aria-hidden="true"></i> President / Adviser</li>
                    <li><i class="fa-solid fa-book-open-reader" aria-hidden="true"></i> Published</li>
                </ol>
            </div>
        </div>

        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
            <button type="submit" class="sc-btn"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Add and send for approval</button>
        </div>
    </form>
</dialog>

<!-- New repository -->
<dialog class="sc-modal" id="addRepoModal" aria-labelledby="addRepoTitle">
    <form method="post" action="<?= base_url('my-sections/repositories') ?>">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="addRepoTitle">New repository</h2>
                <p class="modal-sub">A new folder in the student library. It gets the 1st–4th year shelves automatically.</p>
            </div>
            <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <div class="form-field">
                <label for="addRepoName">Repository name</label>
                <input type="text" id="addRepoName" name="name" required maxlength="100" placeholder="e.g. Capstone Projects">
            </div>
            <div class="form-field">
                <label for="addRepoDesc">Description <span class="muted">(optional)</span></label>
                <textarea id="addRepoDesc" name="description" rows="3" maxlength="1000" placeholder="What students will find here"></textarea>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
            <button type="submit" class="sc-btn">Add repository</button>
        </div>
    </form>
</dialog>

<!-- Edit repository -->
<dialog class="sc-modal" id="editRepoModal" aria-labelledby="editRepoTitle">
    <form method="post" data-fill-action="updateUrl">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="editRepoTitle">Edit repository</h2>
                <p class="modal-sub">Change the name or description students see in the library.</p>
            </div>
            <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <div class="form-field">
                <label for="editRepoName">Repository name</label>
                <input type="text" id="editRepoName" name="name" required maxlength="100" data-fill-value="name">
            </div>
            <div class="form-field">
                <label for="editRepoDesc">Description <span class="muted">(optional)</span></label>
                <textarea id="editRepoDesc" name="description" rows="3" maxlength="1000" data-fill-value="description"></textarea>
            </div>
            <p class="note note-warn">
                <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                Files stay where they are. Renaming one of the 8 landing-page repositories drops its landing icon and colour.
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
            <button type="submit" class="sc-btn">Save repository</button>
        </div>
    </form>
</dialog>

<!-- Confirm: delete an empty repository -->
<dialog class="sc-modal" id="deleteRepoModal" aria-labelledby="deleteRepoTitle">
    <form method="post" data-fill-action="deleteUrl">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="deleteRepoTitle">Delete repository</h2>
                <p class="modal-sub">Delete <strong data-fill="name"></strong> from the library?</p>
            </div>
            <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <p class="note note-warn">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                This repository is empty. Students will no longer see it in the library. This cannot be undone.
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
            <button type="submit" class="sc-btn sc-btn-danger">Delete repository</button>
        </div>
    </form>
</dialog>

<!-- Add subject -->
<dialog class="sc-modal" id="addSubjectModal" aria-labelledby="addSubjectTitle">
    <form method="post" action="<?= base_url('my-sections/subjects') ?>">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="addSubjectTitle">Add subject</h2>
                <p class="modal-sub">Folders inside a year level, e.g. “Data Structures”.</p>
            </div>
            <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <div class="form-row">
                <div class="form-field">
                    <label for="subjectCode">Code <span class="muted">(optional)</span></label>
                    <input type="text" id="subjectCode" name="code" maxlength="50" placeholder="e.g. IT 211">
                </div>
                <div class="form-field">
                    <label for="subjectName">Subject name</label>
                    <input type="text" id="subjectName" name="name" required maxlength="150" placeholder="e.g. Data Structures">
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
            <button type="submit" class="sc-btn">Add subject</button>
        </div>
    </form>
</dialog>

<!-- Edit file -->
<dialog class="sc-modal" id="editModal" aria-labelledby="editTitle">
    <form method="post" id="editForm" data-fill-action="updateUrl" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="editTitle">Edit file</h2>
                <p class="modal-sub">Update the material details or replace the uploaded file.</p>
            </div>
            <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>

        <div class="modal-body">
            <div class="form-field">
                <label for="editName">Name</label>
                <input type="text" id="editName" name="title" required maxlength="255" data-fill-value="title">
            </div>

            <div class="form-field">
                <label for="editSection">Section</label>
                <select id="editSection" name="section_id" required data-fill-value="sectionId"><?= $sectionOptions('Choose section') ?></select>
            </div>

            <div class="form-row">
                <div class="form-field">
                    <label for="editYear">Year level</label>
                    <select id="editYear" name="year_level_id" data-fill-value="yearLevelId"><?= $yearOptions() ?></select>
                </div>
                <div class="form-field">
                    <label for="editType">Type</label>
                    <select id="editType" name="resource_type" data-fill-value="type"><?= $typeOptions ?></select>
                </div>
            </div>

            <div class="form-field">
                <label for="editState">Status</label>
                <select id="editState" name="state" data-fill-value="state">
                    <?php foreach ($states as $value => $label): ?>
                        <option value="<?= $value ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-field">
                <span class="field-label">Replace file</span>
                <div class="replace-row">
                    <span>Current <span data-fill="current"></span><span data-replace-name></span></span>
                    <label class="sc-btn sc-btn-outline sc-btn-sm">
                        Choose replacement
                        <input type="file" name="replacement" class="visually-hidden" accept="<?= esc($acceptExt, 'attr') ?>" data-replace-input>
                    </label>
                </div>
            </div>

            <button type="button" class="sc-btn sc-btn-danger-outline sc-btn-sm" data-step="delete">Delete file</button>
        </div>

        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
            <button type="button" class="sc-btn" data-step="save">Save changes</button>
        </div>
    </form>
</dialog>

<!-- Confirm: save details -->
<dialog class="sc-modal" id="saveModal" aria-labelledby="saveTitle">
    <div class="modal-head">
        <div>
            <h2 id="saveTitle">Save changes</h2>
            <p class="modal-sub">Save the changes to this material's details?</p>
        </div>
        <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="modal-body">
        <?= partial('committee/_file_chip', ['withType' => true]) ?>
        <p class="modal-hint">Status: <strong data-fill="stateLabel"></strong></p>
        <p>The material details will be updated. The current file will remain unchanged.</p>
    </div>
    <div class="modal-foot">
        <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
        <button type="button" class="sc-btn" data-submit-form="editForm">Save changes</button>
    </div>
</dialog>

<!-- Confirm: replace file -->
<dialog class="sc-modal" id="replaceModal" aria-labelledby="replaceTitle">
    <div class="modal-head">
        <div>
            <h2 id="replaceTitle">Update material</h2>
            <p class="modal-sub">Replace the current file with the selected replacement?</p>
        </div>
        <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="modal-body">
        <?= partial('committee/_file_chip', ['withType' => true]) ?>
        <dl class="plain-dl">
            <dt>Current file</dt><dd data-fill="originalTitle"></dd>
            <dt>Selected replacement</dt><dd data-fill="replacement"></dd>
        </dl>
        <p>The new file will replace the current version. The material details will be retained.</p>
    </div>
    <div class="modal-foot">
        <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
        <button type="button" class="sc-btn" data-submit-form="editForm">Update material</button>
    </div>
</dialog>

<!-- Confirm: delete -->
<dialog class="sc-modal" id="deleteModal" aria-labelledby="deleteTitle">
    <form method="post" data-fill-action="deleteUrl">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="deleteTitle">Delete file</h2>
                <p class="modal-sub">Permanently delete this file from your assigned section?</p>
            </div>
            <button type="button" class="modal-x" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <?= partial('committee/_file_chip', ['withType' => true]) ?>
            <p class="note note-warn">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                This action cannot be undone. Students will no longer be able to access this material.
            </p>
            <p>The file and its repository details will be deleted.</p>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-modal-close>Cancel</button>
            <button type="submit" class="sc-btn sc-btn-danger">Delete file</button>
        </div>
    </form>
</dialog>

<?= $this->endSection() ?>
