<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Staff;
use App\Support\Totp;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'http://portal.localhost';

    private const PASSWORD = 'kata-laluan-ujian';

    private const VALUES = [
        'require_two_factor' => false, 'login_attempts' => 5, 'lock_minutes' => 15, 'idle_minutes' => 0,
        'password_min' => 10, 'password_mixed' => false, 'password_numbers' => false, 'password_symbols' => false,
    ];

    private Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        File::delete(config('admin.settings_file'));
        $this->staff = Staff::factory()->administrator()->create();
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $values */
    private function save(array $values): void
    {
        $this->actingAs($this->staff, 'staff')->put(self::HOST.'/settings/security', [...self::VALUES, ...$values])->assertSessionHasNoErrors();
        $this->newVisitor();
    }

    private function newVisitor(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    /** @return array{string, array<int, string>} */
    private function turnOn(?Staff $staff = null): array
    {
        $secret = Totp::secret();

        return [$secret, TwoFactor::enable($staff ?? $this->staff, $secret, 0)];
    }

    private function code(string $secret, int $offset = 0): string
    {
        return Totp::at($secret, intdiv(now()->getTimestamp(), 30) + $offset);
    }

    private function signIn(string $password = self::PASSWORD, bool $remember = false)
    {
        return $this->post(self::HOST.'/login', ['email' => $this->staff->email, 'password' => $password, 'remember' => $remember]);
    }

    private function logged(string $event): int
    {
        return AuditLog::query()->where('event', $event)->count();
    }

    public function test_codes_match_the_published_rfc_6238_examples(): void
    {
        // Kunci "12345678901234567890" dalam base32. RFC menunjukkan 8 digit, dan 6 digit terakhir digunakan.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $code) {
            $this->assertSame($code, Totp::at($secret, intdiv($time, 30)));
        }
    }

    public function test_the_tab_starts_with_the_rules_that_were_already_in_force(): void
    {
        $this->actingAs($this->staff, 'staff')->get(self::HOST.'/settings?tab=security')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'security')->where('values', self::VALUES)->where('security.mine', false)->where('security.staff', 1));

        $this->put(self::HOST.'/settings/security', [...self::VALUES, 'login_attempts' => 0, 'lock_minutes' => 7, 'idle_minutes' => 1, 'password_min' => 4])
            ->assertSessionHasErrors(['login_attempts', 'lock_minutes', 'idle_minutes', 'password_min']);

        $this->actingAs(Staff::factory()->can(['settings.view'])->create(), 'staff')->put(self::HOST.'/settings/security', self::VALUES)->assertForbidden();
    }

    public function test_the_attempt_limit_and_lock_time_take_effect(): void
    {
        $this->save(['login_attempts' => 3, 'lock_minutes' => 30]);

        for ($i = 0; $i < 3; $i++) {
            $this->signIn('salah');
        }

        $this->travel(29)->minutes();
        $this->signIn()->assertSessionHasErrors('email');
        $this->assertGuest('staff');

        $this->travel(2)->minutes();
        $this->signIn()->assertRedirect(self::HOST);
        $this->assertAuthenticated('staff');
    }

    public function test_new_passwords_follow_the_rules_and_old_ones_keep_working(): void
    {
        $this->save(['password_min' => 12, 'password_mixed' => true, 'password_numbers' => true, 'password_symbols' => true]);
        $this->signIn()->assertRedirect(self::HOST);

        $change = fn (string $new) => $this->put(self::HOST.'/account/password', ['current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => $new]);
        $change('Pendek1!')->assertSessionHasErrors('password');
        $change('semuahurufkecil')->assertSessionHasErrors('password');
        $change('Ayat Panjang 2027!')->assertSessionHasNoErrors();

        $url = Staff::factory()->status(Staff::INVITED)->create()->issueLink();
        $this->newVisitor();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('rule', ['min' => 12, 'needs' => ['mixed', 'numbers', 'symbols']]));
        $this->post($url, ['password' => 'semuahurufkecil', 'password_confirmation' => 'semuahurufkecil'])->assertSessionHasErrors('password');
    }

    public function test_an_unused_panel_signs_out_by_itself(): void
    {
        $this->freezeTime(); // Baki masa dikira dalam saat, jadi mesin yang perlahan tidak boleh mengubahnya.
        $this->save(['idle_minutes' => 30]);
        $this->get(self::HOST.'/login')->assertInertia(fn (AssertableInertia $page) => $page->where('mayRemember', false));
        $this->signIn(remember: true)->assertCookieMissing(auth('staff')->getRecallerName());

        $this->get(self::HOST)->assertInertia(fn (AssertableInertia $page) => $page->where('idle', 30));
        $this->travel(29)->minutes();
        // Halaman yang hanya bertanya tidak memanjangkan masa.
        $this->getJson(self::HOST.'/active')->assertOk()->assertJson(['left' => 60]);
        // Menaip dalam borang memanjangkannya.
        $this->getJson(self::HOST.'/active?used=1')->assertJson(['left' => 1800]);

        $this->travel(31)->minutes();
        $this->getJson(self::HOST.'/active')->assertUnauthorized();
        $this->assertGuest('staff');
        $this->get(self::HOST.'/login')->assertInertia(fn (AssertableInertia $page) => $page->has('errors.email'));
        $this->assertSame($this->staff->name, AuditLog::query()->where('event', 'login_idle')->sole()->actor);
    }

    public function test_a_remembered_device_cannot_come_back_once_automatic_sign_out_is_on(): void
    {
        $cookie = $this->signIn(remember: true)->assertCookie(auth('staff')->getRecallerName())->getCookie(auth('staff')->getRecallerName());
        $this->newVisitor();
        $this->withCookie($cookie->getName(), $cookie->getValue())->get(self::HOST)->assertOk();

        $this->save(['idle_minutes' => 60]);
        $this->withCookie($cookie->getName(), $cookie->getValue())->get(self::HOST)->assertRedirect(self::HOST.'/login');
    }

    public function test_without_the_setting_nobody_is_signed_out_for_being_idle(): void
    {
        $this->signIn();
        $this->get(self::HOST)->assertOk();
        $this->travel(110)->minutes();
        $this->get(self::HOST)->assertOk();
    }

    public function test_staff_turn_on_two_step_verification_with_a_first_code(): void
    {
        $this->actingAs($this->staff, 'staff');
        $this->post(self::HOST.'/account/two-factor', ['current_password' => 'salah'])->assertSessionHasErrors('current_password');
        $this->post(self::HOST.'/account/two-factor', ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();

        $secret = null;
        $this->get(self::HOST.'/account')->assertInertia(function (AssertableInertia $page) use (&$secret) {
            $secret = $page->toArray()['props']['twoFactor']['setup']['secret'];

            return $page->where('twoFactor.on', false);
        });

        $this->post(self::HOST.'/account/two-factor/confirm', ['code' => '000'])->assertSessionHasErrors('code');
        $this->assertFalse($this->staff->refresh()->hasTwoFactor());

        $this->post(self::HOST.'/account/two-factor/confirm', ['code' => $this->code($secret)])->assertSessionHasNoErrors();
        $this->assertTrue($this->staff->refresh()->hasTwoFactor());
        $this->assertSame($secret, Crypt::decryptString($this->staff->two_factor_secret));
        $this->get(self::HOST.'/account')->assertInertia(function (AssertableInertia $page) {
            $this->assertCount(TwoFactor::CODES, $page->toArray()['flash']['codes']);
            $this->assertStringNotContainsString($page->toArray()['flash']['codes'][0], (string) DB::table('staff')->value('recovery_codes'));

            return $page->where('twoFactor.on', true)->where('twoFactor.setup', null);
        });
        $this->assertSame(1, $this->logged('two_factor_on'));
    }

    public function test_the_password_alone_is_not_enough_and_a_code_works_once(): void
    {
        [$secret] = $this->turnOn();

        $this->get(self::HOST.'/login/code')->assertRedirect(self::HOST.'/login');
        $this->signIn()->assertRedirect(self::HOST.'/login/code');
        $this->assertGuest('staff');
        $this->get(self::HOST)->assertRedirect(self::HOST.'/login');
        $this->get(self::HOST.'/login/code')->assertInertia(fn (AssertableInertia $page) => $page->component('LoginCode'));

        $code = $this->code($secret);
        $this->post(self::HOST.'/login/code', ['code' => $this->code($secret, 10)])->assertSessionHasErrors('code');
        $this->post(self::HOST.'/login/code', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertRedirect(self::HOST);
        $this->assertAuthenticatedAs($this->staff, 'staff');
        $this->get(self::HOST)->assertOk();

        $this->newVisitor();
        $this->signIn();
        $this->post(self::HOST.'/login/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest('staff');
    }

    public function test_guessing_codes_locks_the_second_step_even_after_signing_in_again(): void
    {
        [$secret] = $this->turnOn();
        $this->signIn();

        for ($i = 0; $i < 5; $i++) {
            $this->post(self::HOST.'/login/code', ['code' => 'salah'])->assertSessionHasErrors('code');
        }

        $this->newVisitor();
        $this->signIn();
        $this->post(self::HOST.'/login/code', ['code' => $this->code($secret)])->assertSessionHasErrors('code');
        $this->assertGuest('staff');
        $this->assertSame(1, $this->logged('login_locked'));
    }

    public function test_a_recovery_code_works_once_even_after_the_app_key_changes(): void
    {
        [, $codes] = $this->turnOn();
        $this->staff->forceFill(['two_factor_secret' => 'tidak-boleh-dibaca'])->save();

        $this->signIn();
        $this->post(self::HOST.'/login/code', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->post(self::HOST.'/login/code', ['code' => strtoupper($codes[0])])->assertRedirect(self::HOST);
        $this->assertCount(TwoFactor::CODES - 1, $this->staff->refresh()->recovery_codes);
        $this->assertSame(1, $this->logged('login_recovery'));

        $this->newVisitor();
        $this->signIn();
        $this->post(self::HOST.'/login/code', ['code' => $codes[0]])->assertSessionHasErrors('code');
    }

    public function test_the_second_step_ends_when_the_wait_is_long_or_the_account_changes(): void
    {
        [$secret] = $this->turnOn();
        $this->signIn();
        $this->travel(11)->minutes();
        $this->post(self::HOST.'/login/code', ['code' => $this->code($secret)])->assertRedirect(self::HOST.'/login');

        $this->signIn();
        $this->staff->forceFill(['status' => Staff::SUSPENDED])->save();
        $this->post(self::HOST.'/login/code', ['code' => $this->code($secret)])->assertRedirect(self::HOST.'/login');
        $this->assertGuest('staff');
    }

    public function test_a_password_link_does_not_skip_the_second_step(): void
    {
        $this->turnOn();
        $new = 'ayat baru yang panjang';

        $this->post($this->staff->issueLink(), ['password' => $new, 'password_confirmation' => $new])->assertRedirect(self::HOST.'/login/code');
        $this->assertGuest('staff');
        $this->get(self::HOST.'/login/code')->assertOk();
    }

    public function test_requiring_it_needs_your_own_first_and_sends_others_to_set_it_up(): void
    {
        $this->actingAs($this->staff, 'staff')->put(self::HOST.'/settings/security', [...self::VALUES, 'require_two_factor' => true])->assertSessionHasErrors('require_two_factor');

        $this->turnOn();
        $this->save(['require_two_factor' => true]);
        $this->actingAs($this->staff, 'staff')->get(self::HOST)->assertOk();
        $this->delete(self::HOST.'/account/two-factor', ['current_password' => self::PASSWORD])->assertForbidden();

        $this->newVisitor();
        $other = Staff::factory()->can(['orders.view'])->create();
        $this->actingAs($other, 'staff')->get(self::HOST.'/orders')->assertRedirect(self::HOST.'/account');
        $this->get(self::HOST.'/account')->assertOk();
        $this->post(self::HOST.'/account/two-factor', ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->turnOn($other);
        $this->get(self::HOST.'/orders')->assertOk();
    }

    public function test_turning_it_off_and_new_codes_need_the_password(): void
    {
        [, $codes] = $this->turnOn();
        $this->actingAs($this->staff, 'staff');

        $this->post(self::HOST.'/account/two-factor/codes', ['current_password' => 'salah'])->assertSessionHasErrors('current_password');
        $this->post(self::HOST.'/account/two-factor/codes', ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertNull(TwoFactor::use($this->staff, $codes[0]));

        $this->delete(self::HOST.'/account/two-factor', ['current_password' => 'salah'])->assertSessionHasErrors('current_password');
        $this->delete(self::HOST.'/account/two-factor', ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertFalse($this->staff->refresh()->hasTwoFactor());
    }

    public function test_an_administrator_or_the_terminal_can_reset_it(): void
    {
        $other = Staff::factory()->can(['users.view', 'users.edit'])->create();
        $this->turnOn();
        $this->turnOn($other);

        $this->actingAs($other, 'staff')->post(self::HOST."/users/{$this->staff->id}/reset-two-factor")->assertForbidden();
        $this->actingAs($this->staff, 'staff')->post(self::HOST."/users/{$other->id}/reset-two-factor")->assertSessionHasNoErrors();
        $this->assertFalse($other->refresh()->hasTwoFactor());

        $this->artisan('admin:reset-2fa', ['email' => 'tiada@contoh.my'])->assertFailed();
        $this->artisan('admin:reset-2fa', ['email' => strtoupper($this->staff->email)])->assertSuccessful();
        $this->newVisitor();
        $this->signIn()->assertRedirect(self::HOST);
        $this->assertAuthenticated('staff');
    }
}
