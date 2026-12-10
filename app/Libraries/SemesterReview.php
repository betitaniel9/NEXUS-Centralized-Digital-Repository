<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * The Technical Committee's semester review: each section (category) gets these tasks every semester:
 *
 *   - Broken links: materials whose file is missing on the server → give it a working download link
 *   - Old materials: published materials uploaded more than a year ago → remove (archive) them
 *   - Add a current material: at least one material uploaded in this section during the semester
 *   - Section checks: no student submission in the section is still waiting for review
 *
 * When every task is done, the section can be marked as reviewed (semester_reviews).
 * Finished link / old tasks are kept in semester_tasks so they still show as "Done" this semester.
 * There is no semester table: the semester comes from today's date (see term()).
 */
class SemesterReview
{
    /** A published material older than this is "old" and should be reviewed for removal. */
    public const OLD_AFTER_DAYS = 365;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * The current semester, from the date:
     *   August–December → 1st semester, January–May → 2nd semester, June–July → Midyear.
     *
     * @return array{key: string, label: string, start: string, deadline: string, open: bool}
     */
    public static function term(?int $now = null): array
    {
        $now   = $now ?? time();
        $year  = (int) date('Y', $now);
        $month = (int) date('n', $now);

        [$name, $num, $ayStart, $startMonth, $endMonth] = match (true) {
            $month >= 8 => ['1st semester', '1', $year, 8, 12],
            $month <= 5 => ['2nd semester', '2', $year - 1, 1, 5],
            default     => ['Midyear', 'M', $year - 1, 6, 7],
        };

        // A term never crosses New Year, so its months are all in the current calendar year
        return [
            'key'      => $ayStart . '-' . ($ayStart + 1) . '-' . $num,
            'label'    => $name . ' · AY ' . $ayStart . '–' . ($ayStart + 1),
            'start'    => sprintf('%04d-%02d-01', $year, $startMonth),
            'deadline' => date('Y-m-t', mktime(0, 0, 0, $endMonth, 1, $year)),
            'open'     => true,
        ];
    }

    /**
     * Every section with its tasks for this semester (the shape committee/semester.php reads).
     *
     * @return list<array>
     */
    public function sections(): array
    {
        $term = self::term();

        $categories = $this->db->table('categories')->orderBy('category_id')->get()->getResultArray();

        // Live (not archived) materials, with their latest submission status
        $materials = $this->db->query(
            "SELECT m.material_id, m.title, m.file_name, m.file_path, m.file_type, m.category_id, m.created_at,
                    y.year_level_name,
                    TIMESTAMPDIFF(DAY, m.created_at, NOW()) AS age_days,
                    m.created_at >= ? AS this_term,
                    COALESCE((SELECT sb.submission_status FROM submissions sb WHERE sb.material_id = m.material_id
                              ORDER BY sb.submitted_at DESC, sb.submission_id DESC LIMIT 1), 'Published') AS status
             FROM materials m
             LEFT JOIN year_levels y ON y.year_level_id = m.year_level_id
             WHERE m.archived_at IS NULL
             ORDER BY m.created_at DESC, m.material_id DESC",
            [$term['start']]
        )->getResultArray();

        $done = $this->db->table('semester_tasks t')
            ->select('t.task, t.material_id, t.category_id, t.note, t.done_at, m.title, m.file_name, m.file_path,
                      m.file_type, m.created_at, y.year_level_name')
            ->join('materials m', 'm.material_id = t.material_id')
            ->join('year_levels y', 'y.year_level_id = m.year_level_id', 'left')
            ->where('t.term', $term['key'])
            ->orderBy('t.done_at', 'DESC')
            ->get()->getResultArray();

        $reviewed = array_column(
            $this->db->table('semester_reviews')->where('term', $term['key'])->get()->getResultArray(),
            null,
            'category_id'
        );

        $waiting = array_column($this->db->query(
            "SELECT m.category_id, COUNT(*) AS n FROM submissions sb JOIN materials m ON m.material_id = sb.material_id
             WHERE sb.submission_status IN ('Pending Review', 'Under Technical Review') GROUP BY m.category_id"
        )->getResultArray(), 'n', 'category_id');

        $today = date('Y-m-d');
        $out   = [];

        foreach ($categories as $c) {
            $cid  = (int) $c['category_id'];
            $mine = array_values(array_filter($materials, static fn ($m) => (int) $m['category_id'] === $cid));

            $doneHere = array_values(array_filter($done, static fn ($t) => (int) $t['category_id'] === $cid));
            $doneIds  = ['link' => [], 'old' => []];
            foreach ($doneHere as $t) {
                $doneIds[$t['task']][(int) $t['material_id']] = true;
            }

            $broken = [];
            foreach ($doneHere as $t) {
                if ($t['task'] === 'link') {
                    $broken[] = $this->linkTask($t, true, $t['note'] ?: 'New download link saved', $today);
                }
            }
            foreach ($mine as $m) {
                if (! isset($doneIds['link'][(int) $m['material_id']]) && MaterialFiles::isMissing($m)) {
                    $broken[] = $this->linkTask($m, false, null, $today);
                }
            }

            $old = [];
            foreach ($doneHere as $t) {
                if ($t['task'] === 'old') {
                    $old[] = $this->oldTask($t, true);
                }
            }
            foreach ($mine as $m) {
                if ($m['status'] === 'Published' && (int) $m['age_days'] > self::OLD_AFTER_DAYS
                    && ! isset($doneIds['old'][(int) $m['material_id']])) {
                    $old[] = $this->oldTask($m, false);
                }
            }

            $recent = array_values(array_filter($mine, static fn ($m) => (int) $m['this_term'] === 1));
            $added  = [
                'done' => $recent !== [],
                'note' => $recent !== []
                    ? 'Added "' . $recent[0]['title'] . '" this semester.'
                    : 'Upload at least 1 current material for this section.',
            ];

            $pending = (int) ($waiting[$cid] ?? 0);
            $checks  = [[
                'label' => 'Review queue cleared',
                'note'  => $pending === 0
                    ? 'No student submissions are waiting in this section.'
                    : $pending . ' student ' . ($pending === 1 ? 'submission is' : 'submissions are') . ' still waiting on the Review page.',
                'done'  => $pending === 0,
            ]];

            $total = count($broken) + count($old) + 1 + count($checks);
            $count = count(array_filter($broken, static fn ($t) => $t['done']))
                + count(array_filter($old, static fn ($t) => $t['done']))
                + ($added['done'] ? 1 : 0)
                + count(array_filter($checks, static fn ($t) => $t['done']));

            $out[] = [
                'id'               => $cid,
                'name'             => $c['category_name'],
                'files'            => count($mine),
                'brokenLinks'      => $broken,
                'oldMaterials'     => $old,
                'needsNewMaterial' => $added,
                'checks'           => $checks,
                'tasksDone'        => $count,
                'tasksTotal'       => $total,
                'reviewedAt'       => $reviewed[$cid]['reviewed_at'] ?? null,
                'state'            => isset($reviewed[$cid]) ? 'reviewed' : ($count === $total ? 'ready' : 'in_progress'),
            ];
        }

        return $out;
    }

    /** One section from sections(), or null. */
    public function section(int $categoryId): ?array
    {
        foreach ($this->sections() as $s) {
            if ($s['id'] === $categoryId) {
                return $s;
            }
        }

        return null;
    }

    /**
     * Totals across sections (stat cards).
     *
     * @param list<array> $sections sections()
     */
    public static function totals(array $sections): array
    {
        $left = static fn (array $tasks) => count(array_filter($tasks, static fn ($t) => ! $t['done']));

        return [
            'reviewed'       => count(array_filter($sections, static fn ($s) => $s['state'] === 'reviewed')),
            'sections'       => count($sections),
            'brokenLeft'     => array_sum(array_map(static fn ($s) => $left($s['brokenLinks']), $sections)),
            'brokenSections' => count(array_filter($sections, static fn ($s) => $left($s['brokenLinks']) > 0)),
            'oldLeft'        => array_sum(array_map(static fn ($s) => $left($s['oldMaterials']), $sections)),
            'tasksDone'      => array_sum(array_column($sections, 'tasksDone')),
            'tasksTotal'     => array_sum(array_column($sections, 'tasksTotal')),
        ];
    }

    /** Records a finished link / old task for this semester (once per material). */
    public function recordTask(string $task, array $material, int $userId, ?string $note = null): void
    {
        $this->db->query(
            'INSERT IGNORE INTO semester_tasks (term, task, material_id, category_id, done_by, note) VALUES (?, ?, ?, ?, ?, ?)',
            [self::term()['key'], $task, (int) $material['material_id'], (int) $material['category_id'], $userId, $note]
        );
    }

    /** Marks a section as reviewed for this semester. @return bool False if it already was */
    public function markReviewed(int $categoryId, int $userId): bool
    {
        $this->db->query(
            'INSERT IGNORE INTO semester_reviews (term, category_id, reviewed_by) VALUES (?, ?, ?)',
            [self::term()['key'], $categoryId, $userId]
        );

        return $this->db->affectedRows() === 1;
    }

    private function linkTask(array $m, bool $done, ?string $note, string $today): array
    {
        return [
            'id'          => (int) $m['material_id'],
            'fileName'    => $m['title'] ?: $m['file_name'],
            'yearLevel'   => $m['year_level_name'] ?? 'All years',
            'link'        => (string) $m['file_path'] !== '' ? (string) $m['file_path'] : '(no file)',
            'problem'     => 'File missing on the server',
            'lastChecked' => $done ? substr((string) $m['done_at'], 0, 10) : $today, // checked when the page loads
            'done'        => $done,
            'doneNote'    => $note,
        ];
    }

    private function oldTask(array $m, bool $done): array
    {
        return [
            'id'        => (int) $m['material_id'],
            'fileName'  => $m['title'] ?: $m['file_name'],
            'yearLevel' => $m['year_level_name'] ?? 'All years',
            'type'      => strtoupper((string) $m['file_type']),
            'reason'    => 'Uploaded more than a year ago. Check that it is still current.',
            'uploaded'  => (string) $m['created_at'],
            'done'      => $done,
        ];
    }
}
