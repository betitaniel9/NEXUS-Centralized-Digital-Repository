<?php

namespace App\Controllers;

use App\Libraries\FileDetails;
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

        $rows    = (new SubmissionModel())->materialsWithStatus($filters);
        $details = FileDetails::forMaterials(array_column($rows, 'material_id'));

        // "View" side panel: who shared it, the file's facts, the review so far
        $materials = array_map(static function (array $m, array $r) use ($details) {
            $isLink = $m['fileType'] === 'link';

            return $m + ['details' => ($details[$m['id']] ?? ['person' => null, 'description' => '', 'note' => '', 'history' => []]) + [
                'facts' => [
                    ['Title', $r['title']],
                    ['Section', $m['repository']],
                    ['Year level', $m['yearLevel']],
                    ['Subject', $r['subject_name'] ?? 'General'],
                    ['Type', $isLink ? 'Link' : strtoupper($m['fileType'] ?: 'File')],
                    ['Size', $isLink ? '' : format_bytes((int) $r['file_size'])],
                    ['Status', review_pill($m['status'])['label']],
                ],
            ]];
        }, DashboardModel::repositoryRows($rows), $rows);

        return $this->render('materials/index', 'repository', 'Repository', 'Every material in the repository and where it is', [
            'stats'     => $stats->repositoryStats(),
            'materials' => $materials,

            'filters'      => $filters,
            'repositories' => $options['repositories'],
            'yearLevels'   => $options['yearLevels'],
            'fileTypes'    => $stats->fileTypes(),
            'statuses'     => self::STATUSES,
        ]);
    }
}
