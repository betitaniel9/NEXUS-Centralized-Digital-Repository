<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    /** Role every new sign-up gets (roles.role_id for 'Student'). */
    public const STUDENT_ROLE_ID = 7;

    /**
     * Roles that use the Student Council (SC) side, highest first.
     * If a user has several, the first one found here is shown in the page header.
     */
    public const COUNCIL_ROLES = [
        'Admin',
        'Adviser',
        'President',
        'Vice-President',
        'Secretary',
        'Technical Committee',
    ];

    /**
     * Roles the user manager (USER_MANAGER) may give or take away on the Users page.
     * Admin is left out: Admin accounts are managed outside the app and can't be edited there.
     */
    public const MANAGEABLE_ROLES = [
        'Adviser',
        'President',
        'Vice-President',
        'Secretary',
        'Technical Committee',
        'Contributor',
        'Student',
    ];

    /**
     * A student who has shared notes. It replaces 'Student' on their first share:
     * same library access, plus "My submissions" to follow their files through the approval steps.
     */
    public const CONTRIBUTOR = 'Contributor';

    /**
     * users.account_status values. Only 'active' accounts can sign in;
     * a blocked / deactivated user who is already signed in is signed out on their next page.
     */
    public const STATUS_ACTIVE      = 'active';
    public const STATUS_BLOCKED     = 'blocked';
    public const STATUS_DEACTIVATED = 'deactivated';
    public const STATUSES           = [self::STATUS_ACTIVE, self::STATUS_BLOCKED, self::STATUS_DEACTIVATED];

    /** What a user sees at sign-in when their account is not active. */
    public static function statusMessage(string $status, ?string $reason): string
    {
        return match ($status) {
            self::STATUS_BLOCKED => 'Your account has been blocked'
                . ($reason ? ': ' . $reason : '.') . ' Contact the Student Council if you think this is a mistake.',
            self::STATUS_DEACTIVATED => 'This account has been deactivated. Contact the Student Council if you need it back.',
            default => '',
        };
    }

    /** The role that manages accounts and roles on the Users page. */
    public const USER_MANAGER = 'Adviser';

    /** @param list<string> $roles */
    public static function canManageUsers(array $roles): bool
    {
        return in_array(self::USER_MANAGER, $roles, true);
    }

    /** @param list<string> $roles */
    public static function isCouncil(array $roles): bool
    {
        return array_intersect($roles, self::COUNCIL_ROLES) !== [];
    }

    /** @param list<string> $roles */
    public static function primaryCouncilRole(array $roles): ?string
    {
        foreach (self::COUNCIL_ROLES as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return null;
    }

    /**
     * Page a signed-in user belongs on (path for base_url()).
     *
     * @param list<string> $roles
     */
    public static function homeFor(array $roles): string
    {
        return self::isCouncil($roles) ? 'dashboard' : 'student';
    }

    protected $table         = 'users';
    protected $primaryKey    = 'user_id';
    protected $returnType    = 'array';
    protected $allowedFields = ['first_name', 'Last_name', 'nickname', 'email', 'password'];

    // date_registered / date_changed are filled by the database itself.
    protected $useTimestamps = false;

    public function findByEmail(string $email): ?array
    {
        return $this->where('email', strtolower(trim($email)))->first();
    }

    /**
     * Creates the user and gives them the Student role in one transaction.
     * $data['password'] must be the plain password; it is hashed here.
     *
     * @return int|false New user_id, or false on failure
     */
    public function createStudent(array $data)
    {
        $db = $this->db;
        $db->transStart();

        $this->insert([
            'first_name' => trim($data['first_name']),
            'Last_name'  => trim($data['last_name']),
            'email'      => strtolower(trim($data['email'])),
            'password'   => password_hash($data['password'], PASSWORD_DEFAULT),
        ]);
        $userId = (int) $this->getInsertID();

        $db->table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => self::STUDENT_ROLE_ID,
        ]);

        $db->transComplete();

        return $db->transStatus() ? $userId : false;
    }

    // ---------------------------------------------------------------- user management (Adviser)

    /** @return array<string, int> role_name => role_id */
    public function roleIds(): array
    {
        $rows = $this->db->table('roles')->select('role_id, role_name')->get()->getResultArray();

        return array_map('intval', array_column($rows, 'role_id', 'role_name'));
    }

    /**
     * Users with their role names, newest first.
     *
     * @return list<array{id: int, firstName: string, lastName: string, email: string, registered: ?string, roles: list<string>}>
     */
    public function listWithRoles(string $search = '', string $role = '', string $status = ''): array
    {
        $builder = $this->db->table('users u')
            ->select("u.user_id, u.first_name, u.Last_name, u.email, u.date_registered,
                      u.account_status, u.status_reason, u.status_changed_at,
                      (SELECT COUNT(*) FROM materials m WHERE m.uploaded_by = u.user_id) AS uploads,
                      (SELECT COUNT(*) FROM submissions s WHERE s.submitted_by = u.user_id) AS submissions,
                      (SELECT COUNT(*) FROM approvals a WHERE a.approver_id = u.user_id) AS decisions,
                      GROUP_CONCAT(r.role_name ORDER BY r.role_id SEPARATOR '|') AS role_names")
            ->join('user_roles ur', 'ur.user_id = u.user_id', 'left')
            ->join('roles r', 'r.role_id = ur.role_id', 'left')
            ->groupBy('u.user_id')
            ->orderBy('u.date_registered', 'DESC')
            ->orderBy('u.user_id', 'DESC');

        if ($search !== '') {
            $like = $this->db->escape('%' . $this->db->escapeLikeString($search) . '%');
            $builder->where(
                "(u.first_name LIKE {$like} OR u.Last_name LIKE {$like} OR u.email LIKE {$like}"
                . " OR CONCAT(u.first_name, ' ', u.Last_name) LIKE {$like})",
                null,
                false
            );
        }

        if ($role !== '') {
            $builder->whereIn('u.user_id', static fn ($sub) => $sub->select('ur2.user_id')
                ->from('user_roles ur2')
                ->join('roles r2', 'r2.role_id = ur2.role_id')
                ->where('r2.role_name', $role));
        }

        if (in_array($status, self::STATUSES, true)) {
            $builder->where('u.account_status', $status);
        }

        return array_map(static fn (array $u) => [
            'id'         => (int) $u['user_id'],
            'firstName'  => (string) $u['first_name'],
            'lastName'   => (string) $u['Last_name'],
            'email'      => (string) $u['email'],
            'registered' => $u['date_registered'],
            'roles'      => $u['role_names'] === null || $u['role_names'] === '' ? [] : explode('|', $u['role_names']),
            'status'     => (string) $u['account_status'],
            'reason'     => $u['status_reason'],
            'statusAt'   => $u['status_changed_at'],
            'records'    => [
                'uploads'     => (int) $u['uploads'],
                'submissions' => (int) $u['submissions'],
                'decisions'   => (int) $u['decisions'],
            ],
        ], $builder->get()->getResultArray());
    }

    /**
     * A user's account status, or null if the account no longer exists.
     *
     * @return array{status: string, reason: ?string}|null
     */
    public function accountStatus(int $userId): ?array
    {
        $row = $this->db->table('users')->select('account_status, status_reason')
            ->where('user_id', $userId)->get()->getRowArray();

        return $row === null ? null : ['status' => (string) $row['account_status'], 'reason' => $row['status_reason']];
    }

    /**
     * Blocks, deactivates or reactivates an account. $byUserId is who did it.
     * Reactivating clears the reason.
     */
    public function setStatus(int $userId, string $status, ?string $reason, int $byUserId): bool
    {
        if (! in_array($status, self::STATUSES, true)) {
            return false;
        }

        return $this->db->table('users')
            ->where('user_id', $userId)
            ->set('status_changed_at', 'NOW()', false) // database clock, same as the other timestamps
            ->update([
                'account_status'    => $status,
                'status_reason'     => $status === self::STATUS_ACTIVE || $reason === '' ? null : mb_substr((string) $reason, 0, 500),
                'status_changed_by' => $byUserId,
            ]);
    }

    /**
     * Records that keep an account from being deleted: its uploads, submissions and approval
     * decisions belong to the library's history (and the database refuses to orphan them).
     *
     * @return array{uploads: int, submissions: int, decisions: int}
     */
    public function recordCounts(int $userId): array
    {
        $count = fn (string $table, string $column) => $this->db->table($table)->where($column, $userId)->countAllResults();

        return [
            'uploads'     => $count('materials', 'uploaded_by'),
            'submissions' => $count('submissions', 'submitted_by'),
            'decisions'   => $count('approvals', 'approver_id'),
        ];
    }

    /** Readable list of what an account has on record, e.g. "2 uploads and 1 approval decision"; '' when none. */
    public static function recordsLabel(array $records): string
    {
        $parts = [];
        foreach (['uploads' => 'upload', 'submissions' => 'submission', 'decisions' => 'approval decision'] as $key => $word) {
            $n = (int) ($records[$key] ?? 0);
            if ($n > 0) {
                $parts[] = $n . ' ' . $word . ($n === 1 ? '' : 's');
            }
        }

        return count($parts) > 1
            ? implode(', ', array_slice($parts, 0, -1)) . ' and ' . end($parts)
            : ($parts[0] ?? '');
    }

    /**
     * Deletes an account that has no uploads, submissions or decisions (check recordCounts() first).
     * Its roles, likes and bookmarks go with it (ON DELETE CASCADE); activity log rows keep the
     * text but lose the link to the account (ON DELETE SET NULL).
     */
    public function deleteAccount(int $userId): bool
    {
        try {
            return (bool) $this->db->table('users')->where('user_id', $userId)->delete()
                && $this->db->affectedRows() === 1;
        } catch (\Throwable $e) {
            // A record was added meanwhile and the database refused (foreign key): nothing was deleted
            log_message('error', 'Deleting user ' . $userId . ' failed: ' . $e->getMessage());

            return false;
        }
    }

    /** @return array<string, int> account_status => number of accounts */
    public function statusCounts(): array
    {
        $rows = $this->db->table('users')->select('account_status, COUNT(*) AS total')
            ->groupBy('account_status')->get()->getResultArray();

        return array_map('intval', array_column($rows, 'total', 'account_status'));
    }

    /** @return array<string, int> role_name => number of users with it */
    public function roleCounts(): array
    {
        $rows = $this->db->table('user_roles ur')
            ->select('r.role_name, COUNT(*) AS total')
            ->join('roles r', 'r.role_id = ur.role_id')
            ->groupBy('r.role_name')
            ->get()
            ->getResultArray();

        return array_map('intval', array_column($rows, 'total', 'role_name'));
    }

    /** Users with at least one Student Council role. */
    public function councilCount(): int
    {
        return (int) $this->db->table('user_roles ur')
            ->select('COUNT(DISTINCT ur.user_id) AS total')
            ->join('roles r', 'r.role_id = ur.role_id')
            ->whereIn('r.role_name', self::COUNCIL_ROLES)
            ->get()
            ->getRow()
            ->total;
    }

    /**
     * Replaces a user's roles with $roleNames (names that don't exist are skipped).
     *
     * @param list<string> $roleNames
     */
    public function setRoles(int $userId, array $roleNames): bool
    {
        $ids = array_values(array_intersect_key($this->roleIds(), array_flip($roleNames)));

        $db = $this->db;
        $db->transStart();
        $db->table('user_roles')->where('user_id', $userId)->delete();
        foreach ($ids as $roleId) {
            $db->table('user_roles')->insert(['user_id' => $userId, 'role_id' => $roleId]);
        }
        $db->transComplete();

        return $db->transStatus();
    }

    /**
     * Creates an account with the given roles (used by the Adviser for council members).
     * $data['password'] is the plain password; it is hashed here.
     *
     * @param list<string> $roleNames
     * @return int|false New user_id, or false on failure
     */
    public function createWithRoles(array $data, array $roleNames)
    {
        $db = $this->db;
        $db->transStart();

        $this->insert([
            'first_name' => trim($data['first_name']),
            'Last_name'  => trim($data['last_name']),
            'email'      => strtolower(trim($data['email'])),
            'password'   => password_hash($data['password'], PASSWORD_DEFAULT),
        ]);
        $userId = (int) $this->getInsertID();
        $this->setRoles($userId, $roleNames);

        $db->transComplete();

        return $db->transStatus() ? $userId : false;
    }

    /**
     * Marks a user as a Contributor: their 'Student' role is replaced by 'Contributor'
     * (other roles, e.g. a council role, are kept). Does nothing if they already are one.
     * Runs inside the caller's transaction when there is one.
     */
    public function makeContributor(int $userId): void
    {
        $ids = $this->roleIds();
        if (! isset($ids[self::CONTRIBUTOR])) {
            return;
        }

        $db = $this->db;
        if (isset($ids['Student'])) {
            $db->table('user_roles')->where(['user_id' => $userId, 'role_id' => $ids['Student']])->delete();
        }

        $has = $db->table('user_roles')->where(['user_id' => $userId, 'role_id' => $ids[self::CONTRIBUTOR]])->countAllResults();
        if ($has === 0) {
            $db->table('user_roles')->insert(['user_id' => $userId, 'role_id' => $ids[self::CONTRIBUTOR]]);
        }
    }

    /** @return list<string> Role names, e.g. ['Student'] */
    public function getRoleNames(int $userId): array
    {
        $rows = $this->db->table('user_roles ur')
            ->select('r.role_name')
            ->join('roles r', 'r.role_id = ur.role_id')
            ->where('ur.user_id', $userId)
            ->get()
            ->getResultArray();

        return array_column($rows, 'role_name');
    }
}
