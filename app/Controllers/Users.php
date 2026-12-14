<?php

namespace App\Controllers;

use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * "Users" page of the SC side: the Adviser (UserModel::USER_MANAGER) manages accounts and roles.
 * Routes are protected by the 'auth:users' filter.
 *
 * Rules:
 * - Only roles in UserModel::MANAGEABLE_ROLES can be given or removed (never Admin).
 * - Admin accounts can't be edited here.
 * - The Adviser can't take the Adviser role away from themselves (so someone can always manage users).
 * - A user left with no roles becomes a Student.
 */
class Users extends CouncilController
{
    private const EMAIL_DOMAIN = '@g.batstate-u.edu.ph';

    public function index(): string
    {
        $users  = new UserModel();
        $search = trim((string) $this->request->getGet('q'));
        $role   = (string) $this->request->getGet('role');
        if (! in_array($role, array_merge(['Admin'], UserModel::MANAGEABLE_ROLES), true)) {
            $role = '';
        }

        $status = (string) $this->request->getGet('status');
        if (! in_array($status, UserModel::STATUSES, true)) {
            $status = '';
        }

        $counts   = $users->roleCounts();
        $statuses = $users->statusCounts();

        return $this->render('users/index', 'users', 'User Management', 'Manage Student Council accounts and who can do what', [
            'useModals' => true,
            'list'      => $users->listWithRoles($search, $role, $status),
            'search'    => $search,
            'role'      => $role,
            'status'    => $status,
            'inactive'  => ($statuses[UserModel::STATUS_BLOCKED] ?? 0) + ($statuses[UserModel::STATUS_DEACTIVATED] ?? 0),
            'roles'     => UserModel::MANAGEABLE_ROLES,
            'allRoles'  => array_merge(['Admin'], UserModel::MANAGEABLE_ROLES),
            'meId'      => (int) session()->get('user_id'),
            'manager'   => UserModel::USER_MANAGER, // your own copy of this role can't be removed
            'stats'     => [
                'total'     => $users->countAllResults(),
                'council'   => $users->councilCount(),
                'committee' => $counts['Technical Committee'] ?? 0,
                'students'  => $counts['Student'] ?? 0,
            ],
        ]);
    }

    /** POST users/create: new account with the chosen roles. */
    public function create(): RedirectResponse
    {
        $back = fn (string $error) => redirect()->to(base_url('users'))->withInput()
            ->with('error', $error)->with('openModal', 'addUserModal');

        $rules = [
            'first_name' => ['label' => 'First name', 'rules' => 'required|max_length[255]'],
            'last_name'  => ['label' => 'Last name', 'rules' => 'required|max_length[255]'],
            'email'      => [
                'label'  => 'Email',
                'rules'  => 'required|valid_email|max_length[255]|regex_match[/@g\.batstate-u\.edu\.ph$/i]|is_unique[users.email]',
                'errors' => [
                    'regex_match' => 'Use a G Suite account (ending in ' . self::EMAIL_DOMAIN . ').',
                    'is_unique'   => 'An account with this email already exists. Edit its roles instead.',
                ],
            ],
            'password'         => ['label' => 'Password', 'rules' => 'required|min_length[8]|max_length[72]'],
            'confirm_password' => ['label' => 'Confirm password', 'rules' => 'required|matches[password]',
                                   'errors' => ['matches' => 'Passwords do not match.']],
        ];

        if (! $this->validate($rules)) {
            return $back(implode(' ', $this->validator->getErrors()));
        }

        $roles = $this->postedRoles();
        if ($roles === []) {
            return $back('Choose at least one role.');
        }

        $data = $this->request->getPost(['first_name', 'last_name', 'email', 'password']);
        $id   = (new UserModel())->createWithRoles($data, $roles);
        if ($id === false) {
            return $back('The account was not created due to a server error.');
        }

        $name = trim($data['first_name'] . ' ' . $data['last_name']);
        $this->log('user_created', $name . ' was added as ' . implode(', ', $roles) . '.', $id);

        return redirect()->to(base_url('users'))->with('success', $name . "'s account was created.");
    }

    /** POST users/{id}/roles: replace a user's roles. */
    public function updateRoles(int $id): RedirectResponse
    {
        $users  = new UserModel();
        $target = $users->find($id);
        if ($target === null) {
            return redirect()->to(base_url('users'))->with('error', 'That account no longer exists.');
        }

        $name    = trim($target['first_name'] . ' ' . $target['Last_name']);
        $current = $users->getRoleNames($id);

        if (in_array('Admin', $current, true)) {
            return redirect()->to(base_url('users'))->with('error', 'Admin accounts cannot be changed here.');
        }

        $roles = $this->postedRoles() ?: ['Student'];
        $isMe  = $id === (int) session()->get('user_id');

        $manager = UserModel::USER_MANAGER;
        if ($isMe && ! in_array($manager, $roles, true)) {
            return redirect()->to(base_url('users'))
                ->with('error', "You cannot remove your own {$manager} role. Give it to the new {$manager} first, then ask them to change yours.");
        }

        sort($current);
        $sorted = $roles;
        sort($sorted);
        if ($sorted === $current) {
            return redirect()->to(base_url('users'))->with('success', 'No changes for ' . $name . '.');
        }

        if (! $users->setRoles($id, $roles)) {
            return redirect()->to(base_url('users'))->with('error', 'Roles were not saved due to a server error.');
        }

        $this->log('roles_changed', $name . "'s roles: " . implode(', ', $roles) . '.', $id);

        return redirect()->to(base_url('users'))->with('success', $name . ' is now: ' . implode(', ', $roles) . '.');
    }

    /**
     * POST users/{id}/status: block, deactivate or reactivate an account.
     * action = block (reason required) | deactivate (reason optional) | activate
     */
    public function updateStatus(int $id): RedirectResponse
    {
        $users  = new UserModel();
        $target = $users->find($id);
        if ($target === null) {
            return redirect()->to(base_url('users'))->with('error', 'That account no longer exists.');
        }

        $name   = trim($target['first_name'] . ' ' . $target['Last_name']) ?: $target['email'];
        $action = (string) $this->request->getPost('action');
        $reason = trim((string) $this->request->getPost('reason'));
        $back   = static fn (string $error) => redirect()->to(base_url('users'))->with('error', $error);

        $status = match ($action) {
            'block'      => UserModel::STATUS_BLOCKED,
            'deactivate' => UserModel::STATUS_DEACTIVATED,
            'activate'   => UserModel::STATUS_ACTIVE,
            default      => null,
        };
        if ($status === null) {
            return $back('Choose whether to block, deactivate or reactivate the account.');
        }
        if ($id === (int) session()->get('user_id')) {
            return $back('You cannot block or deactivate your own account.');
        }
        if (in_array('Admin', $users->getRoleNames($id), true)) {
            return $back('Admin accounts cannot be changed here.');
        }
        if ($status === UserModel::STATUS_BLOCKED && $reason === '') {
            return $back('Please write why ' . $name . ' is being blocked. They will see it when they try to sign in.');
        }
        if (mb_strlen($reason) > 500) {
            return $back('The reason is too long (max 500 characters).');
        }
        if (($target['account_status'] ?? UserModel::STATUS_ACTIVE) === $status) {
            return redirect()->to(base_url('users'))->with('success', 'No changes for ' . $name . '.');
        }

        if (! $users->setStatus($id, $status, $reason, (int) session()->get('user_id'))) {
            return $back('The account was not changed due to a server error.');
        }

        [$logAction, $done] = match ($status) {
            UserModel::STATUS_BLOCKED     => ['user_blocked', 'is blocked and can no longer sign in'],
            UserModel::STATUS_DEACTIVATED => ['user_deactivated', 'is deactivated and can no longer sign in'],
            default                       => ['user_reactivated', 'is active again and can sign in'],
        };
        $this->log($logAction, $name . ' ' . $done . ($reason !== '' && $status !== UserModel::STATUS_ACTIVE ? ': ' . $reason : '.'), $id);

        return redirect()->to(base_url('users'))->with('success', $name . ' ' . $done . '.');
    }

    /**
     * POST users/{id}/delete: permanently delete an account.
     * Checks, in order: it exists, it isn't yours, it isn't an Admin, the typed email matches,
     * and it has no uploads / submissions / approval decisions (those must stay in the history:
     * deactivate the account instead).
     */
    public function delete(int $id): RedirectResponse
    {
        $users  = new UserModel();
        $target = $users->find($id);
        $back   = static fn (string $error) => redirect()->to(base_url('users'))->with('error', $error);

        if ($target === null) {
            return $back('That account no longer exists.');
        }

        $name = trim($target['first_name'] . ' ' . $target['Last_name']) ?: $target['email'];

        if ($id === (int) session()->get('user_id')) {
            return $back('You cannot delete your own account.');
        }
        if (in_array('Admin', $users->getRoleNames($id), true)) {
            return $back('Admin accounts cannot be deleted here.');
        }

        $typed = strtolower(trim((string) $this->request->getPost('confirm_email')));
        if ($typed === '' || $typed !== strtolower((string) $target['email'])) {
            return $back('The email you typed does not match ' . $name . "'s account, so nothing was deleted.");
        }

        $records = UserModel::recordsLabel($users->recordCounts($id));
        if ($records !== '') {
            return $back($name . ' has ' . $records . ' on record, which must stay in the library history. '
                . 'Deactivate the account instead.');
        }

        if (! $users->deleteAccount($id)) {
            return $back($name . "'s account was not deleted. It may have just been used; try deactivating it instead.");
        }

        $this->log('user_deleted', 'Deleted the account of ' . $name . ' <' . $target['email'] . '>.', $id);

        return redirect()->to(base_url('users'))->with('success', $name . "'s account was deleted.");
    }

    /** @return list<string> Posted roles[] limited to the ones the Adviser may give, in a fixed order. */
    /**
     * POST users/{id}/password: gives an account a temporary password (the user forgot theirs;
     * there is no email on this host). They should change it after signing in.
     */
    public function resetPassword(int $id): RedirectResponse
    {
        $users  = new UserModel();
        $target = $users->find($id);
        if ($target === null) {
            return redirect()->to(base_url('users'))->with('error', 'That account no longer exists.');
        }
        if (in_array('Admin', $users->getRoleNames($id), true)) {
            return redirect()->to(base_url('users'))->with('error', 'Admin accounts cannot be changed here.');
        }
        if ($id === (int) session()->get('user_id')) {
            return redirect()->to(base_url('users'))->with('error', 'To change your own password, use "Change password" under your name in the sidebar.');
        }

        $rules = [
            'password'         => ['label' => 'Temporary password', 'rules' => 'required|min_length[' . Account::MIN_PASSWORD . ']|max_length[' . Account::MAX_PASSWORD . ']'],
            'confirm_password' => ['label' => 'Confirm password', 'rules' => 'required|matches[password]',
                                   'errors' => ['matches' => 'Passwords do not match.']],
        ];
        if (! $this->validate($rules)) {
            return redirect()->to(base_url('users'))->with('error', 'Password not reset. ' . implode(' ', $this->validator->getErrors()));
        }

        $name = trim($target['first_name'] . ' ' . $target['Last_name']) ?: $target['email'];
        if (! $users->update($id, ['password' => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT)])) {
            return redirect()->to(base_url('users'))->with('error', 'Password not reset due to a server error.');
        }

        \App\Libraries\PasswordReset::cancelOpenLinks($id);
        $this->log('password_reset', $name . ' was given a temporary password.', $id);

        return redirect()->to(base_url('users'))
            ->with('success', $name . ' can now sign in with the temporary password. Share it privately and ask them to change it.');
    }

    private function postedRoles(): array
    {
        $posted = array_map('strval', (array) $this->request->getPost('roles'));

        return array_values(array_intersect(UserModel::MANAGEABLE_ROLES, $posted));
    }

    private function log(string $action, string $description, int $userId): void
    {
        db_connect()->table('activity_logs')->insert([
            'user_id'     => (int) session()->get('user_id'),
            'action'      => $action,
            'description' => $description,
            'entity_type' => 'users',
            'entity_id'   => $userId,
            'ip_address'  => $this->request->getIPAddress(),
        ]);
    }
}
