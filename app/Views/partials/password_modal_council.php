<?php
/**
 * Change password dialog for the SC pages (opened from "Change password" in the sidebar; council.js).
 * Lives inside #scModals, so after a mistake the swapped-in page reopens it (data-autoopen).
 */
$open = (bool) session()->getFlashdata(\App\Controllers\Account::OPEN_DIALOG);
$min  = \App\Controllers\Account::MIN_PASSWORD;
$max  = \App\Controllers\Account::MAX_PASSWORD;
?>
<dialog class="sc-modal" id="pwModal" aria-labelledby="pwTitle"<?= $open ? ' data-autoopen' : '' ?>>
    <form method="post" action="<?= base_url('account/password') ?>" data-pw-form>
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="" data-pw-back>
        <div class="modal-head">
            <div>
                <h2 id="pwTitle">Change password</h2>
                <p class="modal-sub">For <?= esc((string) session()->get('email')) ?></p>
            </div>
            <button type="button" class="modal-x" data-pw-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
            <div class="form-field">
                <label for="pwCurrent">Current password</label>
                <input type="password" id="pwCurrent" name="current_password" required autocomplete="current-password">
            </div>
            <div class="form-row">
                <div class="form-field">
                    <label for="pwNew">New password</label>
                    <input type="password" id="pwNew" name="new_password" required minlength="<?= $min ?>" maxlength="<?= $max ?>" autocomplete="new-password">
                </div>
                <div class="form-field">
                    <label for="pwNew2">Confirm new password</label>
                    <input type="password" id="pwNew2" name="confirm_password" required minlength="<?= $min ?>" maxlength="<?= $max ?>" autocomplete="new-password">
                </div>
            </div>
            <label class="pw-show"><input type="checkbox" data-pw-show> Show passwords</label>
            <p class="modal-hint">At least <?= $min ?> characters. You stay signed in on this device.</p>
        </div>
        <div class="modal-foot">
            <button type="button" class="sc-btn sc-btn-outline" data-pw-close>Cancel</button>
            <button type="submit" class="sc-btn">Change password</button>
        </div>
    </form>
</dialog>
