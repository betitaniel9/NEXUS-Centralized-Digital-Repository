# NEXUS tests

## Run

1. Start MySQL in XAMPP.
2. From the project folder:

```
php vendor/bin/phpunit                          # everything
php vendor/bin/phpunit tests/Feature/AuthTest.php   # one file
php vendor/bin/phpunit --filter Approval        # tests whose name matches
php vendor/bin/phpunit --testdox                # readable list of what was checked
```

Each run drops and recreates a separate database, `nexus_test`, from
`tests/_support/Database/schema.sql`, and empties it before every test.
The real `nexus` database is never touched (the bootstrap refuses any database name without "test").

## After changing the database

Re-export the schema so the tests use the new tables/columns:

```
C:\softwares\xampp\mysql\bin\mysqldump.exe -uroot --no-data --skip-comments --compact nexus > tests/_support/Database/schema.sql
```

## What is where

| File | Covers |
|---|---|
| `unit/RolesAndStagesTest.php` | Council roles, landing page per role, approval stage chain |
| `unit/HelpersTest.php` | council / student view helpers |
| `unit/MaterialFilesTest.php` | links vs stored files, previews, SR code for the watermark, no files served from outside `writable/uploads` |
| `Feature/AuthTest.php` | login, register, logout, CSRF |
| `Feature/AccessControlTest.php` | every protected page and action × guest / student / each council role |
| `Feature/StudentLibraryTest.php` | browsing, search, sorting, view/download, only published files visible |
| `Feature/ShareNotesTest.php` | "Share your notes": account required, register → back to the form, validation, Student → Contributor |
| `Feature/ContributorAndReactionsTest.php` | "My submissions" tracker, likes (guests too, kept per browser, moved to the account on sign-in), bookmarks ("Saved", sign-in only), "Most liked" sort |
| `Feature/CommitteeTest.php` | review accept/return, upload, subjects, delete, semester review (fix link, remove old, mark reviewed), committee dashboard, preview watermark code |
| `Feature/CouncilPagesTest.php` | council Dashboard, Submissions (tracking) and Repository (filters, stats) show database data |
| `Feature/ApprovalFlowTest.php` | (Secretary or VP) → (President or Adviser), wrong-stage protection, full journey to the library |
| `Feature/LibraryStructureSeederTest.php` | the sections / year levels seeder |

`_support/NexusTestCase.php` has the helpers: `loginAs('Secretary')`, `createUser()`, `createMaterial([...], 'Pending President')`,
`createSubject()`, `storedFile()`, `assertRedirectsTo()`, `assertFlash()`. `post()` sends a valid CSRF token automatically;
`postWithoutToken()` does not.

## Not covered here

PHPUnit cannot do a *successful* real file upload (PHP only moves files that came through a real HTTP upload),
and it does not run JavaScript. Both belong to browser (end-to-end) tests.
