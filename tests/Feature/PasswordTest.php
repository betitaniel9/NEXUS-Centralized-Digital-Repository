<?php

namespace Tests\Feature;

use App\Libraries\PasswordReset;
use Tests\Support\NexusTestCase;

/**
 * Change password (any signed-in user), Forgot password (emailed link), and the Adviser's Reset password.
 *
 * @internal
 */
final class PasswordTest extends NexusTestCase
{
    private const NEW = 'BrandNew456!';

    private function hashOf(int $userId): string
    {
        return (string) $this->db->table('users')->where('user_id', $userId)->get()->getRow()->password;
    }

    private function change(array $overrides = []): \CodeIgniter\Test\TestResponse
    {
        return $this->post('account/password', $overrides + [
            'current_password' => self::PASSWORD,
            'new_password'     => self::NEW,
            'confirm_password' => self::NEW,
            'back'             => base_url('student/saved'),
        ]);
    }

    // ---------------------------------------------------------------- change password

    public function testStudentCanChangeTheirPassword(): void
    {
        $me = $this->loginAs('Student');

        $result = $this->change();

        $this->assertRedirectsTo($result, 'student/saved');
        $this->assertFlash('success', 'Your password was changed');
        $this->assertTrue(password_verify(self::NEW, $this->hashOf($me['user_id'])));
        $this->assertFalse(password_verify(self::PASSWORD, $this->hashOf($me['user_id'])));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'password_changed', 'user_id' => $me['user_id']]));
    }

    public function testCouncilMemberCanChangeTheirPasswordAndSignInWithIt(): void
    {
        $me = $this->loginAs('Secretary');

        $this->change(['back' => base_url('approval')]);
        $this->assertTrue(password_verify(self::NEW, $this->hashOf($me['user_id'])));

        // The new password works at the sign-in form; the old one doesn't
        $this->withSession([]);
        $this->post('auth/login', ['email' => $me['email'], 'password' => self::PASSWORD]);
        $this->assertFlash('error', 'Incorrect email or password');

        $this->withSession([]);
        $this->assertRedirectsTo($this->post('auth/login', ['email' => $me['email'], 'password' => self::NEW]), 'loading');
    }

    public static function badChanges(): array
    {
        return [
            'wrong current password' => [['current_password' => 'nope-nope'], 'current password is incorrect'],
            'too short'              => [['new_password' => 'short', 'confirm_password' => 'short'], 'at least 8 characters'],
            'confirm does not match' => [['confirm_password' => 'Different789!'], 'do not match'],
            'same as current'        => [['new_password' => self::PASSWORD, 'confirm_password' => self::PASSWORD], 'must be different'],
            'no current password'    => [['current_password' => ''], 'Current password'],
        ];
    }

    /** @dataProvider badChanges */
    public function testBadChangesAreRejectedAndTheDialogReopens(array $overrides, string $message): void
    {
        $me = $this->loginAs('Student');

        $this->change($overrides);

        $this->assertFlash('error', 'Password not changed.');
        $this->assertFlash('error', $message);
        $this->assertFlash(\App\Controllers\Account::OPEN_DIALOG);
        $this->assertTrue(password_verify(self::PASSWORD, $this->hashOf($me['user_id'])), 'password unchanged');
    }

    public function testGuestsCannotChangeAPassword(): void
    {
        $this->assertRedirectsTo($this->post('account/password', ['new_password' => self::NEW]), 'login');
    }

    public function testBackOnlyGoesToThisSite(): void
    {
        $this->loginAs('Student');

        $result = $this->change(['back' => 'https://evil.example.com/phish']);

        $this->assertRedirectsTo($result, 'student');
        $this->assertStringNotContainsString('evil.example.com', $result->getRedirectUrl());
    }

    public function testChangePasswordIsInBothAccountMenus(): void
    {
        $this->loginAs('Student');
        $page = $this->get('student')->getBody();
        $this->assertStringContainsString('data-password-open', $page);
        $this->assertStringContainsString('id="libPassword"', $page);
        $this->assertStringContainsString(base_url('account/password'), $page);

        $this->loginAs('Secretary');
        $page = $this->get('approval')->getBody();
        $this->assertStringContainsString('data-pw-open', $page);
        $this->assertStringContainsString('id="pwModal"', $page);
    }

    public function testGuestsDoNotGetTheDialog(): void
    {
        $page = $this->get('student')->getBody();
        $this->assertStringNotContainsString('id="libPassword"', $page);
    }

    // ---------------------------------------------------------------- forgot password (emailed link)

    private ?\CodeIgniter\Test\Mock\MockEmail $mail = null;

    /** Swaps the mailer for one that records instead of sending. */
    private function fakeMail(bool $works = true): void
    {
        config('Email')->fromEmail = 'nexus.sender@example.com';
        $this->mail = new \CodeIgniter\Test\Mock\MockEmail(config('Email'));
        $this->mail->returnValue = $works;
        \Config\Services::injectMock('email', $this->mail);
    }

    /** Asks for a link and returns the token from the email that was sent. */
    private function requestLink(array $user): string
    {
        $this->fakeMail();
        $this->post('forgot-password', ['email' => $user['email']]);
        $this->assertNotEmpty($this->mail->archive, 'an email was sent');
        $this->assertMatchesRegularExpression('#reset-password/([a-f0-9]{64})#', $this->mail->archive['body']);
        preg_match('#reset-password/([a-f0-9]{64})#', $this->mail->archive['body'], $m);

        return $m[1];
    }

    public function testForgotPasswordPageAsksForTheEmail(): void
    {
        $result = $this->get('forgot-password');
        $result->assertOK();
        $result->assertSee('Forgot your password?');
        $result->assertSee('Email me a reset link');
    }

    public function testLoginPageLinksToIt(): void
    {
        $this->assertStringContainsString(base_url('forgot-password'), $this->get('login')->getBody());
    }

    public function testResetLinkIsEmailedToTheAccount(): void
    {
        $user = $this->createUser('Student');
        $this->fakeMail();

        $result = $this->post('forgot-password', ['email' => strtoupper($user['email'])]);

        $this->assertRedirectsTo($result, 'forgot-password');
        $this->assertFlash('resetSentTo', strtolower($user['email']));
        $this->assertSame([$user['email']], (array) $this->mail->archive['recipients']);
        $this->assertStringContainsString('Reset your NEXUS password', $this->mail->archive['subject']);
        $this->assertStringContainsString(base_url('reset-password/'), $this->mail->archive['body']);

        // Only a hash of the token is stored
        $row = $this->db->table('password_resets')->get()->getRowArray();
        $this->assertSame($user['user_id'], (int) $row['user_id']);
        preg_match('#reset-password/([a-f0-9]{64})#', $this->mail->archive['body'], $m);
        $this->assertSame(hash('sha256', $m[1]), $row['token_hash']);
        $this->assertStringNotContainsString($m[1], json_encode($row));
    }

    public function testUnknownEmailGetsTheSameAnswerButNoEmail(): void
    {
        $this->fakeMail();

        $result = $this->post('forgot-password', ['email' => 'nobody99@g.batstate-u.edu.ph']);

        $this->assertRedirectsTo($result, 'forgot-password');
        $this->assertFlash('resetSentTo', 'nobody99@g.batstate-u.edu.ph');
        $this->assertEmpty($this->mail->archive);
        $this->assertSame(0, $this->countRows('password_resets'));
    }

    public function testDeactivatedAccountsGetNoLink(): void
    {
        $user = $this->createUser('Student', ['account_status' => 'deactivated']);
        $this->fakeMail();

        $this->post('forgot-password', ['email' => $user['email']]);

        $this->assertEmpty($this->mail->archive);
    }

    public function testOnlySchoolEmailsAreAccepted(): void
    {
        $this->fakeMail();
        $this->post('forgot-password', ['email' => 'someone@gmail.com']);
        $this->assertFlash('error', 'G Suite email');
        $this->assertEmpty($this->mail->archive);
    }

    public function testAtMostThreeLinksAnHour(): void
    {
        $user = $this->createUser('Student');
        for ($i = 0; $i < 5; $i++) {
            $this->fakeMail();
            $this->post('forgot-password', ['email' => $user['email']]);
        }

        $this->assertSame(PasswordReset::MAX_PER_HOUR, $this->countRows('password_resets'));
    }

    public function testMailFailureIsReported(): void
    {
        $user = $this->createUser('Student');
        $this->fakeMail(false);

        $this->post('forgot-password', ['email' => $user['email']]);

        $this->assertFlash('error', 'could not send the email');
    }

    public function testTheLinkSetsANewPasswordOnce(): void
    {
        $user  = $this->createUser('Student');
        $token = $this->requestLink($user);

        $form = $this->get('reset-password/' . $token);
        $form->assertOK();
        $form->assertSee('Choose a new password');
        $form->assertSee($user['email']);

        $result = $this->post('reset-password/' . $token, ['new_password' => self::NEW, 'confirm_password' => self::NEW]);

        $this->assertRedirectsTo($result, 'login');
        $this->assertFlash('success', 'Sign in with your new password');
        $this->assertTrue(password_verify(self::NEW, $this->hashOf($user['user_id'])));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'password_reset_link']));

        // Used: the link is dead now
        $this->get('reset-password/' . $token)->assertSee('This link no longer works');
        $this->post('reset-password/' . $token, ['new_password' => 'Another111!', 'confirm_password' => 'Another111!']);
        $this->assertTrue(password_verify(self::NEW, $this->hashOf($user['user_id'])));
    }

    public function testResetFormChecksTheNewPassword(): void
    {
        $user  = $this->createUser('Student');
        $token = $this->requestLink($user);

        $this->post('reset-password/' . $token, ['new_password' => 'short', 'confirm_password' => 'short']);
        $this->assertFlash('error', 'at least 8 characters');

        $this->post('reset-password/' . $token, ['new_password' => self::NEW, 'confirm_password' => 'Different1!']);
        $this->assertFlash('error', 'do not match');

        $this->assertTrue(password_verify(self::PASSWORD, $this->hashOf($user['user_id'])));
        $this->get('reset-password/' . $token)->assertSee('Choose a new password'); // still usable
    }

    public function testExpiredAndMadeUpLinksDoNotWork(): void
    {
        $user  = $this->createUser('Student');
        $token = $this->requestLink($user);
        $this->db->table('password_resets')->update(['expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        $this->get('reset-password/' . $token)->assertSee('This link no longer works');
        $this->get('reset-password/' . str_repeat('a', 64))->assertSee('This link no longer works');
        $this->get('reset-password/not-a-token')->assertSee('This link no longer works');

        $this->post('reset-password/' . $token, ['new_password' => self::NEW, 'confirm_password' => self::NEW]);
        $this->assertTrue(password_verify(self::PASSWORD, $this->hashOf($user['user_id'])));
    }

    public function testChangingThePasswordCancelsOpenLinks(): void
    {
        $user  = $this->createUser('Student');
        $token = $this->requestLink($user);

        $this->actAs($user);
        $this->change();

        $this->get('reset-password/' . $token)->assertSee('This link no longer works');
    }

    // ---------------------------------------------------------------- adviser reset


    public function testAdviserCanResetAnotherUsersPassword(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $this->post("users/{$student['user_id']}/password", ['password' => 'Temporary99', 'confirm_password' => 'Temporary99']);

        $this->assertFlash('success', 'temporary password');
        $this->assertTrue(password_verify('Temporary99', $this->hashOf($student['user_id'])));
        $this->assertSame(1, $this->countRows('activity_logs', ['action' => 'password_reset', 'entity_id' => $student['user_id']]));
    }

    public function testResetNeedsMatchingPasswordsOfEightCharacters(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $this->post("users/{$student['user_id']}/password", ['password' => 'short', 'confirm_password' => 'short']);
        $this->assertFlash('error', 'Password not reset');

        $this->post("users/{$student['user_id']}/password", ['password' => 'Temporary99', 'confirm_password' => 'Temporary00']);
        $this->assertFlash('error', 'do not match');

        $this->assertTrue(password_verify(self::PASSWORD, $this->hashOf($student['user_id'])));
    }

    public function testAdminAndOwnAccountCannotBeResetHere(): void
    {
        $me    = $this->loginAs('Adviser');
        $admin = $this->createUser('Admin');

        $this->post("users/{$admin['user_id']}/password", ['password' => 'Temporary99', 'confirm_password' => 'Temporary99']);
        $this->assertFlash('error', 'Admin accounts cannot be changed');

        $this->post("users/{$me['user_id']}/password", ['password' => 'Temporary99', 'confirm_password' => 'Temporary99']);
        $this->assertFlash('error', 'Change password');

        $this->assertTrue(password_verify(self::PASSWORD, $this->hashOf($admin['user_id'])));
        $this->assertTrue(password_verify(self::PASSWORD, $this->hashOf($me['user_id'])));
    }

    public function testOnlyTheUserManagerCanReset(): void
    {
        $this->loginAs('Secretary');
        $student = $this->createUser('Student');

        $this->post("users/{$student['user_id']}/password", ['password' => 'Temporary99', 'confirm_password' => 'Temporary99']);

        $this->assertTrue(password_verify(self::PASSWORD, $this->hashOf($student['user_id'])));
    }

    public function testUsersPageOffersResetPassword(): void
    {
        $this->loginAs('Adviser');
        $student = $this->createUser('Student');

        $page = $this->get('users')->getBody();
        $this->assertStringContainsString('id="resetPwModal"', $page);
        $this->assertStringContainsString('Reset password', $page);
    }
}
