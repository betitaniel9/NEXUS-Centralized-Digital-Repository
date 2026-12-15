<?php

namespace App\Controllers;

use App\Libraries\FileDetails;
use App\Libraries\MaterialFiles;
use App\Libraries\SemesterReview;
use App\Models\MaterialModel;
use App\Models\SubmissionModel;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Technical Committee workspace: Review, My sections, Semester review.
 * (The committee Dashboard is served by Dashboard::index based on role.)
 *
 * Every page and action uses the database. There is no section-assignment table, so every
 * committee member works on every section. The semester review is in App\Libraries\SemesterReview.
 */
class Committee extends CouncilController
{
    /** The five things a committee member must confirm before accepting a file. */
    public const CHECKLIST = [
        'Original work',
        'Handwritten by the student',
        'Not from a professor or lecturer',
        'Good quality and readable',
        'Content is accurate',
    ];

    /** Reasons offered when returning a file (saved with the remarks in submissions.rejection_reason). */
    public const RETURN_REASONS = [
        'Not original work',
        'Not handwritten',
        'From professor or lecturer',
        'Hard to read',
        'Inaccurate content',
        'Other',
    ];

    /** Material states used on My sections. */
    public const MATERIAL_STATES = [
        'active' => 'Active',
        'broken' => 'Missing file',
        'old'    => 'Old',
    ];

    // ---------------------------------------------------------------- Review

    public function review(): string
    {
        $filters = $this->currentFilters();
        $model   = new SubmissionModel();
        $options = (new MaterialModel())->options();

        $queue = $model->reviewQueue($filters);
        $all   = ($filters['repository'] === '' && $filters['year_level'] === '') ? $queue : $model->reviewQueue();
        $week  = $model->reviewerWeek((int) session()->get('user_id'));

        // Oldest = submitted longest ago; submitted_days is worked out by the database (its clock / time zone)
        $oldest = null;
        foreach ($all as $r) {
            if ($oldest === null || $r['submitted_at'] < $oldest['submitted_at']) {
                $oldest = $r;
            }
        }
        $daysSince = static fn (array $r) => max(0, (int) $r['submitted_days']);
        $details   = FileDetails::forMaterials(array_column($queue, 'material_id'));

        return $this->render('committee/review', 'review', 'Review Queue', 'Check what students shared, then accept it for approval or return it with feedback', [
            'stats' => [
                'toReview'     => count($all),
                'acceptedWeek' => $week['accepted'],
                'returnedWeek' => $week['returned'],
                'oldestDays'   => $oldest ? $daysSince($oldest) : null,
                'oldestTitle'  => $oldest['title'] ?? null,
            ],
            'overdueCount' => count(array_filter($all, static fn ($r) => $daysSince($r) > 5)),

            'queue' => array_map(static fn (array $r) => [
                'details'     => $details[(int) $r['material_id']] ?? null, // who shared it (preview side panel)
                'id'          => (int) $r['submission_id'],
                'title'       => $r['title'],
                'section'     => $r['category_name'],
                'yearLevel'   => $r['year_level_name'] ?? 'All years',
                'subject'     => $r['subject_name'] ?? 'General',
                'student'     => trim(($r['first_name'] ?? '') . ' ' . ($r['Last_name'] ?? '')) ?: 'Unknown',
                'submittedAt' => $r['submitted_at'],
                'daysWaiting' => $daysSince($r),
                'fileType'    => MaterialFiles::externalUrl($r) !== null ? 'link' : (MaterialFiles::extension($r) ?: 'file'),
                'fileSize'    => (int) $r['file_size'],
                'fileUrl'     => base_url('council/files/' . (int) $r['material_id']),
                'previewUrl'  => base_url('council/files/' . (int) $r['material_id'] . '/preview'),
                'watermark'   => MaterialFiles::srCode($r['submitter_email'] ?? null) ?: MaterialFiles::WATERMARK_FALLBACK, // drawn on each preview page
            ], $queue),

            'checklist'     => self::CHECKLIST,
            'returnReasons' => self::RETURN_REASONS,

            'filters'      => $filters,
            'repositories' => $options['repositories'],
            'yearLevels'   => $options['yearLevels'],

            // Set by accept() / returnFile() to show the result pop-up
            'result' => session()->getFlashdata('result'),
        ]);
    }

    /** Committee accepts a student submission (all checklist items ticked) → Secretary / VP. */
    public function accept(int $submissionId): RedirectResponse
    {
        $checks = (array) $this->request->getPost('checks');
        if (array_diff(self::CHECKLIST, $checks) !== []) {
            return redirect()->to(base_url('review'))->with('error', 'Tick every checklist item before accepting the file.');
        }

        return $this->reviewDecision($submissionId, 'Approved', '', null);
    }

    /** Committee returns a student submission with a reason and remarks. */
    public function returnFile(int $submissionId): RedirectResponse
    {
        $reason  = (string) $this->request->getPost('reason');
        $remarks = trim((string) $this->request->getPost('remarks'));

        if (! in_array($reason, self::RETURN_REASONS, true)) {
            return redirect()->to(base_url('review'))->with('error', 'Choose a reason for returning the file.');
        }
        if ($remarks === '' || mb_strlen($remarks) > 1000) {
            return redirect()->to(base_url('review'))->with('error', 'Write remarks (up to 1000 characters) explaining what to fix.');
        }

        return $this->reviewDecision($submissionId, 'Revision Required', $remarks, $reason);
    }

    private function reviewDecision(int $submissionId, string $decision, string $remarks, ?string $reason): RedirectResponse
    {
        $model      = new SubmissionModel();
        $submission = $model->findWithDetails($submissionId);
        if ($submission === null) {
            return redirect()->to(base_url('review'))->with('error', 'That submission no longer exists.');
        }

        $saved = $model->reviewDecide($submission, $decision, $reason !== null ? $reason . ': ' . $remarks : '', (int) session()->get('user_id'));
        if ($saved === false) {
            return redirect()->to(base_url('review'))
                ->with('error', 'This submission was already reviewed by someone else. The list has been refreshed.');
        }

        return redirect()->to(base_url('review'))->with('result', [
            'type'      => $decision === 'Approved' ? 'accepted' : 'returned',
            'title'     => $submission['title'],
            'student'   => trim(($submission['first_name'] ?? '') . ' ' . ($submission['Last_name'] ?? '')) ?: 'the student',
            'section'   => $submission['category_name'],
            'yearLevel' => $submission['year_level_name'] ?? 'All years',
            'reason'    => $reason,
            'remarks'   => $remarks,
        ]);
    }

    // ---------------------------------------------------------------- My sections

    public function sections(): string
    {
        $filters     = $this->currentFilters();
        $filters['sort'] = $this->request->getGet('sort') ?: 'newest';
        $submissions = new SubmissionModel();
        $materials   = new MaterialModel();
        $options     = $materials->options();

        // The repository being looked at ('' = every repository); an unknown id falls back to all
        $repoId     = ctype_digit($filters['repository']) ? (int) $filters['repository'] : 0;
        $repository = $repoId > 0 ? $materials->findCategory($repoId) : null;
        if ($repository === null) {
            $filters['repository'] = '';
        }
        if (! ctype_digit($filters['year_level'])) {
            $filters['year_level'] = '';
        }

        // Stat cards: every file in this repository, whatever the other filters say
        $all = $submissions->materialsWithStatus(['repository' => $filters['repository']]);

        // The list: repository + year level + search + status filters
        $rows = $submissions->materialsWithStatus($filters);

        $userId  = (int) session()->get('user_id');
        $details = FileDetails::forMaterials(array_column($rows, 'material_id'));

        $count = static fn (callable $test) => count(array_filter($all, $test));

        $semester = SemesterReview::totals((new SemesterReview())->sections());

        // There is no section-assignment table: every committee member works on every section.
        return $this->render('committee/sections', 'my-sections', 'Library Files', 'Add files to the student library and keep its folders organized', [
            'repository' => $repository === null ? null : [
                'id'          => (int) $repository['category_id'],
                'name'        => $repository['category_name'],
                'description' => (string) ($repository['description'] ?? ''),
                'updateUrl'   => base_url('my-sections/repositories/' . (int) $repository['category_id'] . '/update'),
                'deleteUrl'   => base_url('my-sections/repositories/' . (int) $repository['category_id'] . '/delete'),
                'files'       => $materials->countInCategory((int) $repository['category_id']), // any file blocks deleting
            ],
            'stats' => [
                'total'    => count(array_filter($all, static fn ($m) => $m['archived_at'] === null)),
                'sections' => null, // null = "every section" (no assignments to count)
                'active'   => $count(static fn ($m) => $m['status'] === 'Published'),
                'review'   => $count(static fn ($m) => SubmissionModel::stageForStatus($m['status']) !== null || in_array($m['status'], SubmissionModel::REVIEW_STATUSES, true)),
                'returned' => $count(static fn ($m) => in_array($m['status'], ['Revision Required', 'Rejected'], true)),
            ],

            'materials' => array_map(static fn (array $m) => [
                // "View" side panel: who shared it, the file's facts, the review so far
                'details'     => ($details[(int) $m['material_id']] ?? ['person' => null, 'description' => '', 'note' => '', 'history' => []]) + [
                    'facts' => [
                        ['Section', $m['category_name']],
                        ['Year level', $m['year_level_name'] ?? 'All years'],
                        ['Subject', $m['subject_name'] ?? 'General'],
                        ['Type', MaterialFiles::externalUrl($m) !== null ? 'Link' : (strtoupper(MaterialFiles::extension($m)) ?: 'File')],
                        ['Size', MaterialFiles::externalUrl($m) !== null ? '' : format_bytes((int) $m['file_size'])],
                        ['Status', review_pill($m['status'])['label']],
                    ],
                ],
                'id'          => (int) $m['material_id'],
                'title'       => $m['title'],
                'fileName'    => $m['file_name'],
                'section'     => $m['category_name'],
                'sectionId'   => (int) $m['category_id'],
                'yearLevel'   => $m['year_level_name'] ?? 'All years',
                'yearLevelId' => $m['year_level_id'] !== null ? (int) $m['year_level_id'] : '',
                'subject'     => $m['subject_name'] ?? 'General',
                'type'        => '', // no resource-type column yet
                'status'      => $m['status'],
                'returnNote'  => $m['rejection_reason'],
                'mine'        => (int) $m['uploaded_by'] === $userId,
                'fileType'    => MaterialFiles::externalUrl($m) !== null ? 'link' : MaterialFiles::extension($m),
                'fileSize'    => (int) $m['file_size'],
                'fileUrl'     => base_url('council/files/' . (int) $m['material_id'] . '/preview'),
                'fileMissing' => MaterialFiles::isMissing($m),
                'updateUrl'   => base_url('my-sections/' . (int) $m['material_id'] . '/update'),
                'deleteUrl'   => base_url('my-sections/' . (int) $m['material_id'] . '/delete'),
            ], $rows),
            'page'      => 1,
            'pageCount' => 1,
            'totalRows' => count($rows),

            // Right column
            'semester' => ['label' => SemesterReview::term()['label']] + $semester,
            // No section-assignment table: the panel lists every section.
            'assignedSections' => $materials->sectionsWithCounts(),

            'filters'       => $filters,
            'repositories'  => $options['repositories'],
            'yearLevels'    => $options['yearLevels'],
            'subjects'      => $options['subjects'],
            'resourceTypes' => [], // e.g. ['Reviewer', 'Cheat sheet', 'Template'], no column for this yet
            'states'        => self::UPLOAD_STATES,
            'allowedExt'    => MaterialFiles::ALLOWED_EXT,
            'maxMb'         => (int) (MaterialFiles::maxKb() / 1024),
        ]);
    }

    /** Status filter on My sections: where each material is in the review flow. */
    public const UPLOAD_STATES = [
        'active'   => 'Published',
        'review'   => 'In review',
        'returned' => 'Returned',
    ];

    /**
     * Committee uploads a checked material (a file).
     * It goes to the Secretary / VP next: (Secretary or VP) → (President or Adviser) → published.
     */
    public function upload(): RedirectResponse
    {
        $file    = $this->request->getFile('file');
        $hasFile = $file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE;

        $rules = [
            'title'         => ['label' => 'Title', 'rules' => 'required|max_length[255]'],
            'section_id'    => ['label' => 'Section', 'rules' => 'required|is_natural_no_zero|is_not_unique[categories.category_id]'],
            'year_level_id' => ['label' => 'Year level', 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[year_levels.year_level_id]'],
            'subject_id'    => ['label' => 'Subject', 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[subjects.subject_id]'],
        ];

        if ($hasFile) {
            $rules['file'] = [
                'label'  => 'File',
                'rules'  => 'uploaded[file]|max_size[file,' . MaterialFiles::maxKb() . ']|ext_in[file,' . implode(',', MaterialFiles::ALLOWED_EXT) . ']',
                'errors' => [
                    'uploaded' => 'The file could not be uploaded. It may be larger than the server allows.',
                    'max_size' => 'The file is too large (max ' . (int) (MaterialFiles::maxKb() / 1024) . ' MB).',
                    'ext_in'   => 'Only ' . strtoupper(implode(', ', MaterialFiles::ALLOWED_EXT)) . ' files can be uploaded.',
                ],
            ];
        }

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('error', 'Upload failed. ' . implode(' ', $this->validator->getErrors()));
        }

        if (! $hasFile) {
            return redirect()->back()->withInput()
                ->with('error', 'Upload failed. Choose a file to upload.');
        }

        $title = trim((string) $this->request->getPost('title'));
        try {
            $stored = MaterialFiles::store($file);
        } catch (\Throwable $e) {
            log_message('error', 'Committee upload: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Upload failed. The file could not be saved on the server. Please try again.');
        }

        $submissionId = (new SubmissionModel())->createFromCommittee([
            'title'         => $title,
            'category_id'   => (int) $this->request->getPost('section_id'),
            'year_level_id' => ((int) $this->request->getPost('year_level_id')) ?: null,
            'subject_id'    => ((int) $this->request->getPost('subject_id')) ?: null,
        ] + $stored, (int) session()->get('user_id'));

        if ($submissionId === false) {
            MaterialFiles::discard($stored);

            return redirect()->back()->withInput()
                ->with('error', 'Upload failed due to a server error. Please try again.');
        }

        return redirect()->to(base_url('my-sections?repository=' . (int) $this->request->getPost('section_id')))
            ->with('success', '"' . $title . '" was uploaded and sent to the Secretary / Vice President for approval.');
    }

    // ---------------------------------------------------------------- Repositories
    // The 8 landing-page repositories (categories) come from Config\Nexus via LibraryStructureSeeder.
    // The Committee can add more and rename / describe any of them. Year levels (1st–4th) stay fixed.

    /** POST my-sections/repositories: adds a repository (categories row) and opens it. */
    public function addRepository(): RedirectResponse
    {
        return $this->addFolder('categories', 'Repository', [
            'name'        => ['label' => 'Repository name', 'rules' => 'required|max_length[100]|is_unique[categories.category_name]',
                              'errors' => ['is_unique' => 'A repository with that name already exists.']],
            'description' => ['label' => 'Description', 'rules' => 'permit_empty|max_length[1000]'],
        ], fn () => [
            'category_name' => trim((string) $this->request->getPost('name')),
            'description'   => trim((string) $this->request->getPost('description')) ?: null,
        ], static fn (int $id) => 'my-sections?repository=' . $id);
    }

    /** POST my-sections/repositories/{id}/update: renames a repository and / or changes its description. */
    public function updateRepository(int $categoryId): RedirectResponse
    {
        $materials = new MaterialModel();
        $category  = $materials->findCategory($categoryId);
        if ($category === null) {
            return redirect()->to(base_url('my-sections'))->with('error', 'That repository no longer exists.');
        }

        $back = redirect()->to(base_url('my-sections?repository=' . $categoryId));
        $post = array_map(static fn ($v) => is_string($v) ? trim($v) : $v, $this->request->getPost());
        $rules = [
            'name'        => ['label' => 'Repository name', 'rules' => 'required|max_length[100]|is_unique[categories.category_name,category_id,' . $categoryId . ']',
                              'errors' => ['is_unique' => 'Another repository already has that name.']],
            'description' => ['label' => 'Description', 'rules' => 'permit_empty|max_length[1000]'],
        ];
        if (! $this->validateData($post, $rules)) {
            return $back->with('error', 'Repository not saved. ' . implode(' ', $this->validator->getErrors()));
        }

        $name = (string) $post['name'];
        $data = ['category_name' => $name, 'description' => ((string) ($post['description'] ?? '')) ?: null];
        if (! $materials->updateCategory($categoryId, $data)) {
            return $back->with('error', 'Repository not saved due to a server error.');
        }

        $this->log('repository_updated', $category['category_name'] === $name
            ? 'Updated the description of repository "' . $name . '".'
            : 'Renamed repository "' . $category['category_name'] . '" to "' . $name . '".', $categoryId, 'categories');

        return $back->with('success', 'Repository "' . $name . '" was saved.');
    }

    /**
     * POST my-sections/repositories/{id}/delete: deletes a repository, only when it holds no files at all
     * (published, in review, returned or archived). Files must be moved or deleted first.
     */
    public function deleteRepository(int $categoryId): RedirectResponse
    {
        $materials = new MaterialModel();
        $category  = $materials->findCategory($categoryId);
        if ($category === null) {
            return redirect()->to(base_url('my-sections'))->with('error', 'That repository no longer exists.');
        }

        $name  = $category['category_name'];
        $files = $materials->countInCategory($categoryId);
        if ($files > 0) {
            return redirect()->to(base_url('my-sections?repository=' . $categoryId))->with('error',
                '"' . $name . '" was not deleted: it still has ' . number_format($files) . ' ' . ($files === 1 ? 'file' : 'files')
                . '. Move each file to another repository (Edit) or delete it first.');
        }

        if (! $materials->deleteCategory($categoryId)) {
            return redirect()->to(base_url('my-sections?repository=' . $categoryId))
                ->with('error', '"' . $name . '" was not deleted due to a server error.');
        }

        $this->log('repository_deleted', 'Deleted the empty repository "' . $name . '".', $categoryId, 'categories');

        return redirect()->to(base_url('my-sections'))->with('success', 'Repository "' . $name . '" was deleted.');
    }

    // ---------------------------------------------------------------- Subjects

    /** Adds a subject (subjects row), e.g. "IT 211 · Data Structures". */
    public function addSubject(): RedirectResponse
    {
        return $this->addFolder('subjects', 'Subject', [
            'name' => ['label' => 'Subject name', 'rules' => 'required|max_length[150]'],
            'code' => ['label' => 'Subject code', 'rules' => 'permit_empty|max_length[50]|is_unique[subjects.subject_code]',
                       'errors' => ['is_unique' => 'A subject with that code already exists.']],
        ], fn () => [
            'subject_name' => trim((string) $this->request->getPost('name')),
            'subject_code' => trim((string) $this->request->getPost('code')) ?: null, // NULLs don't clash in the unique key
        ]);
    }

    /**
     * @param array    $rules Validation rules for the POST
     * @param callable $row   Builds the row to insert from the POST
     * @param callable|null $to Page to go to afterwards, from the new id (default: my-sections)
     */
    private function addFolder(string $table, string $label, array $rules, callable $row, ?callable $to = null): RedirectResponse
    {
        // Trim before validating so "  1st year " can't slip past the uniqueness check
        $post = array_map(static fn ($v) => is_string($v) ? trim($v) : $v, $this->request->getPost());

        if (! $this->validateData($post, $rules)) {
            return redirect()->back()->withInput()
                ->with('error', $label . ' not added. ' . implode(' ', $this->validator->getErrors()));
        }

        $data = $row();
        $id   = (new MaterialModel())->addFolder($table, $data);
        if ($id === false) {
            return redirect()->back()->withInput()->with('error', $label . ' not added due to a server error.');
        }

        $name = $data['category_name'] ?? $data['year_level_name'] ?? $data['subject_name'];
        db_connect()->table('activity_logs')->insert([
            'user_id'     => (int) session()->get('user_id'),
            'action'      => 'folder_added',
            'description' => $label . ' "' . $name . '" added.',
            'entity_type' => $table,
            'entity_id'   => $id,
            'ip_address'  => $this->request->getIPAddress(),
        ]);

        return redirect()->to(base_url($to !== null ? $to($id) : 'my-sections'))->with('success', $label . ' "' . $name . '" was added.');
    }

    /**
     * POST my-sections/{id}/update: material details (title, section, year level) and, if one was chosen,
     * a replacement file. The old stored file is deleted once the new one is saved.
     * TODO(db): 'resource_type' and 'state' have no columns yet, so they are not saved.
     */
    public function update(int $materialId): RedirectResponse
    {
        $materials = new MaterialModel();
        $material  = $materials->find($materialId);
        if ($material === null) {
            return redirect()->to(base_url('my-sections'))->with('error', 'That material no longer exists.');
        }

        $file    = $this->request->getFile('replacement');
        $hasFile = $file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE;

        $rules = [
            'title'         => ['label' => 'Name', 'rules' => 'required|max_length[255]'],
            'section_id'    => ['label' => 'Section', 'rules' => 'required|is_natural_no_zero|is_not_unique[categories.category_id]'],
            'year_level_id' => ['label' => 'Year level', 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[year_levels.year_level_id]'],
        ];
        if ($hasFile) {
            $rules['replacement'] = [
                'label'  => 'Replacement file',
                'rules'  => 'uploaded[replacement]|max_size[replacement,' . MaterialFiles::maxKb() . ']|ext_in[replacement,' . implode(',', MaterialFiles::ALLOWED_EXT) . ']',
                'errors' => [
                    'uploaded' => 'The replacement file could not be uploaded. It may be larger than the server allows.',
                    'max_size' => 'The replacement file is too large (max ' . (int) (MaterialFiles::maxKb() / 1024) . ' MB).',
                    'ext_in'   => 'Only ' . strtoupper(implode(', ', MaterialFiles::ALLOWED_EXT)) . ' files can be uploaded.',
                ],
            ];
        }

        if (! $this->validate($rules)) {
            return redirect()->to(base_url('my-sections'))
                ->with('error', 'Not saved. ' . implode(' ', $this->validator->getErrors()));
        }

        $title = trim((string) $this->request->getPost('title'));
        $data  = [
            'title'         => $title,
            'category_id'   => (int) $this->request->getPost('section_id'),
            'year_level_id' => ((int) $this->request->getPost('year_level_id')) ?: null,
        ];

        $stored = null;
        if ($hasFile) {
            try {
                $stored = MaterialFiles::store($file);
            } catch (\Throwable $e) {
                log_message('error', 'Committee replace file: ' . $e->getMessage());

                return redirect()->to(base_url('my-sections'))
                    ->with('error', 'Not saved. The replacement file could not be saved on the server.');
            }
            $data += $stored;
        }

        if (! $materials->update($materialId, $data)) {
            if ($stored !== null) {
                MaterialFiles::discard($stored);
            }

            return redirect()->to(base_url('my-sections'))->with('error', 'Not saved due to a server error.');
        }

        if ($stored !== null) {
            MaterialFiles::discard($material); // old file (does nothing for links or files already gone)
        }

        db_connect()->table('activity_logs')->insert([
            'user_id'     => (int) session()->get('user_id'),
            'action'      => $stored !== null ? 'material_file_replaced' : 'material_updated',
            'description' => '"' . $title . '" ' . ($stored !== null ? 'got a new file.' : 'details were updated.'),
            'entity_type' => 'materials',
            'entity_id'   => $materialId,
            'ip_address'  => $this->request->getIPAddress(),
        ]);

        return redirect()->to(base_url('my-sections'))
            ->with('success', '"' . $title . '" was saved' . ($stored !== null ? ' with its new file.' : '.'));
    }

    /**
     * POST my-sections/{id}/delete: deletes a material for good, with its submissions and approvals,
     * likes, bookmarks and stored file. (Old materials can be archived instead, in the semester review.)
     */
    public function delete(int $materialId): RedirectResponse
    {
        $materials = new MaterialModel();
        $material  = $materials->find($materialId);
        if ($material === null) {
            return redirect()->to(base_url('my-sections'))->with('error', 'That material no longer exists.');
        }

        if (! $materials->deleteWithHistory($material)) {
            return redirect()->to(base_url('my-sections'))->with('error', '"' . $material['title'] . '" was not deleted due to a server error.');
        }

        $this->log('material_deleted', 'Deleted "' . $material['title'] . '".', $materialId);

        return redirect()->to(base_url('my-sections'))->with('success', '"' . $material['title'] . '" was deleted.');
    }

    // ---------------------------------------------------------------- Semester review

    public function semester(): string
    {
        $sections = (new SemesterReview())->sections();

        return $this->render('committee/semester', 'semester-review', 'Semester Review', 'Replace missing files, remove old materials and confirm each section for the semester', [
            'term'       => SemesterReview::term(),
            'stats'      => SemesterReview::totals($sections),
            'sections'   => $sections,
            'selectedId' => (int) $this->request->getGet('section') ?: null,
            'result'     => session()->getFlashdata('result'),
        ]);
    }

    /** Back to the semester review, with the material's section selected. */
    private function backToSection(?array $material): RedirectResponse
    {
        return redirect()->to(base_url('semester-review' . ($material ? '?section=' . (int) $material['category_id'] : '')));
    }

    /**
     * POST semester-review/file/{id}: a material whose file is missing gets a replacement upload.
     * The material keeps its title, place and history; only the stored file changes.
     */
    public function replaceFile(int $materialId): RedirectResponse
    {
        $material = (new MaterialModel())->find($materialId);
        if ($material === null || $material['archived_at'] !== null) {
            return redirect()->to(base_url('semester-review'))->with('error', 'That material no longer exists.');
        }
        if (! MaterialFiles::isMissing($material)) {
            return $this->backToSection($material)->with('error', '"' . $material['title'] . '" already opens. Only missing files need replacing.');
        }

        $rules = ['file' => [
            'label'  => 'File',
            'rules'  => 'uploaded[file]|max_size[file,' . MaterialFiles::maxKb() . ']|ext_in[file,' . implode(',', MaterialFiles::ALLOWED_EXT) . ']',
            'errors' => [
                'uploaded' => 'Choose a file to upload. It may also be larger than the server allows.',
                'max_size' => 'The file is too large (max ' . (int) (MaterialFiles::maxKb() / 1024) . ' MB).',
                'ext_in'   => 'Only ' . strtoupper(implode(', ', MaterialFiles::ALLOWED_EXT)) . ' files can be uploaded.',
            ],
        ]];
        if (! $this->validate($rules)) {
            return $this->backToSection($material)->with('error', 'File not replaced. ' . implode(' ', $this->validator->getErrors()));
        }

        try {
            $stored = MaterialFiles::store($this->request->getFile('file'));
        } catch (\Throwable $e) {
            log_message('error', 'Semester review replace: ' . $e->getMessage());

            return $this->backToSection($material)->with('error', 'File not replaced. It could not be saved on the server. Please try again.');
        }

        if (! (new MaterialModel())->update($materialId, $stored)) {
            MaterialFiles::discard($stored);

            return $this->backToSection($material)->with('error', 'File not replaced due to a server error.');
        }

        (new SemesterReview())->recordTask('link', $material, (int) session()->get('user_id'), 'Replacement file uploaded');
        $this->log('material_file_replaced', 'Uploaded a replacement file for "' . $material['title'] . '".', $materialId);

        return $this->backToSection($material)->with('success', '"' . $material['title'] . '" has its file back.');
    }

    /**
     * POST semester-review/remove/{id}: removes an old material from the student repository.
     * It is archived (hidden from students), not deleted, so its review history stays.
     */
    public function removeMaterial(int $materialId): RedirectResponse
    {
        $material = (new MaterialModel())->find($materialId);
        if ($material === null) {
            return redirect()->to(base_url('semester-review'))->with('error', 'That material no longer exists.');
        }
        if ($material['archived_at'] !== null) {
            return $this->backToSection($material)->with('error', '"' . $material['title'] . '" was already removed.');
        }

        $age = (int) db_connect()->query('SELECT TIMESTAMPDIFF(DAY, ?, NOW()) AS d', [$material['created_at']])->getRow()->d;
        if ($age <= SemesterReview::OLD_AFTER_DAYS) {
            return $this->backToSection($material)->with('error', '"' . $material['title'] . '" is less than a year old, so it is not due for removal.');
        }

        db_connect()->table('materials')->where('material_id', $materialId)
            ->set('archived_at', 'NOW()', false)->update(); // database clock, like the other timestamps
        (new SemesterReview())->recordTask('old', $material, (int) session()->get('user_id'));
        $this->log('material_archived', 'Removed old material "' . $material['title'] . '" from the student repository.', $materialId);

        return $this->backToSection($material)->with('success', '"' . $material['title'] . '" was removed from the student repository.');
    }

    /** POST semester-review/section/{id}/reviewed: only when every task in the section is done. */
    public function markReviewed(int $sectionId): RedirectResponse
    {
        $review  = new SemesterReview();
        $section = $review->section($sectionId);
        if ($section === null) {
            return redirect()->to(base_url('semester-review'))->with('error', 'That section no longer exists.');
        }

        $back = redirect()->to(base_url('semester-review?section=' . $sectionId));
        if ($section['state'] === 'reviewed') {
            return $back->with('error', $section['name'] . ' was already marked as reviewed this semester.');
        }
        if ($section['tasksDone'] < $section['tasksTotal']) {
            $left = $section['tasksTotal'] - $section['tasksDone'];

            return $back->with('error', $section['name'] . ' still has ' . $left . ' ' . ($left === 1 ? 'task' : 'tasks') . ' to finish.');
        }

        if (! $review->markReviewed($sectionId, (int) session()->get('user_id'))) {
            return $back->with('error', $section['name'] . ' was already marked as reviewed this semester.');
        }

        $term   = SemesterReview::term();
        $totals = SemesterReview::totals($review->sections());
        $this->log('section_reviewed', 'Marked ' . $section['name'] . ' as reviewed for the ' . $term['label'] . '.', $sectionId, 'categories');

        return $back->with('result', [
            'type'         => 'section_reviewed',
            'section'      => $section['name'],
            'term'         => $term['label'],
            'sectionTasks' => $section['tasksTotal'],
            'reviewed'     => $totals['reviewed'],
            'sections'     => $totals['sections'],
            'tasksDone'    => $totals['tasksDone'],
            'tasksTotal'   => $totals['tasksTotal'],
        ]);
    }

    // ---------------------------------------------------------------- helpers

    private function log(string $action, string $description, int $entityId, string $entity = 'materials'): void
    {
        db_connect()->table('activity_logs')->insert([
            'user_id'     => (int) session()->get('user_id'),
            'action'      => $action,
            'description' => $description,
            'entity_type' => $entity,
            'entity_id'   => $entityId,
            'ip_address'  => $this->request->getIPAddress(),
        ]);
    }
}
