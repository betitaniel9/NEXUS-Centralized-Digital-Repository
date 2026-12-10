<?php

namespace Tests\Feature;

use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\NexusTestCase;

/**
 * The public student library: browsing, search, preview and download (app/Controllers/Student.php).
 * Students must only ever see published materials.
 */
final class StudentLibraryTest extends NexusTestCase
{
    private function assertNotFound(string $path): void
    {
        try {
            $this->get($path);
            $this->fail("Expected 404 for {$path}");
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);
        }
    }

    // ---------------------------------------------------------------- which materials are visible

    /** One material for every status, so every page can check that only published ones show. */
    private function materialsForEveryStatus(array $fields = []): void
    {
        $this->createMaterial($fields + ['title' => 'Published Reviewer'], 'Published');
        $this->createMaterial($fields + ['title' => 'Direct Upload'], null); // no submission = added directly
        foreach (['Pending Review', 'Under Technical Review', 'Pending Secretary', 'Pending Vice President',
                  'Pending President', 'Approved', 'Rejected', 'Revision Required'] as $status) {
            $this->createMaterial($fields + ['title' => 'Hidden ' . $status], $status);
        }
    }

    private function assertOnlyPublishedShown(string $body): void
    {
        $this->assertStringContainsString('Published Reviewer', $body);
        $this->assertStringContainsString('Direct Upload', $body);
        $this->assertStringNotContainsString('Hidden ', $body, 'An unpublished material is visible to students.');
    }

    public function testHomeShowsSectionsAndOnlyPublishedLatestFiles(): void
    {
        $this->materialsForEveryStatus();

        $result = $this->get('student');
        $result->assertOK();
        foreach (array_keys(config('Nexus')->sections) as $section) {
            $result->assertSee(esc($section));
        }
        $this->assertOnlyPublishedShown($result->getBody());
    }

    public function testHomeCountsOnlyPublishedFiles(): void
    {
        $this->materialsForEveryStatus();

        $this->get('student')->assertSee('2 files');
    }

    public function testLatestSubmissionDecidesVisibility(): void
    {
        // Published once, then sent back for review: hidden again
        $m = $this->createMaterial(['title' => 'Re-reviewed File'], 'Published');
        $this->db->table('submissions')->update(['submitted_at' => '2026-01-01 08:00:00']);
        $this->db->table('submissions')->insert([
            'material_id' => $m['material_id'], 'submitted_by' => $m['uploaded_by'],
            'submission_status' => 'Pending Secretary', 'submitted_at' => '2026-02-01 08:00:00',
        ]);
        // Returned once, then published: visible
        $n = $this->createMaterial(['title' => 'Fixed File'], 'Revision Required');
        $this->db->table('submissions')->where('material_id', $n['material_id'])->update(['submitted_at' => '2026-01-01 08:00:00']);
        $this->db->table('submissions')->insert([
            'material_id' => $n['material_id'], 'submitted_by' => $n['uploaded_by'],
            'submission_status' => 'Published', 'submitted_at' => '2026-02-01 08:00:00',
        ]);

        $body = $this->get('student/search?q=File')->getBody();
        $this->assertStringContainsString('Fixed File', $body);
        $this->assertStringNotContainsString('Re-reviewed File', $body);
    }

    public function testCategoryYearAndSubjectFoldersOnlyShowPublished(): void
    {
        $cat     = $this->categoryId('Templates');
        $year    = $this->yearId('2nd year');
        $subject = $this->createSubject('Data Structures', 'IT-211');
        $this->materialsForEveryStatus(['category_id' => $cat, 'year_level_id' => $year, 'subject_id' => $subject]);

        // The section shows folders only: "All files" first, then every year level (empty ones too)
        $category = $this->get("student/folder/{$cat}");
        $category->assertOK();
        $body = $category->getBody();
        $this->assertLessThan(strpos($body, '1st year'), strpos($body, 'All files'));
        $this->assertLessThan(strpos($body, '2nd year'), strpos($body, '1st year'));
        $category->assertSee('4th year');
        $category->assertSee('2 files · 1 subject');
        $this->assertStringNotContainsString('Published Reviewer', $body);

        // The "All files" folder lists every published file
        $allFiles = $this->get("student/folder/{$cat}/files");
        $allFiles->assertOK();
        $this->assertOnlyPublishedShown($allFiles->getBody());

        $yearPage = $this->get("student/folder/{$cat}/{$year}");
        $yearPage->assertOK();
        $yearPage->assertSee('Data Structures');

        $files = $this->get("student/folder/{$cat}/{$year}/{$subject}");
        $files->assertOK();
        $this->assertOnlyPublishedShown($files->getBody());
    }

    public function testAllYearsAndGeneralFolders(): void
    {
        $cat = $this->categoryId('Career Resources');
        $this->createMaterial(['title' => 'No Year No Subject', 'category_id' => $cat]);
        $this->createMaterial(['title' => 'First Year File', 'category_id' => $cat, 'year_level_id' => $this->yearId('1st year')]);

        // "All files" lists both, with or without a year level
        $all = $this->get("student/folder/{$cat}/files")->getBody();
        $this->assertStringContainsString('No Year No Subject', $all);
        $this->assertStringContainsString('First Year File', $all);
        $this->get("student/folder/{$cat}/all")->assertSee('General');

        $general = $this->get("student/folder/{$cat}/all/general")->getBody();
        $this->assertStringContainsString('No Year No Subject', $general);
        $this->assertStringNotContainsString('First Year File', $general);
    }

    public function testEmptySectionShowsEmptyMessage(): void
    {
        $this->get('student/folder/' . $this->categoryId('Internship Guide'))
            ->assertSee('Nothing has been published in this section yet.');
    }

    public static function missingFolders(): array
    {
        return [
            'unknown section'    => ['student/folder/99999'],
            'unknown year'       => ['student/folder/{cat}/99999'],
            'year not a number'  => ['student/folder/{cat}/abc'],
            'unknown subject'    => ['student/folder/{cat}/all/99999'],
            'subject not number' => ['student/folder/{cat}/all/abc'],
        ];
    }

    /** @dataProvider missingFolders */
    public function testUnknownFoldersAre404(string $path): void
    {
        $this->assertNotFound(str_replace('{cat}', (string) $this->categoryId(), $path));
    }

    public function testSortOptionsWork(): void
    {
        $cat = $this->categoryId();
        $this->createMaterial(['title' => 'Bravo', 'category_id' => $cat, 'file_size' => 10]);
        $this->createMaterial(['title' => 'Alpha', 'category_id' => $cat, 'file_size' => 999]);

        $byName = $this->get("student/folder/{$cat}/all/general?sort=name")->getBody();
        $this->assertLessThan(strpos($byName, 'Bravo'), strpos($byName, 'Alpha'));

        $bySize = $this->get("student/folder/{$cat}/all/general?sort=size")->getBody();
        $this->assertLessThan(strpos($bySize, 'Bravo'), strpos($bySize, 'Alpha'));

        // Unknown sort values fall back to the default instead of erroring
        $this->get("student/folder/{$cat}/all/general?sort=DROP%20TABLE")->assertOK();
    }

    // ---------------------------------------------------------------- search

    public function testSearchFindsPublishedByTitleSubjectAndCode(): void
    {
        $subject = $this->createSubject('Discrete Mathematics', 'MATH-201');
        $this->createMaterial(['title' => 'Logic Reviewer', 'subject_id' => $subject]);
        $this->createMaterial(['title' => 'Logic Draft', 'subject_id' => $subject], 'Pending Secretary');

        foreach (['logic', 'LOGIC', 'Discrete', 'math-201'] as $q) {
            $body = $this->get('student/search?q=' . urlencode($q))->getBody();
            $this->assertStringContainsString('Logic Reviewer', $body, "Search '{$q}'");
            $this->assertStringNotContainsString('Logic Draft', $body, "Search '{$q}' showed an unpublished file");
        }
    }

    public function testEmptySearchShowsPrompt(): void
    {
        $this->createMaterial(['title' => 'Anything']);

        $result = $this->get('student/search?q=');
        $result->assertSee('Type something in the search bar');
        $result->assertDontSee('Anything');
    }

    public function testSearchWithNoMatches(): void
    {
        $this->get('student/search?q=zzzznothing')->assertSee('No files match your search');
    }

    public function testSearchEscapesUserInput(): void
    {
        $result = $this->get('student/search?q=' . urlencode('<script>alert(1)</script>'));

        $result->assertOK();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $result->getBody());
    }

    public function testMaterialTitlesAreEscaped(): void
    {
        $this->createMaterial(['title' => '<img src=x onerror=alert(1)>']);

        $body = $this->get('student')->getBody();
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $body);
    }

    // ---------------------------------------------------------------- view / download

    public function testLinkMaterialRedirectsToTheLink(): void
    {
        $m = $this->createMaterial(['file_path' => 'https://drive.google.com/file/d/xyz/view', 'file_type' => 'link']);

        $this->assertSame('https://drive.google.com/file/d/xyz/view', $this->get("student/files/{$m['material_id']}/view")->getRedirectUrl());
        $this->assertSame('https://drive.google.com/file/d/xyz/view', $this->get("student/files/{$m['material_id']}/download")->getRedirectUrl());
    }

    public function testPdfIsShownInlineAndDownloadedAsAttachment(): void
    {
        $m = $this->createMaterial(['file_name' => 'Reviewer.pdf', 'file_path' => $this->storedFile('pdf')]);

        $view = $this->get("student/files/{$m['material_id']}/view");
        $view->assertStatus(200);
        $view->response()->buildHeaders();
        $this->assertStringStartsWith('inline', $view->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('application/pdf', $view->response()->getHeaderLine('Content-Type'));
        $this->assertSame('nosniff', $view->response()->getHeaderLine('X-Content-Type-Options'));

        $download = $this->get("student/files/{$m['material_id']}/download");
        $download->assertStatus(200);
        $download->response()->buildHeaders();
        $this->assertStringStartsWith('attachment', $download->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('Reviewer.pdf', $download->response()->getHeaderLine('Content-Disposition'));
    }

    public function testNonPreviewableFileIsNeverShownInline(): void
    {
        $m = $this->createMaterial(['file_name' => 'evil.html', 'file_type' => 'html', 'file_path' => $this->storedFile('html', '<script>alert(1)</script>')]);

        $view = $this->get("student/files/{$m['material_id']}/view");
        $view->response()->buildHeaders();
        $this->assertStringStartsWith('attachment', $view->response()->getHeaderLine('Content-Disposition'));
    }

    public function testUnpublishedFilesCannotBeOpenedByStudents(): void
    {
        foreach (['Pending Review', 'Pending Secretary', 'Pending President', 'Revision Required'] as $status) {
            $m = $this->createMaterial(['file_path' => $this->storedFile('pdf')], $status);
            $this->assertNotFound("student/files/{$m['material_id']}/view");
            $this->assertNotFound("student/files/{$m['material_id']}/download");
        }
    }

    public function testMissingFilesAre404(): void
    {
        $this->assertNotFound('student/files/99999/view');

        $m = $this->createMaterial(['file_path' => 'uploads/materials/gone.pdf']);
        $this->assertNotFound("student/files/{$m['material_id']}/download");
    }

    public function testFilePathOutsideUploadsIsNotServed(): void
    {
        $m = $this->createMaterial(['file_name' => 'x.php', 'file_path' => '../../app/Config/Database.php']);

        $this->assertNotFound("student/files/{$m['material_id']}/download");
    }

    // ---------------------------------------------------------------- landing page

    public function testLandingPageLinksSectionsToTheLibrary(): void
    {
        $result = $this->get('/');

        $result->assertOK();
        $this->assertStringContainsString(base_url('student/folder/' . $this->categoryId('Academic Reviewers')), $result->getBody());
        $this->assertStringContainsString(base_url('student?share=1'), $result->getBody());
    }

    public function testShareFormOpensFromQueryString(): void
    {
        $closed = $this->get('student')->getBody();
        $open   = $this->get('student?share=1')->getBody();

        $this->assertNotSame($closed, $open, '?share=1 should open the share form');
    }

    public function testSignedInStudentSeesTheirNamePrefilled(): void
    {
        $user = $this->loginAs('Student');

        $this->get('student')->assertSee($user['email']);
    }
}
