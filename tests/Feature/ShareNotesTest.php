<?php

namespace Tests\Feature;

use App\Models\SubmissionModel;
use Tests\Support\NexusTestCase;

/**
 * "Share your notes" (POST student/share, no sign-in needed) and SubmissionModel::createFromStudent().
 *
 * Note: a successful upload cannot be simulated in PHPUnit (PHP refuses to move a file that did not
 * arrive through a real HTTP upload), so the full send is covered by the model test below and by
 * the browser tests.
 */
final class ShareNotesTest extends NexusTestCase
{
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'full_name'  => 'Maria Santos',
            'email'      => '23-11111@g.batstate-u.edu.ph',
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

    public function testHoneypotPretendsToSucceedButSavesNothing(): void
    {
        $this->fakeUpload('file', 'notes.pdf');
        $result = $this->post('student/share', $this->form(['website' => 'http://spam.example']));

        $this->assertRedirectsTo($result, 'student');
        $this->assertFlash('success', 'Thanks');
        $this->assertNothingSaved();
        $this->assertSame(0, $this->countRows('users'));
    }

    public static function invalidForms(): array
    {
        return [
            'missing name'      => [['full_name' => ''], 'Name'],
            'name too short'    => [['full_name' => 'A'], 'Name'],
            'missing email'     => [['email' => ''], 'School email'],
            'non-school email'  => [['email' => 'maria@gmail.com'], 'school G Suite email'],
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
        $this->post('student/share', $this->form());

        $this->assertFlash('error', 'Choose the file to send');
        $this->assertNothingSaved();
    }

    public static function blockedFiles(): array
    {
        return [['virus.exe'], ['page.html'], ['shell.php'], ['script.js'], ['image.svg'], ['archive.zip']];
    }

    /** @dataProvider blockedFiles */
    public function testDisallowedFileTypesAreRejected(string $name): void
    {
        $this->fakeUpload('file', $name);
        $this->post('student/share', $this->form());

        $this->assertFlash('error', 'files can be sent');
        $this->assertNothingSaved();
    }

    public function testFailedUploadIsRejected(): void
    {
        $this->fakeUpload('file', 'notes.pdf', UPLOAD_ERR_INI_SIZE);
        $this->post('student/share', $this->form());

        $this->assertFlash('error', 'Your notes were not sent.');
        $this->assertNothingSaved();
    }

    public function testShareFormNeedsCsrfToken(): void
    {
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

    public function testNewStudentEmailCreatesAStudentRecordThatCannotLogIn(): void
    {
        $id = (new SubmissionModel())->createFromStudent('Maria Clara Santos', '23-11111@g.batstate-u.edu.ph', $this->material(), 'Chapter 1 to 3');

        $this->assertIsInt($id);
        $this->assertSame('Pending Review', $this->submissionStatus($id));

        $user = $this->db->table('users')->where('email', '23-11111@g.batstate-u.edu.ph')->get()->getRowArray();
        $this->assertSame('Maria Clara', $user['first_name']);
        $this->assertSame('Santos', $user['Last_name']);
        $this->assertSame(1, $this->countRows('user_roles', ['user_id' => $user['user_id'], 'role_id' => 7]));

        // The random password must not be guessable, so this record cannot be used to sign in
        foreach (['', 'password', '23-11111', 'Maria Clara Santos'] as $guess) {
            $this->assertFalse(password_verify($guess, $user['password']));
        }

        $submission = $this->db->table('submissions')->where('submission_id', $id)->get()->getRowArray();
        $this->assertStringContainsString('Maria Clara Santos <23-11111@g.batstate-u.edu.ph>', $submission['submission_notes']);
        $this->assertStringContainsString('Chapter 1 to 3', $submission['submission_notes']);

        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'material_submitted', 'entity_id' => $id]));
    }

    public function testExistingEmailReusesTheAccount(): void
    {
        $user = $this->createUser('Student', ['email' => '23-11111@g.batstate-u.edu.ph']);

        $model = new SubmissionModel();
        $model->createFromStudent('Maria Santos', '23-11111@g.batstate-u.edu.ph', $this->material(), '');
        $model->createFromStudent('Maria Santos', '23-11111@g.batstate-u.edu.ph', $this->material(['title' => 'Second']), '');

        $this->assertSame(1, $this->countRows('users'));
        $this->assertSame(2, $this->countRows('submissions', ['submitted_by' => $user['user_id']]));
    }

    public function testSharedNotesAreNotVisibleUntilPublished(): void
    {
        (new SubmissionModel())->createFromStudent('Maria Santos', '23-11111@g.batstate-u.edu.ph', $this->material(['title' => 'Secret Draft']), '');

        $this->get('student/search?q=Secret')->assertDontSee('Secret Draft');
    }

    public function testSharedNotesAppearInTheCommitteeReviewQueue(): void
    {
        (new SubmissionModel())->createFromStudent('Maria Santos', '23-11111@g.batstate-u.edu.ph', $this->material(['title' => 'Queue Me']), '');
        $this->loginAs('Technical Committee');

        $this->get('review')->assertSee('Queue Me');
    }
}
