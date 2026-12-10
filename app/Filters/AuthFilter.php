<?php

namespace App\Filters;

use App\Controllers\Auth;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * 'auth'         → must be signed in.
 * 'auth:council' → must be signed in AND have a Student Council role.
 * 'auth:committee' → must be signed in AND have the Technical Committee role.
 * 'auth:users'   → must be signed in AND be the user manager (UserModel::USER_MANAGER, the Advisor).
 *
 * Roles are re-read from the database on every protected request, so a role the Advisor
 * gives or takes away applies right away, not only after that person signs in again.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();

        if (! $session->get('isLoggedIn')) {
            // Library pages bring the student back after signing in: the page itself (GET),
            // or the page the button was on (e.g. Like / Save without JavaScript)
            $here = $request->getMethod() === 'GET'
                ? uri_string() . (($q = $request->getUri()->getQuery()) !== '' ? '?' . $q : '')
                : previous_url();
            $next = Auth::safeNext($here);
            if ($next !== null) {
                $session->set(Auth::AFTER_LOGIN, $next);
            }

            return redirect()->to(base_url('login'))
                ->with('error', 'Please sign in to continue.');
        }

        $roles = $session->get('roles') ?? [];
        if ($session->get('user_id')) {
            $roles = (new UserModel())->getRoleNames((int) $session->get('user_id'));
            $session->set([
                'roles'        => $roles,
                'council_role' => UserModel::primaryCouncilRole($roles),
            ]);
        }

        if (in_array('council', (array) $arguments, true) && ! UserModel::isCouncil($roles)) {
            return redirect()->to(base_url('student'))
                ->with('error', 'That page is only for Student Council members.');
        }

        if (in_array('committee', (array) $arguments, true) && ! in_array('Technical Committee', $roles, true)) {
            return redirect()->to(base_url(UserModel::homeFor($roles)))
                ->with('error', 'That page is only for the Technical Committee.');
        }

        if (in_array('users', (array) $arguments, true) && ! UserModel::canManageUsers($roles)) {
            return redirect()->to(base_url(UserModel::homeFor($roles)))
                ->with('error', 'Only the ' . UserModel::USER_MANAGER . ' can manage users.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
