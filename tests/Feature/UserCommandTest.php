<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PasswordRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** `php artisan cms:user` (ported from the old set-login script and its password checks). */
class UserCommandTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD = 'correct horse battery 42';

    private function make(string $name, string $password, ?string $again = null)
    {
        return $this->artisan('cms:user', ['username' => $name])
            ->expectsQuestion('Password (nothing shows as you type)', $password)
            ->expectsQuestion('Type it again', $again ?? $password);
    }

    public function test_it_adds_a_user_and_stores_only_a_hash(): void
    {
        $this->make('  UpAndAAdmin ', self::GOOD)->assertExitCode(0);

        $user = User::sole();
        $this->assertSame('upandaadmin', $user->username);
        $this->assertStringNotContainsString('correct horse', $user->getRawOriginal('password'));
        $this->assertTrue(Hash::check(self::GOOD, $user->password));
        $this->assertFalse(Hash::check('Correct horse battery 42', $user->password));
    }

    public function test_the_same_password_is_stored_differently_each_time(): void
    {
        $this->make('first.user', self::GOOD)->assertExitCode(0);
        $this->make('second.user', self::GOOD)->assertExitCode(0);

        $this->assertNotSame(...User::pluck('password')->all());
    }

    public function test_running_it_again_changes_that_password_only(): void
    {
        $this->make('first.user', self::GOOD)->assertExitCode(0);
        $this->make('second.user', self::GOOD)->assertExitCode(0);
        $this->make('first.user', 'another long password 99')->assertExitCode(0);

        $this->assertSame(2, User::count());
        $this->assertTrue(Hash::check('another long password 99', User::firstWhere('username', 'first.user')->password));
        $this->assertTrue(Hash::check(self::GOOD, User::firstWhere('username', 'second.user')->password));
    }

    public static function weakPasswords(): array
    {
        return [
            'short' => ['short one 1', 'Use at least 12 characters.'],
            'long' => [str_repeat('abcdefgh', 17), 'Use at most 128 characters.'],
            'digits' => ['123456789012', 'Digits only is too easy to guess. Mix in letters.'],
            'repeats' => ['abababababab', 'Use more different characters.'],
            'has the name' => ['my Dewi.Admin secret', "Don't put the username in the password."],
            'common start' => ['Password horse 42', 'That starts like a very common password.'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_weak_passwords_are_refused(string $password, string $why): void
    {
        $this->assertSame($why, (new PasswordRules)->problem($password, 'dewi.admin'));

        $this->artisan('cms:user', ['username' => 'dewi.admin'])
            ->expectsQuestion('Password (nothing shows as you type)', $password)
            ->expectsOutputToContain($why)
            ->assertExitCode(1);
        $this->assertSame(0, User::count());
    }

    public function test_a_good_password_has_no_problem(): void
    {
        $this->assertNull((new PasswordRules)->problem(self::GOOD, 'dewi.admin'));
    }

    public function test_the_two_passwords_must_match(): void
    {
        $this->make('dewi', self::GOOD, 'something else 123')->assertExitCode(1);

        $this->assertSame(0, User::count());
    }

    public function test_odd_usernames_are_refused(): void
    {
        foreach (['ab', 'with space', str_repeat('a', 33), 'semi;colon'] as $name) {
            $this->artisan('cms:user', ['username' => $name])->assertExitCode(1);
        }
        $this->assertSame(0, User::count());
    }

    public function test_a_user_can_be_removed(): void
    {
        $this->make('dewi', self::GOOD)->assertExitCode(0);

        $this->artisan('cms:user', ['username' => 'dewi', '--remove' => true])->assertExitCode(0);
        $this->assertSame(0, User::count());
        $this->artisan('cms:user', ['username' => 'dewi', '--remove' => true])->assertExitCode(1);
    }
}
