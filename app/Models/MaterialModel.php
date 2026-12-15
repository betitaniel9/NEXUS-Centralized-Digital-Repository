<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;

/**
 * Learning materials.
 *
 * The student library only shows materials students are allowed to see:
 * - materials whose latest submission is 'Published', or
 * - materials with no submission at all (added directly by the Council).
 *
 * Library structure (all taken from the materials row itself):
 *   Category → Year level (NULL = "All years") → Subject (NULL = "General") → files
 * Year / subject id 0 below means "the NULL group".
 */
class MaterialModel extends Model
{
    protected $table         = 'materials';
    protected $primaryKey    = 'material_id';
    protected $returnType    = 'array';
    protected $allowedFields = [
        'title', 'description', 'category_id', 'subject_id', 'year_level_id', 'folder_id',
        'uploaded_by', 'file_name', 'file_path', 'file_type', 'file_size', 'archived_at',
    ];

    /**
     * Deletes a material for good: its submissions (their approvals go with them), likes,
     * bookmarks, semester tasks, then the stored file. activity_logs keep their history.
     *
     * @return bool False when the database refused (nothing is deleted then)
     */
    public function deleteWithHistory(array $material): bool
    {
        $id = (int) $material['material_id'];
        $db = $this->db;

        $db->transBegin();
        try {
            $db->table('submissions')->where('material_id', $id)->delete(); // approvals: ON DELETE CASCADE
            $db->table('materials')->where('material_id', $id)->delete();   // likes, bookmarks, tasks: CASCADE
            if ($db->affectedRows() !== 1 || $db->transStatus() === false) {
                $db->transRollback();

                return false;
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Delete material ' . $id . ': ' . $e->getMessage());

            return false;
        }

        \App\Libraries\MaterialFiles::discard($material); // nothing for links or files already gone

        return true;
    }

    // created_at / updated_at are filled by the database itself.
    protected $useTimestamps = false;

    /** Sort keys offered on the student pages → ORDER BY. */
    public const SORTS = [
        'newest' => ['Newest',   'm.created_at DESC, m.material_id DESC'],
        'oldest' => ['Oldest',   'm.created_at ASC, m.material_id ASC'],
        'name'   => ['Name A–Z', 'm.title ASC'],
        'size'   => ['Largest',  'm.file_size DESC'],
        'liked'  => ['Most liked', '(SELECT COUNT(*) FROM material_likes ml WHERE ml.material_id = m.material_id) DESC, m.created_at DESC'],
    ];

    /**
     * ORDER BY for sections: the 8 landing-page sections in their landing order (Config\Nexus::$sections),
     * then any other section by id.
     */
    private function sectionOrder(string $nameColumn): string
    {
        $names = implode(', ', array_map(fn ($n) => $this->db->escape($n), array_keys(config('Nexus')->sections)));
        $idColumn = str_replace('category_name', 'category_id', $nameColumn);

        return "FIELD({$nameColumn}, {$names}) = 0, FIELD({$nameColumn}, {$names}), {$idColumn}";
    }

    /** Base query: published materials with their category / year level / subject names. */
    private function published(): BaseBuilder
    {
        return $this->db->table('materials m')
            ->join('categories c', 'c.category_id = m.category_id')
            ->join('year_levels y', 'y.year_level_id = m.year_level_id', 'left')
            ->join('subjects s', 's.subject_id = m.subject_id', 'left')
            ->where('m.archived_at IS NULL') // removed in the semester review
            ->where(
                "COALESCE((SELECT sb.submission_status FROM submissions sb
                           WHERE sb.material_id = m.material_id
                           ORDER BY sb.submitted_at DESC, sb.submission_id DESC LIMIT 1), 'Published') = 'Published'",
                null,
                false
            );
    }

    /** Limits a query to one year level (0 = no year level) and/or subject (0 = no subject). */
    private function inGroup(BaseBuilder $b, ?int $yearId, ?int $subjectId): BaseBuilder
    {
        if ($yearId !== null) {
            $yearId === 0 ? $b->where('m.year_level_id IS NULL') : $b->where('m.year_level_id', $yearId);
        }
        if ($subjectId !== null) {
            $subjectId === 0 ? $b->where('m.subject_id IS NULL') : $b->where('m.subject_id', $subjectId);
        }

        return $b;
    }

    /**
     * Every category with its number of published files and year-level folders.
     *
     * @return list<array{id: int, name: string, description: ?string, files: int, folders: int}>
     */
    public function categorySummaries(): array
    {
        $counts = $this->published()
            ->select('m.category_id, COUNT(*) AS files, COUNT(DISTINCT COALESCE(m.year_level_id, 0)) AS folders')
            ->groupBy('m.category_id')
            ->get()->getResultArray();
        $counts = array_column($counts, null, 'category_id');

        $categories = $this->db->table('categories')
            ->orderBy($this->sectionOrder('category_name'), '', false)
            ->get()->getResultArray();

        return array_map(static fn (array $c) => [
            'id'          => (int) $c['category_id'],
            'name'        => $c['category_name'],
            'description' => $c['description'],
            'files'       => (int) ($counts[$c['category_id']]['files'] ?? 0),
            'folders'     => (int) ($counts[$c['category_id']]['folders'] ?? 0),
        ], $categories);
    }

    /**
     * Dropdown options for forms and filters.
     *
     * @return array{repositories: list<array{id:int,name:string}>, yearLevels: list<array{id:int,name:string}>, subjects: list<array{id:int,name:string}>}
     */
    public function options(): array
    {
        $map = static fn (array $rows, string $id, string $name, ?string $code = null) => array_map(
            static fn (array $r) => [
                'id'   => (int) $r[$id],
                'name' => ($code !== null && $r[$code] ? $r[$code] . ' · ' : '') . $r[$name],
            ],
            $rows
        );

        return [
            'repositories' => $map($this->db->table('categories')->orderBy($this->sectionOrder('category_name'), '', false)->get()->getResultArray(), 'category_id', 'category_name'),
            'yearLevels'   => $map($this->db->table('year_levels')->orderBy('year_level_id')->get()->getResultArray(), 'year_level_id', 'year_level_name'),
            'subjects'     => $map($this->db->table('subjects')->orderBy('subject_name')->get()->getResultArray(), 'subject_id', 'subject_name', 'subject_code'),
        ];
    }

    /**
     * Sections (categories) with how many materials each has, for the committee "Sections" panel.
     *
     * @return list<array{id: int, name: string, files: int}>
     */
    public function sectionsWithCounts(): array
    {
        $rows = $this->db->table('categories c')
            ->select('c.category_id, c.category_name, COUNT(m.material_id) AS files')
            ->join('materials m', 'm.category_id = c.category_id', 'left')
            ->groupBy('c.category_id, c.category_name')
            ->orderBy($this->sectionOrder('c.category_name'), '', false)
            ->get()->getResultArray();

        return array_map(static fn (array $r) => [
            'id' => (int) $r['category_id'], 'name' => $r['category_name'], 'files' => (int) $r['files'],
        ], $rows);
    }

    /**
     * Adds a section, year level or subject.
     *
     * @param 'categories'|'year_levels'|'subjects' $table
     * @return int|false New id
     */
    public function addFolder(string $table, array $data)
    {
        if (! in_array($table, ['categories', 'year_levels', 'subjects'], true)) {
            return false;
        }

        return $this->db->table($table)->insert($data) ? (int) $this->db->insertID() : false;
    }

    /** Year levels (1st–4th year) in order: the folders inside every repository. */
    public function yearLevels(): array
    {
        return array_map(static fn (array $r) => ['id' => (int) $r['year_level_id'], 'name' => $r['year_level_name']],
            $this->db->table('year_levels')->orderBy('year_level_id')->get()->getResultArray());
    }

    /** Every material in a repository (published or not, archived too): a repository with any can't be deleted. */
    public function countInCategory(int $id): int
    {
        return $this->db->table('materials')->where('category_id', $id)->countAllResults();
    }

    /**
     * Deletes an empty repository. Its semester-review rows go with it (ON DELETE CASCADE).
     *
     * @return bool False when it still holds materials or the database refused
     */
    public function deleteCategory(int $id): bool
    {
        if ($this->countInCategory($id) > 0) {
            return false;
        }

        try {
            $this->db->table('categories')->where('category_id', $id)->delete();
        } catch (\Throwable $e) {
            log_message('error', 'Delete repository ' . $id . ': ' . $e->getMessage());

            return false;
        }

        return $this->db->affectedRows() === 1;
    }

    /** Renames a repository (category) and / or changes its description. */
    public function updateCategory(int $id, array $data): bool
    {
        $data = array_intersect_key($data, array_flip(['category_name', 'description']));

        return $data !== [] && $this->db->table('categories')->where('category_id', $id)->update($data);
    }

    public function findCategory(int $id): ?array
    {
        return $this->db->table('categories')->where('category_id', $id)->get()->getRowArray();
    }

    public function findYearLevel(int $id): ?array
    {
        return $this->db->table('year_levels')->where('year_level_id', $id)->get()->getRowArray();
    }

    public function findSubject(int $id): ?array
    {
        return $this->db->table('subjects')->where('subject_id', $id)->get()->getRowArray();
    }

    /**
     * Year-level folders inside a category.
     *
     * @return list<array{id: int, name: ?string, files: int, folders: int}> id 0 / name null = "All years"
     */
    public function yearFolders(int $categoryId): array
    {
        $rows = $this->published()
            ->select('COALESCE(m.year_level_id, 0) AS id, y.year_level_name AS name,
                      COUNT(*) AS files, COUNT(DISTINCT COALESCE(m.subject_id, 0)) AS folders', false)
            ->where('m.category_id', $categoryId)
            ->groupBy('m.year_level_id, y.year_level_name')
            ->orderBy('m.year_level_id IS NULL', 'ASC', false)
            ->orderBy('m.year_level_id', 'ASC')
            ->get()->getResultArray();

        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'name' => $r['name'], 'files' => (int) $r['files'], 'folders' => (int) $r['folders'],
        ], $rows);
    }

    /**
     * Subject folders inside a category + year level.
     *
     * @return list<array{id: int, name: ?string, code: ?string, files: int}> id 0 / name null = "General"
     */
    public function subjectFolders(int $categoryId, int $yearId): array
    {
        $b = $this->published()
            ->select('COALESCE(m.subject_id, 0) AS id, s.subject_name AS name, s.subject_code AS code, COUNT(*) AS files', false)
            ->where('m.category_id', $categoryId);

        $rows = $this->inGroup($b, $yearId, null)
            ->groupBy('m.subject_id, s.subject_name, s.subject_code')
            ->orderBy('m.subject_id IS NULL', 'ASC', false)
            ->orderBy('s.subject_name', 'ASC')
            ->get()->getResultArray();

        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'name' => $r['name'], 'code' => $r['code'], 'files' => (int) $r['files'],
        ], $rows);
    }

    /**
     * Published files, either inside one folder or matching a search.
     *
     * @param array{category?: int, year?: int, subject?: int, q?: string, sort?: string, limit?: int} $opts
     */
    public function files(array $opts): array
    {
        $b = $this->published()->select(
            'm.material_id, m.title, m.description, m.file_name, m.file_path, m.file_type, m.file_size, m.created_at,
             m.category_id, c.category_name, m.year_level_id, y.year_level_name, m.subject_id, s.subject_name, s.subject_code'
        )
            // Quick details: who shared it (a Contributor, or the council) and when it was published
            ->select("u.first_name AS by_first, u.Last_name AS by_last, u.nickname AS by_nickname,
                      EXISTS(SELECT 1 FROM user_roles bur JOIN roles br ON br.role_id = bur.role_id
                              WHERE bur.user_id = m.uploaded_by AND br.role_name = 'Contributor') AS by_contributor,
                      (SELECT MAX(pa.reviewed_at) FROM approvals pa JOIN submissions psb ON psb.submission_id = pa.submission_id
                        WHERE psb.material_id = m.material_id AND psb.submission_status = 'Published') AS published_at", false)
            ->join('users u', 'u.user_id = m.uploaded_by', 'left');

        if (isset($opts['category'])) {
            $b->where('m.category_id', $opts['category']);
        }
        // Only the materials this user bookmarked ("Saved" page)
        if (isset($opts['savedBy'])) {
            $b->join('material_bookmarks bm', 'bm.material_id = m.material_id AND bm.user_id = ' . (int) $opts['savedBy']);
        }
        $this->inGroup($b, $opts['year'] ?? null, $opts['subject'] ?? null);

        $q = trim($opts['q'] ?? '');
        if ($q !== '') {
            $b->groupStart()
                ->like('m.title', $q)
                ->orLike('m.file_name', $q)
                ->orLike('m.description', $q)
                ->orLike('c.category_name', $q)
                ->orLike('y.year_level_name', $q)
                ->orLike('s.subject_name', $q)
                ->orLike('s.subject_code', $q)
                ->groupEnd();
        }

        $sort = self::SORTS[$opts['sort'] ?? 'newest'] ?? self::SORTS['newest'];

        $b->orderBy($sort[1], '', false);
        if (! empty($opts['limit'])) {
            $b->limit((int) $opts['limit']);
        }

        return $b->get()->getResultArray();
    }

    /** One published file, or null if it does not exist or students may not see it. */
    public function findPublished(int $id): ?array
    {
        return $this->published()
            ->select('m.*')
            ->where('m.material_id', $id)
            ->get()->getRowArray();
    }
}
