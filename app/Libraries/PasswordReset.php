<?php

namespace App\Libraries;

use App\Models\UserModel;

/**
 * Forgot password links (table password_resets, see app/Database/password_resets.sql).
 *
 * - A link holds a random 64-character token; only its SHA-256 hash is stored.
 * - It works once, for TTL seconds, and only for an active account.
 * - Asking again is limited to MAX_PER_HOUR links per account.
 * - Using a link (or changing the password another way) cancels the other open links.
 * Times are written and compared in PHP, so the database's time zone doesn't matter.
 */
class PasswordReset
{
    public const TTL          = 3600; // 60 minutes
    public const MAX_PER_HOUR = 3;

    private \CodeIgniter\Database\BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /**
     * Creates a link for this email, or returns null when there is no active account with it,
     * or it already asked MAX_PER_HOUR times in the last hour.
     *
     * @return array{user: array, token: string}|null
     */
    public function request(string $email, string $ip): ?array
    {
        $user = (new UserModel())->findByEmail(strtolower(trim($email)));
        if ($user === null || ($user['account_status'] ?? UserModel::STATUS_ACTIVE) !== UserModel::STATUS_ACTIVE) {
            return null;
        }

        $recent = $this->db->table('password_resets')
            ->where('user_id', (int) $user['user_id'])
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 3600))
            ->countAllResults();
        if ($recent >= self::MAX_PER_HOUR) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $this->db->table('password_resets')->insert([
            'user_id'    => (int) $user['user_id'],
            'token_hash' => self::hash($token),
            'expires_at' => date('Y-m-d H:i:s', time() + self::TTL),
            'ip_address' => mb_substr($ip, 0, 45),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return ['user' => $user, 'token' => $token];
    }

    /** The open link's row (with the account's email and name), or null if it is unknown, used or expired. */
    public function find(string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $row = $this->db->table('password_resets r')
            ->select('r.*, u.email, u.first_name, u.account_status')
            ->join('users u', 'u.user_id = r.user_id')
            ->where('r.token_hash', self::hash($token))
            ->get()->getRowArray();

        if ($row === null || $row['used_at'] !== null || strtotime($row['expires_at']) < time()
            || ($row['account_status'] ?? UserModel::STATUS_ACTIVE) !== UserModel::STATUS_ACTIVE) {
            return null;
        }

        return $row;
    }

    /** Sets the new password through an open link. Returns the account's user_id, or null if the link no longer works. */
    public function complete(string $token, string $newPassword): ?int
    {
        $row = $this->find($token);
        if ($row === null) {
            return null;
        }

        $userId = (int) $row['user_id'];
        $this->db->transStart();
        (new UserModel())->update($userId, ['password' => password_hash($newPassword, PASSWORD_DEFAULT)]);
        self::cancelOpenLinks($userId);
        $this->db->transComplete();

        return $this->db->transStatus() ? $userId : null;
    }

    /** Marks every unused link of this account as used (after any password change). */
    public static function cancelOpenLinks(int $userId): void
    {
        db_connect()->table('password_resets')
            ->where('user_id', $userId)
            ->where('used_at', null)
            ->update(['used_at' => date('Y-m-d H:i:s')]);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
