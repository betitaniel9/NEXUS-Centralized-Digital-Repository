<?php
/**
 * Forgot password, landing-page style (same shell as auth/login_landing.php).
 * Asks for the G Suite email and sends a reset link (Account::sendResetLink). After sending,
 * the same page shows "Check your email" (flash resetSentTo).
 */
$sentTo = session()->getFlashdata('resetSentTo');
$minutes = intdiv(\App\Libraries\PasswordReset::TTL, 60);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= view('auth/_landing_head', ['pageTitle' => 'Forgot password']) ?>
    <style>
        .forgot-sent { text-align: center; }
        .forgot-sent-icon {
            width: 64px; height: 64px; margin: 0 auto 18px; border-radius: 50%;
            display: grid; place-items: center; font-size: 26px;
            background: rgba(14, 74, 102, 0.1); color: var(--teal, #0e4a66);
        }
        .forgot-tips { text-align: left; margin: 18px 0 24px; padding-left: 18px; }
        .forgot-tips li { margin-bottom: 6px; }
        .forgot-actions { display: grid; gap: 10px; }
        .forgot-actions .auth-btn { text-decoration: none; }
    </style>
</head>
<body class="auth">
    <?= view('partials/flash') ?>

    <main class="auth-shell">
        <?= view('auth/_landing_brand', [
            'tagline' => 'Locked out? We\'ll email you a link to <span class="auth-highlight">choose a new password</span>.',
        ]) ?>

        <section class="auth-panel">
            <div class="auth-form-wrap">
                <?php if ($sentTo): ?>
                    <div class="forgot-sent" role="status">
                        <span class="forgot-sent-icon" aria-hidden="true"><i class="fa-regular fa-envelope-open"></i></span>
                        <header class="auth-head">
                            <h2>Check your email</h2>
                            <p class="auth-muted">If <strong><?= esc($sentTo) ?></strong> has a NEXUS account, we sent it a link to reset your password.</p>
                        </header>
                        <ul class="forgot-tips auth-muted">
                            <li>The link works once and expires in <?= $minutes ?> minutes.</li>
                            <li>Can't find it? Check your Spam or Promotions folder.</li>
                            <li>Still nothing after a few minutes? Ask the Student Council Adviser to reset it for you.</li>
                        </ul>
                        <div class="forgot-actions">
                            <a href="<?= base_url('login') ?>" class="auth-btn auth-btn-gold">
                                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to sign in
                            </a>
                            <a href="<?= base_url('forgot-password') ?>" class="auth-btn auth-btn-outline">Send another link</a>
                        </div>
                    </div>
                <?php else: ?>
                    <header class="auth-head">
                        <h2>Forgot your password?</h2>
                        <p class="auth-muted">Enter your G Suite email and we'll send you a link to choose a new one.</p>
                    </header>

                    <form action="<?= base_url('forgot-password') ?>" method="post" class="auth-form">
                        <?= csrf_field() ?>

                        <div class="auth-float">
                            <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                placeholder=" "
                                value="<?= esc((string) old('email')) ?>"
                                pattern="[^@\s]+@g\.batstate-u\.edu\.ph"
                                title="Use your G Suite account (ending in @g.batstate-u.edu.ph)"
                                autocomplete="email"
                                aria-describedby="emailHint"
                                required
                                autofocus
                            >
                            <label for="email">G Suite email</label>
                        </div>
                        <small class="auth-hint" id="emailHint">Ends in @g.batstate-u.edu.ph</small>

                        <button type="submit" class="auth-btn auth-btn-gold" data-loading-text="Sending link…">
                            Email me a reset link <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                        </button>

                        <p class="auth-switch">
                            Remembered it? <a href="<?= base_url('login') ?>" class="auth-link">Back to sign in</a>
                        </p>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <script>
        // Submit: spinner + "Sending link…", and no double submit
        document.querySelectorAll('.auth-form').forEach((form) => {
            form.addEventListener('submit', () => {
                const btn = form.querySelector('[data-loading-text]');
                if (!btn) return;
                btn.disabled = true;
                btn.innerHTML = '<span class="auth-spinner" aria-hidden="true"></span>' + btn.dataset.loadingText;
            });
        });
    </script>
</body>
</html>
