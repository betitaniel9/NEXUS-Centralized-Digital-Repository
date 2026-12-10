<?php

namespace Tests\Unit;

use App\Libraries\MaterialFiles;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * app/Libraries/MaterialFiles.php: link detection, extensions, preview kinds and the
 * "never serve a file outside writable/uploads" rule.
 */
final class MaterialFilesTest extends CIUnitTestCase
{
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    public function testExternalUrl(): void
    {
        $this->assertSame('https://drive.google.com/x', MaterialFiles::externalUrl(['file_path' => 'https://drive.google.com/x']));
        $this->assertSame('http://example.com/a.pdf', MaterialFiles::externalUrl(['file_path' => ' http://example.com/a.pdf ']));
        $this->assertNull(MaterialFiles::externalUrl(['file_path' => 'uploads/materials/a.pdf']));
        $this->assertNull(MaterialFiles::externalUrl(['file_path' => 'javascript:alert(1)']));
        $this->assertNull(MaterialFiles::externalUrl(['file_path' => 'ftp://example.com/a.pdf']));
        $this->assertNull(MaterialFiles::externalUrl([]));
    }

    public function testExtension(): void
    {
        $this->assertSame('pdf', MaterialFiles::extension(['file_name' => 'Notes.PDF']));
        $this->assertSame('docx', MaterialFiles::extension(['file_name' => 'no-ext', 'file_type' => 'docx']));
        $this->assertSame('pdf', MaterialFiles::extension(['file_name' => '', 'file_type' => 'application/pdf']));
        $this->assertSame('link', MaterialFiles::extension(['file_name' => '', 'file_type' => 'link']));
        $this->assertSame('', MaterialFiles::extension([]));
    }

    public function testPreviewKindWithLibreOffice(): void
    {
        \App\Libraries\PreviewConverter::useBinary(__FILE__);
        try {
            foreach (['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'odt', 'rtf'] as $ext) {
                $this->assertSame('office', MaterialFiles::previewKind(['file_path' => "uploads/a.{$ext}", 'file_name' => "a.{$ext}"]), $ext);
            }
            $this->assertSame('pdf', MaterialFiles::previewKind(['file_path' => 'uploads/a.pdf', 'file_name' => 'a.pdf']));
            $this->assertSame('text', MaterialFiles::previewKind(['file_path' => 'uploads/a.txt', 'file_name' => 'a.txt']));
        } finally {
            \App\Libraries\PreviewConverter::forget();
        }
    }

    public function testPreviewKind(): void
    {
        \App\Libraries\PreviewConverter::useBinary(null); // without LibreOffice
        try {
            $this->previewKindWithoutLibreOffice();
        } finally {
            \App\Libraries\PreviewConverter::forget();
        }
    }

    public function testSrCodeComesFromTheSchoolEmail(): void
    {
        $this->assertSame('23-71674', MaterialFiles::srCode('23-71674@g.batstate-u.edu.ph'));
        $this->assertSame('23-71674', MaterialFiles::srCode('  23-71674@g.batstate-u.edu.ph '));
        $this->assertSame('123', MaterialFiles::srCode('test123-@g.batstate-u.edu.ph'), 'other addresses: their numbers');
        $this->assertSame('', MaterialFiles::srCode('ana.reyes@gmail.com'), 'no numbers: no watermark');
        $this->assertSame('', MaterialFiles::srCode(null));
        $this->assertSame('', MaterialFiles::srCode('ana@site24-11111.example'), 'only the part before @ is read');
    }

    private function previewKindWithoutLibreOffice(): void
    {
        $this->assertSame('link', MaterialFiles::previewKind(['file_path' => 'https://x.com/a.pdf', 'file_name' => 'a.pdf']));
        $this->assertSame('pdf', MaterialFiles::previewKind(['file_path' => 'uploads/a.pdf', 'file_name' => 'a.pdf']));
        $this->assertSame('image', MaterialFiles::previewKind(['file_path' => 'uploads/a.jpg', 'file_name' => 'a.JPG']));
        $this->assertSame('docx', MaterialFiles::previewKind(['file_path' => 'uploads/a.docx', 'file_name' => 'a.docx']));
        $this->assertSame('pptx', MaterialFiles::previewKind(['file_path' => 'uploads/a.pptx', 'file_name' => 'a.PPTX']));
        $this->assertSame('none', MaterialFiles::previewKind(['file_path' => 'uploads/a.doc', 'file_name' => 'a.doc']));
        $this->assertSame('none', MaterialFiles::previewKind(['file_path' => 'uploads/a.html', 'file_name' => 'a.html']));
    }

    public function testForLink(): void
    {
        $this->assertSame([
            'file_name' => 'reviewer.pdf',
            'file_path' => 'https://example.com/files/reviewer.pdf',
            'file_type' => 'link',
            'file_size' => 0,
        ], MaterialFiles::forLink('https://example.com/files/reviewer.pdf', 'Title'));

        // No file name in the URL: the title is used
        $this->assertSame('My Title', MaterialFiles::forLink('https://example.com/', 'My Title')['file_name']);
    }

    public function testLocalPathFindsFilesInsideUploads(): void
    {
        $dir = WRITEPATH . 'uploads/materials';
        is_dir($dir) || mkdir($dir, 0777, true);
        $file = $dir . '/phpunit_local_' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($file, 'x');
        $this->cleanup[] = $file;

        $stored = 'uploads/materials/' . basename($file);
        $this->assertSame(realpath($file), MaterialFiles::localPath(['file_path' => $stored]));
        $this->assertSame(realpath($file), MaterialFiles::localPath(['file_path' => 'materials/' . basename($file)]));
        $this->assertSame(realpath($file), MaterialFiles::localPath(['file_path' => str_replace('/', '\\', $stored)]));
    }

    public function testLocalPathRefusesFilesOutsideUploads(): void
    {
        $this->assertNull(MaterialFiles::localPath(['file_path' => '../../app/Config/Database.php']));
        $this->assertNull(MaterialFiles::localPath(['file_path' => 'uploads/../../app/Config/Database.php']));
        $this->assertNull(MaterialFiles::localPath(['file_path' => APPPATH . 'Config/Database.php']));
        $this->assertNull(MaterialFiles::localPath(['file_path' => WRITEPATH . '.htaccess']));
        $this->assertNull(MaterialFiles::localPath(['file_path' => 'uploads/materials/does-not-exist.pdf']));
        $this->assertNull(MaterialFiles::localPath(['file_path' => '']));
    }

    public function testAllowedExtensionsExcludeExecutablesAndHtml(): void
    {
        foreach (['php', 'html', 'htm', 'exe', 'js', 'svg', 'phtml'] as $ext) {
            $this->assertNotContains($ext, MaterialFiles::ALLOWED_EXT, $ext);
        }
    }
}
