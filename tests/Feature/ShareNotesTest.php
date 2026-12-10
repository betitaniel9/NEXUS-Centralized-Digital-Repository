<?php

namespace Tests\Feature;

use App\Models\SubmissionModel;
use App\Models\UserModel;
use Tests\Support\NexusTestCase;

/**
 * "Share your notes" (POST student/share, needs an account) and SubmissionModel::createFromContributor().
 * Sharing turns the student's 'Student' role into 'Contributor'.
 *
 * Note: a successful upload cannot be simulated in PHPUnit (PHP refuses to move a file that did not
 * arrive through a real HTTP upload), so the full send is covered by the model tests below and by
 * the browser tests.
 */
final class ShareNotesTest extends NexusTestCase
{
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'title'      => 'OOP Notes',
            'section_id' => (string) $this->categoryId('Student Contributions'),
            'confirm'    => '1',
        ];
    }

    private function assertNothingSaved(): void
    {
        $this->assertSame(0, $this->countRows('materials'));
        $this->assertSame(0, $this->countRows('submissions'));
    }

    // ---------------------------------------------------------------- guests

    public function testGuestsCannotShare(): void
    {
        $this->fakeUpload('file', 'notes.pdf');
        $result = $this->post('student/share', $this->form());

        $this->assertRedirectsTo($result, 'login');
        $this->assertFlash('error', 'sign in');
        $this->assertNothingSaved();
    }

    public function testGuestShareDialogAsksToCreateAnAccount(): void
    {
        $body = $this->get('student?share=1')->getBody();

        $this->assertStringContainsString('Create account', $body);
        $this->assertStringContainsString(base_url('register?next=' . rawurlencode('student?share=1')), $body);
        $this->assertStringNotContainsString('action="' . base_url('student/share') . '"', $body);
    }

    public function testSignedInStudentSeesTheUploadForm(): void
    {
        $this->loginAs('Student');
        $body = $this->get('student?share=1')->getBody();

        $this->assertStringContainsString('action="' . base_url('student/share') . '"', $body);
        $this->assertStringContainsString('Send to the Committee', $body);
    }

    public function testRegisteringFromTheShareButtonComesBackToTheForm(): void
    {
        // 1. Guest clicks "Create account" in the share dialog
        $this->get('register?next=' . rawurlencode('student?share=1'))->assertOK();

        // 2. Registers, 3. signs in → straight back to the open share form
        // (withSession($_SESSION): same browser, the session carries over between requests)
        $this->withSession($_SESSION)->post('auth/register', [
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => '23-22222@g.batstate-u.edu.ph',
            'password' => 'Password123!', 'confirm_password' => 'Password123!', 'terms' => '1',
        ]);
        $this->assertFlash('success', 'Sign in to share your notes');

        $this->withSession($_SESSION);
        $result = $this->post('auth/login', ['email' => '23-22222@g.batstate-u.edu.ph', 'password' => 'Password123!']);
        $this->assertSame(base_url('student?share=1'), $result->getRedirectUrl());
    }

    public function testNextOnlyAcceptsLibraryPages(): void
    {
        foreach (['https://evil.example/student', '//evil.example', '/\\evil.example', 'dashboard', 'users',
                  'javascript:alert(1)', 'student/../users', 'student?x=<script>', ''] as $bad) {
            $this->assertNull(\App\Controllers\Auth::safeNext($bad), $bad);
        }
        foreach (['student' => 'student', 'student?share=1' => 'student?share=1', '/student/folder/3' => 'student/folder/3',
                  base_url('student/saved') => 'student/saved'] as $good => $expected) {
            $this->assertSame($expected, \App\Controllers\Auth::safeNext($good), $good);
        }

        // Round trip: an outside address is ignored, the student lands on the library
        $user = $this->createUser('Student');
        $this->get('login?next=' . rawurlencode('https://evil.example/student'));
        $this->withSession($_SESSION);
        $result = $this->post('auth/login', ['email' => $user['email'], 'password' => self::PASSWORD]);
        $this->assertSame(base_url('student'), $result->getRedirectUrl());
    }

    // ---------------------------------------------------------------- form checks (signed in)

    public static function invalidForms(): array
    {
        return [
            'missing title'     => [['title' => ''], 'Title'],
            'missing section'   => [['section_id' => ''], 'Section'],
            'unknown section'   => [['section_id' => '99999'], 'Section'],
            'unknown year'      => [['year_level_id' => '99999'], 'Year level'],
            'unknown subject'   => [['subject_id' => '99999'], 'Subject'],
            'notes too long'    => [['notes' => str_repeat('x', 1001)], 'Notes'],
            'not confirmed'     => [['confirm' => ''], 'confirm the notes are your own work'],
        ];
    }

    /** @dataProvider invalidForms */
    public function testInvalidFormIsRejected(array $overrides, string $message): void
    {
        $this->loginAs('Student');
        $this->fakeUpload('file', 'notes.pdf');
        $result = $this->post('student/share', $this->form($overrides));

        $this->assertTrue($result->isRedirect());
        $this->assertFlash('error', 'Your notes were not sent.');
        $this->assertFlash('error', $message);
        $this->assertFlash('shareOpen');
        $this->assertNothingSaved();
    }

    public function testMissingFileIsRejected(): void
    {
        $this->loginAs('Student');
        $this->post('student/share', $this->form());

        $this->assertFlash('error', 'Choose the file to send');
        $this->assertNothingSaved();
    }

    public static function blockedFiles(): array
    {
        return [['virus.exe'], ['page.html'], ['shell.php'], ['script.js'], ['image.svg'], ['archive.zip'],
            // only documents and pictures for now
            ['deck.pptx'], ['deck.ppt'], ['sheet.xlsx'], ['data.csv'], ['notes.txt']];
    }

    /** @dataProvider blockedFiles */
    public function testDisallowedFileTypesAreRejected(string $name): void
    {
        $this->loginAs('Student');
        $this->fakeUpload('file', $name);
        $this->post('student/share', $this->form());

        $this->assertFlash('error', 'files can be sent');
        $this->assertNothingSaved();
    }

    public function testFailedUploadIsRejected(): void
    {
        $this->loginAs('Student');
        $this->fakeUpload('file', 'notes.pdf', UPLOAD_ERR_INI_SIZE);
        $this->post('student/share', $this->form());

        $this->assertFlash('error', 'Your notes were not sent.');
        $this->assertNothingSaved();
    }

    public function testShareFormNeedsCsrfToken(): void
    {
        $this->loginAs('Student');
        $this->expectException(\CodeIgniter\Security\Exceptions\SecurityException::class);
        $this->postWithoutToken('student/share', $this->form());
    }

    // ---------------------------------------------------------------- saving (model)

    private function material(array $overrides = []): array
    {
        return $overrides + [
            'title'         => 'OOP Notes',
            'category_id'   => $this->categoryId('Student Contributions'),
            'year_level_id' => $this->yearId('2nd year'),
            'subject_id'    => null,
            'file_name'     => 'oop.pdf',
            'file_path'     => 'uploads/materials/oop.pdf',
            'file_type'     => 'pdf',
            'file_size'     => 1234,
        ];
    }

    private function rolesOf(int $userId): array
    {
        $roles = (new UserModel())->getRoleNames($userId);
        sort($roles);

        return $roles;
    }

    public function testSharingSavesTheSubmissionAndMakesAContributor(): void
    {
        $user = $this->createUser('Student');
        $id   = (new SubmissionModel())->createFromContributor($user['user_id'], $this->material(), 'Chapter 1 to 3');

        $this->assertIsInt($id);
        $this->assertSame('Pending Review', $this->submissionStatus($id));

        $submission = $this->db->table('submissions')->where('submission_id', $id)->get()->getRowArray();
        $this->assertSame($user['user_id'], (int) $submission['submitted_by']);
        $this->assertSame('Chapter 1 to 3', $submission['submission_notes']);
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'material_submitted', 'entity_id' => $id]));

        // Student is replaced by Contributor
        $this->assertSame(['Contributor'], $this->rolesOf($user['user_id']));
        $this->assertFalse(UserModel::isCouncil(['Contributor']));
        $this->assertSame('student', UserModel::homeFor(['Contributor']));
    }

    public function testSharingAgainKeepsOneContributorRole(): void
    {
        $user  = $this->createUser('Student');
        $model = new SubmissionModel();
        $model->createFromContributor($user['user_id'], $this->material(), '');
        $model->createFromContributor($user['user_id'], $this->material(['title' => 'Second']), '');

        $this->assertSame(['Contributor'], $this->rolesOf($user['user_id']));
        $this->assertSame(2, $this->countRows('submissions', ['submitted_by' => $user['user_id']]));
    }

    public function testCouncilMemberWhoSharesKeepsTheirCouncilRole(): void
    {
        $user = $this->createUser(['Secretary', 'Student']);
        (new SubmissionModel())->createFromContributor($user['user_id'], $this->material(), '');

        $this->assertSame(['Contributor', 'Secretary'], $this->rolesOf($user['user_id']));
    }

    public function testSharedNotesAreNotVisibleUntilPublished(): void
    {
        $user = $this->createUser('Student');
        (new SubmissionModel())->createFromContributor($user['user_id'], $this->material(['title' => 'Secret Draft']), '');

        $this->get('student/search?q=Secret')->assertDontSee('Secret Draft');
    }

    public function testSharedNotesAppearInTheCommitteeReviewQueueWithTheSendersName(): void
    {
        $user = $this->createUser('Student', ['first_name' => 'Maria', 'Last_name' => 'Santos']);
        (new SubmissionModel())->createFromContributor($user['user_id'], $this->material(['title' => 'Queue Me']), '');
        $this->loginAs('Technical Committee');

        $page = $this->get('review');
        $page->assertSee('Queue Me');
        $page->assertSee('Maria Santos');
    }
}
