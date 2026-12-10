<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * NEXUS settings that are not stored in the database.
 * Each value can be overridden in .env, e.g.  nexus.sharesPerHour = 10
 */
class Nexus extends BaseConfig
{
    /** School G Suite addresses end with this (the only accounts that may sign up). */
    public string $schoolEmailDomain = '@g.batstate-u.edu.ph';

    /**
     * LibreOffice's soffice program, used to preview Word / PowerPoint / Excel files as PDFs.
     * Leave empty to look in the usual install folders (e.g. C:\Program Files\LibreOffice\program\soffice.exe).
     * Without LibreOffice, .docx / .pptx are drawn in the browser instead and older .doc / .ppt can only be downloaded.
     */
    public string $officeConverter = '';

    /**
     * Semester review → "Fix link": open the new download link first and refuse it if it fails
     * (HTTP error, timeout). Turn off where the server has no internet access (and in tests).
     */
    public bool $verifyLinks = true;

    /** How many notes one student account may share per hour, to stop spam. */
    public int $sharesPerHour = 5;

    /**
     * The library sections (categories table), same names, order and descriptions as the landing page folders.
     * The order matters: folder colours follow category_id (1 = blue … 8 = pink).
     * Created by `php spark db:seed LibraryStructureSeeder`; the Committee cannot add or rename these.
     *
     * @var array<string, string> name => description
     */
    public array $sections = [
        'Academic Reviewers'       => 'Reviewer PDFs, summary notes, practice questions and flashcards.',
        'Programming Cheat Sheets' => 'Quick guides for Python, C++ and more.',
        'Templates'                => 'Lab reports, capstone, thesis, resume and portfolio.',
        'Internship Guide'         => 'Requirements, interview tips and a portfolio checklist.',
        'Career Resources'         => 'Resume samples, LinkedIn and GitHub guides, free certifications.',
        'Learning Resources'       => 'General study materials for self paced learning.',
        'Software Repository'      => 'VS Code, GitHub Desktop, MySQL Workbench, XAMPP and Figma.',
        'Student Contributions'    => 'Reviewers and notes shared by your fellow students.',
    ];

    /**
     * Font Awesome icon for each section on the student library home (any other section gets a folder).
     *
     * @var array<string, string> name => icon class
     */
    public array $sectionIcons = [
        'Academic Reviewers'       => 'fa-solid fa-book-open',
        'Programming Cheat Sheets' => 'fa-solid fa-code',
        'Templates'                => 'fa-regular fa-file-lines',
        'Internship Guide'         => 'fa-solid fa-briefcase',
        'Career Resources'         => 'fa-solid fa-user-group',
        'Learning Resources'       => 'fa-solid fa-lightbulb',
        'Software Repository'      => 'fa-solid fa-database',
        'Student Contributions'    => 'fa-solid fa-hand-holding-heart',
    ];

    /**
     * Announcements on the student library home, newest first. Dates are Y-m-d.
     *
     * @var list<array{title: string, body: string, date: string}>
     */
    public array $announcements = [
        [
            'title' => 'Welcome to CICS Nexus!',
            'body'  => 'A free and open library for all CICS students. Browse, download and share learning materials to help the whole community.',
            'date'  => '2026-11-01',
        ],
    ];

    /**
     * Year levels (year_levels table), created by the same seeder.
     * Materials with no year level are shown under "All years".
     *
     * @var list<string>
     */
    public array $yearLevels = ['1st year', '2nd year', '3rd year', '4th year'];
}
