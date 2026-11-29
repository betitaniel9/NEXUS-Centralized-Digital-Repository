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

    public function testPreviewKind(): void
    {
        $this->assertSame('link', MaterialFiles::previewKind(['file_path' => 'https://x.com/a.pdf', 'file_name' => 'a.pdf']));
        $this->assertSame('pdf', MaterialFiles::previewKind(['file_path' => 'uploads/a.pdf', 'file_name' => 'a.pdf']));
        $this->assertSame('image', MaterialFiles::previewKind(['file_path' => 'uploads/a.jpg', 'file_name' => 'a.JPG']));
        $this->assertSame('none', MaterialFiles::previewKind(['file_path' => 'uploads/a.docx', 'file_name' => 'a.docx']));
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
