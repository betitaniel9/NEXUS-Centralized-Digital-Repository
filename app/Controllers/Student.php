<?php

namespace App\Controllers;

use App\Libraries\MaterialFiles;
use App\Models\MaterialModel;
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
            'latest'        => array_map(
                fn (array $f) => $this->presentFile($f),
                $this->materials->files(['sort' => 'newest', 'limit' => 6])
            ),
            'announcements' => $config->announcements,
            'stats'         => [
                ['value' => number_format(array_sum(array_column($categories, 'files'))), 'label' => 'Files shared'],
                ['value' => number_format(count($categories)), 'label' => 'Sections'],
                ['value' => 'Free', 'label' => 'For every CICS student'],
            ],
        ], $categories);
    }

    /** Inside a category: one folder per year level. */
    public function category(int $categoryId): string
    {
        $category   = $this->categoryOr404($categoryId);
        $categories = $this->materials->categorySummaries();
        $base       = 'student/folder/' . $categoryId . '/';

        return $this->page('student/folders', [
            'bgPage'    => 'section',
            'title'     => $category['category_name'],
            'subtitle'  => $category['description'] ?: 'Pick a year level.',
            'crumbs'    => [[$category['category_name'], null]],
            'backUrl'   => base_url('student'),
            'activeCat' => $categoryId,
            'folders'   => array_map(fn (array $y) => [
                'url'   => base_url($base . ($y['id'] ?: 'all')),
                'name'  => $y['name'] ?? 'All years',
                'meta'  => $this->countLabel($y['files'], 'file') . ' · ' . $this->countLabel($y['folders'], 'folder'),
                'color' => $this->color($categoryId, $category['category_name']),
            ], $this->materials->yearFolders($categoryId)),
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
            'files'     => array_map(fn (array $f) => $this->presentFile($f), $files),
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
            'files'     => array_map(fn (array $f) => $this->presentFile($f), $files),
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

    // ---------------------------------------------------------------- share notes (no sign-in)

    /**
     * "Share your notes": a student sends a file with their name and school G Suite email.
     * It goes to the Technical Committee's Review page (status 'Pending Review').
     */
    public function share(): RedirectResponse
    {
        $config = config('Nexus');
        $back   = fn (string $error) => redirect()->back()->withInput()
            ->with('error', $error)->with('shareOpen', true);

        // Bots fill in every field, including this hidden one: pretend it worked
        if (trim((string) $this->request->getPost('website')) !== '') {
            return redirect()->to($this->pageWithoutShare())->with('success', 'Thanks! Your notes were sent to the Technical Committee.');
        }

        $domain = $config->schoolEmailDomain;
        $rules  = [
            'full_name'     => ['label' => 'Name', 'rules' => 'required|min_length[2]|max_length[120]'],
            'email'         => [
                'label'  => 'School email',
                'rules'  => 'required|valid_email|max_length[255]|regex_match[/' . preg_quote($domain, '/') . '$/i]',
                'errors' => ['regex_match' => 'Use your school G Suite email (ending in ' . $domain . ').'],
            ],
            'title'         => ['label' => 'Title', 'rules' => 'required|max_length[255]'],
            'section_id'    => ['label' => 'Section', 'rules' => 'required|is_natural_no_zero|is_not_unique[categories.category_id]'],
            'year_level_id' => ['label' => 'Year level', 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[year_levels.year_level_id]'],
            'subject_id'    => ['label' => 'Subject', 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[subjects.subject_id]'],
            'notes'         => ['label' => 'Notes', 'rules' => 'permit_empty|max_length[1000]'],
            'confirm'       => ['label' => 'Confirmation', 'rules' => 'required',
                                'errors' => ['required' => 'Please confirm the notes are your own work.']],
            'file'          => [
                'label'  => 'File',
                'rules'  => 'uploaded[file]|max_size[file,' . MaterialFiles::MAX_KB . ']|ext_in[file,' . implode(',', MaterialFiles::ALLOWED_EXT) . ']',
                'errors' => [
                    'uploaded' => 'Choose the file to send (it may also be larger than the server allows).',
                    'max_size' => 'The file is too large (max ' . (int) (MaterialFiles::MAX_KB / 1024) . ' MB).',
                    'ext_in'   => 'Only ' . strtoupper(implode(', ', MaterialFiles::ALLOWED_EXT)) . ' files can be sent.',
                ],
            ],
        ];

        if (! $this->validate($rules)) {
            return $back('Your notes were not sent. ' . implode(' ', $this->validator->getErrors()));
        }

        // Stop one visitor from flooding the Committee's queue (only valid sends count)
        if (! service('throttler')->check('share-' . md5($this->request->getIPAddress()), $config->sharesPerHour, HOUR)) {
            return $back('You have sent several files in a short time. Please try again in an hour.');
        }

        $name  = preg_replace('/\s+/', ' ', trim((string) $this->request->getPost('full_name')));
        $email  = strtolower(trim((string) $this->request->getPost('email')));
        $title  = trim((string) $this->request->getPost('title'));
        $stored = MaterialFiles::store($this->request->getFile('file'));

        $submissionId = (new SubmissionModel())->createFromStudent($name, $email, [
            'title'         => $title,
            'category_id'   => (int) $this->request->getPost('section_id'),
            'year_level_id' => ((int) $this->request->getPost('year_level_id')) ?: null,
            'subject_id'    => ((int) $this->request->getPost('subject_id')) ?: null,
        ] + $stored, trim((string) $this->request->getPost('notes')));

        if ($submissionId === false) {
            MaterialFiles::discard($stored);

            return $back('Your notes were not sent because of a server error. Please try again.');
        }

        return redirect()->to($this->pageWithoutShare())
            ->with('success', 'Thanks, ' . $name . '! "' . $title . '" was sent to the Technical Committee. It will appear in the library once it is approved.');
    }

    /** The library page the form was sent from, without ?share=1 (so the form doesn't open again). */
    private function pageWithoutShare(): string
    {
        // Read through session() so the session is started (previous_url() alone may not see it yet)
        $previous = (string) (session()->get('_ci_previous_url') ?? '');
        $parts    = parse_url($previous);
        $base     = parse_url(base_url());

        // Only go back to pages of this site
        if (! isset($parts['path']) || ($parts['host'] ?? '') !== ($base['host'] ?? '')) {
            return base_url('student');
        }

        parse_str($parts['query'] ?? '', $query);
        unset($query['share']);

        return strtok($previous, '?') . ($query === [] ? '' : '?' . http_build_query($query));
    }

    // ---------------------------------------------------------------- helpers

    private function page(string $view, array $data, array $categories): string
    {
        $roles   = session()->get('roles') ?? [];
        $options = $this->materials->options();

        return view($view, $data + [
            'isHome'       => false,
            'bgPage'       => 'home', // background pattern: home | section | year | subject | search
            'categories'   => array_map(fn (array $c) => $c + [
                'color' => $this->color($c['id'], $c['name']),
                'icon'  => config('Nexus')->sectionIcons[$c['name']] ?? 'fa-regular fa-folder',
            ], $categories),
            'searchQuery'  => $data['q'] ?? '',
            // Share form
            'shareOpen'    => (bool) session()->getFlashdata('shareOpen') || $this->request->getGet('share') === '1',
            'shareOptions' => $options,
            'emailDomain'  => config('Nexus')->schoolEmailDomain,
            'allowedExt'   => MaterialFiles::ALLOWED_EXT,
            'maxMb'        => (int) (MaterialFiles::MAX_KB / 1024),
            'isLoggedIn'   => (bool) session()->get('isLoggedIn'),
            'firstName'    => (string) session()->get('first_name'),
            'lastName'     => (string) session()->get('last_name'),
            'email'        => (string) session()->get('email'),
            'isCouncil'    => UserModel::isCouncil($roles),
            'sorts'        => array_map(static fn (array $s) => $s[0], MaterialModel::SORTS),
        ]);
    }

    /** Row from MaterialModel::files() → what the file list needs. */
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
            'viewUrl'  => base_url('student/files/' . (int) $f['material_id'] . '/view'),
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
