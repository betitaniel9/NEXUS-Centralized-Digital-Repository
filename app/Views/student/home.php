<?= $this->extend('layouts/student_layout') ?>
<?= $this->section('content') ?>

<!-- Hero: navy over the campus photo -->
<section class="home-hero" style="--hero-img: url('<?= base_url('assets/images/Hostel-pic.png') ?>')">
    <div class="home-hero-copy">
        <p class="home-eyebrow">CICS Nexus</p>
        <h1>Your One-Stop Repository <br>for <span>Academic Success</span></h1>
        <p class="home-lead">Access study materials, guides, templates and more, all in one place. Built for CICS students, by CICS students.</p>
        <ul class="home-pills" aria-label="What you can do">
            <li><i class="fa-solid fa-book-open" aria-hidden="true"></i> Learn</li>
            <li><i class="fa-solid fa-user-group" aria-hidden="true"></i> Share</li>
            <li><i class="fa-solid fa-rocket" aria-hidden="true"></i> Grow Together</li>
        </ul>
    </div>
    <p class="home-tagline" aria-hidden="true">Learn · Share · Grow</p>

    <!-- Live numbers in glass chips -->
    <dl class="home-stats">
        <?php foreach ($stats as $st): ?>
            <div class="home-stat">
                <dt><?= esc($st['label']) ?></dt>
                <dd><?= esc($st['value']) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
</section>

<!-- Browse by category -->
<section class="home-section" aria-labelledby="homeCats">
    <header class="home-section-head">
        <h2 id="homeCats"><i class="fa-solid fa-table-cells-large" aria-hidden="true"></i> Browse by Category</h2>
    </header>

    <?php if ($sections === []): ?>
        <div class="lib-empty">
            <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
            <p>There are no sections in the library yet.</p>
        </div>
    <?php else: ?>
        <ul class="cat-grid">
            <?php foreach ($sections as $i => $s): ?>
                <li style="--i: <?= (int) $i ?>">
                    <!-- Folder: back panel + tab (.cat-back), papers (.cat-paper), front flap (.cat-front).
                         Hover opens it part way; click opens it fully, then the next page circles in (student.js). -->
                    <a href="<?= esc($s['url'], 'attr') ?>" class="cat-card <?= $s['color'] ?>" data-folder-open>
                        <span class="cat-back" aria-hidden="true"></span>
                        <span class="cat-paper cat-paper-1" aria-hidden="true"></span>
                        <span class="cat-paper cat-paper-2" aria-hidden="true"></span>
                        <span class="cat-front">
                            <span class="cat-icon" aria-hidden="true"><i class="<?= esc($s['icon'], 'attr') ?>"></i></span>
                            <span class="cat-name"><?= esc($s['name']) ?></span>
                            <span class="cat-desc"><?= esc($s['description']) ?></span>
                            <span class="cat-foot">
                                <span class="cat-count"><?= esc($s['files']) ?></span>
                                <span class="cat-go" aria-hidden="true"><i class="fa-solid fa-arrow-right"></i></span>
                            </span>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<div class="home-split">
    <!-- Recently uploaded -->
    <section class="home-panel" aria-labelledby="homeLatest">
        <header class="home-section-head">
            <h2 id="homeLatest"><i class="fa-regular fa-clock" aria-hidden="true"></i> Recently Uploaded</h2>
        </header>

        <?php if ($latest === []): ?>
            <p class="lib-muted home-none">Nothing has been published yet. Be the first to share your notes!</p>
        <?php else: ?>
            <ul class="latest-list">
                <?php foreach ($latest as $i => $f): ?>
                    <li class="latest-item <?= $f['color'] ?>" style="--i: <?= (int) $i ?>">
                        <span class="file-badge" aria-hidden="true"><?= esc($f['badge']) ?></span>
                        <div class="latest-main">
                            <span class="latest-title"><?= esc($f['title']) ?></span>
                            <span class="latest-path"><?= esc($f['path']) ?></span>
                            <span class="file-quick">
                                <span title="Shared by"><i class="fa-<?= $f['byContributor'] ? 'regular fa-user' : 'solid fa-building-columns' ?>" aria-hidden="true"></i><span class="visually-hidden">Shared by </span><?= esc($f['by']) ?></span>
                            </span>
                        </div>
                        <span class="latest-meta" title="<?= esc($f['added'], 'attr') ?>"><?= esc($f['ago'] ?: $f['added']) ?></span>
                        <div class="latest-actions">
                            <?= partial('student/_reactions', ['f' => $f, 'isLoggedIn' => $isLoggedIn, 'loginUrl' => $loginUrl]) ?>
                            <?php if ($f['preview'] === 'link'): ?>
                                <a href="<?= esc($f['viewUrl'], 'attr') ?>" target="_blank" rel="noopener" class="lib-btn lib-btn-outline lib-btn-sm">
                                    <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                    <span>Open</span><span class="visually-hidden"> <?= esc($f['title']) ?> (new tab)</span>
                                </a>
                            <?php else: ?>
                                <button type="button" class="lib-btn lib-btn-outline lib-btn-sm" data-preview
                                        data-title="<?= esc($f['title'], 'attr') ?>"
                                        data-path="<?= esc($f['path'], 'attr') ?>"
                                        data-badge="<?= esc($f['badge'], 'attr') ?>"
                                        data-color="<?= $f['color'] ?>"
                                        data-kind="<?= $f['preview'] ?>"
                                        data-meta="<?= esc($f['typeName'] . ' · ' . $f['size'] . ' · Published ' . $f['published'], 'attr') ?>"
                                        data-info="<?= esc($f['info'], 'attr') ?>"
                                        <?php if ($isLoggedIn): ?>data-report-url="<?= esc($f['reportUrl'], 'attr') ?>"<?php endif; ?>
                                        data-view-url="<?= esc($f['viewUrl'], 'attr') ?>"
                                        data-download-url="<?= esc($f['downloadUrl'], 'attr') ?>">
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                    <span>View</span><span class="visually-hidden"> <?= esc($f['title']) ?></span>
                                </button>
                            <?php endif; ?>
                            <a href="<?= esc($f['downloadUrl'], 'attr') ?>" class="lib-btn lib-btn-soft lib-btn-sm"
                               <?= $f['preview'] === 'link' ? 'target="_blank" rel="noopener"' : '' ?>>
                                <i class="fa-solid fa-download" aria-hidden="true"></i>
                                <span>Download</span><span class="visually-hidden"> <?= esc($f['title']) ?></span>
                            </a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <div class="home-aside">
        <!-- Announcements -->
        <section class="home-panel" aria-labelledby="homeNews">
            <header class="home-section-head">
                <h2 id="homeNews"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> Announcements</h2>
            </header>
            <ul class="news-list">
                <?php foreach ($announcements as $a): ?>
                    <li>
                        <span class="news-title"><?= esc($a['title']) ?></span>
                        <time datetime="<?= esc($a['date'], 'attr') ?>"><?= esc(date('M j, Y', strtotime($a['date']))) ?></time>
                        <?php if (! empty($a['body'])): ?>
                            <p class="news-body"><?= esc($a['body']) ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <!-- Contribute -->
        <section class="impact-card" aria-labelledby="homeImpact">
            <span class="impact-icon" aria-hidden="true"><i class="fa-solid fa-people-group"></i></span>
            <div>
                <h2 id="homeImpact">Contribute &amp; Make an Impact</h2>
                <p>Share your notes, templates and resources to help your fellow CICS students.</p>
                <button type="button" class="lib-btn lib-btn-primary lib-btn-sm" data-share-open>
                    Submit a Resource <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </button>
            </div>
            <i class="fa-solid fa-seedling impact-plant" aria-hidden="true"></i>
        </section>

        <!-- Trust note -->
        <p class="trust-card">
            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
            <span><strong>Trusted by CICS Students</strong><small>Every file is checked by your Student Council before it is published.</small></span>
        </p>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('modals') ?>
<?= view('student/_preview') ?>
<?= $this->endSection() ?>
