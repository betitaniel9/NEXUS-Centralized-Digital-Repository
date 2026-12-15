<?php

namespace App\Libraries;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Mimes;

/**
 * Storing and serving the files behind `materials` rows.
 *
 * materials.file_path is either
 *   - a web link (http/https), e.g. a Google Drive file, or
 *   - a path inside writable/uploads, e.g. "uploads/materials/1731561234_ab12cd34.pdf".
 */
class MaterialFiles
{
    /**
     * Extensions that may be uploaded (Committee uploads / replacements and students' shared notes).
     * For now only documents and pictures. Slides, spreadsheets and text files are refused, but ones
     * already stored can still be opened (the viewer keeps supporting them).
     */
    public const ALLOWED_EXT = [
        'pdf', 'doc', 'docx', 'odt', 'rtf',
        'png', 'jpg', 'jpeg', 'gif', 'webp',
    ];

    /** Largest upload in KB (php.ini allows 40M per request). */
    public const MAX_KB = 25600; // 25 MB

    /** The upload limit in KB: MAX_KB, or less when the server allows less (e.g. InfinityFree: 10 MB). */
    public static function maxKb(): int
    {
        $toKb = static function (string $v): int {
            $v = trim($v);
            if ($v === '' || $v === '0' || $v === '-1') {
                return PHP_INT_MAX; // no limit
            }
            $n = (float) $v;

            return (int) match (strtoupper(substr($v, -1))) {
                'G' => $n * 1024 * 1024,
                'M' => $n * 1024,
                'K' => $n,
                default => $n / 1024,
            };
        };

        return max(1024, min(self::MAX_KB, $toKb((string) ini_get('upload_max_filesize')), $toKb((string) ini_get('post_max_size'))));
    }

    /** Extensions that may be shown inside the page; everything else is always downloaded. */
    public const INLINE_TYPES = [
        'pdf'  => 'pdf',
        'png'  => 'image',
        'jpg'  => 'image',
        'jpeg' => 'image',
        'gif'  => 'image',
        'webp' => 'image',
    ];

    /** Folder (inside writable/) that holds uploaded material files. */
    public const DIR = 'uploads/materials';

    /**
     * Moves an uploaded file into writable/uploads/materials under a random name.
     * Throws if the file did not end up on disk, so a row is never saved for a file that isn't there.
     *
     * @return array{file_name: string, file_path: string, file_type: string, file_size: int}
     */
    public static function store(UploadedFile $file): array
    {
        $ext  = strtolower($file->guessExtension() ?: $file->getClientExtension());
        $size = (int) $file->getSize();
        $dir  = WRITEPATH . self::DIR;

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        if (ENVIRONMENT === 'testing' && ! is_uploaded_file($file->getTempName())) {
            // Tests fake $_FILES, and PHP only moves real HTTP uploads: copy it instead
            $name = $file->getRandomName();
            copy($file->getTempName(), $dir . '/' . $name);
        } else {
            $file->move($dir, $file->getRandomName());
            $name = $file->getName(); // the name it was actually saved under
        }

        if (! is_file($dir . '/' . $name)) {
            throw new \RuntimeException('The uploaded file was not saved to ' . self::DIR . '.');
        }

        return [
            'file_name' => mb_substr($file->getClientName(), 0, 255),
            'file_path' => self::DIR . '/' . $name,
            'file_type' => $ext,
            'file_size' => $size,
        ];
    }

    /** True when the material is an uploaded file (not a link) whose file is not on the server any more. */
    public static function isMissing(array $material): bool
    {
        return self::externalUrl($material) === null && self::localPath($material) === null;
    }

    /** Deletes a stored file (used when saving the database row fails). */
    public static function discard(array $stored): void
    {
        $path = self::localPath($stored);
        if ($path !== null) {
            @unlink($path);
        }
    }

    /** The file_path if it is a web link (http/https), else null. */
    public static function externalUrl(array $material): ?string
    {
        $path = trim((string) ($material['file_path'] ?? ''));

        return preg_match('#^https?://#i', $path) && filter_var($path, FILTER_VALIDATE_URL) ? $path : null;
    }

    /** Resolves file_path to a real file inside writable/uploads (never outside it), or null. */
    public static function localPath(array $material): ?string
    {
        $uploads = realpath(WRITEPATH . 'uploads');
        $stored  = str_replace('\\', '/', trim((string) ($material['file_path'] ?? '')));
        if ($uploads === false || $stored === '') {
            return null;
        }

        $candidates = [
            WRITEPATH . ltrim($stored, '/'),              // "uploads/abc.pdf"
            WRITEPATH . 'uploads/' . ltrim($stored, '/'), // "abc.pdf"
            $stored,                                      // absolute path
        ];

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real && is_file($real) && str_starts_with($real, $uploads . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        return null;
    }

    /** Lower-case extension from file_name, falling back to file_type ('pdf' or 'application/pdf'). */
    public static function extension(array $material): string
    {
        $ext = strtolower(pathinfo((string) ($material['file_name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== '') {
            return $ext;
        }

        $type = strtolower(trim((string) ($material['file_type'] ?? '')));
        if (str_contains($type, '/')) {
            return (string) (Mimes::guessExtensionFromType($type) ?? '');
        }

        return (string) preg_replace('/[^a-z0-9]/', '', $type);
    }

    /**
     * Office files the viewer page can draw with JavaScript when LibreOffice isn't installed
     * (with LibreOffice they are converted to PDF instead, see PreviewConverter).
     */
    public const OFFICE_TYPES = [
        'docx' => 'docx',
        'pptx' => 'pptx',
    ];

    /** Plain-text files shown as text in the viewer. */
    public const TEXT_TYPES = ['txt', 'csv', 'md'];

    /**
     * How the file can be previewed:
     * 'link' | 'pdf' | 'image' | 'office' (converted to PDF by LibreOffice) | 'docx' | 'pptx' (drawn in the browser)
     * | 'text' | 'none'.
     */
    public static function previewKind(array $material): string
    {
        if (self::externalUrl($material) !== null) {
            return 'link';
        }

        $ext = self::extension($material);

        return match (true) {
            isset(self::INLINE_TYPES[$ext])        => self::INLINE_TYPES[$ext],
            PreviewConverter::canConvert($ext)     => 'office',
            isset(self::OFFICE_TYPES[$ext])        => self::OFFICE_TYPES[$ext],
            in_array($ext, self::TEXT_TYPES, true) => 'text',
            default                                => 'none',
        };
    }

    /** True when the viewer page can show this file (anything but links and 'none'). */
    public static function canPreview(array $material): bool
    {
        return ! in_array(self::previewKind($material), ['link', 'none'], true);
    }

    /**
     * Sends the PDF version of an Office file (converted by LibreOffice), shown in the page.
     *
     * @return DownloadResponse|ResponseInterface
     */
    public static function respondPdf(ResponseInterface $response, array $material)
    {
        $path = self::localPath($material);
        $pdf  = $path !== null && self::previewKind($material) === 'office' ? PreviewConverter::toPdf($path) : null;
        if ($pdf === null) {
            throw PageNotFoundException::forPageNotFound('A preview of this file could not be made.');
        }

        $name = pathinfo((string) ($material['file_name'] ?? 'preview'), PATHINFO_FILENAME) . '.pdf';

        return $response->download($pdf, null, true)->setFileName($name)->inline()
            ->setHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Data for views/files/viewer.php.
     *
     * @param string $rawUrl      URL that returns the file's bytes
     * @param string $downloadUrl URL that downloads it
     * @param string $pdfUrl      URL that returns the PDF version of an Office file
     */
    public static function viewerData(array $material, string $rawUrl, string $downloadUrl, string $pdfUrl, bool $embed): array
    {
        return [
            'title'       => (string) ($material['title'] ?? 'File'),
            'fileName'    => (string) ($material['file_name'] ?? ''),
            'ext'         => strtoupper(self::extension($material)) ?: 'FILE',
            'kind'        => self::isMissing($material) ? 'missing' : self::previewKind($material),
            'rawUrl'      => $rawUrl,
            'pdfUrl'      => $pdfUrl,
            'downloadUrl' => $downloadUrl,
            'embed'       => $embed,
            'watermark'   => self::watermarkFor($material),
        ];
    }

    /**
     * SR code for the preview watermark, read from a school email:
     * '23-71674@g.batstate-u.edu.ph' → '23-71674'. Other addresses give their numbers ('test123@…' → '123');
     * '' when there are none (then no watermark is drawn).
     */
    public static function srCode(?string $email): string
    {
        $local = explode('@', trim((string) $email))[0];

        if (preg_match('/\d{2}-\d{4,6}/', $local, $m)) {
            return $m[0];
        }

        preg_match_all('/\d+/', $local, $m);

        return implode('-', $m[0]);
    }

    /** Watermark when the uploader's email has no SR code (e.g. a council account): every preview is still marked. */
    public const WATERMARK_FALLBACK = 'CICS NEXUS';

    /** SR code of the person who uploaded the material, or WATERMARK_FALLBACK when there is none. */
    public static function watermarkFor(array $material): string
    {
        $userId = (int) ($material['uploaded_by'] ?? 0);
        $row    = $userId > 0
            ? db_connect()->table('users')->select('email')->where('user_id', $userId)->get()->getRowArray()
            : null;

        return self::srCode($row['email'] ?? null) ?: self::WATERMARK_FALLBACK;
    }

    /**
     * Sends the file (or redirects to its link).
     * $inline is ignored for types that may not be shown in the page.
     *
     * @return DownloadResponse|ResponseInterface
     */
    public static function respond(ResponseInterface $response, array $material, bool $inline)
    {
        $url = self::externalUrl($material);
        if ($url !== null) {
            return redirect()->to($url);
        }

        $path = self::localPath($material);
        if ($path === null) {
            throw PageNotFoundException::forPageNotFound('The file could not be found on the server.');
        }

        $name = ($material['file_name'] ?? '') ?: basename($path);
        if (pathinfo($name, PATHINFO_EXTENSION) === '' && pathinfo($path, PATHINFO_EXTENSION) !== '') {
            $name .= '.' . pathinfo($path, PATHINFO_EXTENSION);
        }

        $download = $response->download($path, null, true)->setFileName($name); // true: real Content-Type (needed for the inline PDF preview)
        if ($inline && isset(self::INLINE_TYPES[self::extension($material)])) {
            $download->inline();
        }

        return $download->setHeader('X-Content-Type-Options', 'nosniff');
    }
}
