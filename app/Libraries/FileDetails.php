<?php

namespace App\Libraries;

/**
 * Who shared a file and how its review has gone so far: the side panel of the council
 * "View file" pop-up (Approvals, Review queue, Library files).
 *
 * One call per page, for all its files: forMaterials([material ids]) → material_id => details.
 * The person is the submitter of the file's latest submission, or the uploader when the file
 * was added without one.
 */
class FileDetails
{
    /**
     * @param list<int> $materialIds
     * @return array<int, array{person: ?array, description: string, note: string, history: list<array>}>
     */
    public static function forMaterials(array $materialIds): array
    {
        $materialIds = array_values(array_unique(array_filter(array_map('intval', $materialIds))));
        if ($materialIds === []) {
            return [];
        }
        $db = db_connect();

        // Each file with its latest submission
        $files = $db->query(
            'SELECT m.material_id, m.description, m.uploaded_by,
                    sb.submission_id, sb.submitted_by, sb.submission_notes
               FROM materials m
               LEFT JOIN submissions sb ON sb.submission_id = (
                    SELECT sb2.submission_id FROM submissions sb2 WHERE sb2.material_id = m.material_id
                     ORDER BY sb2.submitted_at DESC, sb2.submission_id DESC LIMIT 1)
              WHERE m.material_id IN ?',
            [$materialIds]
        )->getResultArray();

        $personIds     = [];
        $submissionIds = [];
        foreach ($files as $f) {
            $personIds[] = (int) ($f['submitted_by'] ?? $f['uploaded_by']);
            if ($f['submission_id'] !== null) {
                $submissionIds[] = (int) $f['submission_id'];
            }
        }

        $people  = self::people(array_values(array_unique($personIds)));
        $history = self::history($submissionIds);

        $out = [];
        foreach ($files as $f) {
            $who = (int) ($f['submitted_by'] ?? $f['uploaded_by']);
            $out[(int) $f['material_id']] = [
                'person'      => $people[$who] ?? null,
                'description' => trim((string) $f['description']),
                'note'        => trim((string) ($f['submission_notes'] ?? '')),
                'history'     => $f['submission_id'] !== null ? ($history[(int) $f['submission_id']] ?? []) : [],
            ];
        }

        return $out;
    }

    /** @return array<int, array> user_id => name, email, SR code, roles, joined, files shared / published */
    private static function people(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = db_connect()->query(
            "SELECT u.user_id, u.first_name, u.Last_name, u.email, u.account_status, u.date_registered,
                    (SELECT GROUP_CONCAT(r.role_name ORDER BY r.role_id SEPARATOR ', ')
                       FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id
                      WHERE ur.user_id = u.user_id) AS roles,
                    (SELECT COUNT(*) FROM submissions s WHERE s.submitted_by = u.user_id) AS shared,
                    (SELECT COUNT(*) FROM submissions s WHERE s.submitted_by = u.user_id
                        AND s.submission_status = 'Published') AS published,
                    (SELECT COUNT(*) FROM submissions s WHERE s.submitted_by = u.user_id
                        AND s.submission_status IN ('Revision Required', 'Rejected')) AS returned
               FROM users u
              WHERE u.user_id IN ?",
            [$ids]
        )->getResultArray();

        $out = [];
        foreach ($rows as $u) {
            $name = trim($u['first_name'] . ' ' . $u['Last_name']) ?: 'Unknown';
            $out[(int) $u['user_id']] = [
                'name'      => $name,
                'initials'  => strtoupper(mb_substr((string) $u['first_name'], 0, 1) . mb_substr((string) $u['Last_name'], 0, 1)) ?: '?',
                'email'     => (string) $u['email'],
                'srCode'    => MaterialFiles::srCode($u['email']) ?? '',
                'roles'     => (string) ($u['roles'] ?? '') ?: 'Student',
                'status'    => (string) $u['account_status'],
                'joined'    => $u['date_registered'] ? date('M j, Y', strtotime($u['date_registered'])) : '',
                'shared'    => (int) $u['shared'],
                'published' => (int) $u['published'],
                'returned'  => (int) $u['returned'],
            ];
        }

        return $out;
    }

    /** @return array<int, list<array>> submission_id => decisions so far, oldest first */
    private static function history(array $submissionIds): array
    {
        if ($submissionIds === []) {
            return [];
        }

        $rows = db_connect()->query(
            "SELECT a.submission_id, a.approval_stage, a.decision, a.remarks, a.reviewed_at,
                    a.approver_id, sb.submitted_by, u.first_name, u.Last_name
               FROM approvals a
               JOIN submissions sb ON sb.submission_id = a.submission_id
               LEFT JOIN users u ON u.user_id = a.approver_id
              WHERE a.submission_id IN ? AND a.decision <> 'Pending'
              ORDER BY a.reviewed_at, a.approval_id",
            [$submissionIds]
        )->getResultArray();

        $out = [];
        foreach ($rows as $a) {
            // The committee's own upload writes an 'Approved' row for itself: that isn't a review
            if ($a['approval_stage'] === 'Technical Committee' && (int) $a['approver_id'] === (int) $a['submitted_by']) {
                continue;
            }
            $out[(int) $a['submission_id']][] = [
                'stage'    => $a['approval_stage'],
                'decision' => $a['decision'] === 'Approved' ? 'Approved' : 'Returned',
                'by'       => trim(($a['first_name'] ?? '') . ' ' . ($a['Last_name'] ?? '')) ?: 'Council member',
                'at'       => $a['reviewed_at'] ? date('M j, Y g:i A', strtotime($a['reviewed_at'])) : '',
                'remarks'  => trim((string) $a['remarks']),
            ];
        }

        return $out;
    }
}
