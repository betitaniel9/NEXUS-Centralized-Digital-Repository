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
        $this->assertSame(['Secretary'], array_keys(SubmissionModel::stagesFor(['Secretary'])));
        $this->assertSame(['Vice-President'], array_keys(SubmissionModel::stagesFor(['Vice-President'])));
        $this->assertSame(['President'], array_keys(SubmissionModel::stagesFor(['President'])));
    }

    public function testAdminMayActOnEveryStage(): void
    {
        $this->assertSame(['Secretary', 'Vice-President', 'President'], array_keys(SubmissionModel::stagesFor(['Admin'])));
    }

    public function testRolesWithoutAnApprovalStage(): void
    {
        foreach (['Technical Committee', 'Repository Manager', 'Student'] as $role) {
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

        $this->assertSame(['Pending Secretary', 'Pending Vice President', 'Pending President', 'Published'], $path);
    }

    public function testStageForStatusOutsideTheChain(): void
    {
        foreach (['Pending Review', 'Published', 'Revision Required', 'Approved', 'nonsense'] as $status) {
            $this->assertNull(SubmissionModel::stageForStatus($status), $status);
        }
        $this->assertSame('Vice-President', SubmissionModel::stageForStatus('Pending Vice President')['role']);
    }
}
