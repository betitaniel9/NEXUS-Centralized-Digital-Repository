<?php

namespace App\Controllers;

use App\Libraries\PasswordReset;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * The signed-in user's own account:
 *   POST account/password  change your password (current password + new one twice)
 *   GET  forgot-password          ask for a reset link by email
 *   POST forgot-password          sends it (App\Libraries\PasswordReset)
 *   GET/POST reset-password/{t}   choose a new password from the link
 * Fallback without email: the Adviser resets it on User Management (Users::resetPassword).
 */
class Account extends BaseController
{
    public const MIN_PASSWORD = 8;
    public const MAX_PASSWORD = 72; // bcrypt only uses the first 72 bytes

    /** Flash key that reopens the Change password dialog after a mistake. */
    public const OPEN_DIALOG = 'openPassword';

    public function changePassword(): RedirectResponse
    {
        $back = $this->backUrl();

        $rules = [
            'current_password' => ['label' => 'Current password', 'rules' => 'required'],
            'new_password'     => [
                'label'  => 'New password',
                'rules'  => 'required|min_length[' . self::MIN_PASSWORD . ']|max_length[' . self::MAX_PASSWORD . ']',
                'errors' => ['min_length' => 'The new password needs at least ' . self::MIN_PASSWORD . ' characters.'],
            ],
            'confirm_password' => [
                'label'  => 'Confirm new password',
                'rules'  => 'required|matches[new_password]',
                'errors' => ['matches' => 'The two new passwords do not match.'],
            ],
        ];
        if (! $this->validate($rules)) {
            return $this->failed($back, implode(' ', $this->validator->getErrors()));
        }

        $users = new UserModel();
        $user  = $users->find((int) session()->get('user_id'));
        if ($user === null) {
            return redirect()->to(base_url('login'))->with('error', 'Please sign in again.');
        }

        $current = (string) $this->request->getPost('current_password');
        $new     = (string) $this->request->getPost('new_password');

        if (! password_verify($current, $user['password'])) {
            return $this->failed($back, 'Your current password is incorrect.');
        }
        if (password_verify($new, $user['password'])) {
            return $this->failed($back, 'The new password must be different from your current one.');
        }

        if (! $users->update((int) $user['user_id'], ['password' => password_hash($new, PASSWORD_DEFAULT)])) {
            return $this->failed($back, 'Your password could not be changed due to a server error. Please try again.');
        }

        PasswordReset::cancelOpenLinks((int) $user['user_id']); // emailed links stop working
        session()->regenerate(true); // new session ID after a credential change

        db_connect()->table('activity_logs')->insert([
            'user_id'     => (int) $user['user_id'],
            'action'      => 'password_changed',
            'description' => 'Changed their own password.',
            'entity_type' => 'users',
            'entity_id'   => (int) $user['user_id'],
            'ip_address'  => $this->request->getIPAddress(),
        ]);

        return redirect()->to($back)->with('success', 'Your password was changed. Use the new one the next time you sign in.');
    }

    public function forgot()
    {
        if (session()->get('isLoggedIn')) {
            return redirect()->to(base_url(UserModel::homeFor(session()->get('roles') ?? [])))
                ->with('error', 'You are signed in. Use "Change password" in your account menu.');
        }

        return view('auth/forgot_landing');
    }

    /**
     * POST forgot-password: emails a reset link. The answer is the same whether or not the email
     * has an account, so this page can't be used to find out who is registered.
     */
    public function sendResetLink(): RedirectResponse
    {
        $email = strtolower(trim((string) $this->request->getPost('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! str_ends_with($email, '@g.batstate-u.edu.ph')) {
            return redirect()->to(base_url('forgot-password'))->withInput()
                ->with('error', 'Please enter your G Suite email (ending in @g.batstate-u.edu.ph).');
        }

        $reset = (new PasswordReset())->request($email, $this->request->getIPAddress());
        if ($reset !== null && ! $this->sendResetEmail($reset['user'], $reset['token'])) {
            return redirect()->to(base_url('forgot-password'))->withInput()
                ->with('error', 'We could not send the email right now. Please try again in a few minutes, or ask the Student Council Adviser to reset your password.');
        }

        return redirect()->to(base_url('forgot-password'))->with('resetSentTo', $email);
    }

    /** GET reset-password/{token}: the "choose a new password" form, or a notice that the link no longer works. */
    public function resetForm(string $token)
    {
        $row = (new PasswordReset())->find($token);

        return view('auth/reset_landing', [
            'token' => $row ? $token : null,
            'email' => $row['email'] ?? null,
        ]);
    }

    /** POST reset-password/{token}: sets the new password, then back to sign in. */
    public function resetPassword(string $token): RedirectResponse
    {
        $resets = new PasswordReset();
        if ($resets->find($token) === null) {
            return redirect()->to(base_url('reset-password/' . rawurlencode($token)));
        }

        $rules = [
            'new_password'     => [
                'label'  => 'New password',
                'rules'  => 'required|min_length[' . self::MIN_PASSWORD . ']|max_length[' . self::MAX_PASSWORD . ']',
                'errors' => ['min_length' => 'The new password needs at least ' . self::MIN_PASSWORD . ' characters.'],
            ],
            'confirm_password' => [
                'label'  => 'Confirm new password',
                'rules'  => 'required|matches[new_password]',
                'errors' => ['matches' => 'The two passwords do not match.'],
            ],
        ];
        if (! $this->validate($rules)) {
            return redirect()->to(base_url('reset-password/' . $token))
                ->with('error', 'Password not changed. ' . implode(' ', $this->validator->getErrors()));
        }

        $userId = $resets->complete($token, (string) $this->request->getPost('new_password'));
        if ($userId === null) {
            return redirect()->to(base_url('reset-password/' . $token))
                ->with('error', 'Password not changed due to a server error. Please try again.');
        }

        db_connect()->table('activity_logs')->insert([
            'user_id'     => $userId,
            'action'      => 'password_reset_link',
            'description' => 'Set a new password with an emailed reset link.',
            'entity_type' => 'users',
            'entity_id'   => $userId,
            'ip_address'  => $this->request->getIPAddress(),
        ]);

        return redirect()->to(base_url('login'))
            ->with('success', 'Your password was changed. Sign in with your new password.');
    }

    /** Sends the reset link (SMTP settings come from .env: email.*). */
    private function sendResetEmail(array $user, string $token): bool
    {
        $config = config('Email');
        $from   = $config->fromEmail ?: $config->SMTPUser;
        if ($from === '') {
            log_message('error', 'Password reset email not sent: set email.fromEmail / email.SMTPUser in .env.');

            return false;
        }

        $link  = base_url('reset-password/' . $token);
        $name  = (string) ($user['first_name'] ?? '');
        $email = service('email');
        $email->setFrom($from, $config->fromName ?: 'CICS NEXUS');
        $email->setTo($user['email']);
        $email->setSubject('Reset your NEXUS password');
        $email->setMailType('html');
        $email->setMessage(view('emails/password_reset', ['name' => $name, 'link' => $link, 'minutes' => intdiv(PasswordReset::TTL, 60)]));
        $email->setAltMessage(
            'Hi ' . $name . ",\n\nSomeone (hopefully you) asked to reset your CICS NEXUS password.\n"
            . 'Open this link within ' . intdiv(PasswordReset::TTL, 60) . " minutes to choose a new one:\n" . $link
            . "\n\nIf you didn't ask for this, ignore this email; your password stays the same."
        );

        if (! $email->send(false)) {
            log_message('error', 'Password reset email failed: ' . strip_tags($email->printDebugger(['headers'])));

            return false;
        }

        return true;
    }

    private function failed(string $back, string $message): RedirectResponse
    {
        return redirect()->to($back)->with('error', 'Password not changed. ' . $message)->with(self::OPEN_DIALOG, true);
    }

    /** The page the dialog was opened on (same site only), else the user's home page. */
    private function backUrl(): string
    {
        $from = (string) $this->request->getPost('back');
        $site = parse_url(base_url());
        $url  = parse_url($from);

        if ($from !== '' && ($url['host'] ?? '') === ($site['host'] ?? '') && ! str_contains($url['path'] ?? '', 'account/')) {
            return $from;
        }

        return base_url(UserModel::homeFor(session()->get('roles') ?? []));
    }
}
