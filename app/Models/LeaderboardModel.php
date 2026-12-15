<?php

namespace App\Models;

use CodeIgniter\Model;
use DateTimeImmutable;

/**
 * Top contributors: who shared the most useful notes this week or this month.
 *
 * Points in a period (only Contributors' own shared files count, not council uploads):
 *   - a file of theirs was published in the period     → POINTS_FILE each
 *   - a signed-in student saved one of their files     → POINTS_SAVE each
 *   - a signed-in student gave one of their files a ♥  → POINTS_HEART each
 * Guest hearts and a contributor's hearts / saves on their own files do not count, so the
 * board cannot be pushed up from one browser.
 *
 * Periods follow the database clock (CURDATE()), the same clock that writes the timestamps.
 * A week runs Monday to Sunday; a month is the calendar month.
 */
class LeaderboardModel extends Model
{
    public const POINTS_FILE  = 10;
    public const POINTS_SAVE  = 3;
    public const POINTS_HEART = 1;

    public const PERIODS = ['week' => 'This week', 'month' => 'This month'];

    /**
     * Published files shared by active Contributors, one row per material, with when it was published
     * (the last approval; the submission's update time if it has no approval rows).
     */
    private const PUBLISHED = "SELECT s.material_id, s.submitted_by, MAX(s.published_at) AS published_at
          FROM (SELECT sb.material_id, sb.submitted_by,
                       COALESCE((SELECT MAX(a.reviewed_at) FROM approvals a WHERE a.submission_id = sb.submission_id),
                                sb.updated_at) AS published_at
                  FROM submissions sb
                  JOIN materials m ON m.material_id = sb.material_id AND m.archived_at IS NULL
                  JOIN users u ON u.user_id = sb.submitted_by AND u.account_status = 'active'
                  JOIN user_roles ur ON ur.user_id = u.user_id
                  JOIN roles r ON r.role_id = ur.role_id AND r.role_name = 'Contributor'
                 WHERE sb.submission_status = 'Published') s
         GROUP BY s.material_id, s.submitted_by";

    /**
     * Start (inclusive) and end (exclusive) of this period and the one before, as 'Y-m-d H:i:s'.
     *
     * @return array{from: string, to: string, prevFrom: string, prevTo: string, label: string, prevLabel: string}
     */
    public function range(string $period): array
    {
        $today = new DateTimeImmutable((string) ($this->db->query('SELECT CURDATE() AS d')->getRow()->d ?? 'today'));

        if ($period === 'month') {
            $from = $today->modify('first day of this month');
            $to   = $from->modify('+1 month');
            $prev = $from->modify('-1 month');

            return $this->format($from, $to, $prev, $from->format('F Y'), 'last month');
        }

        $from = $today->modify('-' . ((int) $today->format('N') - 1) . ' days'); // Monday
        $to   = $from->modify('+7 days');
        $prev = $from->modify('-7 days');
        $last = $to->modify('-1 day');
        $label = $from->format('M j') . ' – ' . ($from->format('n') === $last->format('n') ? $last->format('j') : $last->format('M j')) . ', ' . $last->format('Y');

        return $this->format($from, $to, $prev, $label, 'last week');
    }

    private function format(DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $prev, string $label, string $prevLabel): array
    {
        return [
            'from'      => $from->format('Y-m-d 00:00:00'),
            'to'        => $to->format('Y-m-d 00:00:00'),
            'prevFrom'  => $prev->format('Y-m-d 00:00:00'),
            'prevTo'    => $from->format('Y-m-d 00:00:00'),
            'label'     => $label,
            'prevLabel' => $prevLabel,
        ];
    }

    /**
     * Everyone with points between $from and $to, best first. Equal points share a rank.
     *
     * @return list<array{user_id: int, rank: int, first_name: string, last_name: string, nickname: ?string,
     *                    files: int, hearts: int, saves: int, points: int}>
     */
    public function board(string $from, string $to): array
    {
        $files  = $this->perUser(
            'SELECT p.submitted_by AS uid, COUNT(*) AS n FROM (' . self::PUBLISHED . ') p
              WHERE p.published_at >= ? AND p.published_at < ? GROUP BY p.submitted_by',
            [$from, $to]
        );
        $hearts = $this->reactions('material_likes', $from, $to);
        $saves  = $this->reactions('material_bookmarks', $from, $to);

        $ids = array_keys($files + $hearts + $saves);
        if ($ids === []) {
            return [];
        }

        $users = $this->db->table('users')
            ->select('user_id, first_name, Last_name, nickname')
            ->whereIn('user_id', $ids)
            ->get()->getResultArray();

        $rows = array_map(static function (array $u) use ($files, $hearts, $saves) {
            $id = (int) $u['user_id'];
            $f  = $files[$id] ?? 0;
            $h  = $hearts[$id] ?? 0;
            $s  = $saves[$id] ?? 0;

            return [
                'user_id'    => $id,
                'rank'       => 0,
                'first_name' => trim((string) $u['first_name']),
                'last_name'  => trim((string) $u['Last_name']),
                'nickname'   => $u['nickname'] !== null && trim($u['nickname']) !== '' ? trim($u['nickname']) : null,
                'files'      => $f,
                'hearts'     => $h,
                'saves'      => $s,
                'points'     => $f * self::POINTS_FILE + $s * self::POINTS_SAVE + $h * self::POINTS_HEART,
            ];
        }, $users);

        usort($rows, static fn (array $a, array $b) => [$b['points'], $b['files'], $b['saves'], $a['first_name'], $a['user_id']]
            <=> [$a['points'], $a['files'], $a['saves'], $b['first_name'], $b['user_id']]);

        // 1, 2, 2, 4: equal points share a place
        $prev = null;
        foreach ($rows as $i => &$r) {
            $r['rank'] = $prev !== null && $prev['points'] === $r['points'] ? $prev['rank'] : $i + 1;
            $prev      = $r;
        }
        unset($r);

        return $rows;
    }

    /**
     * Files that got the most hearts and saves between $from and $to.
     *
     * @return list<array{material_id: int, title: string, submitted_by: int, hearts: int, saves: int}>
     */
    public function topFiles(string $from, string $to, int $limit = 5): array
    {
        $sql = 'SELECT t.* FROM (
                    SELECT p.material_id, p.submitted_by, m.title,
                           (SELECT COUNT(*) FROM material_likes l
                             WHERE l.material_id = p.material_id AND l.user_id <> p.submitted_by
                               AND l.created_at >= ? AND l.created_at < ?) AS hearts,
                           (SELECT COUNT(*) FROM material_bookmarks b
                             WHERE b.material_id = p.material_id AND b.user_id <> p.submitted_by
                               AND b.created_at >= ? AND b.created_at < ?) AS saves
                      FROM (' . self::PUBLISHED . ') p
                      JOIN materials m ON m.material_id = p.material_id
                ) t
                 WHERE t.hearts + t.saves > 0
                 ORDER BY t.saves * ' . self::POINTS_SAVE . ' + t.hearts * ' . self::POINTS_HEART . ' DESC, t.saves DESC, t.title
                 LIMIT ' . max(1, $limit);

        return array_map(static fn (array $r) => [
            'material_id'  => (int) $r['material_id'],
            'title'        => (string) $r['title'],
            'submitted_by' => (int) $r['submitted_by'],
            'hearts'       => (int) $r['hearts'],
            'saves'        => (int) $r['saves'],
        ], $this->db->query($sql, [$from, $to, $from, $to])->getResultArray());
    }

    /** @return array<int, int> contributor user_id => hearts or saves other students gave their files */
    private function reactions(string $table, string $from, string $to): array
    {
        return $this->perUser(
            'SELECT p.submitted_by AS uid, COUNT(*) AS n
               FROM ' . $table . ' x
               JOIN (' . self::PUBLISHED . ') p ON p.material_id = x.material_id
              WHERE x.user_id <> p.submitted_by AND x.created_at >= ? AND x.created_at < ?
              GROUP BY p.submitted_by',
            [$from, $to]
        );
    }

    /** @return array<int, int> */
    private function perUser(string $sql, array $binds): array
    {
        $out = [];
        foreach ($this->db->query($sql, $binds)->getResultArray() as $r) {
            $out[(int) $r['uid']] = (int) $r['n'];
        }

        return $out;
    }
}
