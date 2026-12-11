<?php

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * app/Helpers/council_helper.php and student_helper.php
 */
final class HelpersTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper(['council', 'student']);
    }

    public function testStatValue(): void
    {
        $this->assertSame('—', stat_value(null));
        $this->assertSame('—', stat_value(''));
        $this->assertSame('1,234', stat_value(1234));
        $this->assertSame('2.5', stat_value(2.5, 1));
        $this->assertSame('&lt;b&gt;', stat_value('<b>'));
    }

    public function testSubmissionStepCoversEveryStatus(): void
    {
        $expected = [
            'Pending Review'         => 'review',
            'Under Technical Review' => 'review',
            'Pending Secretary'      => 'approval',
            'Pending Vice President' => 'approval',
            'Pending President'      => 'approval',
            'Approved'               => 'approval',
            'Published'              => 'published',
            'Rejected'               => 'returned',
            'Revision Required'      => 'returned',
        ];
        foreach ($expected as $status => $group) {
            $this->assertSame($group, submission_step($status)['group'], $status);
        }
        $this->assertSame('other', submission_step('Weird')['group']);
    }

    public function testReviewPill(): void
    {
        $this->assertSame('With Secretary / VP', review_pill('Pending Secretary')['label']);
        $this->assertSame('With President / Adviser', review_pill('Pending President')['label']);
        $this->assertSame('Returned', review_pill('Revision Required')['label']);
        $this->assertSame('Published', review_pill('Published')['label']);
        $this->assertSame('Weird', review_pill('Weird')['label']);
    }

    public function testFormatBytes(): void
    {
        $this->assertSame('—', format_bytes(null));
        $this->assertSame('0 B', format_bytes(0));
        $this->assertSame('1,023 B', format_bytes(1023));
        $this->assertSame('1.0 KB', format_bytes(1024));
        $this->assertSame('1.5 MB', format_bytes((int) (1.5 * 1024 * 1024)));
        $this->assertSame('2.0 GB', format_bytes(2 * 1024 ** 3));
    }

    public function testShortDate(): void
    {
        $this->assertSame('Nov 7', short_date('2026-11-07 10:00:00'));
        $this->assertSame('—', short_date(null));
        $this->assertSame('—', short_date(''));
    }

    public function testDaysLabel(): void
    {
        $this->assertSame('—', days_label(null));
        $this->assertSame('Today', days_label(0));
        $this->assertSame('1 day', days_label(1));
        $this->assertSame('8 days', days_label(8));
    }

    public function testWeekRangeLabel(): void
    {
        // Wednesday 11 Nov 2026 → Mon 9 – Sun 15
        $this->assertSame('9–15 November 2026', week_range_label(strtotime('2026-11-11 12:00')));
        // Week across two months
        $this->assertSame('30 November – 6 December 2026', week_range_label(strtotime('2026-12-02 12:00')));
        // Week across two years
        $this->assertSame('28 December 2026 – 3 January 2027', week_range_label(strtotime('2026-12-30 12:00')));
    }

    public function testMaterialAndSectionState(): void
    {
        $this->assertSame('Missing file', material_state('broken')['label']);
        $this->assertSame('Archived', material_state('archived')['label']);
        $this->assertSame('Reviewed', section_state('reviewed')['label']);
        $this->assertSame('In progress', section_state('anything')['label']);
    }

    public function testHighlightEscapesAndMarks(): void
    {
        $this->assertSame('Data <mark>Struct</mark>ures', highlight('Data Structures', 'struct'));
        $this->assertSame('&lt;script&gt;', highlight('<script>', ''));
        $this->assertSame('&lt;b&gt;<mark>x</mark>&lt;/b&gt;', highlight('<b>x</b>', 'x'));
        // Regex characters in the query are treated literally
        $this->assertSame('C<mark>++</mark> guide', highlight('C++ guide', '++'));
    }

    public function testInitials(): void
    {
        $this->assertSame('JD', initials('juan', 'Dela Cruz'));
        $this->assertSame('Á', initials('ána', ''));
        $this->assertSame('?', initials('', ''));
    }

    public function testFolderIconEscapesClass(): void
    {
        $svg = folder_icon('"><script>');
        $this->assertStringNotContainsString('<script>', $svg);
        $this->assertStringStartsWith('<svg', $svg);
    }
}
