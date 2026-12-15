<?php

namespace App\Controllers;

use App\Libraries\FileDetails;
use App\Models\DashboardModel;
use App\Models\ReportModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Reports: problems students flagged on library files (won't open, wrong details,
 * inappropriate, copyright, other). Every council role (officers, Technical Committee, Adviser)
 * sees them, opens the file, and marks each report resolved or dismissed with a short note.
 */
class Reports extends CouncilController
{
    public const MAX_NOTE = 1000;

    public function index(): string
    {
        $status = (string) $this->request->getGet('status');
        if ($status !== 'all' && ! isset(ReportModel::STATUSES[$status])) {
            $status = 'open';
        }

        $model   = new ReportModel();
        $rows    = $model->listing($status === 'all' ? '' : $status);
        $details = FileDetails::forMaterials(array_values(array_unique(array_map('intval', array_column($rows, 'material_id')))));

        $reports = array_map(static function (array $r) use ($details) {
            $file     = DashboardModel::repositoryRows([$r + ['status' => '']])[0];
            $reporter = trim(($r['first_name'] ?? '') . ' ' . ($r['Last_name'] ?? ''));
            $handler  = trim(($r['handler_first'] ?? '') . ' ' . ($r['handler_last'] ?? ''));
            $where    = $file['repository'] . ' · ' . $file['yearLevel'] . ($r['subject_name'] ? ' · ' . $r['subject_name'] : '');

            return [
                'id'         => (int) $r['report_id'],
                'status'     => $r['status'],
                'reason'     => ReportModel::REASONS[$r['reason']][0] ?? 'Other',
                'reasonIcon' => ReportModel::REASONS[$r['reason']][1] ?? 'fa-regular fa-comment',
                'details'    => (string) ($r['details'] ?? ''),
                'reporter'   => $reporter !== '' ? $reporter : ($r['email'] ? (string) $r['email'] : 'Deleted account'),
                'email'      => (string) ($r['email'] ?? ''),
                'at'         => (string) $r['created_at'],
                'handler'    => $handler,
                'note'       => (string) ($r['handled_note'] ?? ''),
                'handledAt'  => (string) ($r['handled_at'] ?? ''),
                'othersOpen' => max(0, (int) $r['open_on_file'] - ($r['status'] === 'open' ? 1 : 0)),
                'archived'   => $r['archived_at'] !== null,
                'file'       => $file + [
                    'where'   => $where,
                    'details' => ($details[$file['id']] ?? ['person' => null, 'description' => '', 'note' => '', 'history' => []]) + [
                        'facts' => [
                            ['Title', $r['title']],
                            ['Section', $file['repository']],
                            ['Year level', $file['yearLevel']],
                            ['Subject', $r['subject_name'] ?? 'General'],
                            ['Type', $file['fileType'] === 'link' ? 'Link' : strtoupper($file['fileType'] ?: 'File')],
                            ['Size', $file['fileType'] === 'link' ? '' : format_bytes((int) $r['file_size'])],
                        ],
                    ],
                ],
            ];
        }, $rows);

        return $this->render('reports/index', 'reports', 'Reports', 'Problems students reported on library files', [
            'reports' => $reports,
            'status'  => $status,
            'counts'  => $model->countsByStatus(),
            'reasons' => ReportModel::REASONS,
        ]);
    }

    /** POST reports/{id}/resolve: the problem was fixed (file replaced, details corrected, file removed…). */
    public function resolve(int $id): RedirectResponse
    {
        return $this->handle($id, 'resolved');
    }

    /** POST reports/{id}/dismiss: nothing needs to change. */
    public function dismiss(int $id): RedirectResponse
    {
        return $this->handle($id, 'dismissed');
    }

    /** POST reports/{id}/reopen: put a handled report back on the Open list. */
    public function reopen(int $id): RedirectResponse
    {
        return $this->handle($id, 'open');
    }

    private function handle(int $id, string $status): RedirectResponse
    {
        $model  = new ReportModel();
        $report = $model->find($id) ?? throw PageNotFoundException::forPageNotFound('That report does not exist.');
        $back   = redirect()->to(base_url('reports' . $this->backQuery()));
        $note   = mb_substr(trim((string) $this->request->getPost('note')), 0, self::MAX_NOTE);
        $userId = (int) session()->get('user_id');

        if ($status === 'dismissed' && $note === '') {
            return $back->with('error', 'Say briefly why the report is being dismissed.');
        }
        if ($status !== 'open' && $report['status'] !== 'open') {
            return $back->with('error', 'That report was already ' . $report['status'] . '.');
        }

        $model->update($id, $status === 'open'
            ? ['status' => 'open', 'handled_by' => null, 'handled_note' => null, 'handled_at' => null]
            : ['status' => $status, 'handled_by' => $userId, 'handled_note' => $note !== '' ? $note : null, 'handled_at' => date('Y-m-d H:i:s')]);

        $title = (string) (db_connect()->table('materials')->select('title')->where('material_id', (int) $report['material_id'])
            ->get()->getRowArray()['title'] ?? 'a file');
        $verb  = ['resolved' => 'Resolved', 'dismissed' => 'Dismissed', 'open' => 'Reopened'][$status];

        db_connect()->table('activity_logs')->insert([
            'user_id'     => $userId,
            'action'      => 'report_' . $status,
            'description' => $verb . ' a report on "' . $title . '"' . ($note !== '' ? ': ' . $note : '.'),
            'entity_type' => 'material_reports',
            'entity_id'   => $id,
            'ip_address'  => $this->request->getIPAddress(),
        ]);

        return $back->with('success', $verb . ' the report on "' . $title . '".');
    }

    /** Keeps the tab the action was taken from (?status=…). */
    private function backQuery(): string
    {
        $tab = (string) $this->request->getPost('tab');

        return $tab === 'all' || isset(ReportModel::STATUSES[$tab]) ? '?status=' . $tab : '';
    }
}
