<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Likes and bookmarks ("Saved") on published materials.
 *
 * - Likes: anyone. Signed-in students → material_likes (one per account);
 *   guests → material_guest_likes, keyed by a random id kept in a cookie (one per browser).
 *   Signing in moves a browser's guest likes onto the account (claimGuestLikes()).
 * - Bookmarks: signed-in students only → material_bookmarks.
 */
class InteractionModel extends Model
{
    /** kind => table, for signed-in students */
    public const TABLES = [
        'like' => 'material_likes',
        'save' => 'material_bookmarks',
    ];

    public const GUEST_TABLE = 'material_guest_likes';

    /** A guest id is 32 lowercase hex characters (random_bytes(16)). */
    public static function isGuestKey(?string $key): bool
    {
        return is_string($key) && preg_match('/^[a-f0-9]{32}$/', $key) === 1;
    }

    /**
     * Turns a like / bookmark on or off for a signed-in student.
     *
     * @param 'like'|'save' $kind
     * @return bool Whether it is on now
     */
    public function toggle(string $kind, int $userId, int $materialId): bool
    {
        return $this->flip(self::TABLES[$kind], 'user_id', $userId, $materialId);
    }

    /** Turns a guest's like on or off. @return bool Whether it is liked now */
    public function toggleGuestLike(string $guestKey, int $materialId): bool
    {
        return $this->flip(self::GUEST_TABLE, 'guest_key', $guestKey, $materialId);
    }

    private function flip(string $table, string $owner, int|string $ownerId, int $materialId): bool
    {
        $where = [$owner => $ownerId, 'material_id' => $materialId];

        if ($this->db->table($table)->where($where)->countAllResults() > 0) {
            $this->db->table($table)->where($where)->delete();

            return false;
        }

        // INSERT IGNORE: a double click that arrives twice must not fail on the primary key
        $this->db->query('INSERT IGNORE INTO ' . $this->db->protectIdentifiers($table)
            . ' (' . $this->db->protectIdentifiers($owner) . ', material_id) VALUES (?, ?)', [$ownerId, $materialId]);

        return true;
    }

    /** Likes from accounts and from guests. */
    public function likeCount(int $materialId): int
    {
        return $this->db->table('material_likes')->where('material_id', $materialId)->countAllResults()
            + $this->db->table(self::GUEST_TABLE)->where('material_id', $materialId)->countAllResults();
    }

    /**
     * After signing in: this browser's guest likes become the account's likes
     * (skipping ones the account already has), so nothing is counted twice.
     */
    public function claimGuestLikes(string $guestKey, int $userId): void
    {
        if (! self::isGuestKey($guestKey)) {
            return;
        }

        $this->db->query(
            'INSERT IGNORE INTO material_likes (user_id, material_id, created_at)
             SELECT ?, material_id, created_at FROM material_guest_likes WHERE guest_key = ?',
            [$userId, $guestKey]
        );
        $this->db->table(self::GUEST_TABLE)->where('guest_key', $guestKey)->delete();
    }

    /**
     * How many accounts saved each material.
     *
     * @param list<int> $materialIds
     * @return array<int, int> material_id => saves
     */
    public function saveCounts(array $materialIds): array
    {
        if ($materialIds === []) {
            return [];
        }

        $rows = $this->db->table('material_bookmarks')
            ->select('material_id, COUNT(*) AS total')
            ->whereIn('material_id', $materialIds)
            ->groupBy('material_id')
            ->get()->getResultArray();

        return array_map('intval', array_column($rows, 'total', 'material_id'));
    }

    /**
     * Like counts, and what this visitor liked / saved, for a list of materials.
     *
     * @param list<int> $materialIds
     * @return array{likes: array<int, int>, liked: array<int, true>, saved: array<int, true>}
     */
    public function forMaterials(array $materialIds, ?int $userId, ?string $guestKey = null): array
    {
        $out = ['likes' => [], 'liked' => [], 'saved' => []];
        if ($materialIds === []) {
            return $out;
        }

        foreach (['material_likes', self::GUEST_TABLE] as $table) {
            $rows = $this->db->table($table)
                ->select('material_id, COUNT(*) AS total')
                ->whereIn('material_id', $materialIds)
                ->groupBy('material_id')
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $id = (int) $r['material_id'];
                $out['likes'][$id] = ($out['likes'][$id] ?? 0) + (int) $r['total'];
            }
        }

        $mine = [];
        if ($userId !== null) {
            $mine = ['liked' => ['material_likes', 'user_id', $userId], 'saved' => ['material_bookmarks', 'user_id', $userId]];
        } elseif (self::isGuestKey($guestKey)) {
            $mine = ['liked' => [self::GUEST_TABLE, 'guest_key', $guestKey]];
        }

        foreach ($mine as $key => [$table, $owner, $ownerId]) {
            $ids = $this->db->table($table)->select('material_id')
                ->where($owner, $ownerId)->whereIn('material_id', $materialIds)
                ->get()->getResultArray();
            foreach ($ids as $r) {
                $out[$key][(int) $r['material_id']] = true;
            }
        }

        return $out;
    }
}
