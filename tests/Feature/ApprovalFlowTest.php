<?php

namespace Tests\Feature;

use App\Controllers\Committee;
use App\Models\SubmissionModel;
use Tests\Support\NexusTestCase;

/**
 * Approval page (app/Controllers/Approvals.php): (Secretary or Vice President) → (President or Advisor) → Published,
 * and the whole journey from a student's shared notes to the library.
 */
final class ApprovalFlowTest extends NexusTestCase
{
    /** role => [status it acts on, status after approving] */
    public const OFFICER_STAGES = [
        'Secretary'      => ['Pending Secretary', 'Pending President'],
        'Vice-President' => ['Pending Secretary', 'Pending President'],
        'President'      => ['Pending President', 'Published'],
        'Advisor'        => ['Pending President', 'Published'],
    ];

    /** The officer statuses, once each */
    private static function stageStatuses(): array
    {
        return array_values(array_unique(array_column(self::OFFICER_STAGES, 0)));
    }

    public static function officers(): array
    {
        $rows = [];
        foreach (self::OFFICER_STAGES as $role => [$from, $to]) {
            $rows[$role] = [$role, $from, $to];
        }

        return $rows;
    }

    // ---------------------------------------------------------------- page

    /** @dataProvider officers */
    public function testEachOfficerSeesOnlyFilesAtTheirStage(string $role, string $from): void
    {
        foreach (self::stageStatuses() as $status) {
            $this->createMaterial(['title' => 'File at ' . $status], $status);
        }
        $this->loginAs($role);

        $result = $this->get('approval');
        $result->assertOK();
        foreach (self::stageStatuses() as $status) {
            $status === $from ? $result->assertSee('File at ' . $status) : $result->assertDontSee('File at ' . $status);
        }
    }

    public function testAdminSeesEveryStage(): void
    {
        foreach (self::stageStatuses() as $status) {
            $this->createMaterial(['title' => 'File at ' . $status], $status);
        }
        $this->createMaterial(['title' => 'Not yet reviewed'], 'Pending Review');
        $this->loginAs('Admin');

        $result = $this->get('approval');
        foreach (self::stageStatuses() as $status) {
            $result->assertSee('File at ' . $status);
        }
        $result->assertDontSee('Not yet reviewed');
    }

    public function testRolesWithoutAStageSeeNothingToApprove(): void
    {
        $m = $this->createMaterial(['title' => 'Zebra Notes'], 'Pending Secretary');

        foreach (['Technical Committee'] as $role) {
            $this->loginAs($role);
            $body = $this->get('approval')->getBody();
            $this->assertStringNotContainsString('Zebra Notes', $body, $role);
            $this->assertStringContainsString('Approvals are done by the Secretary', $body, $role);
        }
    }

    public function testApprovalPageFilters(): void
    {
        // The "oldest file" stat ignores filters, so check the approve links of the listed cards
        $a = $this->createMaterial(['title' => 'Alpha Pdf', 'file_name' => 'a.pdf', 'file_type' => 'pdf'], 'Pending Secretary');
        $b = $this->createMaterial(['title' => 'Beta Docx', 'file_name' => 'b.docx', 'file_type' => 'docx'], 'Pending Secretary');
        $this->loginAs('Secretary');
        $card = fn (array $m) => '<h3>' . $this->db->table('materials')->where('material_id', $m['material_id'])->get()->getRow()->title . '</h3>';

        $q = $this->get('approval?q=Alpha')->getBody();
        $this->assertStringContainsString($card($a), $q);
        $this->assertStringNotContainsString($card($b), $q);

        $type = $this->get('approval?file_type=DOCX')->getBody();
        $this->assertStringContainsString($card($b), $type);
        $this->assertStringNotContainsString($card($a), $type);
    }

    // ---------------------------------------------------------------- approve / return

    /** @dataProvider officers */
    public function testOfficerApprovesToTheNextStage(string $role, string $from, string $to): void
    {
        $m    = $this->createMaterial(['title' => 'Moving File'], $from);
        $user = $this->loginAs($role);

        $result = $this->post("approval/{$m['submission_id']}/approve", ['remarks' => 'Looks good']);

        $this->assertRedirectsTo($result, 'approval');
        $this->assertFlash('success', $to === 'Published' ? 'now published in the student library' : 'is approved and sent to the');
        $this->assertSame($to, $this->submissionStatus($m['submission_id']));
        $this->assertSame(1, $this->countRows('approvals', [
            'submission_id' => $m['submission_id'], 'approver_id' => $user['user_id'],
            'role_id' => array_search($role, self::ROLES, true), 'decision' => 'Approved', 'remarks' => 'Looks good',
        ]));
    }

    /** @dataProvider officers */
    public function testOfficerReturnsWithRemarks(string $role, string $from): void
    {
        $m = $this->createMaterial([], $from);
        $this->loginAs($role);

        $this->post("approval/{$m['submission_id']}/return", ['remarks' => 'Wrong section']);

        $this->assertFlash('success', 'returned to the Technical Committee');
        $this->assertSame('Revision Required', $this->submissionStatus($m['submission_id']));
        $row = $this->db->table('submissions')->where('submission_id', $m['submission_id'])->get()->getRow();
        $this->assertSame('Wrong section', $row->rejection_reason);
        $this->assertSame(1, $this->countRows('approvals', ['decision' => 'Revision Required']));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'submission_returned']));
    }

    public function testReturnNeedsRemarks(): void
    {
        $m = $this->createMaterial([], 'Pending Secretary');
        $this->loginAs('Secretary');

        $this->post("approval/{$m['submission_id']}/return", ['remarks' => '   ']);

        $this->assertFlash('error', 'write why');
        $this->assertSame('Pending Secretary', $this->submissionStatus($m['submission_id']));
    }

    public function testRemarksTooLongAreRejected(): void
    {
        $m = $this->createMaterial([], 'Pending Secretary');
        $this->loginAs('Secretary');

        $this->post("approval/{$m['submission_id']}/approve", ['remarks' => str_repeat('x', 2001)]);
        $this->assertFlash('error', 'too long');

        $this->post("approval/{$m['submission_id']}/return", ['remarks' => str_repeat('x', 2001)]);
        $this->assertFlash('error', 'too long');

        $this->assertSame('Pending Secretary', $this->submissionStatus($m['submission_id']));
    }

    public static function wrongStages(): array
    {
        return [
            'Secretary on final stage'     => ['Secretary', 'Pending President'],
            'VP on final stage'            => ['Vice-President', 'Pending President'],
            'President on step 2'          => ['President', 'Pending Secretary'],
            'Advisor on step 2'            => ['Advisor', 'Pending Secretary'],
            'Committee on step 2'          => ['Technical Committee', 'Pending Secretary'],
            'Committee on final stage'     => ['Technical Committee', 'Pending President'],
            'anyone on old VP status'      => ['Admin', 'Pending Vice President'],
            'anyone on committee review'   => ['Admin', 'Pending Review'],
            'anyone on published'          => ['Admin', 'Published'],
            'anyone on returned'           => ['Admin', 'Revision Required'],
        ];
    }

    /** @dataProvider wrongStages */
    public function testOfficersCannotActOutsideTheirStage(string $role, string $status): void
    {
        $m = $this->createMaterial([], $status);
        $this->loginAs($role);

        $this->post("approval/{$m['submission_id']}/approve");
        $this->assertFlash('error', 'not waiting for your approval');

        $this->post("approval/{$m['submission_id']}/return", ['remarks' => 'no']);
        $this->assertSame($status, $this->submissionStatus($m['submission_id']));
        $this->assertSame(0, $this->countRows('approvals'));
    }

    public function testAdminCanApproveAtEveryStage(): void
    {
        $m     = $this->createMaterial(['title' => 'Admin Pushes'], 'Pending Secretary');
        $admin = $this->loginAs('Admin');

        foreach (['Pending President', 'Published'] as $next) {
            $this->post("approval/{$m['submission_id']}/approve");
            $this->assertSame($next, $this->submissionStatus($m['submission_id']));
            $this->actAs($admin);
        }
        $this->assertSame(2, $this->countRows('approvals', ['approver_id' => $admin['user_id']]));
    }

    public function testFileCannotBeApprovedTwice(): void
    {
        $m    = $this->createMaterial([], 'Pending Secretary');
        $user = $this->loginAs('Secretary');

        $this->post("approval/{$m['submission_id']}/approve");
        $this->actAs($user);
        $this->post("approval/{$m['submission_id']}/approve");

        $this->assertFlash('error', 'not waiting for your approval');
        $this->assertSame('Pending President', $this->submissionStatus($m['submission_id']));
        $this->assertSame(1, $this->countRows('approvals'));
    }

    public static function sharedStages(): array
    {
        return [
            'Secretary first, then VP is too late' => ['Secretary', 'Vice-President', 'Pending Secretary', 'Pending President'],
            'VP first, then Secretary is too late' => ['Vice-President', 'Secretary', 'Pending Secretary', 'Pending President'],
            'President first, then Advisor'        => ['President', 'Advisor', 'Pending President', 'Published'],
            'Advisor first, then President'        => ['Advisor', 'President', 'Pending President', 'Published'],
        ];
    }

    /**
     * Either officer of a step may approve; once one of them has, the file leaves the other's list.
     *
     * @dataProvider sharedStages
     */
    public function testOneApprovalPerStepIsEnough(string $first, string $second, string $from, string $to): void
    {
        $m = $this->createMaterial(['title' => 'Shared Step'], $from);

        $this->loginAs($second);
        $this->get('approval')->assertSee('Shared Step');

        $this->loginAs($first);
        $this->post("approval/{$m['submission_id']}/approve");
        $this->assertSame($to, $this->submissionStatus($m['submission_id']));

        $this->loginAs($second);
        $this->get('approval')->assertDontSee('Shared Step');
        $this->post("approval/{$m['submission_id']}/approve");
        $this->assertFlash('error', 'not waiting for your approval');
        $this->assertSame($to, $this->submissionStatus($m['submission_id']));
        $this->assertSame(1, $this->countRows('approvals'));
    }

    public function testModelRefusesStaleDecision(): void
    {
        // Two officers open the page; the first one approves; the second click must not move it again.
        $m     = $this->createMaterial(['title' => 'Race'], 'Pending Secretary');
        $user  = $this->createUser('Secretary');
        $model = new SubmissionModel();
        $stale = $model->findWithDetails($m['submission_id']);

        $this->assertSame('Pending President', $model->decide($stale, 'Secretary', 'Approved', '', $user['user_id']));
        $this->assertFalse($model->decide($stale, 'Vice-President', 'Approved', '', $user['user_id']));
        $this->assertSame('Pending President', $this->submissionStatus($m['submission_id']));
        $this->assertSame(1, $this->countRows('approvals'));
    }

    public function testModelRefusesARoleFromAnotherStep(): void
    {
        $m     = $this->createMaterial([], 'Pending Secretary');
        $user  = $this->createUser('Advisor');
        $model = new SubmissionModel();

        $this->assertFalse($model->decide($model->findWithDetails($m['submission_id']), 'Advisor', 'Approved', '', $user['user_id']));
        $this->assertSame('Pending Secretary', $this->submissionStatus($m['submission_id']));
    }

    public function testMissingSubmission(): void
    {
        $this->loginAs('Secretary');
        $this->post('approval/99999/approve');

        $this->assertFlash('error', 'no longer exists');
    }

    // ---------------------------------------------------------------- whole journey

    public static function approvalPaths(): array
    {
        return [
            'Secretary then President' => ['Secretary', 'President', 'Secretary', 'President'],
            'VP then Advisor'          => ['Vice-President', 'Advisor', 'Vice President', 'Advisor'],
        ];
    }

    /** @dataProvider approvalPaths */
    public function testStudentNotesTravelAllTheWayToTheLibrary(string $step2Role, string $step3Role, string $step2Stage, string $step3Stage): void
    {
        $cat  = $this->categoryId('Student Contributions');
        $year = $this->yearId('1st year');

        // 1. A signed-in student shares notes (saved the same way the share form saves them)
        $student = $this->createUser('Student');
        $id = (new SubmissionModel())->createFromContributor($student['user_id'], [
            'title' => 'Journey Notes', 'category_id' => $cat, 'year_level_id' => $year, 'subject_id' => null,
            'file_name' => 'journey.pdf', 'file_path' => $this->storedFile('pdf'), 'file_type' => 'pdf', 'file_size' => 20,
        ], '');
        $materialId = (int) $this->db->table('submissions')->where('submission_id', $id)->get()->getRow()->material_id;

        $this->get('student/search?q=Journey')->assertDontSee('Journey Notes');

        // 2. Technical Committee accepts it
        $this->loginAs('Technical Committee');
        $this->get('review')->assertSee('Journey Notes');
        $this->post("review/{$id}/accept", ['checks' => Committee::CHECKLIST]);
        $this->assertSame('Pending Secretary', $this->submissionStatus($id));

        // 3–4. One officer of each step approves it (Secretary or VP, then President or Advisor)
        foreach ([$step2Role, $step3Role] as $role) {
            $this->get('student/search?q=Journey')->assertDontSee('Journey Notes');

            $this->loginAs($role);
            $this->get('approval')->assertSee('Journey Notes');
            $this->post("approval/{$id}/approve");
        }
        $this->assertSame('Published', $this->submissionStatus($id));

        // The student (now a Contributor) sees it as published on "My submissions"
        $this->actAs(['user_id' => $student['user_id'], 'roles' => ['Contributor']] + $student);
        $this->get('student/submissions')->assertSee('Every CICS student can now see it');

        // 5. Students can now find, open and download it
        $this->withSession([]);
        $this->get('student/search?q=Journey')->assertSee('Journey Notes');
        $this->get("student/folder/{$cat}/{$year}/general")->assertSee('Journey Notes');
        $this->get("student/files/{$materialId}/view")->assertStatus(200);
        $this->get("student/files/{$materialId}/download")->assertStatus(200);

        // Every step is on record
        $this->assertSame(
            ['Technical Committee', $step2Stage, $step3Stage],
            array_column($this->db->table('approvals')->where('submission_id', $id)->orderBy('approval_id')->get()->getResultArray(), 'approval_stage')
        );
    }

    public function testReturnedFileNeverReachesTheLibrary(): void
    {
        $m = $this->createMaterial(['title' => 'Rejected Journey'], 'Pending President');
        $this->loginAs('President');
        $this->post("approval/{$m['submission_id']}/return", ['remarks' => 'Copyrighted']);

        $this->withSession([]);
        $this->get('student/search?q=Rejected')->assertDontSee('Rejected Journey');
    }

    public function testCommitteeUploadGoesStraightToTheSecretary(): void
    {
        $this->loginAs('Technical Committee');
        $this->post('my-sections/upload', [
            'title' => 'Committee Upload', 'section_id' => (string) $this->categoryId(), 'link' => 'https://example.com/c.pdf',
        ]);

        $this->loginAs('Secretary');
        $this->get('approval')->assertSee('Committee Upload');
    }
}
