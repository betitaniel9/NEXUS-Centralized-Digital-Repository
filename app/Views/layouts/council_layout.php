<?php
/**
 * Student Council (SC) page shell: sidebar + role banner + page content.
 * Expects: $active, $pageTitle, $pageDesc, $roleName (set by CouncilController::render()).
 * Optional: $workspaceTerm (committee sidebar footer, e.g. '1st semester · AY 2026–2027').
 */
$isCommittee = $roleName === 'Technical Committee';
// committee.css also holds the shared dialog / form styles; pages with pop-ups pass 'useModals' => true
$needsModalCss = $isCommittee || ! empty($useModals);

// Technical Committee has its own workspace; every other SC role shares the approval pages.
$nav = $isCommittee
    ? [
        'dashboard'       => ['Dashboard',       'fa-table-cells-large'],
        'review'          => ['Review',          'fa-clipboard-check'],
        'my-sections'     => ['My sections',     'fa-folder'],
        'semester-review' => ['Semester review', 'fa-list-check'],
    ]
    : [
        'dashboard'   => ['Dashboard',   'fa-table-cells-large'],
        'submissions' => ['Submissions', 'fa-file-signature'],
        'approval'    => ['Approval',    'fa-certificate'],
        'repository'  => ['Repository',  'fa-box-archive'],
    ];

// User management: Advisor only (UserModel::USER_MANAGER)
if (! empty($canManageUsers)) {
    $nav['users'] = ['User Management', 'fa-users-gear'];
}

$roleLabel = strtoupper($isCommittee ? 'Committee' : $roleName);
$userName  = trim((string) ($firstName ?? '')) ?: 'Council member';
$initial   = strtoupper(mb_substr($userName, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($pageTitle) ?> | NEXUS Student Council</title>
    <?= view('partials/favicon') ?>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300..700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= base_url('assets/css/flash.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/council.css') . '?v=' . filemtime(FCPATH . 'assets/css/council.css') ?>">
    <?php if ($needsModalCss): ?>
        <link rel="stylesheet" href="<?= base_url('assets/css/committee.css') . '?v=' . filemtime(FCPATH . 'assets/css/committee.css') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= base_url('assets/css/council-fx.css') . '?v=' . filemtime(FCPATH . 'assets/css/council-fx.css') ?>">
</head>
<body class="sc">
    <a href="#scContent" class="sc-skip">Skip to content</a>
    <?= view('partials/flash') ?>

    <!-- Phone / tablet top bar -->
    <header class="sc-topbar">
        <button type="button" class="sc-menu-btn" aria-controls="scSidebar" aria-expanded="false" aria-label="Open menu">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <img src="<?= base_url('assets/images/CICS-SC-logo.png') ?>" alt="" class="sc-topbar-logo">
        <span class="sc-topbar-title"><?= esc($pageTitle) ?></span>
        <span class="sc-topbar-role"><?= esc($isCommittee ? 'Committee' : $roleName) ?></span>
        <form action="<?= base_url('logout') ?>" method="post" class="sc-topbar-logout">
            <?= csrf_field() ?>
            <button type="submit" aria-label="Log out" title="Log out">
                <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
            </button>
        </form>
    </header>
    <div class="sc-scrim" hidden></div>

    <!-- Sidebar -->
    <aside class="sc-sidebar" id="scSidebar" style="--sidebar-bg: url('<?= base_url('assets/images/862956802_29271179719142378_5690931201079113498_n.jpg') ?>')">
        <div class="sc-sidebar-logo">
            <img src="<?= base_url('assets/images/CICS-SC-logo.png') ?>" alt="CICS Student Council">
        </div>

        <nav class="sc-nav" aria-label="Student Council">
            <?php foreach ($nav as $key => [$label, $icon]): ?>
                <a href="<?= base_url($key) ?>"
                   class="sc-nav-item<?= $active === $key ? ' active' : '' ?>"
                   <?= $active === $key ? 'aria-current="page"' : '' ?>>
                    <i class="fa-solid <?= $icon ?>" aria-hidden="true"></i>
                    <span><?= $label ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <!-- Pinned to the bottom of the sidebar for every role: workspace label, who is signed in, Log out -->
        <div class="sc-sidebar-foot">
            <?php if ($isCommittee): ?>
                <div class="sc-workspace">
                    <p class="sc-workspace-title">Committee workspace</p>
                    <?php if (! empty($workspaceTerm)): ?>
                        <p class="sc-workspace-term"><?= esc($workspaceTerm) ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form action="<?= base_url('logout') ?>" method="post" class="sc-logout">
                <?= csrf_field() ?>
                <div class="sc-user">
                    <span class="sc-user-avatar" aria-hidden="true"><?= esc($initial) ?></span>
                    <span class="sc-user-text">
                        <strong><?= esc($userName) ?></strong>
                        <span><?= esc($roleName) ?></span>
                    </span>
                </div>
                <button type="submit" class="sc-logout-btn">
                    <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                    <span>Log out</span>
                </button>
            </form>
        </div>
    </aside>

    <main class="sc-main" id="scContent" tabindex="-1">
        <!-- Role banner -->
        <header class="sc-banner">
            <div class="sc-banner-text">
                <p class="sc-banner-kicker">CICS SC · <?= esc($roleLabel) ?></p>
                <h1><?= esc(strtoupper($pageTitle)) ?></h1>
                <p class="sc-banner-desc"><?= esc($pageDesc) ?></p>
            </div>
            <div class="sc-banner-mark" aria-hidden="true">
                <span class="sc-banner-role"><?= esc($roleLabel) ?></span>
                <span class="sc-banner-college">college of informatics and computing science</span>
            </div>
        </header>

        <?= $this->renderSection('content') ?>
    </main>

    <!-- Pop-up dialogs (kept outside <main> so the page behind can be dimmed) -->
    <?= $this->renderSection('modals') ?>

    <script src="<?= base_url('assets/js/council.js') . '?v=' . filemtime(FCPATH . 'assets/js/council.js') ?>"></script>
    <?php if ($isCommittee): ?>
        <script src="<?= base_url('assets/js/committee.js') . '?v=' . filemtime(FCPATH . 'assets/js/committee.js') ?>"></script>
    <?php endif; ?>
    <?= $this->renderSection('scripts') ?>
    <script src="<?= base_url('assets/js/council-fx.js') . '?v=' . filemtime(FCPATH . 'assets/js/council-fx.js') ?>"></script>
</body>
</html>
