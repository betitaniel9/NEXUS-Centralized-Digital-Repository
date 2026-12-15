<?php

namespace Tests\Feature;

use App\Libraries\FileDetails;
use Tests\Support\NexusTestCase;

/**
 * Who shared a file and its review so far (council "View file" side panel),
 * the council Top contributors page, and the library's quick details.
 */
final class FileDetailsTest extends NexusTestCase
{
    public function testDetailsNameTheSubmitterTheirNoteAndTheReviewSoFar(): void
    {
        $student = $this->createUser('Contributor', ['first_name' => 'Maria', 'Last_name' => 'Santos', 'email' => '23-12345@g.batstate-u.edu.ph']);
        $reviewer = $this->createUser('Technical Committee', ['first_name' => 'Rey', 'Last_name' => 'Cruz']);
        $m = $this->createMaterial(['description' => 'Chapter 1 to 5'], 'Pending Secretary', $student['user_id']);
        $this->db->table('submissions')->where('submission_id', $m['submission_id'])->update(['submission_notes' => 'Please check page 3']);
        $this->db->table('approvals')->insert([
            'submission_id'  => $m['submission_id'],
            'approver_id'    => $reviewer['user_id'],
            'role_id'        => 6,
            'approval_stage' => 'Technical Committee',
            'decision'       => 'Approved',
            'remarks'        => 'Looks good',
            'reviewed_at'    => date('Y-m-d H:i:s'),
        ]);

        $d = FileDetails::forMaterials([$m['material_id']])[$m['material_id']];

        $this->assertSame('Maria Santos', $d['person']['name']);
        $this->assertSame('23-12345', $d['person']['srCode']);
        $this->assertStringContainsString('Contributor', $d['person']['roles']);
        $this->assertSame(1, $d['person']['shared']);
        $this->assertSame('Please check page 3', $d['note']);
        $this->assertSame('Chapter 1 to 5', $d['description']);
        $this->assertCount(1, $d['history']);
        $this->assertSame('Rey Cruz', $d['history'][0]['by']);
        $this->assertSame('Looks good', $d['history'][0]['remarks']);
    }

    public function testApprovalsViewButtonCarriesTheSidePanel(): void
    {
        $student = $this->createUser('Contributor', ['first_name' => 'Maria', 'Last_name' => 'Santos']);
        $this->createMaterial(['title' => 'Local Notes', 'file_path' => $this->storedFile()], 'Pending Secretary', $student['user_id']);
        $this->loginAs('Secretary');

        $body = (string) $this->get('approval')->getBody();
        $this->assertStringContainsString('data-details="', $body);
        // Attribute values are entity-encoded; the browser decodes them back to JSON
        $this->assertStringContainsString('"email":"' . $student['email'] . '"', html_entity_decode($body, ENT_QUOTES | ENT_HTML5));
        $this->assertStringContainsString('fp-side', $body);
    }

    public function testCouncilSeesTheBoardWithFullNames(): void
    {
        $student = $this->createUser('Contributor', ['first_name' => 'Maria', 'Last_name' => 'Santos']);
        $this->createMaterial([], 'Published', $student['user_id']);

        $this->loginAs('President');
        $page = $this->get('contributors');
        $page->assertOK();
        $body = (string) $page->getBody();
        $this->assertStringContainsString('Maria Santos', $body);
        $this->assertStringContainsString($student['email'], $body);
        $this->assertStringContainsString('href="' . base_url('contributors') . '"', $body); // sidebar link

        $this->loginAs('Technical Committee');
        $this->get('contributors')->assertOK();
    }

    public function testStudentsCannotOpenTheCouncilBoard(): void
    {
        $this->loginAs('Student');
        $this->assertRedirectsTo($this->get('contributors'), 'student');
    }

    public function testLibraryShowsWhoSharedEachFile(): void
    {
        $student = $this->createUser('Contributor', ['first_name' => 'Maria', 'Last_name' => 'Santos']);
        $this->createMaterial(['title' => 'Student Notes'], 'Published', $student['user_id']);
        $this->createMaterial(['title' => 'Council Notes'], 'Published');

        $body = (string) $this->get('student/folder/' . $this->categoryId() . '/files')->getBody();
        $this->assertStringContainsString('Maria S.', $body);
        $this->assertStringNotContainsString('Santos', $body);
        $this->assertStringContainsString('Student Council', $body);
        $this->assertStringContainsString('file-quick', $body);
    }
}
