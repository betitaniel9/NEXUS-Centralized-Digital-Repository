<?php

namespace App\Controllers;

use App\Models\DashboardModel;
use App\Models\MaterialModel;
use App\Models\SubmissionModel;

/** The "Repository" page of the SC side: every material and where it is. */
class Materials extends CouncilController
{
    /** Status filter on Repository. */
    public const STATUSES = [
        'active'   => 'Published',
        'review'   => 'In review',
        'returned' => 'Returned',
        'archived' => 'Archived',
    ];

    public function index(): string
    {
        $filters = $this->currentFilters();
        $filters['sort'] = $this->request->getGet('sort') ?: 'newest';
        if (! isset(self::STATUSES[$filters['status']])) {
            $filters['status'] = '';
        }

        $stats   = new DashboardModel();
        $options = (new MaterialModel())->options();

        return $this->render('materials/index', 'repository', 'Repository', 'Every material in the repository and where it is', [
            'stats'     => $stats->repositoryStats(),
            'materials' => DashboardModel::repositoryRows((new SubmissionModel())->materialsWithStatus($filters)),

            'filters'      => $filters,
            'repositories' => $options['repositories'],
            'yearLevels'   => $options['yearLevels'],
            'fileTypes'    => $stats->fileTypes(),
            'statuses'     => self::STATUSES,
        ]);
    }
}
