<?php

namespace App\Controllers;

use App\Libraries\FileDetails;
use App\Libraries\MaterialFiles;
use App\Models\MaterialModel;
use App\Models\SubmissionModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Approval page: (Secretary or Vice President) → (President or Adviser).
 * Each officer sees the files waiting at their stage and approves or returns them; one approval per stage is enough.
 * The President's or Adviser's approval publishes the file to the student library. Admin may act at any stage.
 */
class Approvals extends CouncilController
{
    public function index(): string
    {
        $roles   = session()->get('roles') ?? [];
        $stages  = SubmissionModel::stagesFor($roles);
        $model   = new SubmissionModel();
        $filters = $this->currentFilters();
        $userId  = (int) session()->get('user_id');

        $statuses = array_keys($stages);
        $rows     = $model->waitingAt($statuses, $filters);
        $allRows  = $filters['q'] === '' && $filters['repository'] === '' && $filters['year_level'] === '' && $filters['file_type'] === ''
            ? $rows
            : $model->waitingAt($statuses);

        // Oldest = waited longest at its current stage (updated_at changes when the status moves).
        // waiting_days is worked out by the database so its clock / time zone is used.
        $oldest = null;
        foreach ($allRows as $r) {
            if ($oldest === null || $r['updated_at'] < $oldest['updated_at']) {
                $oldest = $r;
            }
        }

        $stats   = $model->approverStats($userId);
        $details = FileDetails::forMaterials(array_column($rows, 'material_id'));
        $options = (new MaterialModel())->options();
        $single  = count($stages) === 1 ? reset($stages) : null;

        return $this->render('approvals/index', 'approval', 'Approvals', 'Files waiting for your decision: approve or return each one', [
            'stats' => [
                'waiting'      => count($allRows),
                'approvedWeek' => $stats['approvedWeek'],
                'oldestDays'   => $oldest ? (int) $oldest['waiting_days'] : null,
                'oldestTitle'  => $oldest['title'] ?? null,
                'avgDays'      => $stats['avgDays'],
            ],
            'nextStep'  => $single['nextLabel'] ?? 'the next step',
            'myStage'   => $single, // null for Admin (every stage) or a member with no stage
            'canReview' => $stages !== [],
            'showStage' => count($stages) > 1, // Admin: label each card with its stage

            'files' => array_map(static function (array $r) use ($details) {
                $stage = SubmissionModel::stageForStatus($r['submission_status']);
                $isLink = MaterialFiles::externalUrl($r) !== null;

                return [
                    // "View file" side panel: who shared it, the file's facts, the review so far
                    'details'     => ($details[(int) $r['material_id']] ?? ['person' => null, 'description' => '', 'note' => '', 'history' => []]) + [
                        'facts' => [
                            ['Section', $r['category_name']],
                            ['Year level', $r['year_level_name'] ?? 'All years'],
                            ['Subject', $r['subject_name'] ?? 'General'],
                            ['Type', $isLink ? 'Link' : (strtoupper(MaterialFiles::extension($r)) ?: 'File')],
                            ['Size', $isLink ? '' : format_bytes((int) $r['file_size'])],
                            ['Submitted', date('M j, Y', strtotime($r['submitted_at']))],
                            ['Waiting', days_label(max(0, (int) $r['waiting_days']))],
                            ['Now at', $stage['label'] ?? ''],
                        ],
                    ],
                    'id'          => (int) $r['submission_id'],
                    'title'       => $r['title'],
                    'repository'  => $r['category_name'],
                    'yearLevel'   => $r['year_level_name'] ?? 'All years',
                    'subject'     => $r['subject_name'] ?? 'General',
                    'uploader'    => trim(($r['first_name'] ?? '') . ' ' . ($r['Last_name'] ?? '')) ?: 'Unknown',
                    'submittedAt' => $r['submitted_at'],
                    'waitingDays' => max(0, (int) $r['waiting_days']),
                    'fileType'    => $isLink ? 'LINK' : (strtoupper(MaterialFiles::extension($r)) ?: 'FILE'),
                    'fileSize'    => $isLink ? null : (int) $r['file_size'],
                    'fileUrl'     => base_url('council/files/' . (int) $r['material_id'] . '/preview'),
                    'fileMissing' => MaterialFiles::isMissing($r),
                    'stage'       => $stage['label'] ?? '',
                    'nextLabel'   => $stage['nextLabel'] ?? '',
                    'publishes'   => ($stage['next'] ?? '') === 'Published',
                    'approveUrl'  => base_url('approval/' . (int) $r['submission_id'] . '/approve'),
                    'returnUrl'   => base_url('approval/' . (int) $r['submission_id'] . '/return'),
                ];
            }, $rows),

            'filters'      => $filters,
            'repositories' => $options['repositories'],
            'yearLevels'   => $options['yearLevels'],
            'fileTypes'    => $model->fileTypesAt($statuses),
            'useModals'    => true,
        ]);
    }

    public function approve(int $submissionId): RedirectResponse
    {
        $remarks = trim((string) $this->request->getPost('remarks'));
        if (mb_strlen($remarks) > 2000) {
            return redirect()->back()->with('error', 'Remarks are too long (max 2000 characters).');
        }

        return $this->decide($submissionId, 'Approved', $remarks);
    }

    public function returnFile(int $submissionId): RedirectResponse
    {
        $remarks = trim((string) $this->request->getPost('remarks'));
        if ($remarks === '') {
            return redirect()->back()->with('error', 'Please write why the file is being returned.');
        }
        if (mb_strlen($remarks) > 2000) {
            return redirect()->back()->with('error', 'Remarks are too long (max 2000 characters).');
        }

        return $this->decide($submissionId, 'Revision Required', $remarks);
    }

    /** Opens any material (published or not) for Council members, e.g. "View File" on Approval / My sections. */
    public function file(int $materialId)
    {
        $material = (new MaterialModel())->find($materialId)
            ?? throw PageNotFoundException::forPageNotFound('That file does not exist.');

        // ?download=1 saves it instead of showing it
        return MaterialFiles::respond($this->response, $material, $this->request->getGet('download') !== '1');
    }

    /** GET council/files/{id}/preview: shows the file in the browser (PDF, image, Word, PowerPoint). */
    public function preview(int $materialId)
    {
        $material = (new MaterialModel())->find($materialId)
            ?? throw PageNotFoundException::forPageNotFound('That file does not exist.');

        $link = MaterialFiles::externalUrl($material);
        if ($link !== null) {
            return redirect()->to($link);
        }

        $raw = base_url('council/files/' . $materialId);

        return view('files/viewer', MaterialFiles::viewerData(
            $material,
            $raw,
            $raw . '?download=1',
            $raw . '/pdf',
            $this->request->getGet('embed') === '1'
        ));
    }

    /** GET council/files/{id}/pdf: an Office file converted to PDF for the viewer. */
    public function pdf(int $materialId)
    {
        $material = (new MaterialModel())->find($materialId)
            ?? throw PageNotFoundException::forPageNotFound('That file does not exist.');

        return MaterialFiles::respondPdf($this->response, $material);
    }

    private function decide(int $submissionId, string $decision, string $remarks): RedirectResponse
    {
        $model      = new SubmissionModel();
        $submission = $model->findWithDetails($submissionId);
        if ($submission === null) {
            return redirect()->to(base_url('approval'))->with('error', 'That submission no longer exists.');
        }

        // The stage it is at must be one this user may act on
        $stage = SubmissionModel::stageForStatus($submission['submission_status']);
        $roles = session()->get('roles') ?? [];
        $mine  = SubmissionModel::stagesFor($roles);
        if ($stage === null || ! isset($mine[$stage['status']])) {
            return redirect()->to(base_url('approval'))
                ->with('error', 'This file is not waiting for your approval (it may already have been handled).');
        }

        $role      = SubmissionModel::actingRole($stage, $roles);
        $newStatus = $model->decide($submission, $role, $decision, $remarks, (int) session()->get('user_id'));
        if ($newStatus === false) {
            return redirect()->to(base_url('approval'))
                ->with('error', 'This file was already handled by someone else. The list has been refreshed.');
        }

        $title = '"' . $submission['title'] . '"';
        $message = match (true) {
            $decision !== 'Approved'   => $title . ' was returned to the Technical Committee with your remarks.',
            $newStatus === 'Published' => $title . ' is approved and now published in the student library.',
            default                    => $title . ' is approved and sent to the ' . $stage['nextLabel'] . '.',
        };

        return redirect()->to(base_url('approval'))->with('success', $message);
    }
}
