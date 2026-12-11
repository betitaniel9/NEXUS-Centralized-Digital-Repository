<?php

namespace Tests\Feature;

use App\Models\UserModel;
use Tests\Support\NexusTestCase;

/**
 * Users page (Adviser only): list, filters, add a council member, change roles, and the safety rules.
 */
final class UserManagementTest extends NexusTestCase
{
    private function rolesOf(int $userId): array
    {
        $roles = (new UserModel())->getRoleNames($userId);
        sort($roles);

        return $roles;
    }

    // ---------------------------------------------------------------- access

    public function testOnlyTheAdviserCanOpenTheUsersPage(): void
    {
        foreach (['Admin', 'President', 'Vice-President', 'Secretary', 'Technical Committee'] as $role) {
            $this->loginAs($role);
            $result = $this->get('users');
            $this->assertTrue($result->isRedirect(), $role . ' should not open the Users page');
            $this->assertFlash('error', 'Only the Adviser');
        }

        $this->loginAs('Student');
        $this->assertRedirectsTo($this->get('users'), 'student');

        $this->loginAs('Adviser');
        $this->get('users')->assertOK();
    }

    public function testGuestIsSentToLogin(): void
    {
        $this->assertRedirectsTo($this->get('users'), 'login');
    }

    public function testOnlyTheAdviserSeesTheUsersLink(): void
    {
        $this->loginAs('Adviser');
        $this->assertStringContainsString('href="' . base_url('users') . '"', $this->get('dashboard')->getBody());

        $this->loginAs('Secretary');
        $this->assertStringNotContainsString('href="' . base_url('users') . '"', $this->get('dashboard')->getBody());
    }

    public function testNonAdviserCannotChangeRoles(): void
    {
        $student = $this->createUser('Student');
        $this->loginAs('Vice-President');

        $this->post('users/' . $student['user_id'] . '/roles', ['roles' => ['Adviser']]);

        $this->assertSame(['Student'], $this->rolesOf($student['user_id']));
    }

    // ---------------------------------------------------------------- list

    public function testListShowsUsersAndFilters(): void
    {
        $this->loginAs('Adviser');
        $this->createUser('Student', ['first_name' => 'Ana', 'Last_name' => 'Reyes']);
        $this->createUser('Secretary', ['first_name' => 'Ben', 'Last_name' => 'Santos']);

        $all = $this->get('users');
        $all->assertSee('Ana Reyes');
        $all->assertSee('Ben Santos');

        $byRole = $this->get('users?role=Secretary');
        $byRole->assertSee('Ben Santos');
        $byRole->assertDontSee('Ana Reyes');

        $bySearch = $this->get('users?q=reyes');
        $bySearch->assertSee('Ana Reyes');
        $bySearch->assertDontSee('Ben Santos');

        $fullName = $this->get('users?q=' . urlencode('Ana Reyes'));
        $fullName->assertSee('Ana Reyes');
    }

    // ---------------------------------------------------------------- change roles

    public function testAdviserCanPromoteAStudent(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $result = $this->post('users/' . $student['user_id'] . '/roles', ['roles' => ['Technical Committee', 'Student']]);

        $this->assertRedirectsTo($result, 'users');
        $this->assertSame(['Student', 'Technical Committee'], $this->rolesOf($student['user_id']));
        $this->assertSame(1, $this->db->table('activity_logs')->where(['action' => 'roles_changed', 'entity_id' => $student['user_id']])->countAllResults());
    }

    public function testNoRolesMeansStudent(): void
    {
        $this->loginAs('Adviser');
        $member = $this->createUser('Secretary');

        $this->post('users/' . $member['user_id'] . '/roles', []);

        $this->assertSame(['Student'], $this->rolesOf($member['user_id']));
    }

    public function testAdminRoleCannotBeGiven(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $this->post('users/' . $student['user_id'] . '/roles', ['roles' => ['Admin', 'Secretary']]);

        $this->assertSame(['Secretary'], $this->rolesOf($student['user_id']));
    }

    public function testAdminAccountsCannotBeEdited(): void
    {
        $this->loginAs('Adviser');
        $admin = $this->createUser('Admin');

        $this->post('users/' . $admin['user_id'] . '/roles', ['roles' => ['Student']]);

        $this->assertSame(['Admin'], $this->rolesOf($admin['user_id']));
        $this->assertFlash('error', 'Admin accounts');
    }

    public function testAdviserCannotRemoveTheirOwnAdviserRole(): void
    {
        $me = $this->loginAs('Adviser');

        $this->post('users/' . $me['user_id'] . '/roles', ['roles' => ['Student']]);

        $this->assertSame(['Adviser'], $this->rolesOf($me['user_id']));
        $this->assertFlash('error', 'cannot remove your own Adviser role');
    }

    public function testAdviserCanHandOverTheRole(): void
    {
        $this->loginAs('Adviser');
        $next = $this->createUser('Vice-President');

        $this->post('users/' . $next['user_id'] . '/roles', ['roles' => ['Adviser']]);

        $this->assertSame(['Adviser'], $this->rolesOf($next['user_id']));
    }

    public function testRemovedRoleAppliesRightAway(): void
    {
        $secretary = $this->createUser('Secretary');

        // Secretary is signed in and can open Approval…
        $this->actAs($secretary);
        $this->get('approval')->assertOK();

        // …the Adviser takes the role away…
        (new UserModel())->setRoles($secretary['user_id'], ['Student']);

        // …and the same session loses access on the next request
        $this->actAs($secretary);
        $this->assertRedirectsTo($this->get('approval'), 'student');
    }

    // ---------------------------------------------------------------- block / deactivate / reactivate

    private function statusOf(int $userId): string
    {
        return (string) $this->db->table('users')->where('user_id', $userId)->get()->getRow()->account_status;
    }

    private function tryLogin(array $user): \CodeIgniter\Test\TestResponse
    {
        $this->withSession([]);

        return $this->post('auth/login', ['email' => $user['email'], 'password' => self::PASSWORD]);
    }

    public function testBlockedUserCannotSignInAndSeesTheReason(): void
    {
        $adviser = $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $result = $this->post('users/' . $student['user_id'] . '/status', ['action' => 'block', 'reason' => 'Uploaded copied slides']);

        $this->assertRedirectsTo($result, 'users');
        $this->assertFlash('success', 'is blocked');
        $this->assertSame('blocked', $this->statusOf($student['user_id']));
        $row = $this->db->table('users')->where('user_id', $student['user_id'])->get()->getRow();
        $this->assertSame('Uploaded copied slides', $row->status_reason);
        $this->assertSame($adviser['user_id'], (int) $row->status_changed_by);
        $this->assertNotNull($row->status_changed_at);
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'user_blocked', 'entity_id' => $student['user_id']]));

        $login = $this->tryLogin($student);
        $this->assertFalse((bool) ($_SESSION['isLoggedIn'] ?? false));
        $this->assertTrue($login->isRedirect());
        $this->assertFlash('error', 'Your account has been blocked: Uploaded copied slides');
    }

    public function testBlockingNeedsAReason(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $this->post('users/' . $student['user_id'] . '/status', ['action' => 'block', 'reason' => '  ']);

        $this->assertFlash('error', 'why');
        $this->assertSame('active', $this->statusOf($student['user_id']));
    }

    public function testDeactivatedUserCannotSignIn(): void
    {
        $this->loginAs('Adviser');
        $officer = $this->createUser('Secretary');

        $this->post('users/' . $officer['user_id'] . '/status', ['action' => 'deactivate']);
        $this->assertSame('deactivated', $this->statusOf($officer['user_id']));

        $this->tryLogin($officer);
        $this->assertFalse((bool) ($_SESSION['isLoggedIn'] ?? false));
        $this->assertFlash('error', 'deactivated');

        // Their roles are kept for when they come back
        $this->assertSame(['Secretary'], $this->rolesOf($officer['user_id']));
    }

    public function testWrongPasswordDoesNotRevealABlockedAccount(): void
    {
        $student = $this->createUser('Student');
        (new UserModel())->setStatus($student['user_id'], 'blocked', 'Spam', 1);

        $this->post('auth/login', ['email' => $student['email'], 'password' => 'wrong-password']);
        $this->assertFlash('error', 'Incorrect email or password');
    }

    public function testSignedInUserIsSignedOutOnTheirNextPage(): void
    {
        $secretary = $this->createUser('Secretary');
        $this->actAs($secretary);
        $this->get('approval')->assertOK();

        (new UserModel())->setStatus($secretary['user_id'], 'deactivated', null, 1);

        // Any page, also the public library
        $this->actAs($secretary);
        $this->assertRedirectsTo($this->get('student'), 'login');
        $this->assertFlash('error', 'deactivated');
        $this->assertArrayNotHasKey('isLoggedIn', $_SESSION);
    }

    public function testReactivatedUserCanSignInAgain(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');
        (new UserModel())->setStatus($student['user_id'], 'blocked', 'Spam', 1);

        $this->post('users/' . $student['user_id'] . '/status', ['action' => 'activate']);
        $this->assertFlash('success', 'active again');
        $this->assertSame('active', $this->statusOf($student['user_id']));
        $this->assertNull($this->db->table('users')->where('user_id', $student['user_id'])->get()->getRow()->status_reason);

        $result = $this->tryLogin($student);
        $this->assertRedirectsTo($result, 'student');
        $this->assertTrue((bool) $_SESSION['isLoggedIn']);
    }

    public function testCannotBlockYourselfOrAnAdmin(): void
    {
        $me    = $this->loginAs('Adviser');
        $admin = $this->createUser('Admin');

        $this->post('users/' . $me['user_id'] . '/status', ['action' => 'deactivate']);
        $this->assertFlash('error', 'your own account');
        $this->assertSame('active', $this->statusOf($me['user_id']));

        $this->post('users/' . $admin['user_id'] . '/status', ['action' => 'block', 'reason' => 'x']);
        $this->assertFlash('error', 'Admin accounts');
        $this->assertSame('active', $this->statusOf($admin['user_id']));
    }

    public function testOnlyTheAdviserCanBlock(): void
    {
        $student = $this->createUser('Student');
        $this->loginAs('President');

        $this->post('users/' . $student['user_id'] . '/status', ['action' => 'block', 'reason' => 'x']);

        $this->assertSame('active', $this->statusOf($student['user_id']));
    }

    public function testUnknownActionIsRejected(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $this->post('users/' . $student['user_id'] . '/status', ['action' => 'delete']);

        $this->assertFlash('error', 'Choose whether');
        $this->assertSame('active', $this->statusOf($student['user_id']));
    }

    public function testStatusFilterAndColumn(): void
    {
        $this->loginAs('Adviser');
        $this->createUser('Student', ['first_name' => 'Ana', 'Last_name' => 'Reyes']);
        $blocked = $this->createUser('Student', ['first_name' => 'Ben', 'Last_name' => 'Santos']);
        (new UserModel())->setStatus($blocked['user_id'], 'blocked', 'Spam uploads', 1);

        $page = $this->get('users?status=blocked');
        $page->assertSee('Ben Santos');
        $page->assertSee('Spam uploads');
        $page->assertDontSee('Ana Reyes');

        $all = $this->get('users');
        $all->assertSee('Reactivate');
        $all->assertSee('Block or deactivate');
    }

    // ---------------------------------------------------------------- delete

    private function exists(int $userId): bool
    {
        return $this->countRows('users', ['user_id' => $userId]) === 1;
    }

    public function testDeleteRemovesAnAccountWithNothingOnRecord(): void
    {
        $adviser = $this->loginAs('Adviser');
        $student = $this->createUser('Student', ['first_name' => 'Ana', 'Last_name' => 'Reyes']);
        $m       = $this->createMaterial();
        $this->db->table('material_likes')->insert(['user_id' => $student['user_id'], 'material_id' => $m['material_id']]);
        $this->db->table('material_bookmarks')->insert(['user_id' => $student['user_id'], 'material_id' => $m['material_id']]);

        // Email is compared without caring about letter case / spaces
        $result = $this->post('users/' . $student['user_id'] . '/delete', ['confirm_email' => '  ' . strtoupper($student['email']) . ' ']);

        $this->assertRedirectsTo($result, 'users');
        $this->assertFlash('success', "Ana Reyes's account was deleted");
        $this->assertFalse($this->exists($student['user_id']));
        $this->assertSame(0, $this->countRows('user_roles', ['user_id' => $student['user_id']]));
        $this->assertSame(0, $this->countRows('material_likes'));
        $this->assertSame(0, $this->countRows('material_bookmarks'));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'user_deleted', 'user_id' => $adviser['user_id']]));
    }

    public static function wrongConfirmations(): array
    {
        return ['empty' => [''], 'other email' => ['someone@g.batstate-u.edu.ph'], 'partial' => ['user']];
    }

    /** @dataProvider wrongConfirmations */
    public function testDeleteNeedsTheEmailTypedExactly(string $typed): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $this->post('users/' . $student['user_id'] . '/delete', ['confirm_email' => $typed]);

        $this->assertFlash('error', 'does not match');
        $this->assertTrue($this->exists($student['user_id']));
    }

    public static function records(): array
    {
        return [
            'uploads'           => ['upload'],
            'submissions'       => ['submission'],
            'approval decision' => ['approval decision'],
        ];
    }

    /** @dataProvider records */
    public function testAccountsWithRecordsCannotBeDeleted(string $word): void
    {
        $this->loginAs('Adviser');
        $user = $this->createUser('Secretary');

        match ($word) {
            'upload'     => $this->createMaterial([], null, $user['user_id']),
            'submission' => $this->db->table('submissions')->insert([
                'material_id' => $this->createMaterial([], null)['material_id'], 'submitted_by' => $user['user_id'], 'submission_status' => 'Pending Review',
            ]),
            default => $this->db->table('approvals')->insert([
                'submission_id' => $this->createMaterial([], 'Pending President')['submission_id'], 'approver_id' => $user['user_id'],
                'role_id' => 5, 'approval_stage' => 'Secretary', 'decision' => 'Approved',
            ]),
        };

        $this->post('users/' . $user['user_id'] . '/delete', ['confirm_email' => $user['email']]);

        $this->assertFlash('error', '1 ' . $word . ' on record');
        $this->assertFlash('error', 'Deactivate the account instead');
        $this->assertTrue($this->exists($user['user_id']));
    }

    public function testCannotDeleteYourselfOrAnAdmin(): void
    {
        $me    = $this->loginAs('Adviser');
        $admin = $this->createUser('Admin');

        $this->post('users/' . $me['user_id'] . '/delete', ['confirm_email' => $me['email']]);
        $this->assertFlash('error', 'your own account');
        $this->assertTrue($this->exists($me['user_id']));

        $this->post('users/' . $admin['user_id'] . '/delete', ['confirm_email' => $admin['email']]);
        $this->assertFlash('error', 'Admin accounts');
        $this->assertTrue($this->exists($admin['user_id']));
    }

    public function testOnlyTheAdviserCanDelete(): void
    {
        $student = $this->createUser('Student');
        $this->loginAs('President');

        $this->post('users/' . $student['user_id'] . '/delete', ['confirm_email' => $student['email']]);

        $this->assertTrue($this->exists($student['user_id']));
    }

    public function testDeleteNeedsCsrfToken(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $this->expectException(\CodeIgniter\Security\Exceptions\SecurityException::class);
        $this->postWithoutToken('users/' . $student['user_id'] . '/delete', ['confirm_email' => $student['email']]);
    }

    public function testMissingAccountCannotBeDeleted(): void
    {
        $this->loginAs('Adviser');
        $this->post('users/99999/delete', ['confirm_email' => 'x@g.batstate-u.edu.ph']);

        $this->assertFlash('error', 'no longer exists');
    }

    // ---------------------------------------------------------------- ⋮ menu

    public function testRowMenuOffersTheRightActions(): void
    {
        $me      = $this->loginAs('Adviser');
        $student = $this->createUser('Student');
        $admin   = $this->createUser('Admin');
        $body    = $this->get('users')->getBody();

        // Other accounts: every action, delete included
        $this->assertStringContainsString('aria-controls="userMenu' . $student['user_id'] . '"', $body);
        $this->assertStringContainsString('Delete account', $body);
        $this->assertStringContainsString('Block or deactivate', $body);

        // Your own row: roles only, with a note
        $this->assertStringContainsString('aria-controls="userMenu' . $me['user_id'] . '"', $body);
        $this->assertStringContainsString("You can't deactivate or delete your own account", $body);

        // Admin: no menu
        $this->assertStringNotContainsString('userMenu' . $admin['user_id'], $body);
    }

    public function testDeleteMenuKnowsWhenAnAccountHasRecords(): void
    {
        $this->loginAs('Adviser');
        $uploader = $this->createUser('Technical Committee');
        $this->createMaterial([], null, $uploader['user_id']);
        $this->createMaterial([], null, $uploader['user_id']);

        // The dialog is told why it can't be deleted (rendered into the row's data-payload)
        $this->get('users')->assertSee('2 uploads');
    }

    // ---------------------------------------------------------------- one committee

    public function testThereIsOnlyOneCommitteeRole(): void
    {
        $committees = array_filter(array_keys((new UserModel())->roleIds()), static fn ($r) => str_contains($r, 'Committee') || $r === 'Repository Manager');
        $this->assertSame(['Technical Committee'], array_values($committees));

        // The old name is ignored if someone sends it
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');
        $this->post('users/' . $student['user_id'] . '/roles', ['roles' => ['Repository Manager']]);

        $this->assertSame(['Student'], $this->rolesOf($student['user_id']));
        $this->assertStringNotContainsString('Repository Manager', $this->get('users')->getBody());
    }

    // ---------------------------------------------------------------- add council member

    public function testAdviserCanCreateACouncilAccount(): void
    {
        $this->loginAs('Adviser');

        $result = $this->post('users/create', [
            'first_name'       => 'Cara',
            'last_name'        => 'Lim',
            'email'            => 'Cara.Lim@g.batstate-u.edu.ph',
            'password'         => 'temporary123',
            'confirm_password' => 'temporary123',
            'roles'            => ['Secretary'],
        ]);

        $this->assertRedirectsTo($result, 'users');
        $user = (new UserModel())->findByEmail('cara.lim@g.batstate-u.edu.ph');
        $this->assertNotNull($user);
        $this->assertTrue(password_verify('temporary123', $user['password']));
        $this->assertSame(['Secretary'], $this->rolesOf((int) $user['user_id']));
        $this->assertSame(1, $this->db->table('activity_logs')->where(['action' => 'user_created', 'entity_id' => $user['user_id']])->countAllResults());
    }

    public function testCreateRejectsBadInput(): void
    {
        $this->loginAs('Adviser');
        $taken = $this->createUser('Student');

        $cases = [
            'outside email' => ['email' => 'someone@gmail.com'],
            'taken email'   => ['email' => $taken['email']],
            'short pass'    => ['password' => 'short', 'confirm_password' => 'short'],
            'no roles'      => ['roles' => []],
            'only admin'    => ['roles' => ['Admin']],
        ];

        foreach ($cases as $label => $override) {
            $before = $this->db->table('users')->countAllResults();
            $this->post('users/create', $override + [
                'first_name'       => 'Dan',
                'last_name'        => 'Cruz',
                'email'            => 'dan.cruz' . $label[0] . strlen($label) . '@g.batstate-u.edu.ph',
                'password'         => 'temporary123',
                'confirm_password' => 'temporary123',
                'roles'            => ['Secretary'],
            ]);
            $this->assertSame($before, $this->db->table('users')->countAllResults(), $label . ' should not create an account');
            $this->assertFlash('error');
        }
    }

    public function testCreateNeedsCsrfToken(): void
    {
        $this->loginAs('Adviser');

        $this->expectException(\CodeIgniter\Security\Exceptions\SecurityException::class);
        $this->postWithoutToken('users/create', ['first_name' => 'X']);
    }
}
