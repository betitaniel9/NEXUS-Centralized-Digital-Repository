<?php

namespace App\Controllers;

use App\Libraries\MaterialFiles;
use App\Models\InteractionModel;
use App\Libraries\Leaderboard;
use App\Models\MaterialModel;
use App\Models\ReportModel;
use App\Models\SubmissionModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;

/**
 * Student library: browse published materials by Category → Year level → Subject,
 * search them, preview them and download them.
 *
 * URL pieces: year 'all' = materials with no year level, subject 'general' = no subject.
 */
class Student extends BaseController
{
    protected $helpers = ['council', 'student'];

    private MaterialModel $materials;

    public function __construct()
    {
        $this->materials = new MaterialModel();
    }

    // ---------------------------------------------------------------- pages

    /** Library home: hero with search, every section as a card, latest files and announcements. */
    public function index(): string
    {
        $config     = config('Nexus');
        $categories = $this->materials->categorySummaries();

        return $this->page('student/home', [
            'isHome'        => true,
            'bgPage'        => 'home',
            'title'         => 'Library',
            'subtitle'      => '',
            'crumbs'        => [],
            'backUrl'       => null,
            'activeCat'     => null,
            'sections'      => array_map(fn (array $c) => [
                'url'         => base_url('student/folder/' . $c['id']),
                'name'        => $c['name'],
                'description' => $c['description'] ?: ($config->sections[$c['name']] ?? ''),
                'icon'        => $config->sectionIcons[$c['name']] ?? 'fa-regular fa-folder',
                'files'       => $this->countLabel($c['files'], 'file') . ' · ' . $this->countLabel($c['folders'], 'folder'),
                'color'       => $this->color($c['id'], $c['name']),
            ], $categories),
            'latest'        => $this->presentFiles($this->materials->files(['sort' => 'newest', 'limit' => 6])),
            'announcements' => $config->announcements,
            'stats'         => [
                ['value' => number_format(array_sum(array_column($categories, 'files'))), 'label' => 'Files shared'],
                ['value' => number_format(count($categories)), 'label' => 'Sections'],
                ['value' => 'Free', 'label' => 'For every CICS student'],
            ],
        ], $categories);
    }

    /**
     * Inside a category: folders only, no files yet. "All files" first (every file in the repository),
     * then one folder per year level (1st–4th year), each holding its subject folders.
     */
    public function category(int $categoryId): string
    {
        $category   = $this->categoryOr404($categoryId);
        $categories = $this->materials->categorySummaries();
        $base       = 'student/folder/' . $categoryId;
        $color      = $this->color($categoryId, $category['category_name']);
        $years      = array_column($this->materials->yearFolders($categoryId), null, 'id'); // id 0 = no year level
        $total      = array_sum(array_column($years, 'files'));

        // kind: all | year | subject · tab: small label on the folder tab · big: large text on the folder front
        $folders = [[
            'url'   => base_url($base . '/files'),
            'name'  => 'All files',
            'meta'  => $this->countLabel($total, 'file') . ' · every year level',
            'color' => $color,
            'kind'  => 'all',
            'tab'   => 'Everything',
            'big'   => '',
            'files' => $total,
        ]];
        foreach ($this->materials->yearLevels() as $y) {
            $files   = (int) ($years[$y['id']]['files'] ?? 0);
            $folders[] = [
                'url'   => base_url($base . '/' . $y['id']),
                'name'  => $y['name'],
                'meta'  => $this->countLabel($files, 'file') . ' · ' . $this->countLabel((int) ($years[$y['id']]['folders'] ?? 0), 'subject'),
                'color' => $color,
                'kind'  => 'year',
                'tab'   => 'Year level',
                'big'   => strtok($y['name'], ' '), // '1st year' → '1st'
                'files' => $files,
            ];
        }

        return $this->page('student/folders', [
            'bgPage'    => 'section',
            'title'     => $category['category_name'],
            'subtitle'  => $category['description'] ?: 'Open "All files", or pick a year level.',
            'crumbs'    => [[$category['category_name'], null]],
            'backUrl'   => base_url('student'),
            'activeCat' => $categoryId,
            'folders'   => $total === 0 ? [] : $folders,
            'emptyText' => 'Nothing has been published in this section yet.',
        ], $categories);
    }

    /** The "All files" folder: every published file in the repository. */
    public function allFiles(int $categoryId): string
    {
        $category   = $this->categoryOr404($categoryId);
        $categories = $this->materials->categorySummaries();
        $sort       = $this->sortKey();
        $files      = $this->materials->files(['category' => $categoryId, 'sort' => $sort]);

        return $this->page('student/files', [
            'bgPage'    => 'year',
            'title'     => 'All files',
            'subtitle'  => $category['category_name'] . ' · every year level',
            'crumbs'    => [
                [$category['category_name'], base_url('student/folder/' . $categoryId)],
                ['All files', null],
            ],
            'backUrl'   => base_url('student/folder/' . $categoryId),
            'activeCat' => $categoryId,
            'files'     => $this->presentFiles($files),
            'sort'      => $sort,
            'q'         => '',
            'emptyText' => 'Nothing has been published in this section yet.',
        ], $categories);
    }

    /** Inside a year level: one folder per subject. */
    public function yearLevel(int $categoryId, string $year): string
    {
        $category   = $this->categoryOr404($categoryId);
        [$yearId, $yearName] = $this->yearOr404($year);
        $categories = $this->materials->categorySummaries();
        $base       = 'student/folder/' . $categoryId . '/' . $year . '/';

        return $this->page('student/folders', [
            'bgPage'    => 'year',
            'title'     => $yearName,
            'subtitle'  => $category['category_name'],
            'crumbs'    => [
                [$category['category_name'], base_url('student/folder/' . $categoryId)],
                [$yearName, null],
            ],
            'backUrl'   => base_url('student/folder/' . $categoryId),
            'activeCat' => $categoryId,
            'folders'   => array_map(fn (array $s) => [
                'url'   => base_url($base . ($s['id'] ?: 'general')),
                'name'  => $s['name'] ?? 'General',
                'meta'  => ($s['code'] ? $s['code'] . ' · ' : '') . $this->countLabel($s['files'], 'file'),
                'color' => $this->color($categoryId, $category['category_name']),
                'kind'  => 'subject',
                'tab'   => $s['code'] ?: ($s['id'] ? 'Subject' : 'No subject'),
                'big'   => '',
                'files' => (int) $s['files'],
            ], $this->materials->subjectFolders($categoryId, $yearId)),
            'emptyText' => 'Nothing has been published for this year level yet.',
        ], $categories);
    }

    /** Inside a subject: the files. */
    public function subject(int $categoryId, string $year, string $subject): string
    {
        $category = $this->categoryOr404($categoryId);
        [$yearId, $yearName]       = $this->yearOr404($year);
        [$subjectId, $subjectName] = $this->subjectOr404($subject);
        $sort       = $this->sortKey();
        $categories = $this->materials->categorySummaries();

        $files = $this->materials->files([
            'category' => $categoryId, 'year' => $yearId, 'subject' => $subjectId, 'sort' => $sort,
        ]);

        return $this->page('student/files', [
            'bgPage'    => 'subject',
            'title'     => $subjectName,
            'subtitle'  => $category['category_name'] . ' · ' . $yearName,
            'crumbs'    => [
                [$category['category_name'], base_url('student/folder/' . $categoryId)],
                [$yearName, base_url('student/folder/' . $categoryId . '/' . $year)],
                [$subjectName, null],
            ],
            'backUrl'   => base_url('student/folder/' . $categoryId . '/' . $year),
            'activeCat' => $categoryId,
            'files'     => $this->presentFiles($files),
            'sort'      => $sort,
            'q'         => '',
            'emptyText' => 'No files here yet.',
        ], $categories);
    }

    public function search(): string
    {
        $q          = trim((string) $this->request->getGet('q'));
        $sort       = $this->sortKey();
        $categories = $this->materials->categorySummaries();
        $files      = $q === '' ? [] : $this->materials->files(['q' => mb_substr($q, 0, 100), 'sort' => $sort]);

        return $this->page('student/files', [
            'bgPage'    => 'search',
            'title'     => 'Search results',
            'subtitle'  => $q === ''
                ? 'Type something in the search bar to find notes and files.'
                : $this->countLabel(count($files), 'file') . ' match "' . $q . '"',
            'crumbs'    => [['Search', null]],
            'backUrl'   => null,
            'activeCat' => null,
            'files'     => $this->presentFiles($files),
            'sort'      => $sort,
            'q'         => $q,
            'emptyText' => $q === '' ? '' : 'No files match your search. Try a shorter word or a subject name.',
        ], $categories);
    }

    // ---------------------------------------------------------------- files

    /** Shows a PDF / image inside the preview pop-up. Other types are downloaded instead. */
    public function view(int $id)
    {
        // Only PDFs and images are shown in the page; anything else (e.g. HTML) is always downloaded.
        return MaterialFiles::respond($this->response, $this->fileOr404($id), true);
    }

    public function download(int $id)
    {
        return MaterialFiles::respond($this->response, $this->fileOr404($id), false);
    }

    /** Viewer page: shows PDFs, images, Word and PowerPoint files without downloading (?embed=1 inside the pop-up). */
    public function preview(int $id)
    {
        $material = $this->fileOr404($id);

        $link = MaterialFiles::externalUrl($material);
        if ($link !== null) {
            return redirect()->to($link);
        }

        return view('files/viewer', MaterialFiles::viewerData(
            $material,
            base_url('student/files/' . $id . '/view'),
            base_url('student/files/' . $id . '/download'),
            base_url('student/files/' . $id . '/pdf'),
            $this->request->getGet('embed') === '1'
        ));
    }

    /** Office file converted to PDF for the viewer (published materials only). */
    public function pdf(int $id)
    {
        return MaterialFiles::respondPdf($this->response, $this->fileOr404($id));
    }

    // ---------------------------------------------------------------- share notes (signed-in students)

    /**
     * "Share your notes" (route needs an account): a signed-in student sends a file.
     * It goes to the Technical Committee's Review page (status 'Pending Review'),
     * and the student becomes a Contributor so they can follow it on "My submissions".
     */
    public function share(): RedirectResponse
    {
        $config = config('Nexus');
        $userId = (int) session()->get('user_id');
        $back   = fn (string $error) => redirect()->back()->withInput()
            ->with('error', $error)->with('shareOpen', true);

        $rules  = [
            'title'         => ['label' => 'Title', 'rules' => 'required|max_length[255]'],
            'section_id'    => ['label' => 'Section', 'rules' => 'required|is_natural_no_zero|is_not_unique[categories.category_id]'],
            'year_level_id' => ['label' => 'Year level', 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[year_levels.year_level_id]'],
            'subject_id'    => ['label' => 'Subject', 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[subjects.subject_id]'],
            'notes'         => ['label' => 'Notes', 'rules' => 'permit_empty|max_length[1000]'],
            'confirm'       => ['label' => 'Confirmation', 'rules' => 'required',
                                'errors' => ['required' => 'Please confirm the notes are your own work.']],
            'file'          => [
                'label'  => 'File',
                'rules'  => 'uploaded[file]|max_size[file,' . MaterialFiles::maxKb() . ']|ext_in[file,' . implode(',', MaterialFiles::ALLOWED_EXT) . ']',
                'errors' => [
                    'uploaded' => 'Choose the file to send (it may also be larger than the server allows).',
                    'max_size' => 'The file is too large (max ' . (int) (MaterialFiles::maxKb() / 1024) . ' MB).',
                    'ext_in'   => 'Only ' . strtoupper(implode(', ', MaterialFiles::ALLOWED_EXT)) . ' files can be sent.',
                ],
            ],
        ];

        if (! $this->validate($rules)) {
            return $back('Your notes were not sent. ' . implode(' ', $this->validator->getErrors()));
        }

        // Stop one account from flooding the Committee's queue (only valid sends count)
        if (! service('throttler')->check('share-user-' . $userId, $config->sharesPerHour, HOUR)) {
            return $back('You have sent several files in a short time. Please try again in an hour.');
        }

        $name   = (string) session()->get('first_name');
        $title  = trim((string) $this->request->getPost('title'));
        $stored = MaterialFiles::store($this->request->getFile('file'));

        $submissionId = (new SubmissionModel())->createFromContributor($userId, [
            'title'         => $title,
            'category_id'   => (int) $this->request->getPost('section_id'),
            'year_level_id' => ((int) $this->request->getPost('year_level_id')) ?: null,
            'subject_id'    => ((int) $this->request->getPost('subject_id')) ?: null,
        ] + $stored, trim((string) $this->request->getPost('notes')));

        if ($submissionId === false) {
            MaterialFiles::discard($stored);

            return $back('Your notes were not sent because of a server error. Please try again.');
        }

        // The new Contributor role shows "My submissions" straight away
        $roles = (new UserModel())->getRoleNames($userId);
        session()->set(['roles' => $roles, 'council_role' => UserModel::primaryCouncilRole($roles)]);

        return redirect()->to(base_url('student/submissions'))
            ->with('success', 'Thanks, ' . $name . '! "' . $title . '" was sent to the Technical Committee. '
                . 'You can follow it here; it will appear in the library once it is approved.');
    }

    // ---------------------------------------------------------------- my submissions / saved

    /** My submissions: every file this student shared and where it is in the approval flow. */
    public function submissions(): string
    {
        $categories = $this->materials->categorySummaries();
        $steps      = SubmissionModel::TRACK_STEPS;
        $order      = array_keys($steps);

        $rows = (new SubmissionModel())->forContributor((int) session()->get('user_id'));

        // Hearts (accounts + guests) and saves on this contributor's files
        $reactions = new InteractionModel();
        $ids       = array_values(array_unique(array_map(static fn ($s) => (int) $s['material_id'], $rows)));
        $likes     = $reactions->forMaterials($ids, null)['likes'];
        $saves     = $reactions->saveCounts($ids);

        $items = array_map(function (array $s) use ($steps, $order, $likes, $saves) {
            $at       = array_search($s['step'], $order, true);
            $returned = $s['returned'];
            $id       = (int) $s['material_id'];

            return [
                'state'      => $returned ? 'returned' : ($s['step'] === 'published' ? 'published' : 'review'),
                'likes'      => $likes[$id] ?? 0,
                'saves'      => $saves[$id] ?? 0,
                'title'      => $s['title'],
                'path'       => $s['category_name'] . ' / ' . ($s['year_level_name'] ?? 'All years') . ' / ' . ($s['subject_name'] ?? 'General'),
                'where'      => [$s['category_name'], $s['year_level_name'] ?? 'All years', $s['subject_name'] ?? 'General'],
                'stepNo'     => $at + 1,
                'stepTotal'  => count($order),
                'note'       => $s['submission_notes'] ?? null, // the contributor's own message to the committee
                'previewUrl' => $s['step'] === 'published' && ! $returned ? base_url('student/files/' . $id . '/preview') : null,
                // Published: the same details the library list uses, for the preview pop-up
                'file'       => $s['step'] === 'published' && ! $returned ? $this->presentFile($s + ['created_at' => $s['submitted_at']]) : null,
                'color'      => $this->color((int) $s['category_id'], $s['category_name']),
                'badge'      => MaterialFiles::externalUrl($s) !== null ? 'LINK' : (strtoupper(MaterialFiles::extension($s)) ?: 'FILE'),
                'sent'       => date('M j, Y', strtotime($s['submitted_at'])),
                'sentAgo'    => Time::parse($s['submitted_at'])->humanize(),
                'pill'       => $returned
                    ? ['Returned', 'is-returned']
                    : ($s['step'] === 'published' ? ['Published', 'is-published'] : ['In review', 'is-review']),
                'status'     => match (true) {
                    $returned                  => 'Returned by the ' . $this->stageName($s['returnedBy']) . '.',
                    $s['step'] === 'published' => 'Published' . ($s['publishedAt'] ? ' on ' . date('M j, Y', strtotime($s['publishedAt'])) : '') . '. Every CICS student can now see it.',
                    default                    => 'Waiting for ' . $steps[$s['step']][0] . '.',
                },
                'remarks'    => $returned ? (string) $s['rejection_reason'] : '',
                'steps'      => array_map(static fn (string $key, int $i) => [
                    'label' => $steps[$key][0],
                    // done = passed, current = waiting here (or returned here), todo = not reached yet
                    'state' => match (true) {
                        $i < $at                                      => 'done',
                        $i === $at && $returned                       => 'returned',
                        $i === $at && $key === 'published'            => 'done',
                        $i === $at                                    => 'current',
                        default                                       => 'todo',
                    },
                ], $order, array_keys($order)),
                'libraryUrl' => $s['step'] === 'published' ? base_url('student/search?q=' . rawurlencode($s['title'])) : null,
            ];
        }, $rows);

        $count = count($items);
        $in    = static fn (string $state) => count(array_filter($items, static fn ($i) => $i['state'] === $state));
        $published = array_filter($items, static fn ($i) => $i['state'] === 'published');
        $top       = null;
        foreach ($published as $i) {
            if ($i['likes'] > 0 && ($top === null || $i['likes'] > $top['likes'])) {
                $top = $i;
            }
        }

        return $this->page('student/submissions', [
            'bgPage'    => 'search',
            'title'     => 'My submissions',
            'subtitle'  => $count === 0
                ? 'Files you share show up here so you can follow their review.'
                : $this->countLabel($count, 'file') . ' shared. Follow each one through the review.',
            'crumbs'    => [['My submissions', null]],
            'backUrl'   => base_url('student'),
            'activeCat' => null,
            'activeNav' => 'submissions',
            'items'     => $items,
            'stepNames' => array_column($steps, 0),
            // Stat cards above the list
            'stats'     => [
                'shared'    => $count,
                'published' => $in('published'),
                'review'    => $in('review'),
                'returned'  => $in('returned'),
                'likes'     => array_sum(array_column($published, 'likes')),
                'saves'     => array_sum(array_column($published, 'saves')),
                'topTitle'  => $top['title'] ?? null,
                'topLikes'  => $top['likes'] ?? 0,
            ],
        ], $categories);
    }

    /** Saved: the materials this student bookmarked. */
    public function saved(): string
    {
        $sort       = $this->sortKey();
        $categories = $this->materials->categorySummaries();
        $files      = $this->materials->files(['savedBy' => (int) session()->get('user_id'), 'sort' => $sort]);

        return $this->page('student/files', [
            'bgPage'    => 'search',
            'title'     => 'Saved',
            'subtitle'  => $files === []
                ? 'Tap the bookmark on any file to keep it here.'
                : $this->countLabel(count($files), 'saved file'),
            'crumbs'    => [['Saved', null]],
            'backUrl'   => base_url('student'),
            'activeCat' => null,
            'activeNav' => 'saved',
            'files'     => $this->presentFiles($files),
            'sort'      => $sort,
            'q'         => '',
            'emptyText' => 'You have not saved any files yet. Tap the bookmark on a file to keep it here.',
        ], $categories);
    }

    /**
     * Top contributors: a weekly / monthly board of who shared the most useful notes,
     * with totals for the period, a podium, the full ranking, the most loved files and
     * where the signed-in student stands. (Council members get the same board at /contributors.)
     */
    public function contributors(): string
    {
        $board = Leaderboard::build(
            (string) $this->request->getGet('period'),
            (int) session()->get('user_id'),
            false,
            base_url('student/files/{id}/preview')
        );

        return $this->page('student/contributors', [
            'bgPage'    => 'search',
            'title'     => 'Top contributors',
            'subtitle'  => 'Students whose shared notes helped the most, ' . strtolower($board['periods'][$board['period']]) . '.',
            'crumbs'    => [['Top contributors', null]],
            'backUrl'   => base_url('student'),
            'activeCat' => null,
            'activeNav' => 'contributors',
            'board'     => $board + ['tabUrl' => base_url('student/contributors'), 'canShare' => true],
        ], $this->materials->categorySummaries());
    }

    // ---------------------------------------------------------------- like / bookmark

    /** Cookie holding a guest's random id, so a browser can like without an account. */
    public const GUEST_COOKIE = 'nexus_guest';

    /** Most likes / unlikes a guest (one IP address) may send per minute. */
    private const GUEST_LIKES_PER_MINUTE = 30;

    /**
     * POST student/files/{id}/like: like or unlike a published material.
     * Open to guests too (no account needed): their like is kept per browser.
     */
    public function like(int $id)
    {
        if (session()->get('isLoggedIn')) {
            return $this->react('like', $id);
        }

        $this->fileOr404($id);

        if (! service('throttler')->check(md5('guest-like-' . $this->request->getIPAddress()), self::GUEST_LIKES_PER_MINUTE, MINUTE)) {
            return $this->request->isAJAX()
                ? $this->response->setStatusCode(429)->setJSON(['error' => 'Too many likes at once. Wait a minute and try again.', 'csrf' => csrf_hash()])
                : redirect()->to(base_url(Auth::safeNext(previous_url()) ?? 'student'))->with('error', 'Too many likes at once. Wait a minute and try again.');
        }

        $model = new InteractionModel();
        $on    = $model->toggleGuestLike($this->guestKey(true), $id);

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['on' => $on, 'likes' => $model->likeCount($id), 'csrf' => csrf_hash()]);
        }

        return redirect()->to(base_url(Auth::safeNext(previous_url()) ?? 'student'))->withCookies();
    }

    /** This browser's guest id from its cookie; with $create, a new one is made (and the cookie set). */
    private function guestKey(bool $create = false): ?string
    {
        $key = $this->request->getCookie(self::GUEST_COOKIE);
        if (InteractionModel::isGuestKey($key)) {
            return $key;
        }
        if (! $create) {
            return null;
        }

        $key = bin2hex(random_bytes(16));
        // A year; HttpOnly (scripts never need it); SameSite=Lax like the session cookie
        $this->response->setCookie(self::GUEST_COOKIE, $key, YEAR, '', '/', '', null, true, 'Lax');

        return $key;
    }

    /** POST student/files/{id}/save: bookmark or un-bookmark a published material. */
    public function bookmark(int $id)
    {
        return $this->react('save', $id);
    }

    /**
     * POST student/files/{id}/report: tell the Student Council something is wrong with a published file
     * (won't open, wrong details, inappropriate, copyright, other). Every council role sees it on Reports.
     * One open report per student per file; at most ReportModel::PER_HOUR an hour.
     */
    public function report(int $id)
    {
        $file   = $this->fileOr404($id);
        $userId = (int) session()->get('user_id');
        $model  = new ReportModel();

        $reason  = (string) $this->request->getPost('reason');
        $details = trim((string) $this->request->getPost('details'));
        $details = mb_substr($details, 0, ReportModel::MAX_DETAILS);

        $answer = function (bool $ok, string $message) {
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode($ok ? 200 : 422)
                    ->setJSON([$ok ? 'message' : 'error' => $message, 'csrf' => csrf_hash()]);
            }

            return redirect()->to(base_url(Auth::safeNext(previous_url()) ?? 'student'))->with($ok ? 'success' : 'error', $message);
        };

        if (! isset(ReportModel::REASONS[$reason])) {
            return $answer(false, 'Choose what is wrong with the file.');
        }
        if ($reason === 'other' && $details === '') {
            return $answer(false, 'Tell us a little about the problem.');
        }
        if ($model->openBy($userId, $id) !== null) {
            return $answer(true, 'You already reported this file. The Student Council will look at it.');
        }
        if ($model->sentLastHour($userId) >= ReportModel::PER_HOUR) {
            return $answer(false, 'You have sent several reports in a short time. Please try again in an hour.');
        }

        $reportId = $model->insert([
            'material_id' => $id,
            'user_id'     => $userId,
            'reason'      => $reason,
            'details'     => $details !== '' ? $details : null,
            'status'      => 'open',
        ]);

        if (! $reportId) {
            return $answer(false, 'Your report was not sent because of a server error. Please try again.');
        }

        db_connect()->table('activity_logs')->insert([
            'user_id'     => $userId,
            'action'      => 'material_reported',
            'description' => 'Reported "' . $file['title'] . '": ' . ReportModel::REASONS[$reason][0] . '.',
            'entity_type' => 'material_reports',
            'entity_id'   => (int) $reportId,
            'ip_address'  => $this->request->getIPAddress(),
        ]);

        return $answer(true, 'Thanks for the report. The Student Council will look at "' . $file['title'] . '".');
    }

    /**
     * Toggles a like / bookmark. Answers JSON to the page's script (fetch),
     * or goes back to the page when the form was sent without JavaScript.
     */
    private function react(string $kind, int $id)
    {
        $this->fileOr404($id); // published materials only

        $model = new InteractionModel();
        $on    = $model->toggle($kind, (int) session()->get('user_id'), $id);

        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'on'    => $on,
                'likes' => $model->likeCount($id),
                'csrf'  => csrf_hash(), // tokens change after every POST
            ]);
        }

        $back = Auth::safeNext(previous_url()) ?? 'student';

        return redirect()->to(base_url($back));
    }

    // ---------------------------------------------------------------- helpers

    private function page(string $view, array $data, array $categories): string
    {
        $roles      = session()->get('roles') ?? [];
        $isLoggedIn = (bool) session()->get('isLoggedIn');
        // Where a guest goes to sign in and come back to this page
        $here       = Auth::safeNext(uri_string() . (($q = $this->request->getUri()->getQuery()) !== '' ? '?' . $q : '')) ?? 'student';

        return view($view, $data + [
            'isHome'       => false,
            'activeNav'    => null, // 'submissions' | 'saved' highlights that sidebar item
            'bgPage'       => 'home', // background pattern: home | section | year | subject | search
            'categories'   => array_map(fn (array $c) => $c + [
                'color' => $this->color($c['id'], $c['name']),
                'icon'  => config('Nexus')->sectionIcons[$c['name']] ?? 'fa-regular fa-folder',
            ], $categories),
            'searchQuery'  => $data['q'] ?? '',
            // "Share your notes" dialog: the upload form when signed in, otherwise "create an account first"
            'shareOpen'    => (bool) session()->getFlashdata('shareOpen') || $this->request->getGet('share') === '1',
            'shareOptions' => $isLoggedIn ? $this->materials->options() : null,
            'registerUrl'  => base_url('register?next=' . rawurlencode('student?share=1')),
            'loginShareUrl' => base_url('login?next=' . rawurlencode('student?share=1')),
            'loginUrl'     => base_url('login?next=' . rawurlencode($here)),
            'registerHereUrl' => base_url('register?next=' . rawurlencode($here)), // "Sign in to save" → back to this page
            'allowedExt'   => MaterialFiles::ALLOWED_EXT,
            'maxMb'        => (int) (MaterialFiles::maxKb() / 1024),
            'isLoggedIn'   => $isLoggedIn,
            'isContributor' => in_array(UserModel::CONTRIBUTOR, $roles, true),
            'firstName'    => (string) session()->get('first_name'),
            'lastName'     => (string) session()->get('last_name'),
            'email'        => (string) session()->get('email'),
            'isCouncil'    => UserModel::isCouncil($roles),
            'sorts'        => array_map(static fn (array $s) => $s[0], MaterialModel::SORTS),
        ]);
    }

    /**
     * Rows from MaterialModel::files() → what the file lists need, with like counts
     * and whether the signed-in student liked / saved each one.
     */
    private function presentFiles(array $rows): array
    {
        $userId = session()->get('isLoggedIn') ? (int) session()->get('user_id') : null;
        $react  = (new InteractionModel())->forMaterials(
            array_map(static fn ($f) => (int) $f['material_id'], $rows),
            $userId,
            $userId === null ? $this->guestKey() : null
        );

        $saves = (new InteractionModel())->saveCounts(array_map(static fn ($f) => (int) $f['material_id'], $rows));

        return array_map(function (array $f) use ($react, $saves) {
            $id   = (int) $f['material_id'];
            $file = $this->presentFile($f);

            // Quick details: a Contributor's short name ("Maria S."), or the council for its own uploads
            $byContributor = ! empty($f['by_contributor']);
            $by = $byContributor
                ? Leaderboard::publicName([
                    'nickname'   => trim((string) ($f['by_nickname'] ?? '')) ?: null,
                    'first_name' => trim((string) ($f['by_first'] ?? '')),
                    'last_name'  => trim((string) ($f['by_last'] ?? '')),
                ])
                : 'Student Council';
            $publishedAt = ($f['published_at'] ?? null) ?: $f['created_at'];
            $published   = $publishedAt ? date('M j, Y', strtotime($publishedAt)) : '—';
            $likes       = $react['likes'][$id] ?? 0;
            $saveCount   = $saves[$id] ?? 0;

            return $file + [
                'by'            => $by,
                'byContributor' => $byContributor,
                'published'     => $published,
                'saves'         => $saveCount,
                // Preview pop-up side panel (student.js): facts + the description
                'info'          => json_encode([
                    'facts' => [
                        ['Shared by', $by],
                        ['Published', $published],
                        ['Section', $f['category_name']],
                        ['Year level', $f['year_level_name'] ?? 'All years'],
                        ['Subject', trim(($f['subject_code'] ?? '') . ' ' . ($f['subject_name'] ?? 'General'))],
                        ['Type', $file['typeName']],
                        ['Size', $file['size']],
                        ['Hearts', number_format($likes)],
                        ['Saves', number_format($saveCount)],
                    ],
                    'description' => trim((string) ($f['description'] ?? '')),
                    'contributor' => $byContributor,
                ], JSON_UNESCAPED_UNICODE),
                'likes'   => $likes,
                'liked'   => isset($react['liked'][$id]),
                'saved'   => isset($react['saved'][$id]),
                'likeUrl' => base_url('student/files/' . $id . '/like'),
                'saveUrl' => base_url('student/files/' . $id . '/save'),
                'reportUrl' => base_url('student/files/' . $id . '/report'),
            ];
        }, $rows);
    }

    /** approvals.approval_stage → how it reads in a sentence ("Returned by the …"). */
    private function stageName(?string $stage): string
    {
        return match ($stage) {
            'Technical Committee', null => 'Technical Committee',
            default                     => $stage,
        };
    }

    /** One row from MaterialModel::files() → what the file list needs. */
    private function presentFile(array $f): array
    {
        $year    = $f['year_level_name'] ?? 'All years';
        $subject = $f['subject_name'] ?? 'General';
        $ext     = MaterialFiles::extension($f);
        $preview = MaterialFiles::previewKind($f);
        $isLink  = $preview === 'link';

        return [
            'id'       => (int) $f['material_id'],
            'title'    => $f['title'],
            'fileName' => $f['file_name'],
            'path'     => $f['category_name'] . ' / ' . $year . ' / ' . $subject,
            'badge'    => $isLink ? 'LINK' : (strtoupper($ext) ?: 'FILE'),
            'typeName' => $isLink ? 'Link' : $this->typeName($ext),
            'size'     => $isLink ? '—' : format_bytes((int) $f['file_size']),
            'added'    => $f['created_at'] ? date('M j, Y', strtotime($f['created_at'])) : '—',
            'ago'      => $f['created_at'] ? Time::parse($f['created_at'])->humanize() : '',
            'color'    => $this->color((int) $f['category_id'], $f['category_name']),
            'preview'  => $preview,
            // Everything previewable (pictures too) goes through the viewer page, which draws the SR code watermark
            'viewUrl'  => $preview === 'link' || $preview === 'none'
                ? base_url('student/files/' . (int) $f['material_id'] . '/view')
                : base_url('student/files/' . (int) $f['material_id'] . '/preview?embed=1'),
            'downloadUrl' => base_url('student/files/' . (int) $f['material_id'] . '/download'),
        ];
    }

    private function categoryOr404(int $id): array
    {
        return $this->materials->findCategory($id) ?? throw PageNotFoundException::forPageNotFound('That section does not exist.');
    }

    /** @return array{0: int, 1: string} [year id (0 = all years), label] */
    private function yearOr404(string $year): array
    {
        if ($year === 'all') {
            return [0, 'All years'];
        }
        $row = ctype_digit($year) ? $this->materials->findYearLevel((int) $year) : null;
        if ($row === null) {
            throw PageNotFoundException::forPageNotFound('That year level does not exist.');
        }

        return [(int) $row['year_level_id'], $row['year_level_name']];
    }

    /** @return array{0: int, 1: string} [subject id (0 = general), label] */
    private function subjectOr404(string $subject): array
    {
        if ($subject === 'general') {
            return [0, 'General'];
        }
        $row = ctype_digit($subject) ? $this->materials->findSubject((int) $subject) : null;
        if ($row === null) {
            throw PageNotFoundException::forPageNotFound('That subject does not exist.');
        }

        return [(int) $row['subject_id'], $row['subject_name']];
    }

    private function fileOr404(int $id): array
    {
        return $this->materials->findPublished($id) ?? throw PageNotFoundException::forPageNotFound('That file is not available.');
    }

    private function typeName(string $ext): string
    {
        return match ($ext) {
            'pdf'                         => 'PDF document',
            'doc', 'docx'                 => 'Word document',
            'ppt', 'pptx'                 => 'Slides',
            'xls', 'xlsx', 'csv'          => 'Spreadsheet',
            'png', 'jpg', 'jpeg', 'gif', 'webp' => 'Image',
            'zip', 'rar', '7z'            => 'Archive',
            'txt', 'md'                   => 'Text',
            ''                            => 'File',
            default                       => strtoupper($ext) . ' file',
        };
    }

    private function sortKey(): string
    {
        $sort = (string) $this->request->getGet('sort');

        return isset(MaterialModel::SORTS[$sort]) ? $sort : 'newest';
    }

    private function countLabel(int $n, string $word): string
    {
        return number_format($n) . ' ' . $word . ($n === 1 ? '' : 's');
    }

    /**
     * Folder colour (.c1–.c8 in student.css) for a section.
     * The 8 landing-page sections get their landing colour by name (Config\Nexus::$sections order),
     * whatever their category_id is; any other section cycles through the palette by id.
     */
    private function color(int $categoryId, string $name = ''): string
    {
        static $byName = null;
        $byName ??= array_flip(array_map('strtolower', array_keys(config('Nexus')->sections)));

        $index = $byName[strtolower(trim($name))] ?? (max($categoryId, 1) - 1);

        return 'c' . ($index % 8 + 1);
    }
}
