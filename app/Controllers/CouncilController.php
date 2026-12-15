<?php

namespace App\Controllers;

/**
 * Shared base for the Student Council (SC) pages: Dashboard, Submissions, Approval, Repository.
 * Routes using these controllers are protected by the 'auth:council' filter.
 */
abstract class CouncilController extends BaseController
{
    protected $helpers = ['council'];

    /** Filter values from the query string (?q=&repository=&year_level=&file_type=&sort=). */
    protected function currentFilters(): array
    {
        return [
            'q'          => trim((string) $this->request->getGet('q')),
            'repository' => (string) $this->request->getGet('repository'),
            'year_level' => (string) $this->request->getGet('year_level'),
            'file_type'  => (string) $this->request->getGet('file_type'),
            'status'     => (string) $this->request->getGet('status'),
            'sort'       => (string) ($this->request->getGet('sort') ?: 'oldest'),
        ];
    }

    /**
     * Renders an SC page inside layouts/council_layout.
     *
     * @param string $active    Sidebar item to highlight: dashboard | submissions | approval | repository
     * @param string $pageTitle Big title in the banner
     * @param string $pageDesc  Line under the title
     */
    protected function render(string $view, string $active, string $pageTitle, string $pageDesc, array $data = []): string
    {
        $roles = session()->get('roles') ?? [];

        return view($view, $data + [
            // Sidebar: number badges (work waiting for this user) and their step in the approval flow
            'navCounts' => $this->navCounts($roles),
            'flowStep'  => self::flowStep($roles),
            'active'    => $active,
            'pageTitle' => $pageTitle,
            'pageDesc'  => $pageDesc,
            'roleName'  => session()->get('council_role') ?? 'Student Council',
            'firstName' => session()->get('first_name'),
            // The Adviser (user manager) gets the "Users" page in the sidebar
            'canManageUsers' => \App\Models\UserModel::canManageUsers(session()->get('roles') ?? []),
            // Committee sidebar footer, e.g. '1st semester · AY 2026–2027' (worked out from the date)
            'workspaceTerm' => \App\Libraries\SemesterReview::term()['label'],
        ]);
    }

    /**
     * Where this user works in the flow: Committee review → Secretary / VP → President / Adviser → Published.
     * 'review' | 'officer' | 'final' | 'all' (Admin may act at any step) | null
     *
     * @param list<string> $roles
     */
    public static function flowStep(array $roles): ?string
    {
        return match (true) {
            in_array('Admin', $roles, true)                                   => 'all',
            in_array('Technical Committee', $roles, true)                     => 'review',
            array_intersect(['Secretary', 'Vice-President'], $roles) !== []   => 'officer',
            array_intersect(['President', 'Adviser'], $roles) !== []          => 'final',
            default                                                           => null,
        };
    }

    /**
     * Sidebar badges: files waiting for this user (Review queue for the Committee, Approval for the officers).
     *
     * @param list<string> $roles
     * @return array<string, int> nav key => count
     */
    protected function navCounts(array $roles): array
    {
        $counts = [];

        try {
            $model = new \App\Models\SubmissionModel();

            if (session()->get('council_role') === 'Technical Committee') {
                $counts['review'] = count($model->reviewQueue());
            } elseif (($stages = array_keys(\App\Models\SubmissionModel::stagesFor($roles))) !== []) {
                $counts['approval'] = count($model->waitingAt($stages));
            }
        } catch (\Throwable $e) {
            log_message('error', 'Sidebar counts: ' . $e->getMessage()); // the badges are a nicety; never break the page for them
        }

        try {
            // Open reports on library files (every council role sees them)
            $counts['reports'] = (new \App\Models\ReportModel())->openCount();
        } catch (\Throwable $e) {
            log_message('error', 'Sidebar report count (has material_reports.sql been run?): ' . $e->getMessage());
        }

        return $counts;
    }
}
