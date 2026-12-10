<?php

namespace Tests\Feature;

use Tests\Support\NexusTestCase;

/**
 * The council Dashboard, Submissions and Repository pages show what is in the database.
 */
final class CouncilPagesTest extends NexusTestCase
{
    private function roleId(string $name): int
    {
        return (int) $this->db->table('roles')->where('role_name', $name)->get()->getRow()->role_id;
    }

    private function decide(int $submissionId, int $approverId, string $stage, string $decision = 'Approved', ?string $remarks = null): void
    {
        $role = ['Technical Committee' => 'Technical Committee', 'Secretary' => 'Secretary', 'Vice President' => 'Vice-President',
                 'President' => 'President', 'Advisor' => 'Advisor'][$stage];
        $this->db->table('approvals')->insert([
            'submission_id' => $submissionId, 'approver_id' => $approverId, 'role_id' => $this->roleId($role),
            'approval_stage' => $stage, 'decision' => $decision, 'remarks' => $remarks, 'reviewed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Value shown on the stat card with this label. */
    private function statValue(string $body, string $label): string
    {
        $this->assertMatchesRegularExpression('/' . preg_quote($label, '/') . '<\/h2>.*?class="stat-value">\s*([^<\s]+)/s', $body);
        preg_match('/' . preg_quote($label, '/') . '<\/h2>.*?class="stat-value">\s*([^<\s]+)/s', $body, $m);

        return $m[1];
    }

    // ---------------------------------------------------------------- Dashboard

    public function testDashboardCountsComeFromTheDatabase(): void
    {
        $student = $this->createUser('Contributor', ['first_name' => 'Ana']);
        $this->createMaterial([], 'Published');
        $this->createMaterial([], 'Published');
        $this->createMaterial([], 'Pending Review', $student['user_id']);
        $this->createMaterial([], 'Pending Secretary');
        $this->createMaterial([], 'Pending President');

        $this->loginAs('President');
        $body = $this->get('dashboard')->getBody();

        $this->assertSame('2', $this->statValue($body, 'Published Materials'));
        $this->assertSame('1', $this->statValue($body, 'New Submissions'));
        $this->assertSame('2', $this->statValue($body, 'Pending Approval'));
        $this->assertSame('1', $this->statValue($body, 'Student Contributors'));
        $this->assertStringNotContainsString('No submissions yet.', $body);
        $this->assertStringContainsString('Academic Reviewers', $body); // Material by topic
    }

    public function testArchivedMaterialsAreNotCountedAsPublished(): void
    {
        $m = $this->createMaterial([], 'Published');
        $this->db->table('materials')->where('material_id', $m['material_id'])->update(['archived_at' => date('Y-m-d H:i:s')]);

        $this->loginAs('President');
        $this->assertSame('0', $this->statValue($this->get('dashboard')->getBody(), 'Published Materials'));
    }

    public function testDashboardShowsCommitteeResultsAndActivity(): void
    {
        $member  = $this->createUser('Technical Committee');
        $student = $this->createUser('Contributor');
        $a = $this->createMaterial(['title' => 'Good Notes'], 'Pending Secretary', $student['user_id']);
        $b = $this->createMaterial(['title' => 'Blurry Notes'], 'Revision Required', $student['user_id']);
        $this->decide($a['submission_id'], $member['user_id'], 'Technical Committee');
        $this->decide($b['submission_id'], $member['user_id'], 'Technical Committee', 'Revision Required', 'Hard to read: retake the photos');
        $this->db->table('activity_logs')->insert(['user_id' => $member['user_id'], 'action' => 'submission_returned', 'description' => 'Technical Committee returned "Blurry Notes"']);

        $this->loginAs('Secretary');
        $body = $this->get('dashboard')->getBody();

        $this->assertStringContainsString('1 accepted (50%)', $body);
        $this->assertStringContainsString('1 returned (50%)', $body);
        $this->assertStringContainsString('Hard to read: retake the photos', $body);
        $this->assertStringContainsString('Technical Committee returned "Blurry Notes"', $body);
        $this->assertStringContainsString('act-returned', $body);
    }

    public function testWaitingTooLongListsStuckFiles(): void
    {
        $m = $this->createMaterial(['title' => 'Stuck File'], 'Pending President');
        $this->db->query('UPDATE submissions SET updated_at = NOW() - INTERVAL 9 DAY WHERE submission_id = ?', [$m['submission_id']]);
        $this->createMaterial(['title' => 'Fresh File'], 'Pending President');

        $this->loginAs('Advisor');
        $body = $this->get('dashboard')->getBody();

        $this->assertStringContainsString('Stuck File', $body);
        $this->assertStringNotContainsString('Nothing has been waiting more than 5 days', $body);
        $this->assertStringNotContainsString('Fresh File', $body);
    }

    public function testEmptyDashboardStillLoads(): void
    {
        $this->loginAs('President');
        $result = $this->get('dashboard');
        $result->assertOK();
        $result->assertSee('No submissions yet.');
    }

    // ---------------------------------------------------------------- Submissions

    public function testSubmissionsListEverySubmissionWithTracking(): void
    {
        $member  = $this->createUser('Technical Committee', ['first_name' => 'Carlo', 'Last_name' => 'Cruz']);
        $student = $this->createUser('Contributor', ['first_name' => 'Ana', 'Last_name' => 'Reyes']);
        $m = $this->createMaterial(['title' => 'Linked Lists'], 'Pending Secretary', $student['user_id']);
        $this->decide($m['submission_id'], $member['user_id'], 'Technical Committee');
        $this->createMaterial(['title' => 'Returned One'], 'Revision Required', $student['user_id']);

        $this->loginAs('Secretary');
        $body = $this->get('submissions')->getBody();

        $this->assertStringContainsString('Linked Lists', $body);
        $this->assertStringContainsString('Ana Reyes', $body);
        $this->assertStringContainsString('Returned One', $body);
        $this->assertStringNotContainsString('No submissions yet.', $body);

        // Tracking data for the detail panel (JSON escaped for the page)
        preg_match('/<script type="application\/json" id="subData">(.*?)<\/script>/s', $body, $json);
        $details  = json_decode($json[1], true);
        $tracking = array_column($details[array_search('Linked Lists', array_column($details, 'title'), true)]['tracking'], null, 'step');
        $this->assertSame('done', $tracking['Committee review']['state']);
        $this->assertStringContainsString('Carlo Cruz', $tracking['Committee review']['note']);
        $this->assertSame('current', $tracking['Secretary / VP']['state']);
        $this->assertSame('todo', $tracking['Published']['state']);
    }

    public function testTabsCountEachGroup(): void
    {
        $this->createMaterial([], 'Pending Review');
        $this->createMaterial([], 'Published');
        $this->createMaterial([], 'Published');

        $this->loginAs('President');
        $body = $this->get('submissions')->getBody();

        $this->assertMatchesRegularExpression('/data-filter="published"[^>]*>\s*Published <span class="tab-count">2</', $body);
        $this->assertMatchesRegularExpression('/data-filter="review"[^>]*>\s*In review <span class="tab-count">1</', $body);
    }

    // ---------------------------------------------------------------- Repository

    public function testRepositoryListsMaterialsWithStats(): void
    {
        $this->createMaterial(['title' => 'Repo One', 'file_size' => 1024], 'Published');
        $this->createMaterial(['title' => 'Repo Two', 'file_size' => 1024], 'Pending Review');
        $this->createMaterial(['title' => 'Repo Old', 'file_size' => 0, 'created_at' => date('Y-m-d H:i:s', strtotime('-2 years'))], 'Published');

        $this->loginAs('Vice-President');
        $body = $this->get('repository')->getBody();

        $this->assertSame('3', $this->statValue($body, 'All Files'));
        $this->assertSame('2', $this->statValue($body, 'Published'));
        $this->assertSame('2.0', $this->statValue($body, 'Storage Used'));
        $this->assertSame('1', $this->statValue($body, 'Old Materials'));
        $this->assertStringContainsString('Repo One', $body);
        $this->assertStringContainsString('Repo Two', $body);
        $this->assertStringNotContainsString('data-edit=', $body); // the old dead "Edit" button
    }

    public function testRepositoryFilters(): void
    {
        $this->createMaterial(['title' => 'Alpha Notes'], 'Published');
        $this->createMaterial(['title' => 'Beta Notes'], 'Pending Review');
        $archived = $this->createMaterial(['title' => 'Gamma Notes'], 'Published');
        $this->db->table('materials')->where('material_id', $archived['material_id'])->update(['archived_at' => date('Y-m-d H:i:s')]);

        $this->loginAs('President');

        $body = $this->get('repository?q=Alpha')->getBody();
        $this->assertStringContainsString('Alpha Notes', $body);
        $this->assertStringNotContainsString('Beta Notes', $body);

        $body = $this->get('repository?status=review')->getBody();
        $this->assertStringContainsString('Beta Notes', $body);
        $this->assertStringNotContainsString('Alpha Notes', $body);

        $body = $this->get('repository?status=archived')->getBody();
        $this->assertStringContainsString('Gamma Notes', $body);
        $this->assertStringNotContainsString('Alpha Notes', $body);
    }

    public function testCommitteeSidebarShowsTheSemester(): void
    {
        $this->loginAs('Technical Committee');
        $this->get('dashboard')->assertSee(\App\Libraries\SemesterReview::term()['label']);
    }
}
