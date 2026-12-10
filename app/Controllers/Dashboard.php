<?php

namespace App\Controllers;

use App\Libraries\SemesterReview;
use App\Models\DashboardModel;
use App\Models\SubmissionModel;

class Dashboard extends CouncilController
{
    /** Badge-flip loading screen shown right after an SC member signs in. */
    public function loading(): string
    {
        // Keep the "Login successful" message for the dashboard that loads next.
        // (One key at a time: keepFlashdata([...]) does nothing if any key in the list is missing.)
        foreach (['success', 'error'] as $key) {
            if (session()->getFlashdata($key) !== null) {
                session()->keepFlashdata($key);
            }
        }

        return view('dashboard/loading');
    }

    public function index(): string
    {
        if (session()->get('council_role') === 'Technical Committee') {
            return $this->committee();
        }

        $stats = new DashboardModel();

        return $this->render('dashboard/index', 'dashboard', 'Dashboard', 'Overview of submissions and repository sections', [
            'stats'      => $stats->councilStats(),
            'monthly'    => $stats->monthly(),
            'pipeline'   => $stats->pipeline(),
            'topics'     => $stats->topics(),
            'yearLevels' => $stats->yearLevels(),
            'review'     => $stats->committeeResults(),
            'waiting'    => $stats->waitingTooLong(),
            'activity'   => $stats->councilActivity(),
        ]);
    }

    /** Technical Committee dashboard: review queue + sections (every section; there is no assignment table). */
    private function committee(): string
    {
        $stats    = new DashboardModel();
        $queue    = (new SubmissionModel())->reviewQueue();
        $week     = (new SubmissionModel())->reviewerWeek((int) session()->get('user_id'));
        $sections = (new SemesterReview())->sections();
        $totals   = SemesterReview::totals($sections);
        $files    = $stats->materialCounts();
        $returns  = $stats->returnReasons(Committee::RETURN_REASONS);

        $late = DashboardModel::LATE_AFTER_DAYS;
        $days = static fn (array $r) => max(0, (int) $r['submitted_days']);
        $aged = static fn (int $min, int $max) => count(array_filter($queue, static fn ($r) => $days($r) >= $min && $days($r) <= $max));

        $oldest = array_filter($queue, static fn ($r) => $days($r) > $late);
        usort($oldest, static fn ($a, $b) => $days($b) <=> $days($a));
        $left   = static fn (array $tasks) => count(array_filter($tasks, static fn ($t) => ! $t['done']));

        return $this->render('committee/dashboard', 'dashboard', 'Dashboard', 'Overview of your review queue and assigned repository sections', [
            'weekLabel' => week_range_label(),
            'stats'     => [
                'toReview'        => count($queue),
                'overdue'         => count($oldest),
                'acceptedWeek'    => $week['accepted'],
                'returnedWeek'    => $week['returned'],
                'avgReviewDays'   => $stats->avgReviewDays(),
                'filesInSections' => $files['files'],
                'activeFiles'     => $files['active'],
                'brokenLinks'     => $totals['brokenLeft'],
                'brokenSections'  => $totals['brokenSections'],
                'oldMaterials'    => $totals['oldLeft'],
                'sectionsDone'    => $totals['reviewed'],
                'sectionsTotal'   => $totals['sections'],
                'tasksDone'       => $totals['tasksDone'],
                'tasksTotal'      => $totals['tasksTotal'],
            ],

            'weekly' => $stats->weeklyReviews(),

            'queueAge' => [
                ['label' => 'Today',            'count' => $aged(0, 0)],
                ['label' => '1 to 2 days',      'count' => $aged(1, 2)],
                ['label' => '3 to 5 days',      'count' => $aged(3, $late)],
                ['label' => 'More than 5 days', 'count' => count($oldest), 'late' => true],
            ],

            'sections' => array_map(static fn ($s) => [
                'name'   => $s['name'],
                'files'  => $s['files'],
                'broken' => $left($s['brokenLinks']),
                'old'    => $left($s['oldMaterials']),
                'state'  => $s['state'],
            ], $sections),

            'returnReasons' => $returns['reasons'],
            'returnedCount' => $returns['total'],

            'oldest' => array_map(static fn ($r) => [
                'title'     => $r['title'],
                'section'   => $r['category_name'],
                'yearLevel' => $r['year_level_name'] ?? 'All years',
                'days'      => $days($r),
            ], array_slice($oldest, 0, 5)),

            'activity' => array_map(static fn ($a) => [
                'title' => $a['text'],
                'note'  => $a['actor'],
                'time'  => $a['time'],
            ], $stats->recentActivity(6, [
                'material_submitted', 'material_uploaded', 'submission_approved', 'submission_returned',
                'material_updated', 'material_file_replaced', 'material_deleted', 'material_link_fixed',
                'material_archived', 'section_reviewed', 'folder_added',
            ])),
        ]);
    }
}
