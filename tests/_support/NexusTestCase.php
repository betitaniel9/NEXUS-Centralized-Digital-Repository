<?php

namespace Tests\Support;

use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;

/**
 * Base class for NEXUS tests.
 *
 * Before every test the test database is emptied and the fixed data is put back:
 * the roles, the 8 library sections and the 4 year levels.
 * Helpers create users, subjects and materials, and sign in as any role.
 */
abstract class NexusTestCase extends CIUnitTestCase
{
    use FeatureTestTrait {
        post as private postWithoutCsrf;
    }

    public const PASSWORD = 'Password123!';

    public const ROLES = [
        1 => 'Admin',
        3 => 'President',
        4 => 'Vice-President',
        5 => 'Secretary',
        6 => 'Technical Committee',
        7 => 'Student',
        8 => 'Adviser',
        9 => 'Contributor',
    ];

    /** Every council role (all of them may open the SC pages). */
    public const COUNCIL_ROLES = ['Admin', 'Adviser', 'President', 'Vice-President', 'Secretary', 'Technical Committee'];

    private const TABLES = [
        'material_reports', 'password_resets', 'material_guest_likes', 'semester_tasks', 'semester_reviews', 'material_likes', 'material_bookmarks', 'activity_logs', 'approvals', 'submissions', 'materials', 'folders',
        'user_roles', 'users', 'subjects', 'year_levels', 'categories', 'roles',
    ];

    /** @var BaseConnection */
    protected $db;

    /** Files written by a test, deleted afterwards. */
    private array $tempFiles = [];

    /** Files already in writable/uploads/materials when the test started (anything new is removed after it). */
    private array $storedBefore = [];

    private static int $seq = 0;

    /** Hashing is slow on purpose, so every test user shares one hash of self::PASSWORD. */
    private static ?string $passwordHash = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = db_connect();
        $this->resetDatabase();
        $this->storedBefore = glob(WRITEPATH . 'uploads/materials/*') ?: [];
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        $this->tempFiles = [];
        // Files a test uploaded through MaterialFiles::store()
        foreach (array_diff(glob(WRITEPATH . 'uploads/materials/*') ?: [], $this->storedBefore) as $path) {
            @unlink($path);
        }
        $_FILES          = [];
        service('superglobals')->setFilesArray([]);

        parent::tearDown();
    }

    // ---------------------------------------------------------------- requests

    /**
     * POST like a real form: sends a valid CSRF token (cookie + field), as csrf_field() would.
     * Use postWithoutToken() to check that forged requests are blocked.
     */
    public function post(string $path, ?array $params = null)
    {
        $security = config('Security');
        $hash     = bin2hex(random_bytes(16));

        service('superglobals')->setCookie(config('Cookie')->prefix . $security->cookieName, $hash);
        Services::resetSingle('security');

        return $this->postWithoutCsrf($path, ($params ?? []) + [$security->tokenName => $hash]);
    }

    public function postWithoutToken(string $path, ?array $params = null)
    {
        service('superglobals')->unsetCookie(config('Cookie')->prefix . config('Security')->cookieName);
        Services::resetSingle('security');

        return $this->postWithoutCsrf($path, $params);
    }

    // ---------------------------------------------------------------- database

    private function resetDatabase(): void
    {
        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::TABLES as $table) {
            $this->db->query("DELETE FROM `{$table}`");
        }
        $this->db->query('SET FOREIGN_KEY_CHECKS = 1');

        foreach (self::ROLES as $id => $name) {
            $this->db->table('roles')->insert(['role_id' => $id, 'role_name' => $name]);
        }
        foreach (config('Nexus')->sections as $name => $description) {
            $this->db->table('categories')->insert(['category_name' => $name, 'description' => $description]);
        }
        foreach (config('Nexus')->yearLevels as $name) {
            $this->db->table('year_levels')->insert(['year_level_name' => $name]);
        }
    }

    protected function categoryId(string $name = 'Academic Reviewers'): int
    {
        return (int) $this->db->table('categories')->where('category_name', $name)->get()->getRow()->category_id;
    }

    protected function yearId(string $name = '1st year'): int
    {
        return (int) $this->db->table('year_levels')->where('year_level_name', $name)->get()->getRow()->year_level_id;
    }

    protected function createSubject(string $name = 'Intro to Computing', ?string $code = 'IT-111'): int
    {
        $this->db->table('subjects')->insert(['subject_name' => $name, 'subject_code' => $code]);

        return (int) $this->db->insertID();
    }

    protected function countRows(string $table, array $where = []): int
    {
        return $this->db->table($table)->where($where)->countAllResults();
    }

    // ---------------------------------------------------------------- users

    /**
     * Creates a user with the given roles (password = self::PASSWORD).
     *
     * @param list<string>|string $roles
     */
    protected function createUser(array|string $roles = 'Student', array $fields = []): array
    {
        $n    = ++self::$seq;
        $data = $fields + [
            'first_name' => 'Test' . $n,
            'Last_name'  => 'User',
            'email'      => 'user' . $n . '@g.batstate-u.edu.ph',
            'password'   => self::$passwordHash ??= password_hash(self::PASSWORD, PASSWORD_DEFAULT),
        ];
        $this->db->table('users')->insert($data);
        $id = (int) $this->db->insertID();

        foreach ((array) $roles as $role) {
            $this->db->table('user_roles')->insert(['user_id' => $id, 'role_id' => array_search($role, self::ROLES, true)]);
        }

        return ['user_id' => $id, 'roles' => (array) $roles] + $data;
    }

    /** Session values exactly like Auth::attemptLogin() sets them. */
    protected function sessionFor(array $user): array
    {
        return [
            'isLoggedIn'   => true,
            'user_id'      => $user['user_id'],
            'first_name'   => $user['first_name'],
            'last_name'    => $user['Last_name'],
            'email'        => $user['email'],
            'roles'        => $user['roles'],
            'council_role' => UserModel::primaryCouncilRole($user['roles']),
        ];
    }

    /**
     * Signs in as a new user with these roles for the next requests.
     *
     * @param list<string>|string $roles
     * @return array The created user
     */
    protected function loginAs(array|string $roles): array
    {
        $user = $this->createUser($roles);
        $this->withSession($this->sessionFor($user));

        return $user;
    }

    /** Signs in as an existing user. */
    protected function actAs(array $user): static
    {
        return $this->withSession($this->sessionFor($user));
    }

    // ---------------------------------------------------------------- materials

    /**
     * Creates a material and (unless $status is null) a submission at that status.
     * $status null = added directly, which the library treats as published.
     *
     * @return array{material_id: int, submission_id: ?int, uploaded_by: int}
     */
    protected function createMaterial(array $fields = [], ?string $status = 'Published', ?int $uploaderId = null): array
    {
        $uploaderId ??= $this->createUser('Technical Committee')['user_id'];

        $this->db->table('materials')->insert($fields + [
            'title'         => 'Material ' . (++self::$seq),
            'category_id'   => $this->categoryId(),
            'year_level_id' => null,
            'subject_id'    => null,
            'uploaded_by'   => $uploaderId,
            'file_name'     => 'notes.pdf',
            'file_path'     => 'https://drive.google.com/file/d/abc/view',
            'file_type'     => 'pdf',
            'file_size'     => 2048,
        ]);
        $materialId = (int) $this->db->insertID();

        $submissionId = null;
        if ($status !== null) {
            $this->db->table('submissions')->insert([
                'material_id'       => $materialId,
                'submitted_by'      => $uploaderId,
                'submission_status' => $status,
            ]);
            $submissionId = (int) $this->db->insertID();
        }

        return ['material_id' => $materialId, 'submission_id' => $submissionId, 'uploaded_by' => $uploaderId];
    }

    /** Writes a real file into writable/uploads/materials and returns its file_path value. */
    protected function storedFile(string $ext = 'pdf', string $contents = "%PDF-1.4\n% test file\n"): string
    {
        $dir = WRITEPATH . 'uploads/materials';
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $name = 'phpunit_' . bin2hex(random_bytes(6)) . '.' . $ext;
        file_put_contents($dir . '/' . $name, $contents);
        $this->tempFiles[] = $dir . '/' . $name;

        return 'uploads/materials/' . $name;
    }

    protected function submissionStatus(int $submissionId): string
    {
        return (string) $this->db->table('submissions')->where('submission_id', $submissionId)->get()->getRow()->submission_status;
    }

    /**
     * Fakes a file in the request's $_FILES. MaterialFiles::store() copies it in the testing environment
     * (PHP will not move a file that did not arrive through a real HTTP upload); use uploadedFiles() to clean up.
     */
    protected function fakeUpload(string $field, string $clientName, int $error = UPLOAD_ERR_OK, string $contents = 'fake'): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nx');
        file_put_contents($tmp, $contents);
        $this->tempFiles[] = $tmp;

        $_FILES[$field] = [
            'name'     => $clientName,
            'type'     => 'application/octet-stream',
            'tmp_name' => $tmp,
            'error'    => $error,
            'size'     => 4,
        ];
        service('superglobals')->setFilesArray($_FILES);
        Services::resetSingle('request');
    }

    /** Fakes an uploaded PDF in $_FILES[$field] (a tiny but real PDF, so its type is detected as PDF). */
    protected function fakePdfUpload(string $field = 'file', string $clientName = 'notes.pdf'): void
    {
        $this->fakeUpload($field, $clientName, UPLOAD_ERR_OK, "%PDF-1.4
1 0 obj<<>>endobj
trailer<<>>
%%EOF
");
    }

    // ---------------------------------------------------------------- assertions

    protected function assertRedirectsTo(TestResponse $result, string $path): void
    {
        $this->assertTrue($result->isRedirect(), 'Expected a redirect, got HTTP ' . $result->response()->getStatusCode());
        $this->assertSame(rtrim(base_url($path), '/'), rtrim((string) strtok((string) $result->getRedirectUrl(), '?'), '/'));
    }

    protected function assertFlash(string $key, ?string $contains = null): void
    {
        $value = $_SESSION[$key] ?? null;
        $this->assertNotNull($value, "Expected session flash '{$key}'. Session keys: " . implode(', ', array_keys($_SESSION ?? [])));
        if ($contains !== null) {
            $this->assertStringContainsString($contains, is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value);
        }
    }

    protected function assertNoFlash(string $key): void
    {
        $this->assertArrayNotHasKey($key, $_SESSION ?? [], "Did not expect session flash '{$key}': " . json_encode($_SESSION[$key] ?? null));
    }
}
