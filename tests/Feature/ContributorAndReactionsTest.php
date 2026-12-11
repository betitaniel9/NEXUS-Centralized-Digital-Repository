<?php

namespace Tests\Feature;

use App\Models\SubmissionModel;
use Tests\Support\NexusTestCase;

/**
 * Contributors' "My submissions" tracker (student/submissions), and likes / bookmarks on published files.
 */
final class ContributorAndReactionsTest extends NexusTestCase
{
    // ---------------------------------------------------------------- My submissions

    public function testGuestsAreSentToSignInAndBroughtBack(): void
    {
        $result = $this->get('student/submissions');
        $this->assertRedirectsTo($result, 'login');

        $user   = $this->createUser('Contributor');
        $this->withSession($_SESSION); // same browser: the session carries over to the next request
        $result = $this->post('auth/login', ['email' => $user['email'], 'password' => self::PASSWORD]);
        $this->assertSame(base_url('student/submissions'), $result->getRedirectUrl());
    }

    public function testContributorSeesOnlyTheirOwnSubmissions(): void
    {
        $me    = $this->loginAs('Contributor');
        $other = $this->createUser('Contributor');
        $this->createMaterial(['title' => 'My Notes'], 'Pending Review', $me['user_id']);
        $this->createMaterial(['title' => 'Their Notes'], 'Pending Review', $other['user_id']);

        $page = $this->get('student/submissions');
        $page->assertOK();
        $page->assertSee('My Notes');
        $page->assertDontSee('Their Notes');
    }


    /** Number on the "My submissions" stat card with this label. */
    private function subStat(string $body, string $label): int
    {
        $this->assertMatchesRegularExpression('/sub-stat-label">' . $label . '<\/h2>\s*<p class="sub-stat-value">([\d,]+)</', $body);
        preg_match('/sub-stat-label">' . $label . '<\/h2>\s*<p class="sub-stat-value">([\d,]+)</', $body, $m);

        return (int) str_replace(',', '', $m[1]);
    }

    public function testStatCardsSummariseTheContributorsFiles(): void
    {
        $me    = $this->loginAs('Contributor');
        $other = $this->createUser('Contributor');
        $fan   = $this->createUser('Student');

        $a = $this->createMaterial(['title' => 'Loved Notes'], 'Published', $me['user_id']);
        $b = $this->createMaterial(['title' => 'Quiet Notes'], 'Published', $me['user_id']);
        $this->createMaterial(['title' => 'Waiting Notes'], 'Pending Secretary', $me['user_id']);
        $this->createMaterial(['title' => 'Sent Back'], 'Revision Required', $me['user_id']);
        $theirs = $this->createMaterial(['title' => 'Not Mine'], 'Published', $other['user_id']);

        // Hearts from an account and a guest, saves from an account; reactions on others' files don't count
        $this->db->table('material_likes')->insertBatch([
            ['user_id' => $fan['user_id'], 'material_id' => $a['material_id']],
            ['user_id' => $fan['user_id'], 'material_id' => $theirs['material_id']],
        ]);
        $this->db->table('material_guest_likes')->insert(['guest_key' => str_repeat('d', 32), 'material_id' => $a['material_id']]);
        $this->db->table('material_bookmarks')->insertBatch([
            ['user_id' => $fan['user_id'], 'material_id' => $a['material_id']],
            ['user_id' => $fan['user_id'], 'material_id' => $b['material_id']],
        ]);

        $body = $this->get('student/submissions')->getBody();

        $this->assertSame(4, $this->subStat($body, 'Shared'));
        $this->assertSame(2, $this->subStat($body, 'Published'));
        $this->assertSame(1, $this->subStat($body, 'In review'));
        $this->assertSame(1, $this->subStat($body, 'Returned'));
        $this->assertSame(2, $this->subStat($body, 'Hearts'));
        $this->assertSame(2, $this->subStat($body, 'Saved'));
        $this->assertStringContainsString('Most liked: Loved Notes (2)', $body);
        $this->assertStringContainsString('50% of your files are live', $body);
        // Each published file shows its own reach
        $this->assertStringContainsString('2 hearts', $body);
        $this->assertStringContainsString('1 save<', $body);
    }

    public function testFileCardsShowProgressAndTheRightActions(): void
    {
        $me = $this->loginAs('Contributor');
        $live = $this->createMaterial(['title' => 'Live Notes', 'file_path' => 'materials/notes.pdf'], 'Published', $me['user_id']);
        $this->createMaterial(['title' => 'Waiting Notes'], 'Pending Secretary', $me['user_id']);
        $this->createMaterial(['title' => 'Sent Back'], 'Revision Required', $me['user_id']);

        $body = $this->get('student/submissions')->getBody();

        // Tabs with counts
        $this->assertMatchesRegularExpression('/data-sub-filter="published"[^>]*>\s*Published <span class="sub-tab-count">1</', $body);
        $this->assertMatchesRegularExpression('/data-sub-filter="all"[^>]*>\s*All <span class="sub-tab-count">3</', $body);
        // One card per file, tagged with its state
        $this->assertSame(1, substr_count($body, 'data-sub-state="published"'));
        $this->assertSame(1, substr_count($body, 'data-sub-state="review"'));
        $this->assertSame(1, substr_count($body, 'data-sub-state="returned"'));
        // Progress
        $this->assertStringContainsString('Step 2 of 4', $body);
        $this->assertStringContainsString('All steps done', $body);
        // Actions: published → preview + library; returned → share a fixed version
        // Preview opens in the pop-up (no new tab)
        $this->assertStringContainsString('data-view-url="' . base_url("student/files/{$live['material_id']}/preview?embed=1") . '"', $body);
        $this->assertStringContainsString("view('student/_preview')", file_get_contents(APPPATH . 'Views/student/submissions.php'));
        $this->assertStringContainsString('Share a fixed version', $body);
    }

    public function testNoStatCardsBeforeSharingAnything(): void
    {
        $this->loginAs('Contributor');

        $body = $this->get('student/submissions')->getBody();
        $this->assertStringNotContainsString('sub-stats', $body);
        $this->assertStringContainsString("You haven't shared any notes yet.", $body);
    }

    public static function stages(): array
    {
        return [
            'committee'       => ['Pending Review',    'Waiting for Committee review', 'In review'],
            'secretary or vp' => ['Pending Secretary', 'Waiting for Secretary / VP', 'In review'],
            'president/adv.'  => ['Pending President', 'Waiting for President / Adviser', 'In review'],
            'published'       => ['Published',         'Every CICS student can now see it', 'Published'],
        ];
    }

    /** @dataProvider stages */
    public function testTrackerShowsWhereTheFileIs(string $status, string $text, string $pill): void
    {
        $me = $this->loginAs('Contributor');
        $this->createMaterial(['title' => 'Tracked'], $status, $me['user_id']);

        $body = $this->get('student/submissions')->getBody();
        $this->assertStringContainsString($text, $body);
        $this->assertStringContainsString('>' . $pill . '<', $body);
        // Published: every step done; otherwise exactly one step is the one it waits at
        $this->assertSame($status === 'Published' ? 0 : 1, substr_count($body, 'sub-step is-current'));
        $this->assertSame(0, substr_count($body, 'sub-step is-returned'));
    }

    public function testReturnedFileShowsWhoReturnedItAndTheRemarks(): void
    {
        $me = $this->loginAs('Contributor');
        $m  = $this->createMaterial(['title' => 'Sent Back'], 'Pending Secretary', $me['user_id']);

        // The Vice President returns it
        $vp = $this->createUser('Vice-President');
        $model = new SubmissionModel();
        $model->decide($model->findWithDetails($m['submission_id']), 'Vice-President', 'Revision Required', 'Please add page numbers', $vp['user_id']);

        $this->actAs($me);
        $body = $this->get('student/submissions')->getBody();
        $this->assertStringContainsString('Returned by the Vice President', $body);
        $this->assertStringContainsString('Please add page numbers', $body);
        $this->assertStringContainsString('sub-step is-returned', $body);
    }

    public function testSidebarShowsMySubmissionsOnlyForContributors(): void
    {
        $this->loginAs('Student');
        $page = $this->get('student');
        $page->assertDontSee(base_url('student/submissions'));
        $page->assertSee(base_url('student/saved'));

        $this->loginAs('Contributor');
        $this->get('student')->assertSee(base_url('student/submissions'));
    }

    // ---------------------------------------------------------------- likes / bookmarks

    public function testGuestsCanLikeButMustSignInToSave(): void
    {
        $m = $this->createMaterial(['title' => 'Popular']);
        $this->db->table('material_likes')->insert(['user_id' => $this->createUser()['user_id'], 'material_id' => $m['material_id']]);

        $body = $this->get('student/search?q=Popular')->getBody();
        // Heart: a real form for guests too; bookmark: opens the "Sign in to save" warning
        $this->assertStringContainsString('action="' . base_url("student/files/{$m['material_id']}/like") . '"', $body);
        $this->assertStringContainsString('data-save-signin', $body);
        $this->assertStringContainsString('Sign in to save', $body);
        $this->assertStringNotContainsString('action="' . base_url("student/files/{$m['material_id']}/save") . '"', $body);
        $this->assertMatchesRegularExpression('/data-react-count>1</', $body);

        // Saving as a guest goes to sign in; nothing is saved
        $this->assertRedirectsTo($this->post("student/files/{$m['material_id']}/save"), 'login');
        $this->assertSame(0, $this->countRows('material_bookmarks'));
    }

    private function guestLike(int $materialId, ?string $guestKey = null)
    {
        if ($guestKey !== null) {
            service('superglobals')->setCookie(\App\Controllers\Student::GUEST_COOKIE, $guestKey);
        }

        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post("student/files/{$materialId}/like");
    }

    public function testGuestLikeIsKeptPerBrowser(): void
    {
        $m = $this->createMaterial();

        // First like: a guest id cookie is handed out
        $result = $this->guestLike($m['material_id']);
        $data   = json_decode($result->getJSON(), true);
        $this->assertTrue($data['on']);
        $this->assertSame(1, $data['likes']);
        $cookie = $result->response()->getCookie(\App\Controllers\Student::GUEST_COOKIE);
        $this->assertNotNull($cookie);
        $key = $cookie->getValue();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $key);
        $this->assertTrue($cookie->isHTTPOnly());
        $this->assertSame(1, $this->countRows('material_guest_likes', ['guest_key' => $key]));

        // Same browser again: unlike
        $data = json_decode($this->guestLike($m['material_id'], $key)->getJSON(), true);
        $this->assertFalse($data['on']);
        $this->assertSame(0, $this->countRows('material_guest_likes'));
    }

    public function testGuestAndAccountLikesAreCountedTogether(): void
    {
        $m = $this->createMaterial(['title' => 'Popular']);
        $this->db->table('material_likes')->insert(['user_id' => $this->createUser()['user_id'], 'material_id' => $m['material_id']]);
        $this->db->table('material_guest_likes')->insert(['guest_key' => str_repeat('a', 32), 'material_id' => $m['material_id']]);

        $this->assertMatchesRegularExpression('/data-react-count>2</', $this->get('student/search?q=Popular')->getBody());
    }

    public function testGuestSeesTheirOwnLikeAsLiked(): void
    {
        $m = $this->createMaterial(['title' => 'Popular']);
        $this->db->table('material_guest_likes')->insert(['guest_key' => str_repeat('b', 32), 'material_id' => $m['material_id']]);
        service('superglobals')->setCookie(\App\Controllers\Student::GUEST_COOKIE, str_repeat('b', 32));

        $this->assertStringContainsString('aria-pressed="true"', $this->get('student/search?q=Popular')->getBody());
    }

    public function testBadGuestCookieIsReplaced(): void
    {
        $m = $this->createMaterial();

        $result = $this->guestLike($m['material_id'], "x' OR 1=1 --");

        $this->assertNotSame("x' OR 1=1 --", $result->response()->getCookie(\App\Controllers\Student::GUEST_COOKIE)->getValue());
        $this->assertSame(1, $this->countRows('material_guest_likes'));
    }

    public function testGuestCannotLikeUnpublishedFiles(): void
    {
        $m = $this->createMaterial([], 'Pending Review');

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->guestLike($m['material_id']);
    }

    public function testSigningInMovesGuestLikesToTheAccount(): void
    {
        $a    = $this->createMaterial();
        $b    = $this->createMaterial();
        $user = $this->createUser('Student');
        $key  = str_repeat('c', 32);
        $this->db->table('material_guest_likes')->insertBatch([
            ['guest_key' => $key, 'material_id' => $a['material_id']],
            ['guest_key' => $key, 'material_id' => $b['material_id']],
        ]);
        $this->db->table('material_likes')->insert(['user_id' => $user['user_id'], 'material_id' => $a['material_id']]); // already liked

        service('superglobals')->setCookie(\App\Controllers\Student::GUEST_COOKIE, $key);
        $this->post('auth/login', ['email' => $user['email'], 'password' => self::PASSWORD]);

        $this->assertSame(2, $this->countRows('material_likes', ['user_id' => $user['user_id']]));
        $this->assertSame(0, $this->countRows('material_guest_likes'));
    }

    public static function kinds(): array
    {
        return ['like' => ['like', 'material_likes'], 'save' => ['save', 'material_bookmarks']];
    }

    /** @dataProvider kinds */
    public function testReactingTogglesOnAndOff(string $kind, string $table): void
    {
        $m    = $this->createMaterial();
        $user = $this->loginAs('Student');
        $row  = ['user_id' => $user['user_id'], 'material_id' => $m['material_id']];

        $this->post("student/files/{$m['material_id']}/{$kind}");
        $this->assertSame(1, $this->countRows($table, $row));

        $this->actAs($user);
        $this->post("student/files/{$m['material_id']}/{$kind}");
        $this->assertSame(0, $this->countRows($table, $row));
    }

    public function testLikeAnswersJsonForTheScript(): void
    {
        $m = $this->createMaterial();
        $this->loginAs('Student');

        $result = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post("student/files/{$m['material_id']}/like");

        $data = json_decode($result->getJSON(), true);
        $this->assertTrue($data['on']);
        $this->assertSame(1, $data['likes']);
        $this->assertNotEmpty($data['csrf']);
    }

    public function testCannotReactToUnpublishedFiles(): void
    {
        $m = $this->createMaterial([], 'Pending Review');
        $this->loginAs('Student');

        try {
            $this->post("student/files/{$m['material_id']}/like");
            $this->fail('Expected 404 for an unpublished file');
        } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, $this->countRows('material_likes'));
    }

    public function testReactionsNeedCsrfToken(): void
    {
        $m = $this->createMaterial();
        $this->loginAs('Student');

        $this->expectException(\CodeIgniter\Security\Exceptions\SecurityException::class);
        $this->postWithoutToken("student/files/{$m['material_id']}/save");
    }

    public function testSavedPageListsOnlyMyBookmarks(): void
    {
        $mine   = $this->createMaterial(['title' => 'Kept File']);
        $other  = $this->createMaterial(['title' => 'Other File']);
        $me     = $this->loginAs('Student');
        $someone = $this->createUser();
        $this->db->table('material_bookmarks')->insert(['user_id' => $me['user_id'], 'material_id' => $mine['material_id']]);
        $this->db->table('material_bookmarks')->insert(['user_id' => $someone['user_id'], 'material_id' => $other['material_id']]);

        $page = $this->get('student/saved');
        $page->assertOK();
        $page->assertSee('Kept File');
        $page->assertDontSee('Other File');
    }

    public function testMostLikedSort(): void
    {
        $quiet = $this->createMaterial(['title' => 'Quiet File']);
        $loved = $this->createMaterial(['title' => 'Loved File']);
        foreach ([1, 2] as $i) {
            $this->db->table('material_likes')->insert(['user_id' => $this->createUser()['user_id'], 'material_id' => $loved['material_id']]);
        }

        $body = $this->get('student/search?q=File&sort=liked')->getBody();
        $this->assertLessThan(strpos($body, 'Quiet File'), strpos($body, 'Loved File'));
    }

    public function testDeletingAMaterialRemovesItsLikesAndBookmarks(): void
    {
        $m = $this->createMaterial();
        $u = $this->createUser();
        $this->db->table('material_likes')->insert(['user_id' => $u['user_id'], 'material_id' => $m['material_id']]);
        $this->db->table('material_bookmarks')->insert(['user_id' => $u['user_id'], 'material_id' => $m['material_id']]);

        $this->db->table('submissions')->where('material_id', $m['material_id'])->delete();
        $this->db->table('materials')->where('material_id', $m['material_id'])->delete();

        $this->assertSame(0, $this->countRows('material_likes'));
        $this->assertSame(0, $this->countRows('material_bookmarks'));
    }
}
