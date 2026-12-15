<?php

namespace App\Controllers;

use App\Libraries\Leaderboard;

/**
 * Top contributors for the Student Council: the same weekly / monthly board students see,
 * with full names and email addresses. Every council role can open it (sidebar → Community).
 */
class Contributors extends CouncilController
{
    public function index(): string
    {
        $board = Leaderboard::build(
            (string) $this->request->getGet('period'),
            null, // council members aren't ranked here: no "your standing" card
            true,
            base_url('council/files/{id}/preview')
        );

        return $this->render('contributors/index', 'contributors', 'Top contributors', 'Students whose shared notes helped the most this week and this month', [
            'board' => $board + ['tabUrl' => base_url('contributors'), 'canShare' => false],
        ]);
    }
}
