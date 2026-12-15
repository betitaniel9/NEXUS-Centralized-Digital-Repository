<?php

namespace Tests\Feature;

use Tests\Support\NexusTestCase;

/**
 * Who may open which page (app/Filters/AuthFilter.php + the route groups in Config/Routes.php).
 */
final class AccessControlTest extends NexusTestCase
{
    private const COUNCIL_PAGES   = ['loading', 'dashboard', 'submissions', 'approval', 'repository', 'contributors', 'reports'];
    private const COMMITTEE_PAGES = ['review', 'my-sections', 'semester-review'];
    private const PUBLIC_PAGES    = ['/', 'login', 'register', 'student', 'student/search?q=x'];

    private const COUNCIL_POSTS = ['approval/1/approve', 'approval/1/return', 'reports/1/resolve', 'reports/1/dismiss', 'reports/1/reopen'];
    private const COMMITTEE_POSTS = [
        'review/1/accept', 'review/1/return', 'my-sections/upload', 'my-sections/subjects',
        'my-sections/repositories', 'my-sections/repositories/1/update', 'my-sections/repositories/1/delete',
        'my-sections/1/update', 'my-sections/1/delete', 'semester-review/file/1',
        'semester-review/remove/1', 'semester-review/section/1/reviewed',
    ];

    public static function protectedPages(): array
    {
        $pages = [];
        foreach (array_merge(self::COUNCIL_PAGES, self::COMMITTEE_PAGES, ['council/files/1']) as $p) {
            $pages[$p] = [$p];
        }

        return $pages;
    }

    public static function protectedPosts(): array
    {
        $posts = [];
        foreach (array_merge(self::COUNCIL_POSTS, self::COMMITTEE_POSTS) as $p) {
            $posts[$p] = [$p];
        }

        return $posts;
    }

    public static function publicPages(): array
    {
        return array_combine(self::PUBLIC_PAGES, array_map(static fn ($p) => [$p], self::PUBLIC_PAGES));
    }

    /** @dataProvider publicPages */
    public function testPublicPagesOpenForGuests(string $page): void
    {
        $this->get($page)->assertOK();
    }

    /** @dataProvider protectedPages */
    public function testGuestIsSentToLogin(string $page): void
    {
        $result = $this->get($page);

        $this->assertRedirectsTo($result, 'login');
        $this->assertFlash('error', 'Please sign in');
    }

    /** @dataProvider protectedPosts */
    public function testGuestCannotPostProtectedActions(string $path): void
    {
        $this->assertRedirectsTo($this->post($path, ['remarks' => 'x']), 'login');
    }

    /** @dataProvider protectedPages */
    public function testStudentIsSentToLibrary(string $page): void
    {
        $this->loginAs('Student');
        $result = $this->get($page);

        $this->assertRedirectsTo($result, 'student');
        $this->assertFlash('error', 'That page is only for');
    }

    /** @dataProvider protectedPosts */
    public function testStudentCannotPostProtectedActions(string $path): void
    {
        $this->loginAs('Student');
        $this->assertRedirectsTo($this->post($path, ['remarks' => 'x']), 'student');
    }

    public static function nonCommitteeCouncilRoles(): array
    {
        $rows = [];
        foreach (['Admin', 'Adviser', 'President', 'Vice-President', 'Secretary'] as $role) {
            foreach (array_merge(self::COMMITTEE_PAGES, self::COMMITTEE_POSTS) as $path) {
                $rows["{$role} → {$path}"] = [$role, $path];
            }
        }

        return $rows;
    }

    /** @dataProvider nonCommitteeCouncilRoles */
    public function testOnlyTechnicalCommitteeOpensCommitteePages(string $role, string $path): void
    {
        $this->loginAs($role);
        $result = in_array($path, self::COMMITTEE_PAGES, true) ? $this->get($path) : $this->post($path);

        $this->assertRedirectsTo($result, 'dashboard');
        $this->assertFlash('error', 'only for the Technical Committee');
    }

    public static function councilRolesAndPages(): array
    {
        $rows = [];
        foreach (self::COUNCIL_ROLES as $role) {
            foreach (self::COUNCIL_PAGES as $page) {
                $rows["{$role} → {$page}"] = [$role, $page];
            }
        }

        return $rows;
    }

    /** @dataProvider councilRolesAndPages */
    public function testEveryCouncilRoleOpensCouncilPages(string $role, string $page): void
    {
        $this->createMaterial(['title' => 'Waiting file'], 'Pending Secretary');
        $this->loginAs($role);

        $this->get($page)->assertOK();
    }

    public static function committeePages(): array
    {
        return array_combine(self::COMMITTEE_PAGES, array_map(static fn ($p) => [$p], self::COMMITTEE_PAGES));
    }

    /** @dataProvider committeePages */
    public function testTechnicalCommitteeOpensCommitteePages(string $page): void
    {
        $this->createMaterial(['title' => 'Student notes'], 'Pending Review');
        $this->loginAs('Technical Committee');

        $this->get($page)->assertOK();
    }

    public function testCommitteeMemberWithAnotherRoleKeepsCommitteeAccess(): void
    {
        $this->loginAs(['Secretary', 'Technical Committee']);

        $this->get('review')->assertOK();
        $this->get('approval')->assertOK();
    }

    public function testLoggedInFlagIsRequiredNotJustRoles(): void
    {
        // A session that has roles but was never signed in (e.g. after logout clears isLoggedIn)
        $this->withSession(['roles' => ['Admin']]);

        $this->assertRedirectsTo($this->get('dashboard'), 'login');
    }

    public function testCouncilFormsCarryCsrfFields(): void
    {
        $this->createMaterial(['title' => 'Csrf check'], 'Pending Secretary');
        $this->loginAs('Secretary');

        $this->assertStringContainsString('name="csrf_test_name"', $this->get('approval')->getBody());
    }

    public function testCouncilPostsWithoutCsrfTokenAreBlocked(): void
    {
        $m = $this->createMaterial([], 'Pending Secretary');
        $this->loginAs('Secretary');

        try {
            $this->postWithoutToken('approval/' . $m['submission_id'] . '/approve');
            $this->fail('Expected the CSRF filter to block the request.');
        } catch (\CodeIgniter\Security\Exceptions\SecurityException) {
            $this->assertSame('Pending Secretary', $this->submissionStatus($m['submission_id']));
        }
    }
}
