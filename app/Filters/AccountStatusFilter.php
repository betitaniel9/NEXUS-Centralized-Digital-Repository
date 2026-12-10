<?php

namespace App\Filters;

use App\Controllers\Auth;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Runs before every request (Config\Filters::$globals). If the signed-in user's account was
 * blocked or deactivated (Users page), they are signed out right away and told why,
 * instead of keeping access until they sign out themselves. Guests are not affected.
 */
class AccountStatusFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        if (! $session->get('isLoggedIn') || ! $session->get('user_id')) {
            return null;
        }

        $account = (new UserModel())->accountStatus((int) $session->get('user_id'));
        if ($account !== null && $account['status'] === UserModel::STATUS_ACTIVE) {
            return null;
        }

        $session->remove(Auth::LOGIN_KEYS);
        $session->regenerate(true);

        return redirect()->to(base_url('login'))->with('error', $account === null
            ? 'Your account no longer exists.'
            : UserModel::statusMessage($account['status'], $account['reason']));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
