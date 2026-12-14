<?= $this->extend('layouts/council_layout') ?>
<?= $this->section('content') ?>
<?php
/**
 * Users (Adviser only): accounts, their roles, add a council member, change roles,
 * block / deactivate / reactivate accounts.
 * @var string       $status   Status filter ('' | active | blocked | deactivated)
 * @var int          $inactive Blocked + deactivated accounts
 * @var list<array> $list   UserModel::listWithRoles()
 * @var list<string> $roles Roles the Adviser may give (UserModel::MANAGEABLE_ROLES)
 * @var string       $manager The role that manages users (UserModel::USER_MANAGER)
 */
$rolePill = static fn (string $r) => match ($r) {
    'Admin'               => 'pill-red',
    'Adviser'             => 'pill-blue',
    'President'           => 'pill-blue',
    'Vice-President'      => 'pill-teal',
    'Secretary'           => 'pill-amber',
    'Technical Committee' => 'pill-green',
    'Contributor'         => 'pill-amber',
    default               => 'pill-gray',
};
$hasFilter = $search !== '' || $role !== '' || $status !== '';
// users.account_status → label + pill
$statusPill = static fn (string $s) => match ($s) {
    'blocked'     => ['Blocked', 'pill-red'],
    'deactivated' => ['Deactivated', 'pill-gray'],
    default       => ['Active', 'pill-green'],
};
?>

<div class="page-head">
    <div>
        <h2 class="page-head-title">Accounts and roles</h2>
        <p class="page-head-sub">Give council roles to students, or create an account for a new officer.</p>
    </div>
    <button type="button" class="sc-btn" data-user-open="addUserModal">
        <i class="fa-solid fa-user-plus" aria-hidden="true"></i> Add council member
    </button>
</div>

<section class="stat-row" aria-label="Summary">
    <?= partial('partials/stat_card', [
        'label' => 'All accounts', 'icon' => 'fa-users',
        'value' => stat_value($stats['total']),
        'note'  => $inactive > 0 ? $inactive . ' blocked or deactivated' : 'All of them can sign in',
    ]) ?>
    <?= partial('partials/stat_card', [
        'label' => 'Council members', 'icon' => 'fa-user-tie',
        'value' => stat_value($stats['council']),
        'note'  => 'Have at least one SC role',
    ]) ?>
    <?= partial('partials/stat_card', [
        'label' => 'Technical Committee', 'icon' => 'fa-clipboard-check',
        'value' => stat_value($stats['committee']),
        'note'  => 'Review student submissions',
    ]) ?>
    <?= partial('partials/stat_card', [
        'label' => 'Students', 'icon' => 'fa-user-graduate',
        'value' => stat_value($stats['students']),
        'note'  => 'Library access',
    ]) ?>
</section>

<form class="sc-card sc-filters" method="get" action="<?= base_url('users') ?>" role="search">
    <div class="filter-field filter-search">
        <label for="usersQ">Search</label>
        <div class="search-box">
            <input type="search" id="usersQ" name="q" placeholder="Name or email…" value="<?= esc($search) ?>">
            <button type="submit" aria-label="Search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
        </div>
    </div>
    <div class="filter-field">
        <label for="usersRole">Role</label>
        <select id="usersRole" name="role" data-autosubmit>
            <option value="">All roles</option>
            <?php foreach ($allRoles as $r): ?>
                <option value="<?= esc($r) ?>"<?= $role === $r ? ' selected' : '' ?>><?= esc($r) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <label for="usersStatus">Status</label>
        <select id="usersStatus" name="status" data-autosubmit>
            <option value="">All statuses</option>
            <?php foreach (['active', 'blocked', 'deactivated'] as $s): ?>
                <option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= $statusPill($s)[0] ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <a href="<?= base_url('users') ?>" class="sc-btn sc-btn-outline filter-clear">Clear Filters</a>
</form>

<section class="sc-card panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Accounts</h2>
            <p class="panel-sub"><?= count($list) ?> <?= count($list) === 1 ? 'account' : 'accounts' ?><?= $hasFilter ? ' match your filters' : '' ?></p>
        </div>
    </div>

    <div class="table-wrap">
        <table class="sc-table users-table">
            <thead>
                <tr><th>Name</th><th>Roles</th><th>Status</th><th>Joined</th><th><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
                <?php if ($list === []): ?>
                    <tr><td colspan="5" class="empty-cell"><?= $hasFilter ? 'No accounts match your filters.' : 'No accounts yet.' ?></td></tr>
                <?php endif; ?>
                <?php foreach ($list as $u):
                    $name    = trim($u['firstName'] . ' ' . $u['lastName']) ?: $u['email'];
                    $isMe    = $u['id'] === $meId;
                    $isAdmin = in_array('Admin', $u['roles'], true);
                    $payload = [
                        'name'      => $name,
                        'email'     => $u['email'],
                        'roles'     => $u['roles'],
                        'isMe'      => $isMe,
                        'actionUrl' => base_url('users/' . $u['id'] . '/roles'),
                    ];
                    $isActive  = $u['status'] === 'active';
                    $statusUrl = base_url('users/' . $u['id'] . '/status');
                    [$statusLabel, $statusClass] = $statusPill($u['status']);
                    $records   = \App\Models\UserModel::recordsLabel($u['records']); // '' = can be deleted
                    $menuId    = 'userMenu' . $u['id'];
                ?>
                    <tr<?= $isActive ? '' : ' class="is-inactive"' ?>>
                        <td>
                            <span class="user-cell">
                                <span class="user-avatar" aria-hidden="true"><?= esc(strtoupper(mb_substr($name, 0, 1))) ?></span>
                                <span>
                                    <span class="cell-title"><?= esc($name) ?><?php if ($isMe): ?> <span class="user-you">You</span><?php endif; ?></span>
                                    <span class="cell-meta"><?= esc($u['email']) ?></span>
                                </span>
                            </span>
                        </td>
                        <td>
                            <span class="role-pills">
                                <?php if ($u['roles'] === []): ?>
                                    <span class="muted">No role</span>
                                <?php endif; ?>
                                <?php foreach ($u['roles'] as $r): ?>
                                    <span class="pill <?= $rolePill($r) ?>"><?= esc($r) ?></span>
                                <?php endforeach; ?>
                            </span>
                        </td>
                        <td>
                            <span class="pill <?= $statusClass ?>"><?= $statusLabel ?></span>
                            <?php if (! $isActive && $u['reason']): ?>
                                <span class="cell-meta user-reason" title="<?= esc($u['reason'], 'attr') ?>"><?= esc($u['reason']) ?></span>
                            <?php endif; ?>
                            <?php if (! $isActive && $u['statusAt']): ?>
                                <span class="cell-meta">Since <?= short_date($u['statusAt']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= $u['registered'] ? short_date($u['registered']) : '—' ?></td>
                        <td class="num">
                            <?php if ($isAdmin): ?>
                                <span class="muted user-locked"><i class="fa-solid fa-lock" aria-hidden="true"></i> Admin</span>
                            <?php else: ?>
                                <!-- ⋮ menu: Edit roles · Reset password · Block/deactivate or Reactivate · Delete -->
                                <div class="row-menu" data-row-menu>
                                    <button type="button" class="row-menu-btn" aria-haspopup="menu" aria-expanded="false"
                                            aria-controls="<?= $menuId ?>" aria-label="Actions for <?= esc($name, 'attr') ?>">
                                        <i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i>
                                    </button>
                                    <div class="row-menu-list" id="<?= $menuId ?>" role="menu" hidden>
                                        <button type="button" role="menuitem" class="row-menu-item" data-user-open="rolesModal"
                                                data-payload="<?= esc(json_encode($payload), 'attr') ?>">
                                            <i class="fa-solid fa-user-pen" aria-hidden="true"></i> Edit roles
                                        </button>

                                        <?php if ($isMe): ?>
                                            <span class="row-menu-note" role="none">
                                                <i class="fa-solid fa-circle-info" aria-hidden="true"></i> You can't deactivate or delete your own account.
                                            </span>
                                        <?php else: ?>
                                            <button type="button" role="menuitem" class="row-menu-item" data-user-open="resetPwModal"
                                                    data-payload="<?= esc(json_encode(['name' => $name, 'email' => $u['email'], 'actionUrl' => base_url('users/' . $u['id'] . '/password')]), 'attr') ?>">
                                                <i class="fa-solid fa-key" aria-hidden="true"></i> Reset password
                                            </button>
                                            <?php if ($isActive): ?>
                                                <button type="button" role="menuitem" class="row-menu-item" data-user-open="statusModal"
                                                        data-payload="<?= esc(json_encode(['name' => $name, 'email' => $u['email'], 'actionUrl' => $statusUrl]), 'attr') ?>">
                                                    <i class="fa-solid fa-user-slash" aria-hidden="true"></i> Block or deactivate
                                                </button>
                                            <?php else: ?>
                                                <form method="post" action="<?= esc($statusUrl, 'attr') ?>" class="inline-form" role="none"
                                                      data-confirm="Reactivate <?= esc($name, 'attr') ?>? They will be able to sign in again.">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="activate">
                                                    <button type="submit" role="menuitem" class="row-menu-item">
                                                        <i class="fa-solid fa-user-check" aria-hidden="true"></i> Reactivate
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <span class="row-menu-sep" role="separator"></span>
                                            <button type="button" role="menuitem" class="row-menu-item is-danger" data-user-open="deleteModal"
                                                    data-payload="<?= esc(json_encode([
                                                        'name'      => $name,
                                                        'email'     => $u['email'],
                                                        'records'   => $records,
                                                        'canDeactivate' => $isActive,
                                                        'statusUrl' => $statusUrl,
                                                        'actionUrl' => base_url('users/' . $u['id'] . '/delete'),
                                                    ]), 'attr') ?>">
                                                <i class="fa-regular fa-trash-can" aria-hidden="true"></i> Delete account
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>

<?= $this->section('modals') ?>
<?php
// What each role can do (shown next to the checkboxes)
$roleHelp = [
    'Adviser'             => 'Final approval and publishing (with the President); manages users',
    'President'           => 'Final approval and publishing (with the Adviser)',
    'Vice-President'      => 'First approval after the committee (with the Secretary)',
    'Secretary'           => 'First approval after the committee (with the Vice President)',
    'Technical Committee' => 'Reviews files, sends accepted ones for approval, manages sections',
    'Contributor'         => 'Student who has shared notes; can follow their submissions',
    'Student'             => 'Library access only',
];
$oldRoles = (array) old('roles');
?>
<!-- Edit roles -->
<dialog class="sc-modal" id="rolesModal" aria-labelledby="rolesTitle">
    <form method="post" data-fill-action="actionUrl">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="rolesTitle">Edit roles</h2>
                <p class="modal-sub"><span data-fill="name"></span> · <span data-fill="email"></span></p>
            </div>
            <button type="button" class="modal-x" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <fieldset class="role-grid">
                <legend class="field-label">Roles</legend>
                <?php foreach ($roles as $r): ?>
                    <label class="role-option">
                        <input type="checkbox" name="roles[]" value="<?= esc($r) ?>">
                        <span>
                            <strong><?= esc($r) ?></strong>
                            <small><?= esc($roleHelp[$r] ?? '') ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <p class="note note-warn" data-self-note hidden>
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                This is your account. You keep the <?= esc($manager) ?> role so there is always someone who can manage users.
            </p>
            <p class="modal-hint">No role checked means the account becomes a Student. Changes apply right away.</p>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-close>Cancel</button>
            <button type="submit" class="sc-btn">Save roles</button>
        </div>
    </form>
</dialog>

<!-- Block / deactivate an account -->
<dialog class="sc-modal" id="statusModal" aria-labelledby="statusTitle">
    <form method="post" data-fill-action="actionUrl">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="statusTitle">Block or deactivate</h2>
                <p class="modal-sub"><span data-fill="name"></span> · <span data-fill="email"></span></p>
            </div>
            <button type="button" class="modal-x" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <fieldset class="role-grid">
                <legend class="field-label">What should happen?</legend>
                <label class="role-option">
                    <input type="radio" name="action" value="block" required data-status-choice>
                    <span>
                        <strong>Block</strong>
                        <small>For misuse, e.g. uploading copied or harmful files. They see your reason when they try to sign in.</small>
                    </span>
                </label>
                <label class="role-option">
                    <input type="radio" name="action" value="deactivate" required data-status-choice>
                    <span>
                        <strong>Deactivate</strong>
                        <small>The account is no longer used, e.g. a graduate or a former officer.</small>
                    </span>
                </label>
            </fieldset>
            <div class="form-field">
                <label for="statusReason">Reason <span class="muted" data-reason-optional>(optional)</span></label>
                <textarea id="statusReason" name="reason" rows="3" maxlength="500"
                          placeholder="e.g. Uploaded a professor's slides as their own notes"></textarea>
            </div>
            <p class="modal-hint">They are signed out right away and can't sign in until you reactivate the account. Their roles, uploads and history are kept.</p>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-close>Cancel</button>
            <button type="submit" class="sc-btn sc-btn-danger">Confirm</button>
        </div>
    </form>
</dialog>

<!-- Delete an account (only accounts with nothing on record; the server checks everything again) -->
<dialog class="sc-modal" id="deleteModal" aria-labelledby="deleteTitle">
    <form method="post" data-fill-action="actionUrl">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="deleteTitle">Delete account</h2>
                <p class="modal-sub"><span data-fill="name"></span> · <span data-fill="email"></span></p>
            </div>
            <button type="button" class="modal-x" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <!-- Shown when the account has uploads / submissions / decisions -->
            <div data-delete-blocked hidden>
                <p class="note note-warn">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <span>This account can't be deleted: it has <strong data-fill="records"></strong> on record, which must stay in the library history. Deactivate it instead; they won't be able to sign in.</span>
                </p>
            </div>

            <!-- Shown when it can be deleted -->
            <div data-delete-allowed hidden>
                <p class="note note-danger">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <span>This permanently deletes the account with its roles, likes and saved files. It can't be undone. If they might come back, deactivate it instead.</span>
                </p>
                <div class="form-field">
                    <label for="deleteConfirm">Type <strong data-fill="email"></strong> to confirm</label>
                    <input type="text" id="deleteConfirm" name="confirm_email" autocomplete="off" spellcheck="false"
                           data-delete-confirm>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-close>Cancel</button>
            <button type="button" class="sc-btn sc-btn-outline" data-delete-deactivate hidden>
                <i class="fa-solid fa-user-slash" aria-hidden="true"></i> Deactivate instead
            </button>
            <button type="submit" class="sc-btn sc-btn-danger" data-delete-submit disabled>Delete permanently</button>
        </div>
    </form>
</dialog>

<!-- Reset password (forgot password: there is no email on this host) -->
<dialog class="sc-modal" id="resetPwModal" aria-labelledby="resetPwTitle">
    <form method="post" data-fill-action="actionUrl">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="resetPwTitle">Reset password</h2>
                <p class="modal-sub"><span data-fill="name"></span> · <span data-fill="email"></span></p>
            </div>
            <button type="button" class="modal-x" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <p class="note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Only do this when the person asked you directly (for example from their school email). Their old password stops working right away.</p>
            <div class="form-row">
                <div class="form-field">
                    <label for="resetPass">Temporary password</label>
                    <input type="password" id="resetPass" name="password" required minlength="<?= \App\Controllers\Account::MIN_PASSWORD ?>" maxlength="<?= \App\Controllers\Account::MAX_PASSWORD ?>" autocomplete="new-password">
                </div>
                <div class="form-field">
                    <label for="resetPass2">Confirm password</label>
                    <input type="password" id="resetPass2" name="confirm_password" required minlength="<?= \App\Controllers\Account::MIN_PASSWORD ?>" maxlength="<?= \App\Controllers\Account::MAX_PASSWORD ?>" autocomplete="new-password">
                </div>
            </div>
            <p class="modal-hint">Share it with them privately, and ask them to choose their own under "Change password" after signing in.</p>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-close>Cancel</button>
            <button type="submit" class="sc-btn">Reset password</button>
        </div>
    </form>
</dialog>

<!-- Add council member -->
<dialog class="sc-modal" id="addUserModal" aria-labelledby="addUserTitle"<?= session()->getFlashdata('openModal') === 'addUserModal' ? ' data-autoopen' : '' ?>>
    <form method="post" action="<?= base_url('users/create') ?>">
        <?= csrf_field() ?>
        <div class="modal-head">
            <div>
                <h2 id="addUserTitle">Add council member</h2>
                <p class="modal-sub">Creates an account they can sign in with right away.</p>
            </div>
            <button type="button" class="modal-x" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <div class="form-row">
                <div class="form-field">
                    <label for="newFirst">First name</label>
                    <input type="text" id="newFirst" name="first_name" required maxlength="255" value="<?= esc((string) old('first_name')) ?>">
                </div>
                <div class="form-field">
                    <label for="newLast">Last name</label>
                    <input type="text" id="newLast" name="last_name" required maxlength="255" value="<?= esc((string) old('last_name')) ?>">
                </div>
            </div>
            <div class="form-field">
                <label for="newEmail">School email</label>
                <input type="email" id="newEmail" name="email" required maxlength="255" placeholder="name@g.batstate-u.edu.ph"
                       value="<?= esc((string) old('email')) ?>">
            </div>
            <div class="form-row">
                <div class="form-field">
                    <label for="newPass">Temporary password</label>
                    <input type="password" id="newPass" name="password" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                <div class="form-field">
                    <label for="newPass2">Confirm password</label>
                    <input type="password" id="newPass2" name="confirm_password" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
            </div>
            <fieldset class="role-grid">
                <legend class="field-label">Roles</legend>
                <?php foreach ($roles as $r): ?>
                    <label class="role-option">
                        <input type="checkbox" name="roles[]" value="<?= esc($r) ?>"<?= in_array($r, $oldRoles, true) ? ' checked' : '' ?>>
                        <span>
                            <strong><?= esc($r) ?></strong>
                            <small><?= esc($roleHelp[$r] ?? '') ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <p class="modal-hint">Share the temporary password with them privately.</p>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-close>Cancel</button>
            <button type="submit" class="sc-btn">Create account</button>
        </div>
    </form>
</dialog>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    // Users page dialogs: "Edit roles" fills from the row's data-payload; "Add council member" opens as is
    (function () {
        let opener = null;

        // This script runs again when council-nav.js swaps the page in: drop the last run's page-wide listeners
        window.__usersPage?.abort();
        window.__usersPage = new AbortController();
        const signal = window.__usersPage.signal;
        document.addEventListener('sc:leave', () => window.__usersPage.abort(), { once: true, signal });

        function open(dialog, btn) {
            opener = btn || null;
            if (!dialog.open) dialog.showModal();
            const first = dialog.querySelector('input:not([type="hidden"]):not([disabled])');
            if (first) first.focus();
        }

        // Puts a row's data (name, email, form URL, roles…) into a dialog
        function fill(dialog, data) {
            const form = dialog.querySelector('form');
            form.reset();
            form.action = data[form.dataset.fillAction] || '';
            dialog.querySelectorAll('[data-fill]').forEach(el => { el.textContent = data[el.dataset.fill] || ''; });

            const roles = data.roles || [];
            dialog.querySelectorAll('input[name="roles[]"]').forEach(box => {
                box.checked = roles.includes(box.value);
                // Your own user-manager (Adviser) role can't be removed (the server checks this too)
                const locked = data.isMe && box.value === <?= json_encode($manager) ?>;
                box.disabled = locked;
                box.closest('.role-option').classList.toggle('is-locked', locked);
            });
            const selfNote = dialog.querySelector('[data-self-note]');
            if (selfNote) selfNote.hidden = !data.isMe;

            if (dialog.id === 'deleteModal') setUpDelete(dialog, data);
        }

        // Delete: allowed only without records; then the email must be typed exactly (the server checks both again)
        function setUpDelete(dialog, data) {
            const blocked = (data.records || '') !== '';
            const confirm = dialog.querySelector('[data-delete-confirm]');
            const submit = dialog.querySelector('[data-delete-submit]');
            const instead = dialog.querySelector('[data-delete-deactivate]');

            dialog.querySelector('[data-delete-blocked]').hidden = !blocked;
            dialog.querySelector('[data-delete-allowed]').hidden = blocked;
            submit.hidden = blocked;
            submit.disabled = true;
            submit.textContent = 'Delete permanently';
            confirm.required = !blocked;
            confirm.disabled = blocked;
            confirm.setCustomValidity('');
            instead.hidden = !(blocked && data.canDeactivate);

            confirm.oninput = () => {
                const ok = confirm.value.trim().toLowerCase() === String(data.email || '').toLowerCase();
                submit.disabled = !ok;
                confirm.setCustomValidity(ok || confirm.value === '' ? '' : 'Type the email exactly as shown.');
            };

            // "Deactivate instead" → the block / deactivate dialog with "Deactivate" picked
            instead.onclick = () => {
                const status = document.getElementById('statusModal');
                dialog.close();
                fill(status, { name: data.name, email: data.email, actionUrl: data.statusUrl });
                const choice = status.querySelector('[data-status-choice][value="deactivate"]');
                choice.checked = true;
                choice.dispatchEvent(new Event('change'));
                open(status, opener);
            };
        }

        document.querySelectorAll('[data-user-open]').forEach(btn => {
            btn.addEventListener('click', () => {
                const dialog = document.getElementById(btn.dataset.userOpen);

                if (btn.dataset.payload) {
                    let data = {};
                    try { data = JSON.parse(btn.dataset.payload); } catch (e) { /* ignore */ }
                    fill(dialog, data);
                }

                // From the ⋮ menu: close it, and return focus to its button when the dialog closes
                const list = btn.closest('.row-menu-list');
                if (list) closeMenus();
                open(dialog, list ? list._toggle : btn);
            });
        });

        // ---- ⋮ row menus ------------------------------------------------------------
        // Each list is moved to <body> once (menu._list keeps the link), so nothing in the
        // table — overflow, transforms, stacking — can clip or hide it
        const rowMenus = [...document.querySelectorAll('[data-row-menu]')];
        let openedAt = 0;

        function closeMenus(except) {
            rowMenus.forEach(menu => {
                if (menu === except) return;
                menu._list.hidden = true;
                menu.querySelector('.row-menu-btn').setAttribute('aria-expanded', 'false');
                menu.classList.remove('is-open');
            });
        }

        // The list is position: fixed (the table scrolls sideways and would clip it):
        // right-aligned under the ⋮ button, or above it when there's no room below
        function place(toggle, list) {
            const r = toggle.getBoundingClientRect();
            const below = window.innerHeight - r.bottom;
            list.style.left = Math.max(8, r.right - list.offsetWidth) + 'px';
            list.style.top = (below < list.offsetHeight + 12
                ? Math.max(8, r.top - list.offsetHeight - 4)
                : r.bottom + 4) + 'px';
        }

        // Scrolling or resizing would leave an open menu floating away from its row
        // (ignores the first moments after opening: moving focus into the menu can nudge the page)
        window.addEventListener('scroll', e => {
            if (Date.now() - openedAt < 300) return;
            if (e.target instanceof Element && e.target.closest('.row-menu-list')) return;
            closeMenus();
        }, { capture: true, signal });
        window.addEventListener('resize', () => closeMenus(), { signal });

        rowMenus.forEach(menu => {
            const toggle = menu.querySelector('.row-menu-btn');
            const list = menu.querySelector('.row-menu-list');
            menu._list = list;
            list._toggle = toggle;
            list.dataset.rowMenuList = '';
            document.body.appendChild(list);
            const items = () => [...list.querySelectorAll('[role="menuitem"]')];

            toggle.addEventListener('click', e => {
                e.stopPropagation();
                const opening = list.hidden;
                closeMenus(menu);
                list.hidden = !opening;
                toggle.setAttribute('aria-expanded', String(opening));
                menu.classList.toggle('is-open', opening);
                if (opening) {
                    openedAt = Date.now();
                    place(toggle, list);
                    items()[0]?.focus({ preventScroll: true });
                }
            });

            // Arrow keys move between items; Escape closes and goes back to the ⋮ button
            list.addEventListener('keydown', e => {
                const all = items();
                const i = all.indexOf(document.activeElement);
                if (e.key === 'ArrowDown') { e.preventDefault(); all[(i + 1) % all.length].focus(); }
                if (e.key === 'ArrowUp') { e.preventDefault(); all[(i - 1 + all.length) % all.length].focus(); }
                if (e.key === 'Escape') { closeMenus(); toggle.focus(); }
            });
        });

        document.addEventListener('click', e => { if (!e.target.closest('[data-row-menu], .row-menu-list')) closeMenus(); }, { signal });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMenus(); }, { signal });

        document.querySelectorAll('dialog.sc-modal:not(#pwModal)').forEach(dialog => { // #pwModal: the shared Change password dialog (council.js)
            dialog.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dialog.close()));
            dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
            dialog.addEventListener('close', () => { if (opener) opener.focus(); });

            dialog.querySelector('form').addEventListener('submit', e => {
                // A disabled checkbox isn't sent: add your locked role back in
                dialog.querySelectorAll('input[name="roles[]"]:disabled:checked').forEach(box => {
                    const keep = document.createElement('input');
                    keep.type = 'hidden';
                    keep.name = 'roles[]';
                    keep.value = box.value;
                    e.target.append(keep);
                });
                const btn = e.target.querySelector('button[type="submit"]');
                btn.disabled = true;
                btn.textContent = 'Saving…';
            });

            if (dialog.hasAttribute('data-autoopen')) open(dialog, null);
        });

        // Block needs a reason (the student sees it); deactivate doesn't
        const reason = document.getElementById('statusReason');
        document.getElementById('statusModal').addEventListener('close', () => {
            reason.required = false;
            document.querySelector('[data-reason-optional]').hidden = false;
        });
        document.querySelectorAll('[data-status-choice]').forEach(radio => {
            radio.addEventListener('change', () => {
                const block = radio.value === 'block' && radio.checked;
                reason.required = block;
                document.querySelector('[data-reason-optional]').hidden = block;
            });
        });

        // "Reactivate": ask first
        document.querySelectorAll('form[data-confirm]').forEach(form => {
            form.addEventListener('submit', e => {
                if (!window.confirm(form.dataset.confirm)) e.preventDefault();
            });
        });
    })();
</script>
<?= $this->endSection() ?>
