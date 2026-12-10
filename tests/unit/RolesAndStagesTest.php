<?php

namespace Tests\Unit;

use App\Models\SubmissionModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Role rules (who is Student Council, where they land) and the approval stage map.
 */
final class RolesAndStagesTest extends CIUnitTestCase
{
    public static function councilRoles(): array
    {
        return array_map(static fn ($r) => [$r], UserModel::COUNCIL_ROLES);
    }

    /** @dataProvider councilRoles */
    public function testEveryCouncilRoleIsCouncilAndLandsOnDashboard(string $role): void
    {
        $this->assertTrue(UserModel::isCouncil([$role]));
        $this->assertSame('dashboard', UserModel::homeFor([$role]));
        $this->assertSame($role, UserModel::primaryCouncilRole([$role]));
    }

    public function testStudentIsNotCouncilAndLandsOnLibrary(): void
    {
        $this->assertFalse(UserModel::isCouncil(['Student']));
        $this->assertFalse(UserModel::isCouncil([]));
        $this->assertSame('student', UserModel::homeFor(['Student']));
        $this->assertNull(UserModel::primaryCouncilRole(['Student']));
    }

    public function testPrimaryCouncilRoleIsTheHighestOne(): void
    {
        $this->assertSame('President', UserModel::primaryCouncilRole(['Student', 'Technical Committee', 'President']));
        $this->assertSame('Admin', UserModel::primaryCouncilRole(['Secretary', 'Admin']));
    }

    public function testStagesForEachOfficer(): void
    {
        // Secretary and Vice President share step 2; President and Advisor share step 3
        $this->assertSame(['Pending Secretary'], array_keys(SubmissionModel::stagesFor(['Secretary'])));
        $this->assertSame(['Pending Secretary'], array_keys(SubmissionModel::stagesFor(['Vice-President'])));
        $this->assertSame(['Pending President'], array_keys(SubmissionModel::stagesFor(['President'])));
        $this->assertSame(['Pending President'], array_keys(SubmissionModel::stagesFor(['Advisor'])));
    }

    public function testAdminMayActOnEveryStage(): void
    {
        $this->assertSame(['Pending Secretary', 'Pending President'], array_keys(SubmissionModel::stagesFor(['Admin'])));
    }

    public function testActingRole(): void
    {
        $step2 = SubmissionModel::stageForStatus('Pending Secretary');
        $step3 = SubmissionModel::stageForStatus('Pending President');

        $this->assertSame('Vice-President', SubmissionModel::actingRole($step2, ['Student', 'Vice-President']));
        $this->assertSame('Advisor', SubmissionModel::actingRole($step3, ['Advisor']));
        $this->assertSame('Secretary', SubmissionModel::actingRole($step2, ['Admin']));
        $this->assertSame('President', SubmissionModel::actingRole($step3, ['Admin']));
        $this->assertNull(SubmissionModel::actingRole($step3, ['Secretary']));
    }

    public function testRolesWithoutAnApprovalStage(): void
    {
        foreach (['Technical Committee', 'Student'] as $role) {
            $this->assertSame([], SubmissionModel::stagesFor([$role]), $role);
        }
    }

    public function testStageChainEndsInPublished(): void
    {
        $status = 'Pending Secretary';
        $path   = [$status];
        while (($stage = SubmissionModel::stageForStatus($status)) !== null) {
            $status = $stage['next'];
            $path[] = $status;
        }

        $this->assertSame(['Pending Secretary', 'Pending President', 'Published'], $path);
    }

    public function testStageForStatusOutsideTheChain(): void
    {
        // 'Pending Vice President' belongs to the old 4-step flow and is no longer a stage
        foreach (['Pending Review', 'Pending Vice President', 'Published', 'Revision Required', 'Approved', 'nonsense'] as $status) {
            $this->assertNull(SubmissionModel::stageForStatus($status), $status);
        }
        $this->assertSame('Pending President', SubmissionModel::stageForStatus('Pending President')['status']);
    }
}
