<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Staff;
use App\Notifications\SecurityAlert;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Perlindungan kunci API: Settings, tab API security, dan ujian sambungan dalam Integrations.
 */
class AdminKeysTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'http://portal.localhost';

    private const PASSWORD = 'kata-laluan-ujian';

    private const CHIP = ['brand_id' => '7e0c1f3a-52d4-4b8e-9a61-0d2c5b7f8e90', 'secret' => 'kunci-chip-rahsia'];

    private const KEYS = ['confirm_password' => true, 'mail_changes' => true, 'daily_check' => true, 'remind_months' => 12];

    private Staff $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Notification::fake();
        Sleep::fake();
        File::delete(config('admin.settings_file'));
        $this->owner = Staff::factory()->administrator()->create();
        $this->actingAs($this->owner, 'staff');
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    private function chip(int $status): void
    {
        Http::swap(new Factory);
        Http::fake(['gate.chip-in.asia/*' => Http::response($status === 200 ? ['available_payment_methods' => ['fpx'], 'names' => ['fpx' => 'FPX']] : ['message' => 'no'], $status)]);
    }

    public function test_changing_a_key_needs_the_password_and_tells_every_administrator(): void
    {
        $url = self::HOST.'/integrations/chip';
        $other = Staff::factory()->administrator()->create();
        $helper = Staff::factory()->can(['integrations.view'])->create();

        $this->put($url, self::CHIP)->assertSessionHasErrors('current_password');
        $this->put($url, [...self::CHIP, 'current_password' => 'salah'])->assertSessionHasErrors('current_password');
        $this->assertFalse(app(Settings::class)->hasSecret('chip'));
        Notification::assertNothingSent();

        $this->put($url, [...self::CHIP, 'current_password' => self::PASSWORD])->assertSessionHasNoErrors()->assertRedirect(self::HOST.'/integrations?tab=chip');
        $this->assertTrue(app(Settings::class)->hasSecret('chip'));
        Notification::assertSentTo([$this->owner, $other], SecurityAlert::class);
        Notification::assertNotSentTo($helper, SecurityAlert::class);

        $this->delete($url)->assertSessionHasErrors('current_password');
        $this->delete($url, ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertFalse(app(Settings::class)->hasSecret('chip'));
    }

    public function test_turning_the_password_check_off_needs_the_password(): void
    {
        $url = self::HOST.'/settings/keys';

        $this->put($url, [...self::KEYS, 'confirm_password' => false])->assertSessionHasErrors('current_password');
        $this->put($url, [...self::KEYS, 'remind_months' => 7])->assertSessionHasErrors('remind_months');
        $this->put($url, [...self::KEYS, 'confirm_password' => false, 'mail_changes' => false, 'current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertSame(AuditLog::SECURITY, AuditLog::query()->where('event', 'settings_updated')->sole()->channel);

        $this->put(self::HOST.'/integrations/chip', self::CHIP)->assertSessionHasNoErrors();
        Notification::assertNothingSent();
    }

    public function test_only_the_end_of_a_long_key_is_shown(): void
    {
        app(Settings::class)->save('chip', self::CHIP);
        $page = $this->get(self::HOST.'/settings?tab=keys')->assertOk();
        $page->assertInertia(fn (AssertableInertia $page) => $page->where('keys.services.0.saved', true)->where('keys.services.1.saved', false)->etc());
        $this->assertStringNotContainsString(self::CHIP['secret'], $page->getContent());
    }

    public function test_a_connection_is_checked_without_leaving_its_tab(): void
    {
        app(Settings::class)->save('chip', self::CHIP);
        $this->chip(200);

        $this->post(self::HOST.'/integrations/check', ['only' => 'chip'])->assertSessionHasNoErrors();
        $this->get(self::HOST.'/integrations')->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'chip')
            ->where('services.0.state', 'connected')->where('services.1.state', 'off')->etc());
        $this->post(self::HOST.'/integrations/check')->assertSessionHasErrors('only');
        $this->post(self::HOST.'/integrations/check', ['only' => 'lain'])->assertSessionHasErrors('only');
    }

    public function test_the_daily_check_writes_once_when_a_connection_breaks(): void
    {
        app(Settings::class)->save('chip', self::CHIP);
        $this->chip(401);

        $this->artisan('integrations:check')->assertSuccessful();
        $this->artisan('integrations:check')->assertSuccessful();
        Notification::assertSentToTimes($this->owner, SecurityAlert::class, 1);
        $this->get(self::HOST)->assertInertia(fn (AssertableInertia $page) => $page->where('attention.connections.failed', ['chip'])->etc());

        // Pulih, kemudian rosak lagi: staf diberitahu semula.
        $this->chip(200);
        $this->artisan('integrations:check');
        $this->chip(401);
        $this->artisan('integrations:check');
        Notification::assertSentToTimes($this->owner, SecurityAlert::class, 2);
    }

    public function test_an_old_key_brings_a_reminder_once_a_month(): void
    {
        config(['admin.keys.daily_check' => false]);
        app(Settings::class)->save('chip', self::CHIP);
        $this->artisan('integrations:check');
        Notification::assertNothingSent();

        $this->travel(13)->months();
        $this->artisan('integrations:check');
        $this->artisan('integrations:check');
        Notification::assertSentToTimes($this->owner, SecurityAlert::class, 1);
    }

    public function test_the_alerts_have_text_in_every_language(): void
    {
        foreach (array_keys(config('admin.locales')) as $locale) {
            app()->setLocale($locale);

            foreach (['key_changed' => ['service' => 'chip', 'staff' => 'Aiman', 'ip' => '1.1.1.1'], 'key_removed' => ['service' => 'chip', 'staff' => 'Aiman', 'ip' => '1.1.1.1'], 'connection' => ['service' => 'chip'], 'old_key' => ['service' => 'chip', 'months' => 12], 'attack' => ['n' => 50]] as $kind => $values) {
                $mail = (new SecurityAlert($kind, $values, '/logs'))->toMail($this->owner);
                $text = implode(' ', [$mail->subject, ...$mail->introLines]);
                $this->assertStringNotContainsString('admin.mail', $text, "$locale $kind");
                $this->assertDoesNotMatchRegularExpression('/(^|\s):[a-z]+/', $text, "$locale $kind");
            }
        }
    }
}
