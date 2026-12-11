<?php

namespace App\Libraries;

/**
 * Turns Office files (Word, PowerPoint, Excel, OpenDocument, RTF) into PDFs so the viewer page can show them
 * in the browser with PDF.js. Uses LibreOffice ("soffice") when it is installed on the server.
 *
 * - Path: Config\Nexus::$officeConverter, or found automatically in the usual install folders.
 * - Converted PDFs are cached in writable/cache/previews and reused until the source file changes.
 */
class PreviewConverter
{
    /** Extensions LibreOffice can turn into a PDF. */
    public const CONVERTIBLE = ['doc', 'docx', 'odt', 'rtf', 'ppt', 'pptx', 'odp', 'xls', 'xlsx', 'ods'];

    private const CACHE_DIR = 'cache/previews';
    private const TIMEOUT_S = 120;

    private static ?string $binary = null;
    private static bool $searched  = false;

    /** Full path to soffice, or null when LibreOffice isn't installed. */
    public static function binary(): ?string
    {
        if (self::$searched) {
            return self::$binary;
        }
        self::$searched = true;

        // Shared hosting (e.g. InfinityFree) blocks running programs: Word / PowerPoint are then drawn in the browser
        if (! function_exists('proc_open')) {
            return self::$binary = null;
        }

        $candidates = array_filter([
            trim((string) config('Nexus')->officeConverter),
            'C:\Program Files\LibreOffice\program\soffice.exe',
            'C:\Program Files (x86)\LibreOffice\program\soffice.exe',
            '/usr/bin/soffice',
            '/usr/bin/libreoffice',
            '/usr/local/bin/soffice',
            '/opt/libreoffice/program/soffice',
            '/Applications/LibreOffice.app/Contents/MacOS/soffice',
        ]);

        foreach ($candidates as $path) {
            if (@is_file($path)) { // @: open_basedir hosts warn about paths outside the site
                return self::$binary = $path;
            }
        }

        return null;
    }

    public static function available(): bool
    {
        return self::binary() !== null;
    }

    public static function canConvert(string $ext): bool
    {
        return in_array(strtolower($ext), self::CONVERTIBLE, true) && self::available();
    }

    /** For tests: pretend LibreOffice is (a path) or isn't (null) installed. */
    public static function useBinary(?string $binary): void
    {
        self::$binary   = $binary;
        self::$searched = true;
    }

    /** For tests: look for LibreOffice again on the next call. */
    public static function forget(): void
    {
        self::$binary   = null;
        self::$searched = false;
    }

    /**
     * PDF version of $source (an existing local file), converting it on first use.
     *
     * @return string|null Path to the PDF, or null if LibreOffice is missing or the conversion failed
     */
    public static function toPdf(string $source): ?string
    {
        $soffice = self::binary();
        if ($soffice === null || ! is_file($source)) {
            return null;
        }

        $dir = WRITEPATH . self::CACHE_DIR;
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return null;
        }

        $key    = sha1($source . '|' . filemtime($source) . '|' . filesize($source));
        $cached = $dir . '/' . $key . '.pdf';
        if (is_file($cached) && filesize($cached) > 0) {
            return $cached;
        }

        // Convert in a private folder (LibreOffice names the output after the input file)
        $work = $dir . '/tmp_' . $key;
        @mkdir($work, 0775, true);
        $input = $work . '/source.' . strtolower(pathinfo($source, PATHINFO_EXTENSION));
        if (! @copy($source, $input)) {
            self::cleanup($work);

            return null;
        }

        // Own LibreOffice profile so it works even when another LibreOffice window is open
        $profile = 'file:///' . ltrim(str_replace('\\', '/', $work . '/profile'), '/');
        $cmd     = [$soffice, '-env:UserInstallation=' . $profile, '--headless', '--norestore', '--convert-to', 'pdf', '--outdir', $work, $input];

        $ok  = self::run($cmd);
        $out = $work . '/source.pdf';
        if ($ok && is_file($out) && filesize($out) > 0) {
            @rename($out, $cached);
        } else {
            log_message('error', 'PreviewConverter: could not convert ' . basename($source));
        }

        self::cleanup($work);

        return is_file($cached) ? $cached : null;
    }

    /** Runs the command with a time limit; true when it exits with code 0. */
    private static function run(array $cmd): bool
    {
        $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($proc)) {
            return false;
        }
        foreach ($pipes as $p) {
            stream_set_blocking($p, false);
        }

        $start = time();
        do {
            foreach ($pipes as $p) {
                fread($p, 8192); // keep the pipes drained
            }
            $status = proc_get_status($proc);
            if (! $status['running']) {
                break;
            }
            usleep(200000);
        } while (time() - $start < self::TIMEOUT_S);

        if ($status['running']) {
            proc_terminate($proc);
            $exit = -1;
        } else {
            $exit = $status['exitcode'];
        }

        foreach ($pipes as $p) {
            fclose($p);
        }
        proc_close($proc);

        return $exit === 0;
    }

    private static function cleanup(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
