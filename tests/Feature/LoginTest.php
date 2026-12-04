<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Ported from the old Worker's password and sign-in checks. */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct horse battery 42';

    private const WRONG = 'Wrong username or password.';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['username' => 'upandaadmin', 'password' => self::PASSWORD]);
        User::factory()->create(['username' => 'second.user', 'password' => 'another long password 99']);
    }

    private function signIn(string $username, string $password, string $ip = '10.1.0.1'): TestResponse
    {
        Auth::logout();
        Auth::forgetGuards();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/admin/login', compact('username', 'password'));
    }

    private function assertSignedIn(TestResponse $response, string $username): void
    {
        $response->assertRedirect('/admin');
        $this->assertSame($username, Auth::user()?->username);
    }

    private function assertRefused(TestResponse $response, int $status = 401, string $why = self::WRONG): void
    {
        $response->assertStatus($status)->assertSee($why);
        $this->assertGuest();
    }

    public function test_opening_the_cms_signed_out_goes_to_the_sign_in_page(): void
    {
        foreach (['/admin', '/admin/img/0123456789abcdef'] as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
    }

    public function test_data_calls_are_refused_with_a_clear_answer(): void
    {
        $this->postJson('/admin/api/getData', ['args' => []])
            ->assertStatus(401)
            ->assertExactJson(['error' => 'You are signed out. Reload the page to sign in again.']);
        $this->post('/admin/api/getData')->assertStatus(401)->assertJsonStructure(['error']);
        $this->withHeaders(['X-Forwarded-User' => 'upandaadmin'])->postJson('/admin/api/getData', ['args' => []])->assertStatus(401);
    }

    public function test_the_sign_in_page(): void
    {
        $page = $this->get('/admin/login')->assertOk();

        foreach ([
            'Up+Above CMS', 'Sign in to edit the website.', 'action="/admin/login"', 'name="_token"',
            'name="username" autocomplete="username"', 'name="password" type="password" autocomplete="current-password"',
            '<button type="button" id="t" class="eye" aria-label="Show password" aria-pressed="false">', 'aria-hidden="true" hidden>',
            "i.type=show?'text':'password'", '<meta name="robots" content="noindex">',
        ] as $part) {
            $page->assertSee($part, false);
        }
        $page->assertDontSee('Google');
        $this->assertSame(1, substr_count($page->getContent(), '<script'));
    }

    public function test_the_right_password_signs_in_with_a_new_session_id(): void
    {
        $this->get('/admin/login');
        $before = session()->getId();

        $this->assertSignedIn($this->signIn('upandaadmin', self::PASSWORD), 'upandaadmin');

        $this->assertNotSame($before, session()->getId());
        $this->get('/admin')->assertOk()->assertSee('Up+Above CMS');
    }

    public function test_the_session_cookie_is_protected_and_lasts_a_week(): void
    {
        config(['session.secure' => true]);

        $response = $this->signIn('upandaadmin', self::PASSWORD);

        $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === config('session.cookie'));
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertEqualsWithDelta(7 * 24 * 60 * 60, $cookie->getMaxAge(), 60);
    }

    public function test_the_username_ignores_capitals_and_stray_spaces(): void
    {
        $this->assertSignedIn($this->signIn('  UpAndAAdmin ', self::PASSWORD), 'upandaadmin');
    }

    public function test_a_second_user_can_sign_in(): void
    {
        $this->assertSignedIn($this->signIn('second.user', 'another long password 99'), 'second.user');
    }

    public function test_the_sign_in_page_goes_to_the_cms_when_already_signed_in(): void
    {
        $this->actingAs($this->admin)->get('/admin/login')->assertRedirect('/admin');
    }

    public function test_signing_out_is_a_post_and_ends_the_session(): void
    {
        $this->signIn('upandaadmin', self::PASSWORD);
        $before = session()->getId();

        $this->get('/admin/logout')->assertStatus(405);
        $this->assertAuthenticated();

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->assertNotSame($before, session()->getId());
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_wrong_and_unknown_get_the_same_answer(): void
    {
        $wrong = $this->signIn('upandaadmin', 'wrong');
        $this->assertRefused($wrong);
        $unknown = $this->signIn('nobody.here', 'another long password 99');
        $this->assertRefused($unknown);
        $this->assertRefused($this->signIn('upandaadmin', 'another long password 99'));

        $strip = fn ($r) => preg_replace(['/name="_token" value="[^"]*"/', '/nonce="[^"]*"/'], '', $r->getContent());
        $this->assertSame($strip($wrong), $strip($unknown));
        $wrong->assertDontSee('another long password')->assertDontSee('value="upandaadmin"', false);
    }

    public function test_empty_or_odd_input_is_refused(): void
    {
        $this->assertRefused($this->signIn('second.user', ''), 400, 'Enter your username and password.');
        $this->assertRefused($this->signIn('', 'x'), 400, 'Enter your username and password.');
        $this->assertRefused($this->signIn('upandaadmin', str_repeat('x', 5000)), 400, 'Enter your username and password.');
        $this->assertRefused($this->post('/admin/login', ['username' => ['a'], 'password' => ['b']]), 400, 'Enter your username and password.');
    }

    public function test_five_wrong_guesses_lock_that_name_for_fifteen_minutes(): void
    {
        foreach (range(1, 5) as $n) {
            $this->assertRefused($this->signIn('second.user', "guess-$n", '10.2.0.1'));
        }
        $this->assertRefused($this->signIn('second.user', 'another long password 99', '10.2.0.1'));
        $this->assertRefused($this->signIn('second.user', 'another long password 99', '10.2.0.99')); // the lock follows the name
        $this->assertSignedIn($this->signIn('upandaadmin', self::PASSWORD, '10.2.0.1'), 'upandaadmin'); // others carry on

        $this->travel(14)->minutes();
        $this->assertRefused($this->signIn('second.user', 'another long password 99'));
        $this->travel(2)->minutes();
        $this->assertSignedIn($this->signIn('second.user', 'another long password 99'), 'second.user');
    }

    public function test_the_lock_lasts_fifteen_minutes_from_the_fifth_guess(): void
    {
        foreach (range(1, 4) as $n) {
            $this->signIn('second.user', "guess-$n");
        }
        $this->travel(14)->minutes();
        $this->signIn('second.user', 'guess-5');
        $this->travel(10)->minutes();

        $this->assertRefused($this->signIn('second.user', 'another long password 99'));
    }

    public function test_a_right_password_resets_the_count_for_that_name(): void
    {
        foreach (range(1, 2) as $round) {
            foreach (range(1, 4) as $n) {
                $this->signIn('second.user', "guess-$round-$n", "10.5.$round.$n");
            }
            $this->assertSignedIn($this->signIn('second.user', 'another long password 99', "10.5.$round.9"), 'second.user');
        }
    }

    public function test_twenty_wrong_guesses_lock_that_address(): void
    {
        foreach (range(1, 20) as $n) {
            $this->signIn("made.up$n", 'guess', '10.3.0.1');
        }
        $this->assertRefused($this->signIn('upandaadmin', self::PASSWORD, '10.3.0.1'));
        $this->assertSignedIn($this->signIn('upandaadmin', self::PASSWORD, '10.3.0.2'), 'upandaadmin');
    }

    public function test_look_alike_spellings_of_a_name_cannot_get_around_the_lock(): void
    {
        // The database reads full-width and invisible characters as the plain name.
        $spellings = ["\u{FF53}econd.user", "sec\u{200B}ond.user", "s\u{00E9}cond.user"];
        foreach ($spellings as $i => $name) {
            $this->assertRefused($this->signIn($name, 'another long password 99', "10.6.0.$i"));
        }

        foreach (range(1, 20) as $n) {
            $this->signIn("\u{FF53}econd.user", "guess-$n", '10.6.1.1');
        }
        $this->assertRefused($this->signIn('upandaadmin', self::PASSWORD, '10.6.1.1')); // they still count against the address
    }

    public function test_a_removed_user_loses_access(): void
    {
        $cookie = $this->signIn('upandaadmin', self::PASSWORD)->getCookie(config('session.cookie'), false)->getValue();
        $again = function () use ($cookie) {
            Auth::forgetGuards();

            return $this->withUnencryptedCookie(config('session.cookie'), $cookie)->get('/admin');
        };
        $again()->assertOk();

        $this->admin->delete();

        $again()->assertRedirect('/admin/login');
    }
}
