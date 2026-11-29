<?php
/**
 * Sign up, landing-page style (split screen: campus photo + navy panel on the left, form card on the right).
 * Shown when Auth::THEME is 'landing'. The original design is auth/register.php (copy in auth/backup/).
 */

// Per-field validation errors from the last failed sign-up attempt
$errors   = session()->getFlashdata('errors') ?? [];
$invalid  = fn (string $field) => isset($errors[$field]) ? ' is-invalid' : '';
$errorFor = fn (string $field) => isset($errors[$field])
    ? '<small class="auth-error">' . esc($errors[$field]) . '</small>'
    : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= view('auth/_landing_head', ['pageTitle' => 'Sign Up']) ?>
</head>
<body class="auth">
    <!-- Login / register result pop-up -->
    <?= view('partials/flash') ?>

    <main class="auth-shell">
        <?= view('auth/_landing_brand', [
            'tagline' => 'Join the library made by students, for <span class="auth-highlight">fellow CICS students.</span>',
        ]) ?>

        <section class="auth-panel">
            <div class="auth-form-wrap">
                <!-- Sign in / Sign up switch -->
                <nav class="auth-tabs" data-active="register" aria-label="Account">
                    <a href="<?= base_url('login') ?>">Sign in</a>
                    <a href="<?= base_url('register') ?>" class="active" aria-current="page">Sign up</a>
                </nav>

                <header class="auth-head">
                    <h2>Create your account</h2>
                    <p class="auth-muted">It takes a minute. Use your G Suite account to get started.</p>
                </header>

                <form action="<?= base_url('auth/register') ?>" method="post" class="auth-form">
                    <?= csrf_field() ?>

                    <!-- First + last name side by side (floating labels) -->
                    <div class="auth-row">
                        <div>
                            <div class="auth-float<?= $invalid('first_name') ?>">
                                <i class="fa-regular fa-user" aria-hidden="true"></i>
                                <input type="text" id="first_name" name="first_name" placeholder=" "
                                       value="<?= esc(old('first_name') ?? '') ?>" autocomplete="given-name" required>
                                <label for="first_name">First name</label>
                            </div>
                            <?= $errorFor('first_name') ?>
                        </div>
                        <div>
                            <div class="auth-float<?= $invalid('last_name') ?>">
                                <i class="fa-regular fa-user" aria-hidden="true"></i>
                                <input type="text" id="last_name" name="last_name" placeholder=" "
                                       value="<?= esc(old('last_name') ?? '') ?>" autocomplete="family-name" required>
                                <label for="last_name">Last name</label>
                            </div>
                            <?= $errorFor('last_name') ?>
                        </div>
                    </div>

                    <!-- Email -->
                    <div>
                        <div class="auth-float<?= $invalid('email') ?>">
                            <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                            <input type="email" id="email" name="email" placeholder=" "
                                   value="<?= esc(old('email') ?? '') ?>"
                                   pattern="[^@\s]+@g\.batstate-u\.edu\.ph"
                                   title="Use your G Suite account (ending in @g.batstate-u.edu.ph)"
                                   autocomplete="email" aria-describedby="emailHint" required>
                            <label for="email">G Suite email</label>
                        </div>
                        <?= $errorFor('email') ?: '<small class="auth-hint" id="emailHint">Ends in @g.batstate-u.edu.ph</small>' ?>
                    </div>

                    <!-- Password + strength meter -->
                    <div>
                        <div class="auth-float<?= $invalid('password') ?>">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            <input type="password" id="password" name="password" placeholder=" "
                                   minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="strengthText" required>
                            <label for="password">Password</label>
                            <button type="button" class="auth-eye" data-toggle-password="password" aria-label="Show password">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="auth-strength" data-strength="0" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                        <?= $errorFor('password') ?: '<small class="auth-hint" id="strengthText">At least 8 characters</small>' ?>
                    </div>

                    <!-- Confirm password -->
                    <div>
                        <div class="auth-float<?= $invalid('confirm_password') ?>">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            <input type="password" id="confirm_password" name="confirm_password" placeholder=" "
                                   autocomplete="new-password" required>
                            <label for="confirm_password">Confirm password</label>
                            <button type="button" class="auth-eye" data-toggle-password="confirm_password" aria-label="Show password">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <small id="matchMessage" class="auth-match" aria-live="polite"><?= esc($errors['confirm_password'] ?? '') ?></small>
                    </div>

                    <!-- Terms -->
                    <label class="auth-check">
                        <input type="checkbox" id="terms" name="terms" required>
                        <span>I agree to the <button type="button" class="auth-link" data-terms-open>Terms and Conditions</button></span>
                    </label>
                    <?= $errorFor('terms') ?>

                    <button type="submit" class="auth-btn auth-btn-gold" data-loading-text="Creating account…">
                        Create account <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </button>

                    <p class="auth-switch">
                        Already have an account? <a href="<?= base_url('login') ?>" class="auth-link">Sign in</a>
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

    <!-- Terms and Conditions pop-up -->
    <dialog class="auth-terms" id="termsDialog" aria-labelledby="termsTitle">
        <header class="auth-terms-head">
            <div>
                <h2 id="termsTitle">Terms and Conditions</h2>
                <p class="auth-muted"><strong>Effective Date:</strong> Hulaan mooow</p>
            </div>
            <button type="button" class="auth-terms-close" data-terms-close aria-label="Close">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </header>

        <div class="auth-terms-body">
                    <h3>1. Acceptance of Terms</h3>
                    <p>By accessing and using this website, you acknowledge that you have read, understood, and agreed to comply with these Terms and Conditions. If you do not agree with any part of these terms, please discontinue using the website.</p>

                    <h3>2. Use of the Website</h3>
                    <p>You agree to use this website only for lawful purposes and in accordance with these Terms and Conditions. You must not:</p>
                    <ul>
                        <li>Use the website for fraudulent, harmful, or illegal activities.</li>
                        <li>Attempt to gain unauthorized access to the website or its systems.</li>
                        <li>Disrupt, damage, or interfere with the website's functionality.</li>
                        <li>Upload or distribute malicious software, harmful files, or inappropriate content.</li>
                        <li>Misuse any features, services, or information provided by the website.</li>
                    </ul>

                    <h3>3. User Accounts</h3>
                    <p>Some features of this website may require users to create an account. By registering, you agree to:</p>
                    <ul>
                        <li>Provide accurate and complete information.</li>
                        <li>Maintain the confidentiality of your login credentials.</li>
                        <li>Take responsibility for activities performed through your account.</li>
                        <li>Notify the website administrators of any unauthorized access or suspicious activity.</li>
                    </ul>
                    <p>The website administrators reserve the right to suspend or terminate accounts that violate these Terms and Conditions.</p>

                    <h3>4. Intellectual Property</h3>
                    <p>All website content, including text, graphics, logos, designs, images, and other materials, is protected by applicable intellectual property laws unless otherwise stated.</p>
                    <p>Users may not reproduce, distribute, modify, or use website materials for commercial purposes without prior authorization from the rightful owner.</p>

                    <h3>5. User-Submitted Content</h3>
                    <p>If the website allows users to submit information, documents, images, or other materials, you agree that:</p>
                    <ul>
                        <li>You have the necessary rights or authorization to submit the content.</li>
                        <li>Your submissions do not violate the rights of other individuals or organizations.</li>
                        <li>Your submitted content does not contain harmful, illegal, or misleading material.</li>
                        <li>The website administrators may review, moderate, approve, reject, or remove submitted content when necessary.</li>
                    </ul>

                    <h3>6. Privacy and Data Protection</h3>
                    <p>The collection, processing, storage, and use of personal information are governed by the website's Privacy Policy.</p>
                    <p>By using this website, you acknowledge that certain information may be collected to provide and improve its services, maintain security, and fulfill operational requirements.</p>
                    <p>Personal information will be handled in accordance with applicable data protection laws and regulations.</p>

                    <h3>7. Third-Party Links and Services</h3>
                    <p>This website may contain links to external websites, applications, or third-party services. These links are provided for convenience and informational purposes.</p>
                    <p>We are not responsible for the content, policies, security, or practices of third-party websites. Users are encouraged to review the terms and privacy policies of external services they access.</p>

                    <h3>8. Website Availability</h3>
                    <p>We aim to keep the website accessible and operational. However, we do not guarantee uninterrupted availability.</p>
                    <p>The website may occasionally become unavailable due to maintenance, technical issues, security updates, or circumstances beyond our control.</p>

                    <h3>9. Limitation of Liability</h3>
                    <p>To the extent permitted by applicable law, the website owners, administrators, and developers shall not be held liable for damages, losses, or inconveniences resulting from the use or inability to use the website.</p>
                    <p>Users are responsible for ensuring that their use of the website complies with these Terms and Conditions.</p>

                    <h3>10. Suspension and Termination</h3>
                    <p>We reserve the right to restrict, suspend, or terminate access to the website or specific user accounts if a user violates these Terms and Conditions, engages in unauthorized activities, or threatens the security and integrity of the platform.</p>

                    <h3>11. Changes to These Terms</h3>
                    <p>We reserve the right to update or modify these Terms and Conditions at any time. Any changes will take effect once published on this website.</p>
                    <p>Users are encouraged to review this page periodically to remain informed of any updates.</p>

                    <h3>12. Governing Law</h3>
                    <p>These Terms and Conditions shall be governed by and interpreted in accordance with the applicable laws of the Republic of the Philippines.</p>
                    <p>Any disputes arising from the use of this website shall be handled in accordance with applicable Philippine laws.</p>

                    <h3>13. Contact Information</h3>
                    <p>If you have questions, concerns, or requests regarding these Terms and Conditions, you may contact the website administrators through the contact information provided on this website.</p>

                    <p class="auth-terms-closing"><strong>*** By continuing to access and use this website, you acknowledge that you have read and agreed to these Terms and Conditions.***</strong></p>
        </div>

        <footer class="auth-terms-foot">
            <button type="button" class="auth-btn auth-btn-outline" data-terms-close>Close</button>
            <button type="button" class="auth-btn auth-btn-gold" id="acceptTerms">I agree</button>
        </footer>
    </dialog>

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

        // Terms pop-up; "I agree" ticks the checkbox
        const terms = document.getElementById('termsDialog');
        document.querySelector('[data-terms-open]').addEventListener('click', () => terms.showModal());
        terms.querySelectorAll('[data-terms-close]').forEach((b) => b.addEventListener('click', () => terms.close()));
        terms.addEventListener('click', (e) => { if (e.target === terms) terms.close(); });
        document.getElementById('acceptTerms').addEventListener('click', () => {
            document.getElementById('terms').checked = true;
            terms.close();
        });

        // Check that both passwords match
        const password = document.getElementById('password');
        const confirmPassword = document.getElementById('confirm_password');
        const matchMessage = document.getElementById('matchMessage');

        function checkMatch() {
            if (confirmPassword.value === '') {
                matchMessage.textContent = '';
                matchMessage.classList.remove('ok');
                confirmPassword.setCustomValidity('');
                return;
            }
            const matches = password.value === confirmPassword.value;
            matchMessage.textContent = matches ? 'Passwords match' : 'Passwords do not match';
            matchMessage.classList.toggle('ok', matches);
            confirmPassword.setCustomValidity(matches ? '' : 'Passwords do not match');
        }

        password.addEventListener('input', checkMatch);
        confirmPassword.addEventListener('input', checkMatch);

        // Password strength: 4 bars (length, mixed case, numbers, symbols)
        const meter = document.querySelector('.auth-strength');
        const strengthText = document.getElementById('strengthText');
        const LABELS = ['At least 8 characters', 'Weak', 'Okay', 'Good', 'Strong'];

        password.addEventListener('input', () => {
            const v = password.value;
            let score = 0;
            if (v.length >= 8) {
                score = 1;
                if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
                if (/\d/.test(v)) score++;
                if (/[^A-Za-z0-9]/.test(v) || v.length >= 14) score++;
            }
            meter.dataset.strength = String(score);
            if (strengthText) strengthText.textContent = v === '' ? LABELS[0] : (v.length < 8 ? 'Too short' : LABELS[score]);
        });
    </script>

    <!-- Circle wipe between Login and Register -->
    <script src="<?= base_url('assets/js/page-transition.js') ?>"></script>
</body>
</html>
