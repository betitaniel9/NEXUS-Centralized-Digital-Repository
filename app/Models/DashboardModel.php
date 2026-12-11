<?php

namespace App\Models;

use App\Libraries\MaterialFiles;
use CodeIgniter\Model;

/**
 * Numbers and lists for the Student Council pages: the council Dashboard, the Technical Committee
 * dashboard, Submissions and Repository.
 *
 * Times are worked out by the database (NOW(), TIMESTAMPDIFF) so they use the same clock and
 * time zone as the stored timestamps.
 *
 * "Committee reviews" never count the committee's own uploads: an upload also writes an 'Approved'
 * approvals row (approver = the uploader = the submitter), which is not a review of someone's file.
 */
class DashboardModel extends Model
{
    /** Latest submission status of material m ('Published' when it was added without one). */
    private const LATEST = "COALESCE((SELECT sb2.submission_status FROM submissions sb2 WHERE sb2.material_id = m.material_id
                                     ORDER BY sb2.submitted_at DESC, sb2.submission_id DESC LIMIT 1), 'Published')";

    /** approvals a joined with submissions sb: a real committee review (not the committee's own upload). */
    private const REAL_REVIEW = "a.approval_stage = 'Technical Committee' AND a.approver_id <> sb.submitted_by";

    /** Statuses where a file is with an officer (Secretary / VP, President / Adviser) or ready to publish. */
    public const APPROVAL_STATUSES = ['Pending Secretary', 'Pending Vice President', 'Pending President', 'Approved'];

    /** Waiting longer than this many days = "waiting too long" / overdue. */
    public const LATE_AFTER_DAYS = 5;

    private function one(string $sql, array $binds = []): ?array
    {
        return $this->db->query($sql, $binds)->getRowArray();
    }

    private function count(string $sql, array $binds = []): int
    {
        return (int) ($this->one($sql, $binds)['n'] ?? 0);
    }

    /** "<first> <last>" or a fallback. */
    private static function name(?string $first, ?string $last, string $fallback = 'Unknown'): string
    {
        return trim(($first ?? '') . ' ' . ($last ?? '')) ?: $fallback;
    }

    // ---------------------------------------------------------------- shared

    /** Live published materials (what students can see). */
    public function publishedCount(): int
    {
        return $this->count('SELECT COUNT(*) AS n FROM materials m WHERE m.archived_at IS NULL AND ' . self::LATEST . " = 'Published'");
    }

    /** Latest activity_logs rows with who did it and how long ago (minutes). */
    public function recentActivity(int $limit, array $actions = []): array
    {
        $b = $this->db->table('activity_logs l')
            ->select('l.action, l.description, u.first_name, u.Last_name,
                      TIMESTAMPDIFF(MINUTE, l.created_at, NOW()) AS minutes, l.created_at', false)
            ->join('users u', 'u.user_id = l.user_id', 'left')
            ->orderBy('l.created_at', 'DESC')
            ->orderBy('l.log_id', 'DESC')
            ->limit($limit);
        if ($actions !== []) {
            $b->whereIn('l.action', $actions);
        }

        return array_map(static fn (array $r) => [
            'action' => $r['action'],
            'actor'  => self::name($r['first_name'], $r['Last_name'], 'A removed account'),
            'text'   => (string) ($r['description'] ?? $r['action']),
            'time'   => ago_label((int) $r['minutes'], $r['created_at']),
        ], $b->get()->getResultArray());
    }

    // ---------------------------------------------------------------- council Dashboard

    public function councilStats(): array
    {
        $monthStart = "DATE_FORMAT(NOW(), '%Y-%m-01')";

        $contributors = "SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE r.role_name = 'Contributor'";

        return [
            'published'          => $this->publishedCount(),
            // Published this month = the President / Adviser approved it this month
            'publishedThisMonth' => $this->count(
                "SELECT COUNT(*) AS n FROM approvals a WHERE a.decision = 'Approved'
                 AND a.approval_stage IN ('President', 'Adviser') AND a.reviewed_at >= {$monthStart}"
            ),
            'newSubmissions'     => $this->count(
                "SELECT COUNT(*) AS n FROM submissions WHERE submission_status IN ('Pending Review', 'Under Technical Review')"
            ),
            'pendingApproval'    => $this->count(
                'SELECT COUNT(*) AS n FROM submissions WHERE submission_status IN (' . implode(', ', array_fill(0, count(self::APPROVAL_STATUSES), '?')) . ')',
                self::APPROVAL_STATUSES
            ),
            'contributors'       => $this->count("SELECT COUNT(DISTINCT user_id) AS n FROM ({$contributors}) c"),
            // Contributors whose first submission was this month
            'newContributors'    => $this->count(
                "SELECT COUNT(*) AS n FROM (
                     SELECT sb.submitted_by FROM submissions sb WHERE sb.submitted_by IN ({$contributors})
                     GROUP BY sb.submitted_by HAVING MIN(sb.submitted_at) >= {$monthStart}
                 ) firsts"
            ),
        ];
    }

    /**
     * Last 6 months (oldest first): submitted = submissions sent that month,
     * published = President / Adviser approvals that month. [] when there is nothing at all.
     */
    public function monthly(int $months = 6): array
    {
        $now   = $this->one("SELECT DATE_FORMAT(NOW(), '%Y-%m-01') AS m")['m'];
        $since = date('Y-m-01', strtotime($now . ' -' . ($months - 1) . ' months'));

        $sent = array_column($this->db->query(
            "SELECT DATE_FORMAT(submitted_at, '%Y-%m') AS ym, COUNT(*) AS n FROM submissions
             WHERE submitted_at >= ? GROUP BY ym",
            [$since]
        )->getResultArray(), 'n', 'ym');

        $published = array_column($this->db->query(
            "SELECT DATE_FORMAT(reviewed_at, '%Y-%m') AS ym, COUNT(*) AS n FROM approvals
             WHERE decision = 'Approved' AND approval_stage IN ('President', 'Adviser') AND reviewed_at >= ? GROUP BY ym",
            [$since]
        )->getResultArray(), 'n', 'ym');

        if ($sent === [] && $published === []) {
            return [];
        }

        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $t     = strtotime($since . ' +' . $i . ' months');
            $ym    = date('Y-m', $t);
            $out[] = [
                'month'     => date('M', $t),
                'submitted' => (int) ($sent[$ym] ?? 0),
                'published' => (int) ($published[$ym] ?? 0),
            ];
        }

        return $out;
    }

    /** Items waiting at each step now, and the average days a file spends at each step. */
    public function pipeline(): array
    {
        $counts = array_column($this->db->query(
            'SELECT submission_status AS s, COUNT(*) AS n FROM submissions GROUP BY submission_status'
        )->getResultArray(), 'n', 's');
        $at = static fn (array $statuses) => array_sum(array_map(static fn ($s) => (int) ($counts[$s] ?? 0), $statuses));

        // Time from the previous decision on the same file (or from when it was sent) to this decision
        $avg = array_column($this->db->query(
            "SELECT CASE a.approval_stage WHEN 'Technical Committee' THEN 'committee'
                                          WHEN 'Secretary' THEN 'officer' WHEN 'Vice President' THEN 'officer'
                                          ELSE 'final' END AS step,
                    AVG(TIMESTAMPDIFF(SECOND,
                        COALESCE((SELECT MAX(p.reviewed_at) FROM approvals p
                                  WHERE p.submission_id = a.submission_id AND p.reviewed_at < a.reviewed_at), sb.submitted_at),
                        a.reviewed_at)) / 86400 AS days
             FROM approvals a JOIN submissions sb ON sb.submission_id = a.submission_id
             WHERE a.reviewed_at IS NOT NULL
               AND NOT (a.approval_stage = 'Technical Committee' AND a.approver_id = sb.submitted_by)
             GROUP BY step"
        )->getResultArray(), 'days', 'step');
        $days = static fn (string $step) => isset($avg[$step]) ? round(max(0, (float) $avg[$step]), 1) : null;

        return [
            ['stage' => 'Committee review',    'count' => $at(SubmissionModel::REVIEW_STATUSES), 'avgDays' => $days('committee')],
            ['stage' => 'Secretary / VP',      'count' => $at(['Pending Secretary', 'Pending Vice President']), 'avgDays' => $days('officer')],
            ['stage' => 'President / Adviser', 'count' => $at(['Pending President']), 'avgDays' => $days('final')],
            ['stage' => 'Ready to Publish',    'count' => $at(['Approved']), 'avgDays' => null],
        ];
    }

    /** Published materials per section (only sections that have some). */
    public function topics(): array
    {
        $rows = (new MaterialModel())->categorySummaries();

        return array_values(array_map(
            static fn ($c) => ['name' => $c['name'], 'count' => $c['files']],
            array_filter($rows, static fn ($c) => $c['files'] > 0)
        ));
    }

    /** Published materials per year level ("All years" = no year level). */
    public function yearLevels(): array
    {
        $rows = $this->db->query(
            'SELECT y.year_level_id, COALESCE(y.year_level_name, ?) AS name, COUNT(*) AS n
             FROM materials m LEFT JOIN year_levels y ON y.year_level_id = m.year_level_id
             WHERE m.archived_at IS NULL AND ' . self::LATEST . " = 'Published'
             GROUP BY y.year_level_id, y.year_level_name
             ORDER BY y.year_level_id IS NULL, y.year_level_id",
            ['All years']
        )->getResultArray();

        return array_map(static fn ($r) => ['name' => $r['name'], 'count' => (int) $r['n']], $rows);
    }

    /** Committee decisions in the last 6 months + the latest return remarks. */
    public function committeeResults(): array
    {
        $rows = array_column($this->db->query(
            'SELECT a.decision, COUNT(*) AS n FROM approvals a JOIN submissions sb ON sb.submission_id = a.submission_id
             WHERE ' . self::REAL_REVIEW . ' AND a.reviewed_at >= NOW() - INTERVAL 6 MONTH GROUP BY a.decision'
        )->getResultArray(), 'n', 'decision');

        $remarks = $this->db->query(
            "SELECT m.title, a.remarks FROM approvals a
             JOIN submissions sb ON sb.submission_id = a.submission_id
             JOIN materials m ON m.material_id = sb.material_id
             WHERE a.approval_stage = 'Technical Committee' AND a.decision IN ('Revision Required', 'Rejected')
               AND a.remarks IS NOT NULL AND a.remarks <> ''
             ORDER BY a.reviewed_at DESC, a.approval_id DESC LIMIT 3"
        )->getResultArray();

        return [
            'accepted' => (int) ($rows['Approved'] ?? 0),
            'returned' => (int) ($rows['Revision Required'] ?? 0) + (int) ($rows['Rejected'] ?? 0),
            'remarks'  => array_map(static fn ($r) => ['material' => $r['title'], 'remark' => $r['remarks']], $remarks),
        ];
    }

    /** Files at one step for more than LATE_AFTER_DAYS days, longest first. */
    public function waitingTooLong(int $limit = 8): array
    {
        $statuses = array_merge(SubmissionModel::REVIEW_STATUSES, self::APPROVAL_STATUSES);

        $rows = $this->db->query(
            'SELECT m.title, sb.submission_status, c.category_name, TIMESTAMPDIFF(DAY, sb.updated_at, NOW()) AS days
             FROM submissions sb
             JOIN materials m ON m.material_id = sb.material_id
             JOIN categories c ON c.category_id = m.category_id
             WHERE sb.submission_status IN (' . implode(', ', array_fill(0, count($statuses), '?')) . ')
               AND sb.updated_at < NOW() - INTERVAL ' . self::LATE_AFTER_DAYS . ' DAY
             ORDER BY sb.updated_at ASC LIMIT ' . (int) $limit,
            $statuses
        )->getResultArray();

        return array_map(static fn ($r) => [
            'title' => $r['title'], 'status' => $r['submission_status'], 'repository' => $r['category_name'], 'days' => (int) $r['days'],
        ], $rows);
    }

    /** Recent activity for the council Dashboard (approved / returned get their own colour). */
    public function councilActivity(int $limit = 8): array
    {
        return array_map(static fn ($a) => $a + [
            'type' => match ($a['action']) {
                'submission_approved' => 'approved',
                'submission_returned' => 'returned',
                default               => 'other',
            },
        ], $this->recentActivity($limit));
    }

    // ---------------------------------------------------------------- Technical Committee dashboard

    /** Average days from a student sending a file to the committee's decision (last 6 months). */
    public function avgReviewDays(): ?float
    {
        $row = $this->one(
            'SELECT AVG(TIMESTAMPDIFF(SECOND, sb.submitted_at, a.reviewed_at)) / 86400 AS days
             FROM approvals a JOIN submissions sb ON sb.submission_id = a.submission_id
             WHERE ' . self::REAL_REVIEW . ' AND a.reviewed_at >= NOW() - INTERVAL 6 MONTH'
        );

        return $row['days'] !== null ? round(max(0, (float) $row['days']), 1) : null;
    }

    /** Committee decisions per week for the last 4 weeks (weeks start on Monday). [] when there are none. */
    public function weeklyReviews(int $weeks = 4): array
    {
        $monday = $this->one('SELECT DATE(NOW() - INTERVAL WEEKDAY(NOW()) DAY) AS d')['d'];
        $since  = date('Y-m-d', strtotime($monday . ' -' . ($weeks - 1) . ' weeks'));

        $rows = $this->db->query(
            'SELECT DATE(a.reviewed_at - INTERVAL WEEKDAY(a.reviewed_at) DAY) AS wk, a.decision, COUNT(*) AS n
             FROM approvals a JOIN submissions sb ON sb.submission_id = a.submission_id
             WHERE ' . self::REAL_REVIEW . ' AND a.reviewed_at >= ?
             GROUP BY wk, a.decision',
            [$since]
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $out = [];
        for ($i = 0; $i < $weeks; $i++) {
            $wk  = date('Y-m-d', strtotime($since . ' +' . $i . ' weeks'));
            $sum = static fn (array $decisions) => array_sum(array_map(
                static fn ($r) => (int) $r['n'],
                array_filter($rows, static fn ($r) => $r['wk'] === $wk && in_array($r['decision'], $decisions, true))
            ));
            $out[] = [
                'week'     => date('j M', strtotime($wk)),
                'accepted' => $sum(['Approved']),
                'returned' => $sum(['Revision Required', 'Rejected']),
            ];
        }

        return $out;
    }

    /**
     * Why the committee returned files in the last 7 days. The remarks are saved as "<reason>: <remarks>".
     *
     * @param list<string> $reasons Committee::RETURN_REASONS
     * @return array{total: int, reasons: list<array{reason: string, count: int}>}
     */
    public function returnReasons(array $reasons): array
    {
        $rows = $this->db->query(
            "SELECT a.remarks FROM approvals a
             WHERE a.approval_stage = 'Technical Committee' AND a.decision IN ('Revision Required', 'Rejected')
               AND a.reviewed_at >= NOW() - INTERVAL 7 DAY"
        )->getResultArray();

        $counts = [];
        foreach ($rows as $r) {
            $reason = trim(strstr((string) $r['remarks'], ':', true) ?: '');
            $reason = in_array($reason, $reasons, true) ? $reason : 'Other';
            $counts[$reason] = ($counts[$reason] ?? 0) + 1;
        }
        arsort($counts);

        return [
            'total'   => count($rows),
            'reasons' => array_map(static fn ($k, $v) => ['reason' => $k, 'count' => $v], array_keys($counts), $counts),
        ];
    }

    /** Live materials, and how many of them students can see. */
    public function materialCounts(): array
    {
        return [
            'files'  => $this->count('SELECT COUNT(*) AS n FROM materials WHERE archived_at IS NULL'),
            'active' => $this->publishedCount(),
        ];
    }

    // ---------------------------------------------------------------- Submissions page

    /**
     * Every submission, newest first, with where it is now and its tracking steps.
     */
    public function submissions(): array
    {
        $rows = $this->db->query(
            'SELECT sb.submission_id, sb.submission_status, sb.submitted_at, sb.rejection_reason, sb.submitted_by,
                    m.material_id, m.title, m.file_name, m.file_path, m.file_type,
                    c.category_name, y.year_level_name, u.first_name, u.Last_name
             FROM submissions sb
             JOIN materials m ON m.material_id = sb.material_id
             JOIN categories c ON c.category_id = m.category_id
             LEFT JOIN year_levels y ON y.year_level_id = m.year_level_id
             LEFT JOIN users u ON u.user_id = sb.submitted_by
             ORDER BY sb.submitted_at DESC, sb.submission_id DESC'
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $approvals = [];
        foreach ($this->db->table('approvals a')
            ->select('a.submission_id, a.approval_stage, a.decision, a.remarks, a.reviewed_at, a.approver_id, u.first_name, u.Last_name')
            ->join('users u', 'u.user_id = a.approver_id', 'left')
            ->whereIn('a.submission_id', array_map(static fn ($r) => (int) $r['submission_id'], $rows))
            ->orderBy('a.reviewed_at', 'ASC')->orderBy('a.approval_id', 'ASC')
            ->get()->getResultArray() as $a) {
            $approvals[(int) $a['submission_id']][] = $a;
        }

        return array_map(fn (array $r) => [
            'id'          => (int) $r['submission_id'],
            'title'       => $r['title'],
            'student'     => self::name($r['first_name'], $r['Last_name']),
            'yearLevel'   => $r['year_level_name'] ?? 'All years',
            'repository'  => $r['category_name'],
            'submittedAt' => $r['submitted_at'],
            'status'      => $r['submission_status'],
            'fileUrl'     => base_url('council/files/' . (int) $r['material_id'] . '/preview'),
            'downloadUrl' => base_url('council/files/' . (int) $r['material_id']) . '?download=1',
            'fileType'    => \App\Libraries\MaterialFiles::externalUrl($r) !== null ? 'link' : \App\Libraries\MaterialFiles::extension($r),
            'tracking'    => $this->tracking($r, $approvals[(int) $r['submission_id']] ?? []),
        ], $rows);
    }

    /**
     * Steps for the Submissions detail panel: Submitted → Committee review → Secretary / VP →
     * President / Adviser → Published. Each: done | current | returned | todo, with a short note.
     */
    private function tracking(array $s, array $approvals): array
    {
        $stepOf = [
            'Technical Committee' => 'committee',
            'Secretary'           => 'officer', 'Vice President' => 'officer',
            'President'           => 'final',   'Adviser'        => 'final',
        ];
        $steps = [
            'committee' => 'Committee review',
            'officer'   => 'Secretary / VP',
            'final'     => 'President / Adviser',
        ];

        // Latest decision at each step
        $last = [];
        foreach ($approvals as $a) {
            $last[$stepOf[$a['approval_stage']] ?? 'committee'] = $a;
        }

        $status  = $s['submission_status'];
        $current = match (true) {
            in_array($status, SubmissionModel::REVIEW_STATUSES, true)          => 'committee',
            in_array($status, ['Pending Secretary', 'Pending Vice President'], true) => 'officer',
            $status === 'Pending President'                                    => 'final',
            default                                                            => null,
        };
        $returned = in_array($status, ['Revision Required', 'Rejected'], true);

        $out = [[
            'step'  => 'Submitted',
            'state' => 'done',
            'note'  => 'Received ' . short_date($s['submitted_at']),
        ]];

        foreach ($steps as $key => $label) {
            $a = $last[$key] ?? null;

            if ($key === $current) {
                $out[] = ['step' => $label, 'state' => 'current', 'note' => 'Waiting here now'];
            } elseif ($a !== null && $a['decision'] === 'Approved') {
                $by    = self::name($a['first_name'], $a['Last_name'], $a['approval_stage']);
                $note  = (int) $a['approver_id'] === (int) $s['submitted_by'] && $key === 'committee'
                    ? 'Uploaded by the committee'
                    : 'Approved by ' . $by . ' (' . $a['approval_stage'] . ') ' . short_date($a['reviewed_at']);
                $out[] = ['step' => $label, 'state' => 'done', 'note' => $note];
            } elseif ($a !== null && $returned) {
                $out[] = ['step' => $label, 'state' => 'returned',
                          'note' => 'Returned ' . short_date($a['reviewed_at']) . ($a['remarks'] ? ': ' . $a['remarks'] : '')];
            } else {
                $out[] = ['step' => $label, 'state' => 'todo', 'note' => ''];
            }
        }

        $out[] = $status === 'Published'
            ? ['step' => 'Published', 'state' => 'done', 'note' => 'Live in the student library']
            : ['step' => 'Published', 'state' => $status === 'Approved' ? 'current' : 'todo', 'note' => $status === 'Approved' ? 'Ready to publish' : ''];

        return $out;
    }

    // ---------------------------------------------------------------- Repository page

    /** Stat cards on Repository: all live files, sections with files, published, storage, old. */
    public function repositoryStats(): array
    {
        $row = $this->one(
            'SELECT COUNT(*) AS total, COUNT(DISTINCT category_id) AS repositories, COALESCE(SUM(file_size), 0) AS storage,
                    SUM(created_at < NOW() - INTERVAL 1 YEAR) AS old
             FROM materials WHERE archived_at IS NULL'
        );

        return [
            'total'        => (int) $row['total'],
            'repositories' => (int) $row['repositories'],
            'published'    => $this->publishedCount(),
            'storage'      => (int) $row['storage'],
            'old'          => (int) $row['old'],
        ];
    }

    /** File types in use (for the Repository filter). */
    public function fileTypes(): array
    {
        $rows = $this->db->query('SELECT DISTINCT file_type FROM materials ORDER BY file_type')->getResultArray();

        return array_map('strtoupper', array_column($rows, 'file_type'));
    }

    /** Repository rows: materialsWithStatus() → the table columns. */
    public static function repositoryRows(array $rows): array
    {
        return array_map(static fn (array $m) => [
            'id'         => (int) $m['material_id'],
            'fileName'   => $m['title'] ?: $m['file_name'],
            'repository' => $m['category_name'],
            'yearLevel'  => $m['year_level_name'] ?? 'All years',
            'fileType'   => MaterialFiles::externalUrl($m) !== null ? 'link' : (MaterialFiles::extension($m) ?: (string) $m['file_type']),
            'status'     => $m['status'],
            'missing'    => MaterialFiles::isMissing($m),
            'viewUrl'    => base_url('council/files/' . (int) $m['material_id'] . '/preview'),
        ], $rows);
    }
}
