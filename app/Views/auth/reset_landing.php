<?php
/**
 * Reset password from an emailed link (Account::resetForm), landing-page style.
 * @var string|null $token null when the link is unknown, used or expired
 * @var string|null $email the account's email
 */
$min = \App\Controllers\Account::MIN_PASSWORD;
$max = \App\Controllers\Account::MAX_PASSWORD;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= view('auth/_landing_head', ['pageTitle' => 'Choose a new password']) ?>
    <style>
        .reset-dead { text-align: center; }
        .reset-dead-icon {
            width: 64px; height: 64px; margin: 0 auto 18px; border-radius: 50%;
            display: grid; place-items: center; font-size: 26px;
            background: rgba(224, 72, 72, 0.1); color: #c43c3c;
        }
        .reset-actions { display: grid; gap: 10px; }
        .reset-actions .auth-btn { text-decoration: none; }
    </style>
</head>
<body class="auth">
    <?= view('partials/flash') ?>

    <main class="auth-shell">
        <?= view('auth/_landing_brand', [
            'tagline' => 'Almost there. Pick a password <span class="auth-highlight">only you know</span>.',
        ]) ?>

        <section class="auth-panel">
            <div class="auth-form-wrap">
                <?php if ($token === null): ?>
                    <div class="reset-dead" role="alert">
                        <span class="reset-dead-icon" aria-hidden="true"><i class="fa-solid fa-link-slash"></i></span>
                        <header class="auth-head">
                            <h2>This link no longer works</h2>
                            <p class="auth-muted">Reset links work once and expire after <?= intdiv(\App\Libraries\PasswordReset::TTL, 60) ?> minutes. Ask for a new one below.</p>
                        </header>
                        <div class="reset-actions">
                            <a href="<?= base_url('forgot-password') ?>" class="auth-btn auth-btn-gold">Send a new link</a>
                            <a href="<?= base_url('login') ?>" class="auth-btn auth-btn-outline">Back to sign in</a>
                        </div>
                    </div>
                <?php else: ?>
                    <header class="auth-head">
                        <h2>Choose a new password</h2>
                        <p class="auth-muted">For <strong><?= esc((string) $email) ?></strong></p>
                    </header>

                    <form action="<?= base_url('reset-password/' . $token) ?>" method="post" class="auth-form">
                        <?= csrf_field() ?>

                        <div class="auth-float">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            <input type="password" id="new_password" name="new_password" placeholder=" "
                                   minlength="<?= $min ?>" maxlength="<?= $max ?>" autocomplete="new-password" required autofocus>
                            <label for="new_password">New password</label>
                            <button type="button" class="auth-eye" data-toggle-password="new_password" aria-label="Show password">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <small class="auth-hint">At least <?= $min ?> characters</small>

                        <div class="auth-float">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            <input type="password" id="confirm_password" name="confirm_password" placeholder=" "
                                   minlength="<?= $min ?>" maxlength="<?= $max ?>" autocomplete="new-password" required>
                            <label for="confirm_password">Confirm new password</label>
                            <button type="button" class="auth-eye" data-toggle-password="confirm_password" aria-label="Show password">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>

                        <button type="submit" class="auth-btn auth-btn-gold" data-loading-text="Saving…">
                            Save new password <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <script>
        document.querySelectorAll('.auth-form').forEach((form) => {
            form.addEventListener('submit', (e) => {
                const a = form.querySelector('#new_password');
                const b = form.querySelector('#confirm_password');
                if (a && b && a.value !== b.value) {
                    e.preventDefault();
                    b.setCustomValidity('The two passwords do not match.');
                    b.reportValidity();
                    b.addEventListener('input', () => b.setCustomValidity(''), { once: true });
                    return;
                }
                const btn = form.querySelector('[data-loading-text]');
                if (!btn) return;
                btn.disabled = true;
                btn.innerHTML = '<span class="auth-spinner" aria-hidden="true"></span>' + btn.dataset.loadingText;
            });
        });

        // Show / hide a password field
        document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const field = document.getElementById(btn.dataset.togglePassword);
                const show = field.type === 'password';
                field.type = show ? 'text' : 'password';
                btn.querySelector('i').className = 'fa-solid ' + (show ? 'fa-eye-slash' : 'fa-eye');
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            });
        });
    </script>
</body>
</html>
