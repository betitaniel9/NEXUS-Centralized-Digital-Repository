<?php
/**
 * Student library shell: navy sidebar (logo, Home + sections, share card) + top bar (search, access pill) + page banner.
 * Expects (set by Student::page()): $isHome, $title, $subtitle, $crumbs [[label, url|null], ...], $backUrl,
 * $activeCat, $categories, $searchQuery, $isLoggedIn, $firstName, $lastName, $email, $isCouncil,
 * share form: $shareOpen, $shareOptions, $emailDomain, $allowedExt, $maxMb.
 * The library is public and students never sign in: "Submit Resource" opens a form asking for their name
 * and school G Suite email. Signed-in Council members still get their account menu.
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

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&family=Caveat:wght@600&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= base_url('assets/css/flash.css') ?>">
    <link rel="stylesheet" href="<?= $asset('assets/css/student.css') ?>">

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
                        <p class="lib-user-email"><?= esc($email) ?></p>
                        <?php if ($isCouncil): ?>
                            <a href="<?= base_url('dashboard') ?>" class="lib-user-item">
                                <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i> Council dashboard
                            </a>
                        <?php endif; ?>
                        <form action="<?= base_url('logout') ?>" method="post">
                            <?= csrf_field() ?>
                            <button type="submit" class="lib-user-item">
                                <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Log out
                            </button>
                        </form>
                    </div>
                </div>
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

    <?php
    $old       = static fn (string $key) => esc((string) old($key), 'attr');
    $selected  = static fn (string $key, $id) => (string) old($key) === (string) $id ? ' selected' : '';
    $acceptExt = implode(',', array_map(static fn ($e) => '.' . $e, $allowedExt));
    ?>
    <!-- Share your notes (no sign-in: name + school email) -->
    <dialog class="lib-modal lib-form-modal" id="libShare" aria-labelledby="libShareTitle"<?= $shareOpen ? ' data-autoopen' : '' ?>>
        <form method="post" action="<?= base_url('student/share') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <header class="lib-modal-head">
                <span class="lib-form-icon" aria-hidden="true"><i class="fa-solid fa-upload"></i></span>
                <div class="lib-modal-titles">
                    <h2 id="libShareTitle">Share your notes</h2>
                    <p class="lib-muted">No account needed. The Technical Committee checks every file before it is added.</p>
                </div>
                <button type="button" class="lib-icon-btn lib-modal-close" data-share-close aria-label="Close">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </header>

            <div class="lib-form-body">
                <!-- Left empty by people; bots fill it in -->
                <div class="lib-hp" aria-hidden="true">
                    <label for="shareWebsite">Website</label>
                    <input type="text" id="shareWebsite" name="website" tabindex="-1" autocomplete="off">
                </div>

                <div class="lib-form-row">
                    <div class="lib-field">
                        <label for="shareName">Your name</label>
                        <input type="text" id="shareName" name="full_name" required minlength="2" maxlength="120"
                               autocomplete="name" value="<?= $old('full_name') ?>" placeholder="Juan Dela Cruz">
                    </div>
                    <div class="lib-field">
                        <label for="shareEmail">School email</label>
                        <input type="email" id="shareEmail" name="email" required maxlength="255" autocomplete="email"
                               value="<?= $old('email') ?>" placeholder="yourname<?= esc($emailDomain, 'attr') ?>"
                               data-domain="<?= esc($emailDomain, 'attr') ?>">
                        <span class="lib-help">Only <?= esc($emailDomain) ?> addresses are accepted.</span>
                    </div>
                </div>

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
    </dialog>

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
