<?php

namespace Tests\Feature;

use App\Models\LeaderboardModel;
use Tests\Support\NexusTestCase;

/**
 * Top contributors (student/contributors): weekly / monthly points, ranking, privacy and the page.
 */
final class LeaderboardTest extends NexusTestCase
{
    private function heart(int $userId, int $materialId, ?string $at = null): void
    {
        $this->db->table('material_likes')->insert(['user_id' => $userId, 'material_id' => $materialId] + ($at ? ['created_at' => $at] : []));
    }

    private function save(int $userId, int $materialId, ?string $at = null): void
    {
        $this->db->table('material_bookmarks')->insert(['user_id' => $userId, 'material_id' => $materialId] + ($at ? ['created_at' => $at] : []));
    }

    /** @return array<int, array> user_id => board row for this week */
    private function weekBoard(): array
    {
        $model = new LeaderboardModel();
        $range = $model->range('week');

        return array_column($model->board($range['from'], $range['to']), null, 'user_id');
    }

    private function longAgo(): string
    {
        return date('Y-m-d H:i:s', strtotime('-70 days'));
    }

    public function testGuestsAreSentToSignIn(): void
    {
        $this->assertRedirectsTo($this->get('student/contributors'), 'login');
    }

    public function testPointsCountPublishedFilesSavesAndHeartsFromOthers(): void
    {
        $me   = $this->createUser('Contributor');
        $fan  = $this->createUser('Student');
        $fan2 = $this->createUser('Student');
        $a    = $this->createMaterial([], 'Published', $me['user_id']);
        $this->createMaterial([], 'Pending Secretary', $me['user_id']); // not published: no points

        $this->heart($fan['user_id'], $a['material_id']);
        $this->heart($fan2['user_id'], $a['material_id']);
        $this->save($fan['user_id'], $a['material_id']);
        // Own hearts / saves and guest hearts never count
        $this->heart($me['user_id'], $a['material_id']);
        $this->save($me['user_id'], $a['material_id']);
        $this->db->table('material_guest_likes')->insert(['guest_key' => str_repeat('a', 32), 'material_id' => $a['material_id']]);

        $row = $this->weekBoard()[$me['user_id']];
        $this->assertSame(1, $row['files']);
        $this->assertSame(2, $row['hearts']);
        $this->assertSame(1, $row['saves']);
        $this->assertSame(LeaderboardModel::POINTS_FILE + LeaderboardModel::POINTS_SAVE + 2 * LeaderboardModel::POINTS_HEART, $row['points']);
    }

    public function testCouncilUploadsArchivedFilesAndOldActivityAreLeftOut(): void
    {
        $committee = $this->createUser('Technical Committee');
        $this->createMaterial([], 'Published', $committee['user_id']);

        $archived = $this->createUser('Contributor');
        $this->createMaterial(['archived_at' => date('Y-m-d H:i:s')], 'Published', $archived['user_id']);

        $old = $this->createUser('Contributor');
        $m   = $this->createMaterial([], 'Published', $old['user_id']);
        $this->db->table('submissions')->where('submission_id', $m['submission_id'])->update(['updated_at' => $this->longAgo()]);
        $this->heart($this->createUser('Student')['user_id'], $m['material_id'], $this->longAgo());

        $board = $this->weekBoard();
        $this->assertArrayNotHasKey($committee['user_id'], $board);
        $this->assertArrayNotHasKey($archived['user_id'], $board);
        $this->assertArrayNotHasKey($old['user_id'], $board);

        // A fresh save on the old file still earns points this week (the file itself does not)
        $this->save($this->createUser('Student')['user_id'], $m['material_id']);
        $row = $this->weekBoard()[$old['user_id']];
        $this->assertSame(0, $row['files']);
        $this->assertSame(LeaderboardModel::POINTS_SAVE, $row['points']);
    }

    public function testPublishedTimeIsTheLastApproval(): void
    {
        $me      = $this->createUser('Contributor');
        $officer = $this->createUser('President');
        $m       = $this->createMaterial([], 'Published', $me['user_id']);
        $this->db->table('approvals')->insert([
            'submission_id'  => $m['submission_id'],
            'approver_id'    => $officer['user_id'],
            'role_id'        => 3,
            'approval_stage' => 'President',
            'decision'       => 'Approved',
            'reviewed_at'    => $this->longAgo(),
        ]);

        $this->assertArrayNotHasKey($me['user_id'], $this->weekBoard());
    }

    public function testEqualPointsShareARank(): void
    {
        [$a, $b, $c] = [$this->createUser('Contributor'), $this->createUser('Contributor'), $this->createUser('Contributor')];
        $this->createMaterial([], 'Published', $a['user_id']);
        $this->createMaterial([], 'Published', $a['user_id']);
        $this->createMaterial([], 'Published', $b['user_id']);
        $this->createMaterial([], 'Published', $c['user_id']);

        $board = $this->weekBoard();
        $this->assertSame(1, $board[$a['user_id']]['rank']);
        $this->assertSame(2, $board[$b['user_id']]['rank']);
        $this->assertSame(2, $board[$c['user_id']]['rank']);
    }

    public function testRangesStartOnMondayAndTheFirstOfTheMonth(): void
    {
        $model = new LeaderboardModel();
        $week  = $model->range('week');
        $month = $model->range('month');

        $this->assertSame('1', date('N', strtotime($week['from'])));
        $this->assertSame(7 * 86400, strtotime($week['to']) - strtotime($week['from']));
        $this->assertSame($week['from'], $week['prevTo']);
        $this->assertStringEndsWith('-01 00:00:00', $month['from']);
        $this->assertStringEndsWith('-01 00:00:00', $month['to']);
        $this->assertStringEndsWith('-01 00:00:00', $month['prevFrom']);
    }

    public function testPageShowsPodiumRankingAndOnlyAShortName(): void
    {
        $star = $this->createUser('Contributor', ['first_name' => 'Maria', 'Last_name' => 'Santos']);
        $this->createMaterial(['title' => 'Calculus Reviewer'], 'Published', $star['user_id']);
        $fan = $this->createUser('Student');
        $this->createMaterial([], 'Published', $star['user_id']);
        $this->heart($fan['user_id'], $this->db->table('materials')->where('title', 'Calculus Reviewer')->get()->getRow()->material_id);

        $this->actAs($fan);
        $page = $this->get('student/contributors');
        $page->assertOK();
        $body = (string) $page->getBody();
        $this->assertStringContainsString('Top contributors', $body);
        $this->assertStringContainsString('Maria S.', $body);
        $this->assertStringNotContainsString('Santos', $body);
        $this->assertStringNotContainsString($star['email'], $body);
        $this->assertStringContainsString('Calculus Reviewer', $body); // most loved files
        $this->assertStringContainsString('not on the board this week', $body);
    }

    public function testContributorSeesTheirOwnStanding(): void
    {
        $leader = $this->createUser('Contributor');
        $this->createMaterial([], 'Published', $leader['user_id']);
        $this->createMaterial([], 'Published', $leader['user_id']);
        $me = $this->createUser('Contributor');
        $this->createMaterial([], 'Published', $me['user_id']);

        $this->actAs($me);
        $body = (string) $this->get('student/contributors')->getBody();
        $this->assertStringContainsString('#2</strong> of 2 contributors', $body);
        $this->assertStringContainsString('11 points more to move up a place', $body);
        $this->assertMatchesRegularExpression('/<tr class="is-me">/', $body);
    }

    public function testMonthTabAndUnknownPeriodFallsBackToWeek(): void
    {
        $this->loginAs('Student');
        $month = $this->get('student/contributors?period=month');
        $month->assertOK();
        $this->assertStringContainsString('aria-current="page">This month', (string) $month->getBody());

        $odd = $this->get('student/contributors?period=year');
        $odd->assertOK();
        $body = (string) $odd->getBody();
        $this->assertStringContainsString('aria-current="page">This week', $body);
        $this->assertStringContainsString('No one is on the board this week', $body);
    }

    public function testSidebarLinksToTheBoard(): void
    {
        $this->loginAs('Student');
        $body = (string) $this->get('student/saved')->getBody();
        $this->assertStringContainsString('href="' . base_url('student/contributors') . '"', $body);
    }
}
