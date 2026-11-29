<?php
/**
 * Login, landing-page style (split screen: campus photo + navy panel on the left, form card on the right).
 * Shown when Auth::THEME is 'landing'. The original design is auth/login.php (copy in auth/backup/).
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= view('auth/_landing_head', ['pageTitle' => 'Sign In']) ?>
</head>
<body class="auth">
    <!-- Login / register result pop-up -->
    <?= view('partials/flash') ?>

    <main class="auth-shell">
        <?= view('auth/_landing_brand', [
            'tagline' => 'Welcome back. Your shelf of reviewers from <span class="auth-highlight">fellow CICS students</span> is waiting.',
        ]) ?>

        <section class="auth-panel">
            <div class="auth-form-wrap">
                <!-- Sign in / Sign up switch -->
                <nav class="auth-tabs" data-active="login" aria-label="Account">
                    <a href="<?= base_url('login') ?>" class="active" aria-current="page">Sign in</a>
                    <a href="<?= base_url('register') ?>">Sign up</a>
                </nav>

                <header class="auth-head">
                    <h2>Welcome back</h2>
                    <p class="auth-muted">Sign in with your G Suite account to open your library.</p>
                </header>

                <form action="<?= base_url('auth/login') ?>" method="post" class="auth-form">
                    <?= csrf_field() ?>

                    <!-- Email (floating label: the label sits inside and slides up) -->
                    <div class="auth-float">
                        <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder=" "
                            value="<?= esc(old('email') ?? session()->getFlashdata('registered_email') ?? '') ?>"
                            pattern="[^@\s]+@g\.batstate-u\.edu\.ph"
                            title="Use your G Suite account (ending in @g.batstate-u.edu.ph)"
                            autocomplete="email"
                            aria-describedby="emailHint"
                            required
                        >
                        <label for="email">G Suite email</label>
                    </div>
                    <small class="auth-hint" id="emailHint">Ends in @g.batstate-u.edu.ph</small>

                    <!-- Password -->
                    <div class="auth-float">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder=" "
                            autocomplete="current-password"
                            required
                        >
                        <label for="password">Password</label>
                        <button type="button" class="auth-eye" data-toggle-password="password" aria-label="Show password">
                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="auth-between">
                        <label class="auth-check">
                            <input type="checkbox" id="remember" name="remember">
                            <span>Keep me signed in</span>
                        </label>
                        <a href="<?= base_url('forgot-password') ?>" class="auth-link">Forgot password?</a>
                    </div>

                    <button type="submit" class="auth-btn auth-btn-gold" data-loading-text="Signing in…">
                        Sign in <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </button>

                    <p class="auth-switch">
                        New to NEXUS? <a href="<?= base_url('register') ?>" class="auth-link">Create an account</a>
                    </p>
                </form>

                <footer class="auth-foot">
                    <ul class="auth-badges">
                        <li><i class="fa-brands fa-google" aria-hidden="true"></i> G Suite only</li>
                        <li><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Checked by Council</li>
                        <li><i class="fa-solid fa-gift" aria-hidden="true"></i> Free</li>
                    </ul>
                    <p class="auth-muted auth-small">
                        Strictly for CICS students. Got any concerns?
                        <a href="mailto:cics@batstate-u.edu.ph" class="auth-link">Contact Council</a>
                    </p>
                </footer>
            </div>
        </section>
    </main>

    <script>
        // Submit: spinner + "Signing in…" / "Creating account…", and no double submit
        document.querySelectorAll('.auth-form').forEach((form) => {
            form.addEventListener('submit', () => {
                const btn = form.querySelector('[data-loading-text]');
                if (!btn) return;
                btn.classList.add('is-loading');
                btn.disabled = true;
                btn.innerHTML = '<span class="auth-spinner" aria-hidden="true"></span>' + btn.dataset.loadingText;
            });
        });

        // Eye icon: small flip when showing / hiding a password
        document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
            btn.addEventListener('click', () => {
                btn.classList.remove('is-flipping');
                void btn.offsetWidth; // restart the animation
                btn.classList.add('is-flipping');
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

    <!-- Circle wipe between Login and Register -->
    <script src="<?= base_url('assets/js/page-transition.js') ?>"></script>
</body>
</html>
