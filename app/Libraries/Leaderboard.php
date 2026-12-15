<?php

namespace App\Libraries;

use App\Models\LeaderboardModel;

/**
 * Everything the "Top contributors" board shows, for the student library and the council pages.
 *
 * Students see short names ("Maria S." or a nickname) and where they themselves stand;
 * council members see full names and email addresses (they already see them on every review).
 */
class Leaderboard
{
    /**
     * @param string      $period     'week' | 'month' (anything else = 'week')
     * @param int|null    $me         signed-in student, for "your standing" (null = no card)
     * @param bool        $fullNames  council view: full name + email
     * @param string      $fileUrl    where a "most loved" file opens, with {id} for the material id
     */
    public static function build(string $period, ?int $me, bool $fullNames, string $fileUrl): array
    {
        $period = array_key_exists($period, LeaderboardModel::PERIODS) ? $period : 'week';
        $model  = new LeaderboardModel();
        $range  = $model->range($period);
        $board  = $model->board($range['from'], $range['to']);
        $before = $model->board($range['prevFrom'], $range['prevTo']);

        $emails = $fullNames ? self::emails(array_column($board, 'user_id')) : [];
        $names  = [];
        $rows   = array_map(static function (array $r) use ($me, $fullNames, $emails, &$names) {
            $names[$r['user_id']] = $fullNames ? self::fullName($r) : self::publicName($r);

            return $r + [
                'name'     => $names[$r['user_id']],
                'email'    => $emails[$r['user_id']] ?? '',
                'initials' => strtoupper(mb_substr($r['first_name'] ?: '?', 0, 1) . mb_substr($r['last_name'], 0, 1)),
                'isMe'     => $me !== null && $r['user_id'] === $me,
            ];
        }, $board);

        $mine = null;
        foreach ($rows as $i => $r) {
            if ($r['isMe']) {
                $above = $i > 0 ? $rows[$i - 1] : null;
                $mine  = $r + ['gap' => $above !== null && $above['rank'] < $r['rank'] ? $above['points'] - $r['points'] + 1 : 0];
            }
        }

        $sum = static fn (array $list, string $key) => array_sum(array_column($list, $key));

        return [
            'period'   => $period,
            'periods'  => LeaderboardModel::PERIODS,
            'range'    => $range,
            'rows'     => $rows,
            'podium'   => array_slice($rows, 0, 3),
            'mine'     => $mine,
            'showMine' => $me !== null,
            'topFiles' => array_map(static fn (array $f) => $f + [
                'by'  => $names[$f['submitted_by']] ?? 'A contributor',
                'url' => str_replace('{id}', (string) $f['material_id'], $fileUrl),
            ], $model->topFiles($range['from'], $range['to'])),
            'stats'    => [
                'files'        => [$sum($board, 'files'), $sum($before, 'files')],
                'contributors' => [count($board), count($before)],
                'hearts'       => [$sum($board, 'hearts'), $sum($before, 'hearts')],
                'saves'        => [$sum($board, 'saves'), $sum($before, 'saves')],
            ],
            'points'   => [
                'file'  => LeaderboardModel::POINTS_FILE,
                'save'  => LeaderboardModel::POINTS_SAVE,
                'heart' => LeaderboardModel::POINTS_HEART,
            ],
        ];
    }

    /** "Maria S." (or the nickname they chose): never a full name or email for students. */
    public static function publicName(array $r): string
    {
        if (($r['nickname'] ?? null) !== null) {
            return $r['nickname'];
        }
        $first = $r['first_name'] !== '' ? $r['first_name'] : 'Student';

        return $r['last_name'] !== '' ? $first . ' ' . mb_strtoupper(mb_substr($r['last_name'], 0, 1)) . '.' : $first;
    }

    private static function fullName(array $r): string
    {
        return trim($r['first_name'] . ' ' . $r['last_name']) ?: 'Unknown';
    }

    /** @return array<int, string> */
    private static function emails(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = db_connect()->table('users')->select('user_id, email')->whereIn('user_id', $ids)->get()->getResultArray();

        return array_column($rows, 'email', 'user_id');
    }
}
