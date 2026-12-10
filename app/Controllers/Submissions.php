<?php

namespace App\Controllers;

use App\Models\DashboardModel;

/** Every submission (students' and the committee's), where it is now, and its tracking steps. */
class Submissions extends CouncilController
{
    public function index(): string
    {
        return $this->render('submissions/index', 'submissions', 'Submissions', 'Every material submitted and where it is now', [
            'submissions' => (new DashboardModel())->submissions(),
        ]);
    }
}
