<?php

namespace Tests\Feature;

use App\Controllers\Committee;
use Tests\Support\NexusTestCase;

/**
 * Technical Committee workspace: Review (accept / return), My sections (upload, subjects)
 * and the actions that are not connected to the database yet.
 */
final class CommitteeTest extends NexusTestCase
{
    private array $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $this->loginAs('Technical Committee');
    }

    private function studentSubmission(string $title = 'Student Notes', string $status = 'Pending Review'): array
    {
        $student = $this->createUser('Student', ['first_name' => 'Ana', 'Last_name' => 'Reyes']);

        return $this->createMaterial(['title' => $title], $status, $student['user_id']);
    }

    // ---------------------------------------------------------------- review page

    public function testReviewQueueShowsOnlySubmissionsWaitingForTheCommittee(): void
    {
        $this->studentSubmission('Waiting One');
        $this->studentSubmission('Under Review Two', 'Under Technical Review');
        $this->studentSubmission('Already With Secretary', 'Pending Secretary');
        $this->studentSubmission('Already Published', 'Published');

        $result = $this->get('review');
        $result->assertOK();
        $result->assertSee('Waiting One');
        $result->assertSee('Under Review Two');
        $result->assertSee('Ana Reyes');
        $result->assertDontSee('Already With Secretary');
        $result->assertDontSee('Already Published');
    }

    public function testReviewQueueFilters(): void
    {
        $this->createMaterial(['title' => 'In Templates', 'category_id' => $this->categoryId('Templates')], 'Pending Review');
        $this->createMaterial(['title' => 'In Reviewers', 'category_id' => $this->categoryId('Academic Reviewers')], 'Pending Review');

        $result = $this->get('review?repository=' . $this->categoryId('Templates'));
        $result->assertSee('In Templates');
        $result->assertDontSee('In Reviewers');
    }

    // ---------------------------------------------------------------- accept

    public function testAcceptSendsTheFileToTheSecretary(): void
    {
        $s      = $this->studentSubmission();
        $result = $this->post("review/{$s['submission_id']}/accept", ['checks' => Committee::CHECKLIST]);

        $this->assertRedirectsTo($result, 'review');
        $this->assertFlash('result', 'accepted');
        $this->assertSame('Pending Secretary', $this->submissionStatus($s['submission_id']));
        $this->assertSame(1, $this->countRows('approvals', [
            'submission_id' => $s['submission_id'], 'approver_id' => $this->member['user_id'],
            'approval_stage' => 'Technical Committee', 'decision' => 'Approved',
        ]));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'submission_approved']));
    }

    public function testAcceptNeedsEveryChecklistItem(): void
    {
        $s = $this->studentSubmission();

        foreach ([[], array_slice(Committee::CHECKLIST, 0, 4), ['Original work', 'made up']] as $checks) {
            $this->post("review/{$s['submission_id']}/accept", ['checks' => $checks]);
            $this->assertFlash('error', 'Tick every checklist item');
        }
        $this->assertSame('Pending Review', $this->submissionStatus($s['submission_id']));
        $this->assertSame(0, $this->countRows('approvals'));
    }

    public function testFileCannotBeReviewedTwice(): void
    {
        $s = $this->studentSubmission();
        $this->post("review/{$s['submission_id']}/accept", ['checks' => Committee::CHECKLIST]);

        $this->actAs($this->member);
        $this->post("review/{$s['submission_id']}/return", ['reason' => 'Other', 'remarks' => 'late']);

        $this->assertFlash('error', 'already reviewed');
        $this->assertSame('Pending Secretary', $this->submissionStatus($s['submission_id']));
        $this->assertSame(1, $this->countRows('approvals'));
    }

    public function testCommitteeCannotMoveFilesAtLaterStages(): void
    {
        foreach (['Pending Secretary', 'Pending President', 'Published', 'Revision Required'] as $status) {
            $s = $this->studentSubmission('Later ' . $status, $status);
            $this->post("review/{$s['submission_id']}/accept", ['checks' => Committee::CHECKLIST]);

            $this->assertSame($status, $this->submissionStatus($s['submission_id']), $status);
        }
    }

    public function testMissingSubmission(): void
    {
        $this->post('review/99999/accept', ['checks' => Committee::CHECKLIST]);
        $this->assertFlash('error', 'no longer exists');
    }

    // ---------------------------------------------------------------- return

    public function testReturnSavesReasonAndRemarks(): void
    {
        $s      = $this->studentSubmission();
        $result = $this->post("review/{$s['submission_id']}/return", ['reason' => 'Hard to read', 'remarks' => 'Please rescan page 2.']);

        $this->assertRedirectsTo($result, 'review');
        $this->assertFlash('result', 'returned');
        $this->assertSame('Revision Required', $this->submissionStatus($s['submission_id']));

        $row = $this->db->table('submissions')->where('submission_id', $s['submission_id'])->get()->getRow();
        $this->assertSame('Hard to read: Please rescan page 2.', $row->rejection_reason);
        $this->assertSame(1, $this->countRows('approvals', ['decision' => 'Revision Required']));
    }

    public static function invalidReturns(): array
    {
        return [
            'no reason'        => [['remarks' => 'x'], 'Choose a reason'],
            'unknown reason'   => [['reason' => 'Because', 'remarks' => 'x'], 'Choose a reason'],
            'no remarks'       => [['reason' => 'Other', 'remarks' => '   '], 'Write remarks'],
            'remarks too long' => [['reason' => 'Other', 'remarks' => str_repeat('x', 1001)], 'Write remarks'],
        ];
    }

    /** @dataProvider invalidReturns */
    public function testInvalidReturnIsRejected(array $post, string $message): void
    {
        $s = $this->studentSubmission();
        $this->post("review/{$s['submission_id']}/return", $post);

        $this->assertFlash('error', $message);
        $this->assertSame('Pending Review', $this->submissionStatus($s['submission_id']));
    }

    // ---------------------------------------------------------------- upload

    private function upload(array $overrides = []): array
    {
        return $overrides + [
            'title'      => 'SQL Cheat Sheet',
            'section_id' => (string) $this->categoryId('Programming Cheat Sheets'),
            'link'       => 'https://drive.google.com/file/d/123/sql.pdf',
        ];
    }

    public function testUploadingALinkSendsItToTheSecretary(): void
    {
        $subject = $this->createSubject();
        $result  = $this->post('my-sections/upload', $this->upload([
            'year_level_id' => (string) $this->yearId('3rd year'),
            'subject_id'    => (string) $subject,
        ]));

        $this->assertRedirectsTo($result, 'my-sections');
        $this->assertFlash('success', 'sent to the Secretary');

        $m = $this->db->table('materials')->get()->getRowArray();
        $this->assertSame('SQL Cheat Sheet', $m['title']);
        $this->assertSame('link', $m['file_type']);
        $this->assertSame('sql.pdf', $m['file_name']);
        $this->assertSame('https://drive.google.com/file/d/123/sql.pdf', $m['file_path']);
        $this->assertSame($this->yearId('3rd year'), (int) $m['year_level_id']);
        $this->assertSame($subject, (int) $m['subject_id']);
        $this->assertSame($this->member['user_id'], (int) $m['uploaded_by']);

        $sub = $this->db->table('submissions')->get()->getRowArray();
        $this->assertSame('Pending Secretary', $sub['submission_status']);
        $this->assertSame(1, $this->countRows('approvals', ['submission_id' => $sub['submission_id'], 'approval_stage' => 'Technical Committee', 'decision' => 'Approved']));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'material_uploaded']));
    }

    public function testUploadWithoutYearOrSubjectGoesToAllYearsGeneral(): void
    {
        $this->post('my-sections/upload', $this->upload(['year_level_id' => '', 'subject_id' => '']));

        $m = $this->db->table('materials')->get()->getRowArray();
        $this->assertNull($m['year_level_id']);
        $this->assertNull($m['subject_id']);
    }

    public static function invalidUploads(): array
    {
        return [
            'no title'          => [['title' => ''], 'Title'],
            'title too long'    => [['title' => str_repeat('x', 256)], 'Title'],
            'no section'        => [['section_id' => ''], 'Section'],
            'unknown section'   => [['section_id' => '99999'], 'Section'],
            'unknown year'      => [['year_level_id' => '99999'], 'Year level'],
            'unknown subject'   => [['subject_id' => '99999'], 'Subject'],
            'no file or link'   => [['link' => ''], 'Choose a file to upload'],
            'not a url'         => [['link' => 'drive.google.com/abc'], 'must start with http'],
            'javascript url'    => [['link' => 'javascript:alert(1)'], 'must start with http'],
            'ftp url'           => [['link' => 'ftp://example.com/a.pdf'], 'must start with http'],
        ];
    }

    /** @dataProvider invalidUploads */
    public function testInvalidUploadIsRejected(array $overrides, string $message): void
    {
        $this->post('my-sections/upload', $this->upload($overrides));

        $this->assertFlash('error', 'Upload failed.');
        $this->assertFlash('error', $message);
        $this->assertSame(0, $this->countRows('materials'));
    }

    public static function blockedFiles(): array
    {
        return [['virus.exe'], ['page.html'], ['shell.php'], ['script.js'], ['image.svg'], ['archive.zip']];
    }

    /** @dataProvider blockedFiles */
    public function testDisallowedFileTypesAreRejected(string $name): void
    {
        $this->fakeUpload('file', $name);
        $this->post('my-sections/upload', $this->upload(['link' => '']));

        $this->assertFlash('error', 'files can be uploaded');
        $this->assertSame(0, $this->countRows('materials'));
    }

    public function testMySectionsListsMaterialsWithTheirStatus(): void
    {
        $this->createMaterial(['title' => 'Live One'], 'Published');
        $this->createMaterial(['title' => 'Going Up'], 'Pending Vice President');
        $this->createMaterial(['title' => 'Sent Back'], 'Revision Required');

        $result = $this->get('my-sections');
        $result->assertSee('Live One');
        $result->assertSee('Going Up');
        $result->assertSee('Sent Back');

        $active = $this->get('my-sections?status=active');
        $active->assertSee('Live One');
        $active->assertDontSee('Sent Back');

        $returned = $this->get('my-sections?status=returned');
        $returned->assertSee('Sent Back');
        $returned->assertDontSee('Live One');
    }

    // ---------------------------------------------------------------- subjects

    public function testAddSubject(): void
    {
        $result = $this->post('my-sections/subjects', ['name' => '  Data Structures ', 'code' => ' IT-211 ']);

        $this->assertRedirectsTo($result, 'my-sections');
        $this->assertFlash('success', 'Data Structures');
        $this->assertSame(1, $this->countRows('subjects', ['subject_name' => 'Data Structures', 'subject_code' => 'IT-211']));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'folder_added']));
    }

    public function testSubjectsWithoutCodeDoNotClash(): void
    {
        $this->post('my-sections/subjects', ['name' => 'Ethics', 'code' => '']);
        $this->actAs($this->member);
        $this->post('my-sections/subjects', ['name' => 'Rizal', 'code' => '']);

        $this->assertSame(2, $this->countRows('subjects'));
        $this->assertSame(2, $this->db->table('subjects')->where('subject_code', null)->countAllResults());
    }

    public function testDuplicateSubjectCodeIsRejected(): void
    {
        $this->createSubject('Intro', 'IT-111');
        $this->post('my-sections/subjects', ['name' => 'Other', 'code' => 'IT-111']);

        $this->assertFlash('error', 'already exists');
        $this->assertSame(1, $this->countRows('subjects'));
    }

    public function testSubjectNameIsRequired(): void
    {
        $this->post('my-sections/subjects', ['name' => '   ']);

        $this->assertFlash('error', 'Subject not added');
        $this->assertSame(0, $this->countRows('subjects'));
    }

    // ---------------------------------------------------------------- not built yet

    public static function notConnectedActions(): array
    {
        return [
            ['my-sections/1/update'], ['my-sections/1/delete'], ['semester-review/link/1'],
            ['semester-review/remove/1'], ['semester-review/section/1/reviewed'],
        ];
    }

    /**
     * These actions are TODO(db) in Committee.php. When one gets built, replace its test here.
     *
     * @dataProvider notConnectedActions
     */
    public function testActionsNotConnectedYetSayTheyAreNotConnected(string $path): void
    {
        $this->createMaterial();
        $this->post($path, ['title' => 'x', 'link' => 'https://x.com']);

        $this->assertFlash('error', 'not connected to the database yet');
    }

    // ---------------------------------------------------------------- council file viewer

    public function testCouncilCanOpenUnpublishedFiles(): void
    {
        $m = $this->createMaterial(['file_name' => 'draft.pdf', 'file_path' => $this->storedFile('pdf')], 'Pending Review');

        $this->get("council/files/{$m['material_id']}")->assertStatus(200);
    }
}
