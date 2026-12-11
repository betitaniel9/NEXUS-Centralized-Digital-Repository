<?php

namespace Tests\Feature;

use App\Libraries\PreviewConverter;
use Tests\Support\NexusTestCase;

/**
 * Viewer page (views/files/viewer.php): see a file without downloading it.
 * student/files/{id}/preview (published only) and council/files/{id}/preview (any material, council only).
 * LibreOffice is pretended absent unless a test says otherwise, so results don't depend on the machine.
 */
final class FileViewerTest extends NexusTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PreviewConverter::useBinary(null);
    }

    protected function tearDown(): void
    {
        PreviewConverter::forget();
        parent::tearDown();
    }

    public function testPdfIsDrawnWithPdfJs(): void
    {
        $m = $this->createMaterial(['title' => 'Pdf notes', 'file_name' => 'notes.pdf', 'file_path' => $this->storedFile('pdf')]);

        $result = $this->get("student/files/{$m['material_id']}/preview");

        $result->assertOK();
        $result->assertSee('Pdf notes');
        $body = $result->getBody();
        $this->assertStringContainsString('pdf.min.js', $body);
        $this->assertStringContainsString(json_encode(base_url("student/files/{$m['material_id']}/view")), $body);
        $this->assertStringNotContainsString('<iframe', $body, "no browser PDF plug-in (it can show an 'Open' button instead)");
    }

    public function testViewerWatermarksEachPageWithTheUploadersSrCode(): void
    {
        $student = $this->createUser('Student', ['email' => '23-71674@g.batstate-u.edu.ph']);
        $pdf = $this->createMaterial(['file_path' => $this->storedFile('pdf')], 'Published', $student['user_id']);
        $img = $this->createMaterial(['file_name' => 'chart.png', 'file_path' => $this->storedFile('png', 'x')], 'Published', $student['user_id']);

        $pdfBody = $this->get("student/files/{$pdf['material_id']}/preview?embed=1")->getBody();
        $this->assertStringContainsString('const text = "23-71674";', $pdfBody);
        $this->assertStringContainsString('window.vwMark.canvas(canvas);', $pdfBody, 'every PDF page is stamped');

        $imgBody = $this->get("student/files/{$img['material_id']}/preview")->getBody();
        $this->assertStringContainsString('const text = "23-71674";', $imgBody);
        $this->assertMatchesRegularExpression('#<figure class="vw-figure" data-mark-host>\s*<img class="vw-image"#', $imgBody);

        // Council viewer too
        $this->loginAs('Secretary');
        $this->assertStringContainsString('const text = "23-71674";', $this->get("council/files/{$pdf['material_id']}/preview")->getBody());
    }

    public function testNoWatermarkWhenTheEmailHasNoNumbers(): void
    {
        $user = $this->createUser('Technical Committee', ['email' => 'committee@g.batstate-u.edu.ph']);
        $m = $this->createMaterial(['file_path' => $this->storedFile('pdf')], 'Published', $user['user_id']);

        $this->assertStringContainsString('const text = "";', $this->get("student/files/{$m['material_id']}/preview")->getBody());
    }

    public function testLibraryPopUpShowsPicturesThroughTheViewer(): void
    {
        $img = $this->createMaterial(['title' => 'Chart picture', 'file_name' => 'chart.png', 'file_path' => $this->storedFile('png', 'x')], null);

        $body = $this->get('student/search?q=' . urlencode('Chart picture'))->getBody();

        $this->assertStringContainsString('data-view-url="' . base_url("student/files/{$img['material_id']}/preview?embed=1") . '"', $body);
    }

    public function testNoDownloadButtonInTheMiddle(): void
    {
        $m = $this->createMaterial(['file_name' => 'old.doc', 'file_path' => $this->storedFile('doc', 'x')]);

        $body = $this->get("student/files/{$m['material_id']}/preview?embed=1")->getBody();

        $this->assertStringNotContainsString('fa-download', $body);
    }

    public function testImagesAndTextArePreviewed(): void
    {
        $img = $this->createMaterial(['file_name' => 'chart.png', 'file_path' => $this->storedFile('png', 'x')]);
        $txt = $this->createMaterial(['file_name' => 'notes.txt', 'file_path' => $this->storedFile('txt', 'hello')]);

        $this->assertStringContainsString('class="vw-image"', $this->get("student/files/{$img['material_id']}/preview")->getBody());
        $this->assertStringContainsString('"text"', $this->get("student/files/{$txt['material_id']}/preview")->getBody());
    }

    public function testWithLibreOfficeEveryOfficeFileIsShownAsPdf(): void
    {
        PreviewConverter::useBinary(__FILE__); // any existing path counts as "installed"

        foreach (['old.doc', 'essay.docx', 'deck.ppt', 'deck.pptx', 'sheet.xlsx'] as $name) {
            $m    = $this->createMaterial(['file_name' => $name, 'file_path' => $this->storedFile(pathinfo($name, PATHINFO_EXTENSION), 'x')]);
            $body = $this->get("student/files/{$m['material_id']}/preview")->getBody();

            $this->assertStringContainsString('pdf.min.js', $body, $name);
            $this->assertStringContainsString(json_encode(base_url("student/files/{$m['material_id']}/pdf")), $body, $name);
        }
    }

    public function testPdfRouteIsNotFoundWhenNothingCanBeConverted(): void
    {
        $m = $this->createMaterial(['file_name' => 'essay.docx', 'file_path' => $this->storedFile('docx', 'PK')]);

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->get("student/files/{$m['material_id']}/pdf");
    }

    public function testWordFilesAreDrawnInTheBrowser(): void
    {
        $m = $this->createMaterial(['file_name' => 'essay.docx', 'file_path' => $this->storedFile('docx', 'PK')]);

        $body = $this->get("student/files/{$m['material_id']}/preview")->getBody();

        $this->assertStringContainsString('docx-preview', $body);
        $this->assertStringContainsString(json_encode(base_url("student/files/{$m['material_id']}/view")), $body);
    }

    public function testPowerPointFilesAreDrawnInTheBrowser(): void
    {
        $m = $this->createMaterial(['file_name' => 'deck.pptx', 'file_path' => $this->storedFile('pptx', 'PK')]);

        $this->assertStringContainsString('pptx-preview', $this->get("student/files/{$m['material_id']}/preview")->getBody());
    }

    public function testOldOfficeFormatsOfferADownload(): void
    {
        $m = $this->createMaterial(['file_name' => 'old.doc', 'file_path' => $this->storedFile('doc', 'x')]);

        $result = $this->get("student/files/{$m['material_id']}/preview");

        $result->assertSee("can't be previewed here");
        $result->assertDontSee('docx-preview.min.js');
    }

    public function testEmbedModeHasNoTopBar(): void
    {
        $m = $this->createMaterial(['file_name' => 'essay.docx', 'file_path' => $this->storedFile('docx', 'PK')]);

        $this->assertStringNotContainsString('class="vw-bar"', $this->get("student/files/{$m['material_id']}/preview?embed=1")->getBody());
        $this->assertStringContainsString('class="vw-bar"', $this->get("student/files/{$m['material_id']}/preview")->getBody());
    }

    public function testLinksOpenTheirOwnPage(): void
    {
        $m = $this->createMaterial(['file_path' => 'https://drive.google.com/file/d/xyz/view', 'file_type' => 'link']);

        $this->assertSame('https://drive.google.com/file/d/xyz/view', $this->get("student/files/{$m['material_id']}/preview")->getRedirectUrl());
    }

    public function testStudentsCannotPreviewUnpublishedFiles(): void
    {
        $m = $this->createMaterial(['file_path' => $this->storedFile('pdf')], 'Pending Secretary');

        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->get("student/files/{$m['material_id']}/preview");
    }

    public function testMissingFileSaysSo(): void
    {
        $this->loginAs('Secretary');
        $m = $this->createMaterial(['file_path' => 'uploads/materials/gone.pdf'], 'Pending Secretary');

        $this->get("council/files/{$m['material_id']}/preview")->assertSee('missing on the server');
    }

    public function testCouncilViewerWorksForUnpublishedFiles(): void
    {
        $this->loginAs('Secretary');
        $m = $this->createMaterial(['file_name' => 'draft.docx', 'file_path' => $this->storedFile('docx', 'PK')], 'Pending Secretary');

        $result = $this->get("council/files/{$m['material_id']}/preview");

        $result->assertOK();
        $result->assertSee('docx-preview');
        $this->assertStringContainsString(base_url("council/files/{$m['material_id']}") . '?download=1', $result->getBody());
    }

    public function testCouncilViewerNeedsSignIn(): void
    {
        $m = $this->createMaterial(['file_path' => $this->storedFile('pdf')], 'Pending Secretary');

        $this->assertRedirectsTo($this->get("council/files/{$m['material_id']}/preview"), 'login');
    }

    public function testApprovalViewButtonOpensTheViewer(): void
    {
        $this->loginAs('Secretary');
        $m = $this->createMaterial(['file_path' => $this->storedFile('pdf')], 'Pending Secretary');

        $this->assertStringContainsString(base_url("council/files/{$m['material_id']}/preview"), $this->get('approval')->getBody());
    }

    public function testCouncilDownloadParameterSavesTheFile(): void
    {
        $this->loginAs('Secretary');
        $m = $this->createMaterial(['file_name' => 'a.pdf', 'file_path' => $this->storedFile('pdf')], 'Pending Secretary');

        $inlineRes = $this->get("council/files/{$m['material_id']}")->response();
        $inlineRes->buildHeaders();
        $inline = $inlineRes->getHeaderLine('Content-Disposition');
        $downloadRes = $this->get("council/files/{$m['material_id']}?download=1")->response();
        $downloadRes->buildHeaders();
        $download = $downloadRes->getHeaderLine('Content-Disposition');

        $this->assertStringStartsWith('inline', $inline);
        $this->assertStringStartsWith('attachment', $download);
    }

    public function testThePopUpPreviewIsServedTheRealFileBytes(): void
    {
        // The pop-up loads council/files/{id}/preview, whose viewer fetches council/files/{id}:
        // that must stream the stored file itself, not just its path
        $this->loginAs('Secretary');
        $contents = "%PDF-1.4
% real bytes " . bin2hex(random_bytes(8)) . "
";
        $stored = $this->storedFile('pdf', $contents);
        $m = $this->createMaterial(['file_name' => 'a.pdf', 'file_path' => $stored], 'Pending Secretary');

        $viewer = $this->get("council/files/{$m['material_id']}/preview?embed=1")->getBody();
        $this->assertStringContainsString(json_encode(base_url("council/files/{$m['material_id']}")), $viewer);
        $this->assertStringNotContainsString($stored, $viewer);

        $res = $this->get("council/files/{$m['material_id']}")->response();
        ob_start();
        $res->sendBody();
        $this->assertSame($contents, ob_get_clean());
    }
}
