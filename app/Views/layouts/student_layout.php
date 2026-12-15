<?php
/**
 * Student library shell: navy sidebar (logo, Home + sections, share card) + top bar (search, access pill) + page banner.
 * Expects (set by Student::page()): $isHome, $title, $subtitle, $crumbs [[label, url|null], ...], $backUrl,
 * $activeCat, $activeNav, $categories, $searchQuery, $isLoggedIn, $isContributor, $firstName, $lastName, $email,
 * $isCouncil, $loginUrl, share dialog: $shareOpen, $shareOptions, $registerUrl, $loginShareUrl, $allowedExt, $maxMb.
 * Browsing is public. Sharing notes, liking and saving need an account: guests who click "Submit Resource"
 * are asked to create one (and come back to the form after signing in). Their first shared file makes
 * them a Contributor, and "My submissions" shows where each file is in the review.
 * The home page draws its own hero; every other page gets the navy banner with breadcrumbs.
 * Sections: 'toolbar' (right of the banner heading), 'content', 'modals'.
 */
$asset = static fn (string $path) => base_url($path) . '?v=' . @filemtime(FCPATH . $path);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title) ?> | CICS Nexus Library</title>
    <?= view('partials/favicon') ?>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&family=Caveat:wght@600&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= base_url('assets/css/flash.css') ?>">
    <link rel="stylesheet" href="<?= $asset('assets/css/student.css') ?>">
    <link rel="stylesheet" href="<?= $asset('assets/css/leaderboard.css') ?>">

    <!-- Arriving from the landing page's cursor "click": reveal this page in a circle from the click point
         (same as login.php). Modern browsers draw it over the previous page (view transition);
         older browsers reveal this page on its own. -->
    <script>
        (function () {
            let saved = null;
            try {
                saved = JSON.parse(sessionStorage.getItem('nexusWipe') || 'null');
                sessionStorage.removeItem('nexusWipe');
            } catch (e) { /* storage blocked */ }

            const root = document.documentElement;
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const useCircle = saved && !reduce;

            // Intro (sidebar, top bar, hero, folders; see "Library intro" in student.css) plays when entering
            // the library: from the landing page, login, another site or a typed address.
            // Moving between library pages doesn't replay it.
            const fromLibrary = (() => {
                try {
                    const ref = new URL(document.referrer);
                    return ref.origin === location.origin && /\/student(\/|$)/.test(ref.pathname);
                } catch (e) { return false; }
            })();
            if (!fromLibrary && !reduce) root.classList.add('lib-intro');

            if (useCircle) {
                root.style.setProperty('--wx', (saved.x * window.innerWidth) + 'px');
                root.style.setProperty('--wy', (saved.y * window.innerHeight) + 'px');
            }
            // Opened from a category folder: the circle's edge glows in that folder's colour
            const color = useCircle && typeof saved.color === 'string' && /^#[0-9a-f]{3,8}$/i.test(saved.color) ? saved.color : null;
            if (color) root.style.setProperty('--wipe-color', color);

            // Leaving this page: only the folder / landing circle reveal uses a view transition.
            // Any other link skips it right away, so the browser never freezes the page on a
            // snapshot (that is what made clicks and hovers feel late after changing page).
            window.addEventListener('pageswap', e => {
                if (!e.viewTransition) return;
                let wipe = null;
                try { wipe = sessionStorage.getItem('nexusWipe'); } catch (err) { /* storage blocked */ }
                if (!wipe) e.viewTransition.skipTransition();
            });

            if ('CSSViewTransitionRule' in window) {
                window.addEventListener('pagereveal', e => {
                    if (e.viewTransition) {
                        if (useCircle) root.classList.add('vt-wipe');
                        if (color) root.classList.add('wipe-ring');
                        else e.viewTransition.skipTransition(); // moving around the library: no animation
                    } else if (useCircle) {
                        root.classList.add('wipe-in');
                    }
                });
            } else if (useCircle) {
                root.classList.add('wipe-in');
            }
        })();
    </script>
</head>
<?php
// Background: pattern by page type (data-bg), tinted with the open section's colour (data-tint = c1…c8)
$bgTint = '';
foreach ($categories as $c) {
    if ($activeCat !== null && $c['id'] === $activeCat) {
        $bgTint = $c['color'];
    }
}
?>
<body class="lib<?= $isHome ? ' lib-is-home' : '' ?>" data-bg="<?= esc($bgPage, 'attr') ?>"<?= $bgTint !== '' ? ' data-tint="' . esc($bgTint, 'attr') . '"' : '' ?>>
    <?= view('partials/flash') ?>

    <!-- Sidebar: logo, Home + every section, share card -->
    <aside class="lib-side" id="libSide" aria-label="Library sections">
        <!-- Static background: waves stay put while the list scrolls -->
        <svg class="lib-side-waves" viewBox="0 0 260 120" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 50 C 60 20, 120 80, 260 40 L 260 120 L 0 120 Z" fill="rgba(124, 200, 230, 0.10)"/>
            <path d="M0 80 C 80 50, 150 110, 260 70 L 260 120 L 0 120 Z" fill="rgba(124, 200, 230, 0.16)"/>
        </svg>

        <a href="<?= base_url('student') ?>" class="lib-side-brand">
            <img src="<?= base_url('assets/images/NEXUS-logo.png') ?>" alt="CICS Nexus library home">
        </a>

        <!-- Only this part scrolls; the share card is the end of the scroll -->
        <div class="lib-side-scroll">
        <nav class="lib-side-nav">
            <a href="<?= base_url('student') ?>" class="lib-side-item<?= $isHome ? ' active' : '' ?>"<?= $isHome ? ' aria-current="page"' : '' ?>>
                <i class="fa-solid fa-house" aria-hidden="true"></i>
                <span class="lib-side-name">Home</span>
            </a>
            <?php foreach ($categories as $c): $isActive = $activeCat === $c['id']; ?>
                <a href="<?= base_url('student/folder/' . $c['id']) ?>"
                   class="lib-side-item<?= $isActive ? ' active' : '' ?>"
                   <?= $isActive ? 'aria-current="true"' : '' ?>>
                    <i class="<?= esc($c['icon'], 'attr') ?>" aria-hidden="true"></i>
                    <span class="lib-side-name"><?= esc($c['name']) ?></span>
                    <?php if ($c['files'] > 0): ?>
                        <span class="lib-side-count" aria-label="<?= $c['files'] ?> files"><?= number_format($c['files']) ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if ($isLoggedIn): ?>
            <!-- The student's own lists -->
            <nav class="lib-side-nav lib-side-mine" aria-label="Your library">
                <p class="lib-side-heading">You</p>
                <a href="<?= base_url('student/saved') ?>" class="lib-side-item<?= $activeNav === 'saved' ? ' active' : '' ?>"<?= $activeNav === 'saved' ? ' aria-current="page"' : '' ?>>
                    <i class="fa-regular fa-bookmark" aria-hidden="true"></i>
                    <span class="lib-side-name">Saved</span>
                </a>
                <a href="<?= base_url('student/contributors') ?>" class="lib-side-item<?= $activeNav === 'contributors' ? ' active' : '' ?>"<?= $activeNav === 'contributors' ? ' aria-current="page"' : '' ?>>
                    <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                    <span class="lib-side-name">Top contributors</span>
                </a>
                <?php if ($isContributor): ?>
                    <a href="<?= base_url('student/submissions') ?>" class="lib-side-item<?= $activeNav === 'submissions' ? ' active' : '' ?>"<?= $activeNav === 'submissions' ? ' aria-current="page"' : '' ?>>
                        <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                        <span class="lib-side-name">My submissions</span>
                    </a>
                <?php endif; ?>
                <form action="<?= base_url('logout') ?>" method="post" class="lib-side-logout">
                    <?= csrf_field() ?>
                    <button type="submit" class="lib-side-item">
                        <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                        <span class="lib-side-name">Log out</span>
                    </button>
                </form>
            </nav>
        <?php endif; ?>

        <div class="lib-side-share">
            <i class="fa-solid fa-paper-plane lib-side-share-icon" aria-hidden="true"></i>
            <p class="lib-side-share-title">Share Your Notes</p>
            <p>Help your fellow students by contributing resources.</p>
            <button type="button" class="lib-btn lib-btn-mint" data-share-open>Submit Resource</button>
        </div>
        </div>
    </aside>
    <div class="lib-scrim" hidden></div>

    <div class="lib-shell">
        <!-- Top bar: search + access pill + back to the landing page -->
        <header class="lib-top">
            <button type="button" class="lib-icon-btn lib-menu-btn" aria-controls="libSide" aria-expanded="false" aria-label="Open sections">
                <i class="fa-solid fa-bars" aria-hidden="true"></i>
            </button>

            <form class="lib-search" action="<?= base_url('student/search') ?>" method="get" role="search">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" name="q" value="<?= esc($searchQuery, 'attr') ?>" maxlength="100"
                       placeholder="Search for notes, resources, reviewers, or topics…" aria-label="Search the library">
            </form>

            <div class="lib-top-end">
                <span class="lib-access">
                    <i class="fa-solid fa-globe" aria-hidden="true"></i>
                    <span><strong>Public Access</strong><small>For all CICS students</small></span>
                </span>

                <a href="<?= base_url('/') ?>" class="lib-btn lib-btn-ghost lib-home">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Back to Home</span>
                </a>

                <?php if ($isLoggedIn): ?>
                <div class="lib-user">
                    <button type="button" class="lib-avatar" aria-haspopup="true" aria-expanded="false" aria-controls="libUserMenu"
                            aria-label="Account menu for <?= esc(trim($firstName . ' ' . $lastName), 'attr') ?>">
                        <?= esc(initials($firstName, $lastName)) ?>
                    </button>
                    <div class="lib-user-menu" id="libUserMenu" hidden>
                        <p class="lib-user-name"><?= esc(trim($firstName . ' ' . $lastName)) ?></p>
                        <?php if ($isContributor): ?>
                            <p class="lib-user-role"><i class="fa-solid fa-award" aria-hidden="true"></i> Contributor</p>
                        <?php endif; ?>
                        <p class="lib-user-email"><?= esc($email) ?></p>
                        <a href="<?= base_url('student/saved') ?>" class="lib-user-item">
                            <i class="fa-regular fa-bookmark" aria-hidden="true"></i> Saved
                        </a>
                        <?php if ($isContributor): ?>
                            <a href="<?= base_url('student/submissions') ?>" class="lib-user-item">
                                <i class="fa-solid fa-list-check" aria-hidden="true"></i> My submissions
                            </a>
                        <?php endif; ?>
                        <?php if ($isCouncil): ?>
                            <a href="<?= base_url('dashboard') ?>" class="lib-user-item">
                                <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i> Council dashboard
                            </a>
                        <?php endif; ?>
                        <button type="button" class="lib-user-item" data-password-open>
                            <i class="fa-solid fa-key" aria-hidden="true"></i> Change password
                        </button>
                        <form action="<?= base_url('logout') ?>" method="post">
                            <?= csrf_field() ?>
                            <button type="submit" class="lib-user-item">
                                <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Log out
                            </button>
                        </form>
                    </div>
                </div>
                <?php else: ?>
                <a href="<?= esc($loginUrl, 'attr') ?>" class="lib-btn lib-btn-primary lib-signin">
                    <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i><span>Sign in</span>
                </a>
                <?php endif; ?>
            </div>
        </header>

        <main class="lib-main">
            <?php if (! $isHome): ?>
                <!-- Page banner: breadcrumbs, back, title -->
                <section class="lib-banner">
                    <nav class="lib-crumbs" aria-label="Breadcrumb">
                        <ol>
                            <li><a href="<?= base_url('student') ?>">Library</a></li>
                            <?php foreach ($crumbs as [$label, $url]): ?>
                                <li>
                                    <?php if ($url !== null): ?>
                                        <a href="<?= esc($url, 'attr') ?>"><?= esc($label) ?></a>
                                    <?php else: ?>
                                        <span aria-current="page"><?= esc($label) ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </nav>

                    <header class="lib-head">
                        <?php if ($backUrl !== null): ?>
                            <a href="<?= esc($backUrl, 'attr') ?>" class="lib-back" aria-label="Back">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                        <div class="lib-head-text">
                            <h1><?= esc($title) ?></h1>
                            <?php if ($subtitle !== ''): ?>
                                <p><?= esc($subtitle) ?></p>
                            <?php endif; ?>
                        </div>
                    </header>
                </section>

                <div class="lib-page">
                    <div class="lib-toolbar"><?= $this->renderSection('toolbar') ?></div>
                    <?= $this->renderSection('content') ?>
                </div>
            <?php else: ?>
                <?= $this->renderSection('content') ?>
            <?php endif; ?>
        </main>

        <footer class="lib-foot">
            <span>© <?= date('Y') ?> CICS Nexus · Made by students, checked by Your CICS Student Council.</span>
            <a href="<?= base_url('/') ?>">Back to the NEXUS home page</a>
        </footer>
    </div>

    <?= $this->renderSection('modals') ?>

    <?php if ($isLoggedIn):
        $pwMin = \App\Controllers\Account::MIN_PASSWORD;
        $pwMax = \App\Controllers\Account::MAX_PASSWORD; ?>
    <!-- Change password (account menu) -->
    <dialog class="lib-modal lib-form-modal lib-share-modal" id="libPassword" aria-labelledby="libPasswordTitle"<?= session()->getFlashdata(\App\Controllers\Account::OPEN_DIALOG) ? ' data-autoopen' : '' ?>>
        <form method="post" action="<?= base_url('account/password') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= esc(current_url(true)->__toString(), 'attr') ?>">
            <header class="lib-modal-head">
                <span class="lib-form-icon" aria-hidden="true"><i class="fa-solid fa-key"></i></span>
                <div class="lib-modal-titles">
                    <h2 id="libPasswordTitle">Change password</h2>
                    <p class="lib-muted">For <?= esc($email) ?></p>
                </div>
                <button type="button" class="lib-icon-btn lib-modal-close" data-password-close aria-label="Close">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </header>

            <div class="lib-form-body">
                <div class="lib-field">
                    <label for="libPwCurrent">Current password</label>
                    <input type="password" id="libPwCurrent" name="current_password" required autocomplete="current-password">
                </div>
                <div class="lib-form-row">
                    <div class="lib-field">
                        <label for="libPwNew">New password</label>
                        <input type="password" id="libPwNew" name="new_password" required minlength="<?= $pwMin ?>" maxlength="<?= $pwMax ?>" autocomplete="new-password">
                    </div>
                    <div class="lib-field">
                        <label for="libPwNew2">Confirm new password</label>
                        <input type="password" id="libPwNew2" name="confirm_password" required minlength="<?= $pwMin ?>" maxlength="<?= $pwMax ?>" autocomplete="new-password">
                    </div>
                </div>
                <label class="lib-check">
                    <input type="checkbox" data-password-show>
                    <span>Show passwords</span>
                </label>
                <p class="lib-muted">At least <?= $pwMin ?> characters. You stay signed in on this device.</p>
            </div>

            <footer class="lib-form-foot">
                <button type="button" class="lib-btn lib-btn-outline" data-password-close>Cancel</button>
                <button type="submit" class="lib-btn lib-btn-primary">Change password</button>
            </footer>
        </form>
    </dialog>

    <!-- Report a problem with a file (flag buttons and the preview's Report button; student.js sets the form action).
         Every Student Council role sees reports on their Reports page. -->
    <dialog class="lib-modal lib-form-modal lib-share-modal" id="libReport" aria-labelledby="libReportTitle">
        <form method="post" action="#" data-report-form>
            <?= csrf_field() ?>
            <header class="lib-modal-head">
                <span class="lib-form-icon lib-report-icon" aria-hidden="true"><i class="fa-solid fa-flag"></i></span>
                <div class="lib-modal-titles">
                    <h2 id="libReportTitle">Report a problem</h2>
                    <p class="lib-muted">With <strong data-report-title>this file</strong></p>
                </div>
                <button type="button" class="lib-icon-btn lib-modal-close" data-report-close aria-label="Close">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </header>

            <div class="lib-form-body" data-report-fields>
                <fieldset class="lib-report-reasons">
                    <legend>What's wrong?</legend>
                    <?php foreach (\App\Models\ReportModel::REASONS as $key => [$label, $icon]): ?>
                        <label class="lib-report-reason">
                            <input type="radio" name="reason" value="<?= esc($key, 'attr') ?>" required>
                            <i class="<?= esc($icon, 'attr') ?>" aria-hidden="true"></i>
                            <span><?= esc($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="lib-field">
                    <label for="libReportDetails">Details <span class="lib-muted" data-report-optional>(optional)</span></label>
                    <textarea id="libReportDetails" name="details" rows="3" maxlength="<?= \App\Models\ReportModel::MAX_DETAILS ?>"
                              placeholder="E.g. page 3 is blank, or it belongs in 2nd year"></textarea>
                </div>
                <p class="lib-muted">The Student Council (officers, Technical Committee and Adviser) will see your name with the report.</p>
                <p class="lib-report-error" data-report-error role="alert" hidden></p>
            </div>

            <div class="lib-form-body lib-report-done" data-report-done hidden>
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <p data-report-message role="status"></p>
            </div>

            <footer class="lib-form-foot">
                <button type="button" class="lib-btn lib-btn-outline" data-report-close data-report-cancel>Cancel</button>
                <button type="submit" class="lib-btn lib-btn-primary" data-report-submit>Send report</button>
            </footer>
        </form>
    </dialog>
    <?php endif; ?>


    <?php
    $old       = static fn (string $key) => esc((string) old($key), 'attr');
    $selected  = static fn (string $key, int $id) => (string) old($key) === (string) $id ? ' selected' : '';
    $acceptExt = implode(',', array_map(static fn ($e) => '.' . $e, $allowedExt));
    ?>
    <!-- Share your notes: signed-in students upload here (and become Contributors); guests are asked to create an account -->
    <dialog class="lib-modal lib-form-modal lib-share-modal" id="libShare" aria-labelledby="libShareTitle"<?= $shareOpen ? ' data-autoopen' : '' ?>>
    <?php if ($isLoggedIn): ?>
        <form method="post" action="<?= base_url('student/share') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <header class="lib-modal-head">
                <span class="lib-form-icon" aria-hidden="true"><i class="fa-solid fa-upload"></i></span>
                <div class="lib-modal-titles">
                    <h2 id="libShareTitle">Share your notes</h2>
                    <p class="lib-muted">Sending as <?= esc(trim($firstName . ' ' . $lastName)) ?>. The Technical Committee checks every file, and you can follow it on "My submissions".</p>
                </div>
                <button type="button" class="lib-icon-btn lib-modal-close" data-share-close aria-label="Close">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </header>

            <div class="lib-form-body">
                <div class="lib-field">
                    <span class="lib-label">File</span>
                    <label class="lib-file">
                        <input type="file" name="file" required accept="<?= esc($acceptExt, 'attr') ?>" data-share-file>
                        <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
                        <span>
                            <strong data-share-file-name>Choose a file</strong>
                            <small><?= esc(strtoupper(implode(', ', $allowedExt))) ?> · max <?= (int) $maxMb ?> MB</small>
                        </span>
                    </label>
                </div>

                <div class="lib-field">
                    <label for="shareTitle">Title</label>
                    <input type="text" id="shareTitle" name="title" required maxlength="255"
                           value="<?= $old('title') ?>" placeholder="e.g. Linked lists notes">
                </div>

                <div class="lib-form-row lib-form-row-3">
                    <div class="lib-field">
                        <label for="shareSection">Section</label>
                        <select id="shareSection" name="section_id" required>
                            <option value="">Choose section</option>
                            <?php foreach ($shareOptions['repositories'] as $o): ?>
                                <option value="<?= $o['id'] ?>"<?= $selected('section_id', $o['id']) ?>><?= esc($o['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="lib-field">
                        <label for="shareYear">Year level</label>
                        <select id="shareYear" name="year_level_id">
                            <option value="">All years</option>
                            <?php foreach ($shareOptions['yearLevels'] as $o): ?>
                                <option value="<?= $o['id'] ?>"<?= $selected('year_level_id', $o['id']) ?>><?= esc($o['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="lib-field">
                        <label for="shareSubject">Subject</label>
                        <select id="shareSubject" name="subject_id">
                            <option value="">Not listed / general</option>
                            <?php foreach ($shareOptions['subjects'] as $o): ?>
                                <option value="<?= $o['id'] ?>"<?= $selected('subject_id', $o['id']) ?>><?= esc($o['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="lib-field">
                    <label for="shareNotes">Message for the Committee <span class="lib-muted">(optional)</span></label>
                    <textarea id="shareNotes" name="notes" rows="2" maxlength="1000"
                              placeholder="e.g. The subject isn't listed: it's IT 312 Networking"><?= esc((string) old('notes')) ?></textarea>
                </div>

                <label class="lib-check">
                    <input type="checkbox" name="confirm" value="1" required<?= old('confirm') ? ' checked' : '' ?>>
                    <span>These are my own notes (not from a professor or lecturer), and they may be shared with CICS students.</span>
                </label>
            </div>

            <footer class="lib-form-foot">
                <button type="button" class="lib-btn lib-btn-outline" data-share-close>Cancel</button>
                <button type="submit" class="lib-btn lib-btn-primary" data-share-submit>Send to the Committee</button>
            </footer>
        </form>
    <?php else: ?>
        <div class="lib-share-wrap">
            <header class="lib-modal-head">
                <span class="lib-form-icon" aria-hidden="true"><i class="fa-solid fa-paper-plane"></i></span>
                <div class="lib-modal-titles">
                    <h2 id="libShareTitle">Share your notes</h2>
                    <p class="lib-muted">Create a free account with your school email to share notes and follow their review.</p>
                </div>
                <button type="button" class="lib-icon-btn lib-modal-close" data-share-close aria-label="Close">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </header>

            <div class="lib-form-body">
                <ol class="lib-share-steps">
                    <li>
                        <span class="lib-share-num" aria-hidden="true">1</span>
                        <div>
                            <strong>Create your account</strong>
                            <span>Use your school G Suite email. You'll come right back here after signing in.</span>
                        </div>
                    </li>
                    <li>
                        <span class="lib-share-num" aria-hidden="true">2</span>
                        <div>
                            <strong>Upload your notes</strong>
                            <span>Your account becomes a Contributor account.</span>
                        </div>
                    </li>
                    <li>
                        <span class="lib-share-num" aria-hidden="true">3</span>
                        <div>
                            <strong>Follow the review</strong>
                            <span>"My submissions" shows each step: Committee, Secretary / VP, President / Adviser, then published.</span>
                        </div>
                    </li>
                </ol>

                <div class="lib-share-rules">
                    <p><i class="fa-regular fa-file-lines" aria-hidden="true"></i> <?= esc(strtoupper(implode(', ', $allowedExt))) ?> · max <?= (int) $maxMb ?> MB</p>
                    <p><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Only your own notes, not files from a professor or lecturer.</p>
                </div>
            </div>

            <footer class="lib-form-foot">
                <a href="<?= esc($loginShareUrl, 'attr') ?>" class="lib-btn lib-btn-outline">I have an account</a>
                <a href="<?= esc($registerUrl, 'attr') ?>" class="lib-btn lib-btn-primary" data-share-go>Create account</a>
            </footer>
        </div>
    <?php endif; ?>
    </dialog>

    <?php if (! $isLoggedIn): ?>
        <!-- Guests who tap Save (bookmark): saving needs an account (hearts don't) -->
        <dialog class="lib-modal lib-form-modal lib-share-modal" id="libSaveSignin" aria-labelledby="libSaveTitle" aria-describedby="libSaveText">
            <div class="lib-share-wrap">
                <header class="lib-modal-head">
                    <span class="lib-form-icon" aria-hidden="true"><i class="fa-solid fa-bookmark"></i></span>
                    <div class="lib-modal-titles">
                        <h2 id="libSaveTitle">Sign in to save</h2>
                        <p class="lib-muted" id="libSaveText">
                            You need to sign in to save <strong data-save-title>this material</strong>.
                            Saved files are kept in your account, under "Saved".
                        </p>
                    </div>
                    <button type="button" class="lib-icon-btn lib-modal-close" data-save-close aria-label="Close">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </header>

                <div class="lib-form-body">
                    <p class="lib-save-note">
                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                        You can still like files without an account. Your hearts move to your account when you sign in.
                    </p>
                </div>

                <footer class="lib-form-foot">
                    <a href="<?= esc($registerHereUrl, 'attr') ?>" class="lib-btn lib-btn-outline">Create account</a>
                    <a href="<?= esc($loginUrl, 'attr') ?>" class="lib-btn lib-btn-primary" data-save-go>Sign in</a>
                </footer>
            </div>
        </dialog>
    <?php endif; ?>

    <!-- Loading: progress bar across the top + a card over the page area for slower loads (student.js) -->
    <div class="lib-progress" aria-hidden="true"><span></span></div>
    <div class="lib-loader" role="status" aria-live="polite" hidden>
        <div class="lib-loader-card">
            <span class="lib-spinner" aria-hidden="true"></span>
            <span class="lib-loader-text">Loading…</span>
        </div>
    </div>

    <script src="<?= $asset('assets/js/student.js') ?>"></script>
</body>
</html>
