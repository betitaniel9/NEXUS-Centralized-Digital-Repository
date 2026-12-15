<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Authentication
$routes->get('login', 'Auth::login');
$routes->post('auth/login', 'Auth::attemptLogin');
$routes->get('register', 'Auth::register');
$routes->post('auth/register', 'Auth::attemptRegister');
$routes->post('logout', 'Auth::logout');
// Forgot password: emailed reset link (App\Libraries\PasswordReset)
$routes->get('forgot-password', 'Account::forgot');
$routes->post('forgot-password', 'Account::sendResetLink');
$routes->get('reset-password/(:segment)', 'Account::resetForm/$1');
$routes->post('reset-password/(:segment)', 'Account::resetPassword/$1');

// Your own account (any signed-in user, student or council)
$routes->post('account/password', 'Account::changePassword', ['filter' => 'auth']);

// Student side
// Student library: browsing is public, no login needed
$routes->group('student', static function (RouteCollection $routes) {
    $routes->get('/', 'Student::index');
    $routes->get('search', 'Student::search');
    $routes->get('folder/(:num)', 'Student::category/$1');           // folders: All files, then 1st–4th year
    $routes->get('folder/(:num)/files', 'Student::allFiles/$1');     // "All files" folder (before the year route)
    $routes->get('folder/(:num)/(:segment)', 'Student::yearLevel/$1/$2');
    $routes->get('folder/(:num)/(:segment)/(:segment)', 'Student::subject/$1/$2/$3');
    $routes->get('files/(:num)/view', 'Student::view/$1');
    $routes->get('files/(:num)/preview', 'Student::preview/$1'); // viewer page: PDF, images, Word, PowerPoint, Excel, text
    $routes->get('files/(:num)/pdf', 'Student::pdf/$1');         // Office file converted to PDF (LibreOffice)
    $routes->get('files/(:num)/download', 'Student::download/$1');
    $routes->post('files/(:num)/like', 'Student::like/$1'); // guests may like too (kept per browser)
});

// Student library: needs an account (guests are sent to sign in, then brought back)
$routes->group('student', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->post('share', 'Student::share');            // "Share your notes": sender becomes a Contributor
    $routes->get('submissions', 'Student::submissions'); // My submissions: where each shared file is in the approval flow
    $routes->get('saved', 'Student::saved');             // Bookmarked materials
    $routes->get('contributors', 'Student::contributors'); // Top contributors: this week / this month
    $routes->post('files/(:num)/save', 'Student::bookmark/$1'); // saving needs an account
    $routes->post('files/(:num)/report', 'Student::report/$1'); // "Report a problem": seen by every council role
});

// Student Council (SC) side: Admin, Adviser, President, VP, Secretary, Technical Committee
$routes->group('', ['filter' => 'auth:council'], static function (RouteCollection $routes) {
    $routes->get('loading', 'Dashboard::loading');
    $routes->get('dashboard', 'Dashboard::index');
    $routes->get('submissions', 'Submissions::index');
    $routes->get('approval', 'Approvals::index');
    $routes->post('approval/(:num)/approve', 'Approvals::approve/$1');
    $routes->post('approval/(:num)/return', 'Approvals::returnFile/$1');
    $routes->get('council/files/(:num)', 'Approvals::file/$1'); // any material, published or not
    $routes->get('council/files/(:num)/preview', 'Approvals::preview/$1'); // viewer page (no download)
    $routes->get('council/files/(:num)/pdf', 'Approvals::pdf/$1');         // Office file converted to PDF
    $routes->get('repository', 'Materials::index');
    $routes->get('contributors', 'Contributors::index'); // Top contributors board (every council role)
    $routes->get('reports', 'Reports::index');           // students' reports on library files (every council role)
    $routes->post('reports/(:num)/resolve', 'Reports::resolve/$1');
    $routes->post('reports/(:num)/dismiss', 'Reports::dismiss/$1');
    $routes->post('reports/(:num)/reopen', 'Reports::reopen/$1');
});

// User management: Adviser only (UserModel::USER_MANAGER)
$routes->group('', ['filter' => 'auth:users'], static function (RouteCollection $routes) {
    $routes->get('users', 'Users::index');
    $routes->post('users/create', 'Users::create');
    $routes->post('users/(:num)/roles', 'Users::updateRoles/$1');
    $routes->post('users/(:num)/status', 'Users::updateStatus/$1'); // block / deactivate / reactivate
    $routes->post('users/(:num)/delete', 'Users::delete/$1');       // only accounts with nothing on record
    $routes->post('users/(:num)/password', 'Users::resetPassword/$1'); // temporary password (forgot password)
});

// Technical Committee workspace (its Dashboard is /dashboard above, shown by role)
$routes->group('', ['filter' => 'auth:committee'], static function (RouteCollection $routes) {
    $routes->get('review', 'Committee::review');
    $routes->post('review/(:num)/accept', 'Committee::accept/$1');
    $routes->post('review/(:num)/return', 'Committee::returnFile/$1');

    $routes->get('my-sections', 'Committee::sections');
    $routes->post('my-sections/upload', 'Committee::upload');
    $routes->post('my-sections/subjects', 'Committee::addSubject'); // year levels are fixed (Config\Nexus)
    $routes->post('my-sections/repositories', 'Committee::addRepository');
    $routes->post('my-sections/repositories/(:num)/update', 'Committee::updateRepository/$1');
    $routes->post('my-sections/repositories/(:num)/delete', 'Committee::deleteRepository/$1'); // only when it has no files
    $routes->post('my-sections/(:num)/update', 'Committee::update/$1');
    $routes->post('my-sections/(:num)/delete', 'Committee::delete/$1');

    $routes->get('semester-review', 'Committee::semester');
    $routes->post('semester-review/file/(:num)', 'Committee::replaceFile/$1');
    $routes->post('semester-review/remove/(:num)', 'Committee::removeMaterial/$1');
    $routes->post('semester-review/section/(:num)/reviewed', 'Committee::markReviewed/$1');
});
