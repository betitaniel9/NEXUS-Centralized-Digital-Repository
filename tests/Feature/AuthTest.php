<?php

namespace Tests\Feature;

use Tests\Support\NexusTestCase;

/**
 * Sign in, sign up and sign out (app/Controllers/Auth.php).
 */
final class AuthTest extends NexusTestCase
{
    // ---------------------------------------------------------------- pages

    public function testLoginAndRegisterPagesRender(): void
    {
        $login = $this->get('login');
        $login->assertOK();
        $this->assertStringContainsString('name="csrf_test_name"', $login->getBody());
        $this->get('register')->assertOK();
    }

    public function testSignedInStudentIsSentToLibraryFromLoginAndRegister(): void
    {
        $this->loginAs('Student');
        $this->assertRedirectsTo($this->get('login'), 'student');
        $this->assertRedirectsTo($this->get('register'), 'student');
    }

    public function testSignedInCouncilIsSentToDashboardFromLogin(): void
    {
        $this->loginAs('Secretary');
        $this->assertRedirectsTo($this->get('login'), 'dashboard');
    }

    // ---------------------------------------------------------------- login

    public function testStudentLogsInAndGoesToLibrary(): void
    {
        $user   = $this->createUser('Student');
        $result = $this->post('auth/login', ['email' => $user['email'], 'password' => self::PASSWORD]);

        $this->assertRedirectsTo($result, 'student');
        $result->assertSessionHas('isLoggedIn', true);
        $result->assertSessionHas('user_id', $user['user_id']);
        $result->assertSessionHas('roles', ['Student']);
        $result->assertSessionHas('council_role', null);
        $this->assertFlash('success', 'Welcome back');
    }

    public function testCouncilMemberLogsInAndSeesLoadingScreen(): void
    {
        $user   = $this->createUser(['President', 'Student']);
        $result = $this->post('auth/login', ['email' => $user['email'], 'password' => self::PASSWORD]);

        $this->assertRedirectsTo($result, 'loading');
        $result->assertSessionHas('council_role', 'President');
    }

    public function testEmailIsCaseInsensitiveAndTrimmed(): void
    {
        $user   = $this->createUser('Student', ['email' => 'juan@g.batstate-u.edu.ph']);
        $result = $this->post('auth/login', ['email' => '  JUAN@G.BatState-U.edu.ph ', 'password' => self::PASSWORD]);

        $this->assertRedirectsTo($result, 'student');
        $result->assertSessionHas('user_id', $user['user_id']);
    }

    public function testWrongPasswordIsRejected(): void
    {
        $user   = $this->createUser('Student');
        $result = $this->post('auth/login', ['email' => $user['email'], 'password' => 'wrong-password']);

        $this->assertTrue($result->isRedirect());
        $result->assertSessionMissing('isLoggedIn');
        $this->assertFlash('error', 'Incorrect email or password');
    }

    public function testUnknownEmailGivesTheSameMessageAsWrongPassword(): void
    {
        $this->post('auth/login', ['email' => 'nobody@g.batstate-u.edu.ph', 'password' => self::PASSWORD]);

        $this->assertFlash('error', 'Incorrect email or password');
    }

    public function testNonSchoolEmailIsRejected(): void
    {
        $this->createUser('Student', ['email' => 'someone@gmail.com']);
        $result = $this->post('auth/login', ['email' => 'someone@gmail.com', 'password' => self::PASSWORD]);

        $result->assertSessionMissing('isLoggedIn');
        $this->assertFlash('error', 'G Suite');
    }

    public function testEmptyFieldsAreRejected(): void
    {
        $this->post('auth/login', ['email' => '', 'password' => '']);

        $this->assertFlash('error', 'Please enter your email and password');
    }

    public function testOldPasswordHashIsUpgradedOnLogin(): void
    {
        $old  = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $user = $this->createUser('Student', ['password' => $old]);

        $this->post('auth/login', ['email' => $user['email'], 'password' => self::PASSWORD]);

        $stored = $this->db->table('users')->where('user_id', $user['user_id'])->get()->getRow()->password;
        $this->assertNotSame($old, $stored);
        $this->assertTrue(password_verify(self::PASSWORD, $stored));
    }

    public function testLoginWithoutCsrfTokenIsBlocked(): void
    {
        $user = $this->createUser('Student');

        $this->expectException(\CodeIgniter\Security\Exceptions\SecurityException::class);
        $this->postWithoutToken('auth/login', ['email' => $user['email'], 'password' => self::PASSWORD]);
    }

    // ---------------------------------------------------------------- register

    private function registration(array $overrides = []): array
    {
        return $overrides + [
            'first_name'       => 'Juan',
            'last_name'        => 'Dela Cruz',
            'email'            => '23-00001@g.batstate-u.edu.ph',
            'password'         => 'secret-pass-1',
            'confirm_password' => 'secret-pass-1',
            'terms'            => '1',
        ];
    }

    public function testRegisterCreatesAStudentAccount(): void
    {
        $result = $this->post('auth/register', $this->registration(['email' => '  23-00001@G.BATSTATE-U.EDU.PH ']));

        $this->assertRedirectsTo($result, 'login');
        $this->assertFlash('success', 'Account created');
        $this->assertFlash('registered_email', '23-00001@g.batstate-u.edu.ph');

        $user = $this->db->table('users')->where('email', '23-00001@g.batstate-u.edu.ph')->get()->getRowArray();
        $this->assertNotNull($user, 'User row was not created (email should be stored lower-case).');
        $this->assertSame('Juan', $user['first_name']);
        $this->assertSame('Dela Cruz', $user['Last_name']);
        $this->assertNotSame('secret-pass-1', $user['password'], 'Password must be hashed.');
        $this->assertTrue(password_verify('secret-pass-1', $user['password']));
        $this->assertSame(1, $this->countRows('user_roles', ['user_id' => $user['user_id'], 'role_id' => 7]));
    }

    public function testNewAccountCanLogIn(): void
    {
        $this->post('auth/register', $this->registration());
        $result = $this->post('auth/login', ['email' => '23-00001@g.batstate-u.edu.ph', 'password' => 'secret-pass-1']);

        $this->assertRedirectsTo($result, 'student');
        $result->assertSessionHas('roles', ['Student']);
    }

    public static function invalidRegistrations(): array
    {
        return [
            'missing first name'   => [['first_name' => ''], 'first_name'],
            'missing last name'    => [['last_name' => ''], 'last_name'],
            'invalid email'        => [['email' => 'not-an-email'], 'email'],
            'non-school email'     => [['email' => 'juan@gmail.com'], 'email'],
            'short password'       => [['password' => 'short', 'confirm_password' => 'short'], 'password'],
            'password too long'    => [['password' => str_repeat('a', 73), 'confirm_password' => str_repeat('a', 73)], 'password'],
            'passwords differ'     => [['confirm_password' => 'something-else'], 'confirm_password'],
            'terms not accepted'   => [['terms' => ''], 'terms'],
        ];
    }

    /** @dataProvider invalidRegistrations */
    public function testInvalidRegistrationIsRejected(array $overrides, string $field): void
    {
        $result = $this->post('auth/register', $this->registration($overrides));

        $this->assertTrue($result->isRedirect());
        $this->assertFlash('error', 'Registration failed');
        $this->assertArrayHasKey($field, $_SESSION['errors'] ?? [], 'Expected a validation error for ' . $field);
        $this->assertSame(0, $this->countRows('users'));
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $this->createUser('Student', ['email' => '23-00001@g.batstate-u.edu.ph']);

        $this->post('auth/register', $this->registration(['email' => '23-00001@G.batstate-u.edu.ph']));

        $this->assertFlash('errors', 'already exists');
        $this->assertSame(1, $this->countRows('users'));
    }

    // ---------------------------------------------------------------- logout

    public function testLogoutSignsOut(): void
    {
        $this->loginAs('President');
        $result = $this->post('logout');

        $this->assertRedirectsTo($result, 'login');
        $result->assertSessionMissing('isLoggedIn');
        $result->assertSessionMissing('roles');
        $this->assertFlash('success', 'signed out');
    }
}
