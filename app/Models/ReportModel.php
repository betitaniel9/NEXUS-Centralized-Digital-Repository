<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Reports on library files (material_reports): a signed-in student says a file won't open,
 * has wrong details, is inappropriate, breaks copyright, or something else.
 * Every Student Council role sees them on the Reports page and resolves or dismisses each one.
 */
class ReportModel extends Model
{
    protected $table         = 'material_reports';
    protected $primaryKey    = 'report_id';
    protected $returnType    = 'array';
    protected $allowedFields = ['material_id', 'user_id', 'reason', 'details', 'status', 'handled_by', 'handled_note', 'handled_at'];

    /** reason => [label, icon] */
    public const REASONS = [
        'broken'        => ["It won't open or download", 'fa-solid fa-link-slash'],
        'wrong_info'    => ['Wrong title, section or subject', 'fa-solid fa-tag'],
        'inappropriate' => ['Inappropriate or offensive', 'fa-solid fa-triangle-exclamation'],
        'copyright'     => ["Copyrighted or not theirs to share", 'fa-solid fa-copyright'],
        'other'         => ['Something else', 'fa-regular fa-comment'],
    ];

    public const STATUSES = ['open' => 'Open', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'];

    /** Most reports one student may send in an hour (stops floods). */
    public const PER_HOUR = 5;

    public const MAX_DETAILS = 1000;

    /** An open report from this student on this file (they can't stack duplicates). */
    public function openBy(int $userId, int $materialId): ?array
    {
        return $this->where(['user_id' => $userId, 'material_id' => $materialId, 'status' => 'open'])->first();
    }

    public function sentLastHour(int $userId): int
    {
        return $this->where('user_id', $userId)
            ->where('created_at >= NOW() - INTERVAL 1 HOUR', null, false)
            ->countAllResults();
    }

    public function openCount(): int
    {
        return $this->where('status', 'open')->countAllResults();
    }

    /**
     * Reports with the file, the reporter and whoever handled it, newest first (open ones first).
     *
     * @param string $status '' (all) | open | resolved | dismissed
     */
    public function listing(string $status = ''): array
    {
        $b = $this->db->table('material_reports r')
            ->select("r.*, m.title, m.file_name, m.file_path, m.file_type, m.file_size, m.uploaded_by, m.archived_at,
                      c.category_name, y.year_level_name, s.subject_name,
                      u.first_name, u.Last_name, u.email,
                      h.first_name AS handler_first, h.Last_name AS handler_last,
                      (SELECT COUNT(*) FROM material_reports r2 WHERE r2.material_id = r.material_id AND r2.status = 'open') AS open_on_file", false)
            ->join('materials m', 'm.material_id = r.material_id')
            ->join('categories c', 'c.category_id = m.category_id')
            ->join('year_levels y', 'y.year_level_id = m.year_level_id', 'left')
            ->join('subjects s', 's.subject_id = m.subject_id', 'left')
            ->join('users u', 'u.user_id = r.user_id', 'left')
            ->join('users h', 'h.user_id = r.handled_by', 'left');

        if (isset(self::STATUSES[$status])) {
            $b->where('r.status', $status);
        }

        return $b->orderBy("r.status = 'open'", 'DESC', false)
            ->orderBy('r.created_at', 'DESC')
            ->orderBy('r.report_id', 'DESC')
            ->get()->getResultArray();
    }

    /** @return array<string, int> status => count */
    public function countsByStatus(): array
    {
        $rows = $this->db->table($this->table)->select('status, COUNT(*) AS n')->groupBy('status')->get()->getResultArray();

        return array_map('intval', array_column($rows, 'n', 'status')) + ['open' => 0, 'resolved' => 0, 'dismissed' => 0];
    }
}
