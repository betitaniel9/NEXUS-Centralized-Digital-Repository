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

    public function testReviewPreviewGetsTheSubmittersSrCodeForTheWatermark(): void
    {
        $student = $this->createUser('Student', ['email' => '24-72000@g.batstate-u.edu.ph']);
        $this->createMaterial(['title' => 'Marked Notes'], 'Pending Review', $student['user_id']);

        $body = $this->get('review')->getBody();

        // JSON in the page (quotes are written as ")
        $this->assertStringContainsString('"watermark":"24-72000"', $body);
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
        ];
    }

    public function testUploadingAFileSendsItToTheSecretary(): void
    {
        $subject = $this->createSubject();
        $this->fakePdfUpload('file', 'sql.pdf');
        $result  = $this->post('my-sections/upload', $this->upload([
            'year_level_id' => (string) $this->yearId('3rd year'),
            'subject_id'    => (string) $subject,
        ]));

        $this->assertRedirectsTo($result, 'my-sections');
        $this->assertFlash('success', 'sent to the Secretary');

        $m = $this->db->table('materials')->get()->getRowArray();
        $this->assertSame('SQL Cheat Sheet', $m['title']);
        $this->assertSame('pdf', $m['file_type']);
        $this->assertSame('sql.pdf', $m['file_name']);
        $this->assertStringStartsWith('uploads/materials/', $m['file_path']);
        $this->assertFileExists(WRITEPATH . $m['file_path'], 'the file itself is stored');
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
        $this->fakePdfUpload();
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
            'no file'           => [[], 'Choose a file to upload'],
            'a link is ignored' => [['link' => 'https://drive.google.com/file/d/123/view'], 'Choose a file to upload'],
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
        return [['virus.exe'], ['page.html'], ['shell.php'], ['script.js'], ['image.svg'], ['archive.zip'],
            // only documents and pictures for now
            ['deck.pptx'], ['deck.ppt'], ['sheet.xlsx'], ['data.csv'], ['notes.txt']];
    }

    /** @dataProvider blockedFiles */
    public function testDisallowedFileTypesAreRejected(string $name): void
    {
        $this->fakeUpload('file', $name);
        $this->post('my-sections/upload', $this->upload());

        $this->assertFlash('error', 'files can be uploaded');
        $this->assertSame(0, $this->countRows('materials'));
    }

    public function testMySectionsListsMaterialsWithTheirStatus(): void
    {
        $this->createMaterial(['title' => 'Live One'], 'Published');
        $this->createMaterial(['title' => 'Going Up'], 'Pending President');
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

    public function testMySectionsFiltersByRepositoryAndYearLevel(): void
    {
        $this->createMaterial(['title' => 'Reviewer Year One', 'year_level_id' => $this->yearId('1st year')]);
        $this->createMaterial(['title' => 'Reviewer Year Two', 'year_level_id' => $this->yearId('2nd year')]);
        $this->createMaterial(['title' => 'Template File', 'category_id' => $this->categoryId('Templates')]);

        $repo = $this->get('my-sections?repository=' . $this->categoryId());
        $repo->assertSee('Reviewer Year One');
        $repo->assertSee('Reviewer Year Two');
        $repo->assertDontSee('Template File');
        $repo->assertSee('All files');

        $year = $this->get('my-sections?repository=' . $this->categoryId() . '&year_level=' . $this->yearId('1st year'));
        $year->assertSee('Reviewer Year One');
        $year->assertDontSee('Reviewer Year Two');
    }

    // ---------------------------------------------------------------- repositories

    public function testAddRepository(): void
    {
        $result = $this->post('my-sections/repositories', ['name' => '  Capstone Projects ', 'description' => 'Past capstones']);

        $this->assertRedirectsTo($result, 'my-sections');
        $this->assertFlash('success', 'Capstone Projects');
        $this->assertSame(1, $this->countRows('categories', ['category_name' => 'Capstone Projects', 'description' => 'Past capstones']));
    }

    public function testDuplicateRepositoryNameIsRejected(): void
    {
        $before = $this->countRows('categories');
        $this->post('my-sections/repositories', ['name' => 'Templates']);

        $this->assertFlash('error', 'already exists');
        $this->assertSame($before, $this->countRows('categories'));
    }

    public function testRenameRepository(): void
    {
        $id     = $this->categoryId('Templates');
        $result = $this->post("my-sections/repositories/{$id}/update", ['name' => 'Document Templates', 'description' => 'Forms']);

        $this->assertRedirectsTo($result, 'my-sections');
        $row = $this->db->table('categories')->where('category_id', $id)->get()->getRowArray();
        $this->assertSame('Document Templates', $row['category_name']);
        $this->assertSame('Forms', $row['description']);

        // Keeping its own name is allowed; taking another repository's name is not
        $this->post("my-sections/repositories/{$id}/update", ['name' => 'Document Templates', 'description' => '']);
        $this->assertFlash('success');
        $this->post("my-sections/repositories/{$id}/update", ['name' => 'Academic Reviewers']);
        $this->assertFlash('error', 'Another repository');
    }

    public function testEmptyRepositoryCanBeDeleted(): void
    {
        $this->post('my-sections/repositories', ['name' => 'Short Lived']);
        $id = $this->categoryId('Short Lived');

        $result = $this->post("my-sections/repositories/{$id}/delete");

        $this->assertRedirectsTo($result, 'my-sections');
        $this->assertFlash('success', 'Short Lived');
        $this->assertSame(0, $this->countRows('categories', ['category_id' => $id]));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'repository_deleted']));
    }

    public function testRepositoryWithFilesCannotBeDeleted(): void
    {
        $id = $this->categoryId('Templates');
        // Any file blocks it: one still in review, one archived
        $this->createMaterial(['category_id' => $id], 'Pending Secretary');
        $this->createMaterial(['category_id' => $id, 'archived_at' => '2025-01-01 00:00:00'], null);

        $this->post("my-sections/repositories/{$id}/delete");

        $this->assertFlash('error', 'still has 2 files');
        $this->assertSame(1, $this->countRows('categories', ['category_id' => $id]));

        // The page shows the delete button locked, with the reason
        $body = $this->get("my-sections?repository={$id}")->getBody();
        $this->assertStringContainsString('Move or delete them to delete this repository', $body);
        $this->assertStringNotContainsString('data-modal-open="deleteRepoModal"', $body);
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

    // ---------------------------------------------------------------- edit / replace file

    public function testEditSavesMaterialDetails(): void
    {
        $m = $this->createMaterial(['title' => 'Old name'], 'Pending Secretary');

        $result = $this->post("my-sections/{$m['material_id']}/update", [
            'title'      => 'New name',
            'section_id' => $this->categoryId('Templates'),
        ]);

        $this->assertRedirectsTo($result, 'my-sections');
        $row = $this->db->table('materials')->where('material_id', $m['material_id'])->get()->getRowArray();
        $this->assertSame('New name', $row['title']);
        $this->assertSame($this->categoryId('Templates'), (int) $row['category_id']);
        $this->assertSame('https://drive.google.com/file/d/abc/view', $row['file_path'], 'file stays when no replacement is chosen');
    }

    public function testEditRejectsAReplacementOfTheWrongType(): void
    {
        $m = $this->createMaterial(['title' => 'Keep me'], 'Pending Secretary');
        $this->fakeUpload('replacement', 'virus.exe');

        $this->post("my-sections/{$m['material_id']}/update", [
            'title'      => 'Changed',
            'section_id' => $this->categoryId(),
        ]);

        $this->assertFlash('error', 'Only PDF');
        $this->assertSame('Keep me', $this->db->table('materials')->where('material_id', $m['material_id'])->get()->getRow()->title);
    }

    public function testEditNeedsAName(): void
    {
        $m = $this->createMaterial(['title' => 'Keep me'], 'Pending Secretary');

        $this->post("my-sections/{$m['material_id']}/update", ['title' => '', 'section_id' => $this->categoryId()]);

        $this->assertFlash('error', 'Not saved');
    }

    public function testMissingFileIsFlaggedOnMySections(): void
    {
        $this->createMaterial(['title' => 'Lost PDF', 'file_path' => 'uploads/materials/lost.pdf'], 'Pending Secretary');
        $this->createMaterial(['title' => 'Real PDF', 'file_path' => $this->storedFile('pdf')], 'Pending Secretary');

        $body = $this->get('my-sections')->getBody();

        $this->assertSame(1, substr_count($body, 'File missing on the server'));
        $this->assertStringContainsString('data-modal-open="editModal"', $body);
    }

    public function testMissingFileIsFlaggedOnApproval(): void
    {
        $this->createMaterial(['title' => 'Lost PDF', 'file_path' => 'uploads/materials/lost.pdf'], 'Pending Secretary');
        $this->loginAs('Secretary');

        $this->assertStringContainsString('File missing on the server', $this->get('approval')->getBody());
    }

    // ---------------------------------------------------------------- delete (My sections)

    public function testDeleteRemovesTheMaterialAndItsHistory(): void
    {
        $m = $this->createMaterial(['title' => 'Delete Me', 'file_path' => $this->storedFile('pdf')], 'Pending Secretary');
        $this->db->table('approvals')->insert([
            'submission_id' => $m['submission_id'], 'approver_id' => $this->member['user_id'], 'role_id' => (int) $this->db->table('roles')->where('role_name', 'Technical Committee')->get()->getRow()->role_id,
            'approval_stage' => 'Technical Committee', 'decision' => 'Approved',
        ]);
        $this->db->table('material_likes')->insert(['user_id' => $this->member['user_id'], 'material_id' => $m['material_id']]);
        $path = WRITEPATH . $this->db->table('materials')->where('material_id', $m['material_id'])->get()->getRow()->file_path;

        $this->post("my-sections/{$m['material_id']}/delete");

        $this->assertFlash('success', '"Delete Me" was deleted');
        $this->assertSame(0, $this->countRows('materials', ['material_id' => $m['material_id']]));
        $this->assertSame(0, $this->countRows('submissions'));
        $this->assertSame(0, $this->countRows('approvals'));
        $this->assertSame(0, $this->countRows('material_likes'));
        $this->assertFileDoesNotExist($path);
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'material_deleted']));
    }

    public function testDeletingAMissingMaterialSaysSo(): void
    {
        $this->post('my-sections/99999/delete');
        $this->assertFlash('error', 'no longer exists');
    }

    // ---------------------------------------------------------------- semester review

    /** A material whose stored file is gone (= a missing file in the semester review). */
    private function brokenMaterial(string $title = 'Broken Notes'): array
    {
        return $this->createMaterial(['title' => $title, 'file_path' => 'uploads/materials/gone_' . uniqid() . '.pdf']);
    }

    private function oldMaterial(string $title = 'Old Notes'): array
    {
        return $this->createMaterial(['title' => $title, 'created_at' => date('Y-m-d H:i:s', strtotime('-2 years'))]);
    }

    public function testSemesterPageListsRealTasks(): void
    {
        $this->brokenMaterial('Broken Notes');
        $this->oldMaterial('Ancient Notes');

        $page = $this->get('semester-review?section=' . $this->categoryId());
        $page->assertOK();
        $page->assertSee(\App\Libraries\SemesterReview::term()['label']);
        $page->assertSee('Broken Notes');
        $page->assertSee('File missing on the server');
        $page->assertSee('Missing files to replace');
        $page->assertSee('Ancient Notes');
    }

    public function testReplacingAMissingFileStoresTheUploadAndCompletesTheTask(): void
    {
        $m = $this->brokenMaterial('Broken Notes');

        $this->fakePdfUpload('file', 'fixed.pdf');
        $this->post("semester-review/file/{$m['material_id']}");

        $this->assertFlash('success', 'has its file back');
        $row = $this->db->table('materials')->where('material_id', $m['material_id'])->get()->getRowArray();
        $this->assertSame('Broken Notes', $row['title'], 'the material keeps its title');
        $this->assertSame('pdf', $row['file_type']);
        $this->assertStringStartsWith('uploads/materials/', $row['file_path']);
        $this->assertFileExists(WRITEPATH . $row['file_path']);
        $this->assertFalse(\App\Libraries\MaterialFiles::isMissing($row));
        $this->assertSame(1, $this->countRows('semester_tasks', ['task' => 'link', 'material_id' => $m['material_id']]));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'material_file_replaced']));

        // Still listed for this semester, as done
        $this->assertStringContainsString('Replacement file uploaded', $this->actAs($this->member)->get('semester-review')->getBody());
    }

    public function testReplacingNeedsAnAllowedFile(): void
    {
        $m = $this->brokenMaterial();

        $this->post("semester-review/file/{$m['material_id']}");
        $this->assertFlash('error', 'File not replaced');

        $this->fakeUpload('file', 'virus.exe');
        $this->post("semester-review/file/{$m['material_id']}");
        $this->assertFlash('error', 'files can be uploaded');

        $this->assertSame(0, $this->countRows('semester_tasks'));
    }

    public function testReplacingOnlyForMissingFiles(): void
    {
        $m = $this->createMaterial(['file_path' => $this->storedFile('pdf')]);

        $this->fakePdfUpload();
        $this->post("semester-review/file/{$m['material_id']}");

        $this->assertFlash('error', 'already opens');
    }

    public function testRemovingAnOldMaterialArchivesItForStudents(): void
    {
        $m = $this->oldMaterial('Ancient Notes');

        $this->post("semester-review/remove/{$m['material_id']}");

        $this->assertFlash('success', 'removed from the student repository');
        $this->assertNotNull($this->db->table('materials')->where('material_id', $m['material_id'])->get()->getRow()->archived_at);
        $this->assertNull((new \App\Models\MaterialModel())->findPublished($m['material_id']));
        $this->assertSame(1, $this->countRows('semester_tasks', ['task' => 'old']));
        $this->assertSame(1, $this->countRows('submissions'), 'history is kept');

        $this->actAs($this->member)->post("semester-review/remove/{$m['material_id']}");
        $this->assertFlash('error', 'already removed');
    }

    public function testRecentMaterialsAreNotRemoved(): void
    {
        $m = $this->createMaterial(['title' => 'Fresh Notes']);

        $this->post("semester-review/remove/{$m['material_id']}");

        $this->assertFlash('error', 'less than a year old');
        $this->assertNull($this->db->table('materials')->where('material_id', $m['material_id'])->get()->getRow()->archived_at);
    }

    public function testSectionCanOnlyBeMarkedReviewedWhenEveryTaskIsDone(): void
    {
        $section = $this->categoryId();
        $old     = $this->oldMaterial();

        // Old material left and nothing new this semester
        $this->post("semester-review/section/{$section}/reviewed");
        $this->assertFlash('error', 'still has 2 tasks to finish');
        $this->assertSame(0, $this->countRows('semester_reviews'));

        $this->actAs($this->member)->post("semester-review/remove/{$old['material_id']}");
        $this->createMaterial(['title' => 'Current Notes']); // added this semester

        $this->actAs($this->member)->post("semester-review/section/{$section}/reviewed");
        $this->assertSame(1, $this->countRows('semester_reviews', ['category_id' => $section]));
        $this->assertSame('section_reviewed', $_SESSION['result']['type']);
        $this->assertSame(3, $_SESSION['result']['sectionTasks']);

        $this->actAs($this->member)->post("semester-review/section/{$section}/reviewed");
        $this->assertFlash('error', 'already marked as reviewed');
    }

    public function testPendingStudentSubmissionsBlockTheSectionReview(): void
    {
        $this->createMaterial(['title' => 'Current Notes']);
        $this->studentSubmission('Waiting In Section');

        $this->post('semester-review/section/' . $this->categoryId() . '/reviewed');

        $this->assertFlash('error', 'still has 1 task to finish');
    }

    // ---------------------------------------------------------------- committee dashboard

    public function testCommitteeDashboardShowsRealNumbers(): void
    {
        $this->studentSubmission('Waiting One');
        $this->studentSubmission('Waiting Two');
        $this->brokenMaterial();

        $body = $this->get('dashboard')->getBody();

        $this->assertMatchesRegularExpression('/To review<\/h2>.*?class="stat-value">\s*2\s/s', $body);
        $this->assertStringContainsString('Academic Reviewers', $body);
        $this->assertStringNotContainsString('No sections are assigned to you yet', $body);
    }

    // ---------------------------------------------------------------- council file viewer

    public function testCouncilCanOpenUnpublishedFiles(): void
    {
        $m = $this->createMaterial(['file_name' => 'draft.pdf', 'file_path' => $this->storedFile('pdf')], 'Pending Review');

        $this->get("council/files/{$m['material_id']}")->assertStatus(200);
    }
}
