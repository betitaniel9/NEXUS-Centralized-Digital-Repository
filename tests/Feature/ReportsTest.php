<?php

namespace Tests\Feature;

use App\Models\ReportModel;
use Tests\Support\NexusTestCase;

/**
 * Reports: students flag a published file (student/files/{id}/report);
 * every council role sees them on /reports and resolves, dismisses or reopens them.
 */
final class ReportsTest extends NexusTestCase
{
    private function report(int $materialId, array $fields = []): \CodeIgniter\Test\TestResponse
    {
        return $this->post("student/files/{$materialId}/report", $fields + ['reason' => 'broken', 'details' => 'Page 2 is blank']);
    }

    private function reports(): array
    {
        return $this->db->table('material_reports')->get()->getResultArray();
    }

    private function addReport(int $materialId, int $userId, string $status = 'open'): int
    {
        $this->db->table('material_reports')->insert([
            'material_id' => $materialId, 'user_id' => $userId, 'reason' => 'wrong_info',
            'details' => 'Belongs in 2nd year', 'status' => $status,
        ]);

        return (int) $this->db->insertID();
    }

    // ---------------------------------------------------------------- students

    public function testGuestsAreSentToSignIn(): void
    {
        $m = $this->createMaterial();

        $this->assertRedirectsTo($this->report($m['material_id']), 'login');
        $this->assertSame([], $this->reports());
    }

    public function testStudentReportsAPublishedFile(): void
    {
        $student = $this->createUser('Student');
        $m       = $this->createMaterial();

        $result = $this->actAs($student)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->report($m['material_id']);
        $result->assertOK();
        $this->assertArrayHasKey('message', json_decode($result->getJSON(), true));

        $rows = $this->reports();
        $this->assertCount(1, $rows);
        $this->assertSame('broken', $rows[0]['reason']);
        $this->assertSame('Page 2 is blank', $rows[0]['details']);
        $this->assertSame('open', $rows[0]['status']);
        $this->assertSame((int) $student['user_id'], (int) $rows[0]['user_id']);
        $this->seeInDatabase('activity_logs', ['action' => 'material_reported', 'user_id' => $student['user_id']]);
    }

    public function testUnpublishedFilesCannotBeReported(): void
    {
        $student = $this->createUser('Student');
        $m       = $this->createMaterial([], 'Pending Secretary');

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->actAs($student)->report($m['material_id']);
    }

    public function testReasonMustBeKnownAndOtherNeedsDetails(): void
    {
        $student = $this->createUser('Student');
        $m       = $this->createMaterial();
        $ajax    = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->actAs($student)->withHeaders($ajax)->report($m['material_id'], ['reason' => 'nonsense'])->assertStatus(422);
        $this->actAs($student)->withHeaders($ajax)->report($m['material_id'], ['reason' => 'other', 'details' => '  '])->assertStatus(422);
        $this->assertSame([], $this->reports());

        $this->actAs($student)->withHeaders($ajax)->report($m['material_id'], ['reason' => 'other', 'details' => 'Wrong teacher'])->assertOK();
        $this->assertCount(1, $this->reports());
    }

    public function testOneOpenReportPerStudentPerFile(): void
    {
        $student = $this->createUser('Student');
        $m       = $this->createMaterial();

        $this->actAs($student)->report($m['material_id']);
        $this->actAs($student)->report($m['material_id'], ['reason' => 'copyright']);

        $this->assertCount(1, $this->reports());
    }

    public function testReportsAreRateLimited(): void
    {
        $student = $this->createUser('Student');

        for ($i = 0; $i < ReportModel::PER_HOUR + 1; $i++) {
            $this->actAs($student)->report($this->createMaterial()['material_id']);
        }

        $this->assertCount(ReportModel::PER_HOUR, $this->reports());
    }

    public function testFlagButtonShowsOnTheLibraryForSignedInStudents(): void
    {
        $m = $this->createMaterial(['title' => 'Flag me']);

        $body = $this->actAs($this->createUser('Student'))->get('student/search?q=Flag')->getBody();
        $this->assertStringContainsString('data-report-url="' . base_url("student/files/{$m['material_id']}/report") . '"', $body);
        $this->assertStringContainsString('id="libReport"', $body);
    }

    // ---------------------------------------------------------------- council

    public function testStudentsCannotOpenTheReportsPage(): void
    {
        $this->loginAs('Student');

        $result = $this->get('reports');
        $this->assertTrue($result->isRedirect());
    }

    /** @return list<array{0: string}> */
    public static function councilRoles(): array
    {
        return [['Adviser'], ['President'], ['Vice-President'], ['Secretary'], ['Technical Committee']];
    }

    /** @dataProvider councilRoles */
    public function testEveryCouncilRoleSeesOpenReports(string $role): void
    {
        $reporter = $this->createUser('Student', ['first_name' => 'Rina', 'Last_name' => 'Cruz']);
        $m        = $this->createMaterial(['title' => 'Broken reviewer']);
        $this->addReport($m['material_id'], $reporter['user_id']);

        $this->loginAs($role);
        $result = $this->get('reports');
        $result->assertOK();

        $body = $result->getBody();
        $this->assertStringContainsString('Broken reviewer', $body);
        $this->assertStringContainsString('Rina Cruz', $body);
        $this->assertStringContainsString('Belongs in 2nd year', $body);
        $this->assertStringContainsString(base_url('reports'), $body); // sidebar link
        $this->assertStringContainsString('sc-nav-badge', $body);      // 1 open report
    }

    public function testResolveDismissAndReopen(): void
    {
        $m  = $this->createMaterial();
        $id = $this->addReport($m['material_id'], $this->createUser('Student')['user_id']);
        $adviser = $this->loginAs('Adviser');

        // Dismissing needs a reason
        $this->post("reports/{$id}/dismiss", ['note' => ''])->assertRedirect();
        $this->seeInDatabase('material_reports', ['report_id' => $id, 'status' => 'open']);

        $this->post("reports/{$id}/resolve", ['note' => 'Replaced the file'])->assertRedirect();
        $this->seeInDatabase('material_reports', [
            'report_id' => $id, 'status' => 'resolved', 'handled_by' => $adviser['user_id'], 'handled_note' => 'Replaced the file',
        ]);
        $this->seeInDatabase('activity_logs', ['action' => 'report_resolved', 'entity_id' => $id]);

        // Already handled: can't be dismissed on top
        $this->post("reports/{$id}/dismiss", ['note' => 'x']);
        $this->seeInDatabase('material_reports', ['report_id' => $id, 'status' => 'resolved']);

        $this->post("reports/{$id}/reopen")->assertRedirect();
        $this->seeInDatabase('material_reports', ['report_id' => $id, 'status' => 'open', 'handled_by' => null]);

        $this->post("reports/{$id}/dismiss", ['note' => 'Opens fine'])->assertRedirect();
        $this->seeInDatabase('material_reports', ['report_id' => $id, 'status' => 'dismissed', 'handled_note' => 'Opens fine']);
    }

    public function testTabsFilterByStatus(): void
    {
        $student = $this->createUser('Student');
        $open    = $this->createMaterial(['title' => 'Still open file']);
        $done    = $this->createMaterial(['title' => 'Already fixed file']);
        $this->addReport($open['material_id'], $student['user_id']);
        $this->addReport($done['material_id'], $student['user_id'], 'resolved');

        $this->loginAs('Secretary');

        $body = $this->get('reports')->getBody();
        $this->assertStringContainsString('Still open file', $body);
        $this->assertStringNotContainsString('Already fixed file', $body);

        $body = $this->get('reports?status=resolved')->getBody();
        $this->assertStringContainsString('Already fixed file', $body);
        $this->assertStringNotContainsString('Still open file', $body);

        $body = $this->get('reports?status=all')->getBody();
        $this->assertStringContainsString('Already fixed file', $body);
        $this->assertStringContainsString('Still open file', $body);
    }
}
