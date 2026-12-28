<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Staff;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const CHIP = ['brand_id' => '7e0c1f3a-52d4-4b8e-9a61-0d2c5b7f8e90', 'secret' => 'kunci-chip-rahsia'];

    private const SMTP = ['host' => 'mail.contoh.my', 'port' => 465, 'username' => 'hello@contoh.my', 'password' => 'kata-laluan-emel'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        File::delete(config('admin.settings_file'));
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    /**
     * Seperti permintaan seterusnya: config bermula semula daripada .env, kemudian tetapan diletakkan di atasnya.
     */
    private function restart(): void
    {
        $this->refreshApplication();
        $this->withoutVite();
    }

    public function test_company_details_appear_on_the_public_site_without_a_database(): void
    {
        $data = ['company' => 'Contoh Sdn Bhd', 'ssm' => '202601000001', 'address' => "Jalan Satu\nShah Alam", 'email' => 'hello@contoh.my', 'hours' => null];
        $this->put('http://portal.localhost/settings/company', $data)->assertSessionHasNoErrors();
        $this->put('http://portal.localhost/settings/general', ['name' => 'e-majlis', 'whatsapp' => '012-345 6789', 'tiktok' => null, 'instagram' => null, 'maintenance' => false])->assertSessionHasNoErrors();

        $log = AuditLog::query()->where('event', 'settings_updated')->first();
        $this->assertContains(['field' => 'company', 'old' => null, 'new' => 'Contoh Sdn Bhd'], $log->changes);
        $this->assertNotContains('hours', array_column($log->changes, 'field'));

        $file = config('admin.settings_file');
        $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));
        $this->restart();
        DB::enableQueryLog();
        $this->get('/')->assertOk()->assertSee('Contoh Sdn Bhd')->assertSee('https://wa.me/60123456789', false);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_saving_without_a_change_writes_no_log(): void
    {
        $data = ['default_locale' => 'en', 'site_locale' => 'ms', 'hidden_locales' => []];
        $this->put('http://portal.localhost/settings/languages', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['event' => 'settings_updated']);
    }

    public function test_links_must_be_https(): void
    {
        $this->put('http://portal.localhost/settings/general', ['name' => 'e-majlis', 'whatsapp' => 'abc', 'tiktok' => 'javascript:alert(1)', 'instagram' => 'http://contoh.my', 'maintenance' => false])
            ->assertSessionHasErrors(['whatsapp', 'tiktok', 'instagram']);
    }

    public function test_maintenance_mode_closes_the_public_site_but_not_the_panel(): void
    {
        $this->put('http://portal.localhost/settings/general', ['name' => 'e-majlis', 'whatsapp' => null, 'tiktok' => null, 'instagram' => null, 'maintenance' => true])->assertSessionHasNoErrors();

        $this->get('/')->assertServiceUnavailable()->assertHeader('Retry-After');
        $this->get('/en/cards')->assertServiceUnavailable();
        $this->get('http://portal.localhost/settings')->assertOk();
    }

    public function test_a_hidden_language_goes_to_malay_and_leaves_the_language_menu(): void
    {
        $this->put('http://portal.localhost/settings/languages', ['default_locale' => 'ms', 'site_locale' => 'ms', 'hidden_locales' => ['zh']])->assertSessionHasNoErrors();

        $this->get('/zh/cards')->assertRedirect('/cards');
        $this->get('/en')->assertOk();
        $this->get('/')->assertDontSee('data-locale="zh"', false)->assertDontSee('hreflang="zh-Hans"', false)->assertSee('data-locale="en"', false);
        $this->put('http://portal.localhost/settings/languages', ['default_locale' => 'en', 'site_locale' => 'ms', 'hidden_locales' => ['ms']])->assertSessionHasErrors('hidden_locales.0');

        // Panel kini bermula dalam BM untuk staf yang belum memilih bahasa.
        $this->post('http://portal.localhost/logout');
        $this->get('http://portal.localhost/login')->assertInertia(fn (AssertableInertia $page) => $page->where('locale', 'ms'));
    }

    public function test_keys_are_encrypted_and_never_sent_to_the_browser(): void
    {
        $this->put('http://portal.localhost/integrations/chip', self::CHIP)->assertSessionHasNoErrors();

        $stored = DB::table('settings')->where('key', 'chip.secret')->value('value');
        $this->assertStringNotContainsString(self::CHIP['secret'], $stored);
        $this->assertStringNotContainsString(self::CHIP['secret'], File::get(config('admin.settings_file')));
        $this->assertStringNotContainsString(self::CHIP['secret'], AuditLog::query()->where('event', 'integration_saved')->sole()->toJson());
        $this->assertStringNotContainsString(self::CHIP['secret'], $this->get('http://portal.localhost/integrations?tab=chip')->assertOk()->getContent());

        $this->restart();
        $this->assertSame(self::CHIP['secret'], config('services.chip.secret'));
    }

    public function test_an_empty_key_keeps_the_saved_one(): void
    {
        $this->put('http://portal.localhost/integrations/chip', ['brand_id' => self::CHIP['brand_id'], 'secret' => ''])->assertSessionHasErrors('secret');
        $this->put('http://portal.localhost/integrations/chip', self::CHIP);

        $brand = '11111111-52d4-4b8e-9a61-0d2c5b7f8e90';
        $this->put('http://portal.localhost/integrations/chip', ['brand_id' => $brand, 'secret' => ''])->assertSessionHasNoErrors();
        $this->assertSame([$brand, self::CHIP['secret']], [config('services.chip.brand_id'), config('services.chip.secret')]);
    }

    public function test_the_saved_email_password_cannot_be_sent_to_another_server(): void
    {
        $this->put('http://portal.localhost/integrations/smtp', self::SMTP)->assertSessionHasNoErrors();
        $this->assertSame(['smtp', 'smtps', 'hello@contoh.my'], [config('mail.default'), config('mail.mailers.smtp.scheme'), config('mail.from.address')]);

        $this->put('http://portal.localhost/integrations/smtp', [...self::SMTP, 'host' => 'pelayan.lain.my', 'password' => ''])->assertSessionHasErrors('password');
        $this->assertSame('mail.contoh.my', config('mail.mailers.smtp.host'));
        $this->put('http://portal.localhost/integrations/smtp', [...self::SMTP, 'password' => ''])->assertSessionHasNoErrors();
        $this->put('http://portal.localhost/integrations/smtp', [...self::SMTP, 'port' => 587])->assertSessionHasNoErrors();
        $this->assertTrue(config('mail.mailers.smtp.require_tls'));
    }

    public function test_the_chip_test_reads_payment_methods_and_a_change_clears_the_result(): void
    {
        Http::fake(['gate.chip-in.asia/*' => Http::sequence()
            ->push(['available_payment_methods' => ['fpx', 'visa'], 'names' => ['fpx' => 'FPX', 'visa' => 'Visa']])
            ->push(['__all__' => [['message' => 'Bad key '.self::CHIP['secret'], 'code' => 'x']]], 401)]);
        $settings = fn () => app(Settings::class)->status('chip');

        $this->post('http://portal.localhost/integrations/chip/test')->assertNotFound();
        $this->put('http://portal.localhost/integrations/chip', self::CHIP);
        $this->assertSame('untested', $settings()['state']);

        $this->post('http://portal.localhost/integrations/chip/test')->assertSessionHasNoErrors();
        $this->assertSame(['connected', 'FPX, Visa'], [$settings()['state'], $settings()['detail']]);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.self::CHIP['secret']) && $request['brand_id'] === self::CHIP['brand_id']);

        $this->put('http://portal.localhost/integrations/chip', self::CHIP);
        $this->assertSame('untested', $settings()['state']);

        $this->post('http://portal.localhost/integrations/chip/test');
        $this->assertSame(['failed', 'HTTP 401: Bad key ••••'], [$settings()['state'], $settings()['detail']]);
        $this->assertSame(['ok', 'bad'], AuditLog::query()->where('event', 'integration_tested')->orderBy('id')->pluck('status')->all());
    }

    public function test_the_other_connections_are_tested_for_real(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['display_phone_number' => '+60 12-345 6789', 'verified_name' => 'e-majlis'])]);
        Storage::fake('r2');
        Mail::fake();

        $this->put('http://portal.localhost/integrations/whatsapp', ['phone_id' => '105954558954427', 'token' => 'token'])->assertSessionHasNoErrors();
        $this->put('http://portal.localhost/integrations/r2', ['account_id' => str_repeat('a1', 16), 'bucket' => 'emajlis-media', 'key' => 'abc123', 'secret' => 'rahsia'])->assertSessionHasNoErrors();
        $this->put('http://portal.localhost/integrations/smtp', self::SMTP);
        $this->assertSame('https://'.str_repeat('a1', 16).'.r2.cloudflarestorage.com', config('filesystems.disks.r2.endpoint'));

        foreach (['whatsapp' => 'e-majlis, +60 12-345 6789', 'r2' => 'emajlis-media', 'smtp' => auth('staff')->user()->email] as $service => $detail) {
            $this->post("http://portal.localhost/integrations/$service/test");
            $status = app(Settings::class)->status($service);
            $this->assertSame(['connected', $detail], [$status['state'], $status['detail']], $service);
        }

        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_a_failed_email_connection_is_reported_instead_of_crashing(): void
    {
        $this->put('http://portal.localhost/integrations/smtp', [...self::SMTP, 'host' => '127.0.0.1', 'port' => 9]);
        $this->post('http://portal.localhost/integrations/smtp/test')->assertRedirect();
        $this->assertSame('failed', app(Settings::class)->status('smtp')['state']);
    }

    public function test_disconnecting_removes_the_keys(): void
    {
        $this->put('http://portal.localhost/integrations/smtp', self::SMTP);
        $this->delete('http://portal.localhost/integrations/smtp')->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('settings', ['key' => 'smtp.password']);
        $this->assertSame('off', app(Settings::class)->status('smtp')['state']);
        $this->restart();
        $this->assertNotSame('smtp', config('mail.default'));
    }

    public function test_a_new_app_key_means_not_connected_rather_than_an_error(): void
    {
        $this->put('http://portal.localhost/integrations/chip', self::CHIP);
        $this->restart();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        app(Settings::class)->apply();

        $this->assertSame('off', app(Settings::class)->status('chip')['state']);
    }

    public function test_viewing_does_not_allow_changing(): void
    {
        $this->actingAs(Staff::factory()->can(['settings.view', 'integrations.view'])->create(), 'staff');

        $this->get('http://portal.localhost/settings')->assertOk();
        $this->get('http://portal.localhost/integrations')->assertOk();
        $this->put('http://portal.localhost/settings/company', [])->assertForbidden();
        $this->put('http://portal.localhost/integrations/chip', self::CHIP)->assertForbidden();
        $this->post('http://portal.localhost/integrations/chip/test')->assertForbidden();
        $this->delete('http://portal.localhost/integrations/chip')->assertForbidden();
    }
}
