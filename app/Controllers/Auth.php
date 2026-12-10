<?php

namespace App\Controllers;

use App\Models\InteractionModel;
use App\Models\UserModel;

class Auth extends BaseController
{
    /** Only BatStateU G Suite accounts may sign up or sign in. */
    private const EMAIL_DOMAIN = '@g.batstate-u.edu.ph';

    /**
     * Login / register design:
     *   'landing'  = new landing-page style (auth/login_landing.php, auth/register_landing.php, css/auth_landing.css)
     *   'original' = the first design (auth/login.php, auth/register.php, css/login.css + register.css)
     * To go back to the original, change this to 'original'. Copies of the original files are in
     * app/Views/auth/backup/ and public/assets/css/backup/.
     */
    private const THEME = 'landing';

    /** Session keys set at login and removed at logout (or when the account is blocked / deactivated). */
    public const LOGIN_KEYS = ['isLoggedIn', 'user_id', 'first_name', 'last_name', 'email', 'roles', 'council_role'];

    /** Session key: library page to go back to after signing in (e.g. the share form). */
    public const AFTER_LOGIN = 'after_login';

    /**
     * Turns a ?next= value / previous URL into a library path that is safe to redirect to after login,
     * e.g. 'student?share=1' or 'student/folder/3'. Anything else (other sites, other pages) → null.
     */
    public static function safeNext(?string $next): ?string
    {
        $next = trim((string) $next);
        if ($next === '') {
            return null;
        }

        // Full URL of this site → path relative to the site root
        if (preg_match('#^https?://#i', $next)) {
            $site = parse_url(base_url());
            $url  = parse_url($next);
            if (($url['host'] ?? '') !== ($site['host'] ?? '')) {
                return null;
            }
            $root = rtrim($site['path'] ?? '', '/');
            $path = $url['path'] ?? '';
            if ($root !== '' && str_starts_with($path, $root)) {
                $path = substr($path, strlen($root));
            }
            $next = $path . (isset($url['query']) ? '?' . $url['query'] : '');
        }

        $next = ltrim($next, '/');
        if (str_starts_with($next, 'index.php/')) {
            $next = substr($next, strlen('index.php/'));
        }

        return preg_match('#^student(/[A-Za-z0-9_\-/]*)?(\?[A-Za-z0-9_=&%\-.+]*)?$#', $next) ? $next : null;
    }

    public function login()
    {
        if (session()->get('isLoggedIn')) {
            return redirect()->to(base_url(UserModel::homeFor(session()->get('roles') ?? [])));
        }
        $this->rememberNext();

        return view(self::THEME === 'landing' ? 'auth/login_landing' : 'auth/login');
    }

    public function register()
    {
        if (session()->get('isLoggedIn')) {
            return redirect()->to(base_url(UserModel::homeFor(session()->get('roles') ?? [])));
        }
        $this->rememberNext();

        return view(self::THEME === 'landing' ? 'auth/register_landing' : 'auth/register');
    }

    /** login?next=… / register?next=…: where to go after signing in (kept across register → login). */
    private function rememberNext(): void
    {
        $next = self::safeNext($this->request->getGet('next'));
        if ($next !== null) {
            session()->set(self::AFTER_LOGIN, $next);
        }
    }

    public function attemptLogin()
    {
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');

        if ($email === '' || $password === '') {
            return $this->loginFailed('Please enter your email and password.');
        }

        if (! $this->isSchoolEmail($email)) {
            return $this->loginFailed('Please use your G Suite account (' . self::EMAIL_DOMAIN . ').');
        }

        $users = new UserModel();
        $user  = $users->findByEmail($email);

        if ($user === null || ! password_verify($password, $user['password'])) {
            return $this->loginFailed('Incorrect email or password. Please try again.');
        }

        // Blocked / deactivated accounts can't sign in (checked after the password, so a wrong
        // password never reveals whether an account is blocked)
        $status = (string) ($user['account_status'] ?? UserModel::STATUS_ACTIVE);
        if ($status !== UserModel::STATUS_ACTIVE) {
            return redirect()->back()->withInput()
                ->with('error', UserModel::statusMessage($status, $user['status_reason'] ?? null));
        }

        // Upgrade the hash if PHP's default algorithm has changed since it was stored.
        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            $users->update($user['user_id'], ['password' => password_hash($password, PASSWORD_DEFAULT)]);
        }

        $roles = $users->getRoleNames((int) $user['user_id']);

        $session = session();
        $after   = self::safeNext($session->get(self::AFTER_LOGIN));
        $session->remove(self::AFTER_LOGIN);
        $session->regenerate(true); // new session ID on login (prevents session fixation)
        $session->set([
            'isLoggedIn'   => true,
            'user_id'      => (int) $user['user_id'],
            'first_name'   => $user['first_name'],
            'last_name'    => $user['Last_name'],
            'email'        => $user['email'],
            'roles'        => $roles,
            'council_role' => UserModel::primaryCouncilRole($roles),
        ]);

        // Hearts given before signing in (as a guest, in this browser) move onto the account
        $guestKey = $this->request->getCookie(Student::GUEST_COOKIE);
        if (InteractionModel::isGuestKey($guestKey)) {
            (new InteractionModel())->claimGuestLikes($guestKey, (int) $user['user_id']);
        }

        // Student Council members see the badge loading screen first, then their dashboard.
        // Students go back to the library page that asked them to sign in (e.g. the share form), if any.
        $next = UserModel::isCouncil($roles) ? 'loading' : ($after ?? 'student');

        return redirect()->to(base_url($next))
            ->with('success', 'Login successful. Welcome back, ' . $user['first_name'] . '!');
    }

    public function attemptRegister()
    {
        $rules = [
            'first_name' => [
                'label'  => 'First name',
                'rules'  => 'required|max_length[255]',
            ],
            'last_name' => [
                'label'  => 'Last name',
                'rules'  => 'required|max_length[255]',
            ],
            'email' => [
                'label'  => 'Email',
                'rules'  => [
                    'required',
                    'valid_email',
                    'max_length[255]',
                    'regex_match[/@g\.batstate-u\.edu\.ph$/i]',
                    'is_unique[users.email]',
                ],
                'errors' => [
                    'regex_match' => 'Use your G Suite account (ending in ' . self::EMAIL_DOMAIN . ').',
                    'is_unique'   => 'An account with this email already exists. Try signing in instead.',
                ],
            ],
            'password' => [
                'label'  => 'Password',
                'rules'  => 'required|min_length[8]|max_length[72]',
                'errors' => [
                    'min_length' => 'Password must be at least 8 characters.',
                ],
            ],
            'confirm_password' => [
                'label'  => 'Confirm password',
                'rules'  => 'required|matches[password]',
                'errors' => [
                    'matches' => 'Passwords do not match.',
                ],
            ],
            'terms' => [
                'label'  => 'Terms and Conditions',
                'rules'  => 'required',
                'errors' => [
                    'required' => 'You must agree to the Terms and Conditions.',
                ],
            ],
        ];

        // Normalise the email before validating so the uniqueness check matches what we store.
        $post          = $this->request->getPost();
        $post['email'] = strtolower(trim((string) ($post['email'] ?? '')));

        if (! $this->validateData($post, $rules)) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Registration failed. Please fix the highlighted fields.')
                ->with('errors', $this->validator->getErrors());
        }

        $userId = (new UserModel())->createStudent($post);

        if ($userId === false) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Registration failed due to a server error. Please try again.');
        }

        $sharing = session()->get(self::AFTER_LOGIN) === 'student?share=1';

        return redirect()->to(base_url('login'))
            ->with('success', $sharing
                ? 'Account created! Sign in to share your notes.'
                : 'Account created successfully! You can now sign in.')
            ->with('registered_email', $post['email']);
    }

    public function logout()
    {
        // Clear the login data but keep the session alive so the flash message survives the redirect.
        $session = session();
        $session->remove(self::LOGIN_KEYS);
        $session->regenerate(true);

        return redirect()->to(base_url('login'))
            ->with('success', 'You have been signed out.');
    }

    private function loginFailed(string $message)
    {
        return redirect()->back()
            ->withInput()
            ->with('error', 'Login failed. ' . $message);
    }

    private function isSchoolEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && str_ends_with($email, self::EMAIL_DOMAIN);
    }
}
