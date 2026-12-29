<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Staff;
use App\Notifications\VerifyEmail;
use App\Support\Settings;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = ['name' => 'Nadia Rosli', 'phone' => '0125550142', 'email' => 'nadia@example.com', 'password' => 'rahsia-besar'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config(['services.chip.simulate' => true, 'services.chip.secret' => null, 'services.chip.brand_id' => null]);
    }

    private function register(): Customer
    {
        $this->post('/register', self::FORM)->assertSessionHasNoErrors();

        return Customer::query()->where('email', self::FORM['email'])->sole();
    }

    private function emailed(Customer $customer): string
    {
        return Notification::sent($customer, VerifyEmail::class)->last()->toMail($customer)->actionUrl;
    }

    public function test_registering_sends_a_link_and_opening_it_confirms_the_email(): void
    {
        Notification::fake();
        $customer = $this->register();
        Notification::assertSentToTimes($customer, VerifyEmail::class, 1);
        $this->assertNull($customer->email_verified_at);
        $this->get('/events')->assertOk()->assertSee('Kami sudah hantar pautan ke nadia@example.com');

        $url = $this->emailed($customer);
        $this->assertStringStartsWith(config('app.url').'/verify-email/', $url);
        $this->get($url)->assertOk()->assertSee('E-mel sudah disahkan')->assertSee(url('/events'));
        $this->assertNotNull($customer->refresh()->email_verified_at);

        Auth::forgetGuards(); // Permintaan sebenar membaca semula pelanggan daripada pangkalan data.
        $this->get('/events')->assertOk()->assertDontSee('Sahkan e-mel anda');
        $this->get('/account')->assertOk()->assertDontSee('Sahkan e-mel anda');
    }

    public function test_an_unconfirmed_customer_can_still_pay_and_manage_the_event(): void
    {
        Notification::fake();
        $this->post('/cards/mawar-senja/book', ['type' => 'akad-nikah', 'name' => 'Hakim & Nadia', 'date' => '', 'time' => '', 'venue' => '']);
        $customer = $this->register();
        $this->post($this->post('/book/package', ['plan' => 'basic'])->headers->get('Location'), ['jawapan' => 'bayar'])->assertRedirect();

        $this->assertSame(Order::PAID, Order::query()->sole()->status);
        $this->assertNull($customer->refresh()->email_verified_at);
        $this->get('/events/'.Order::query()->sole()->event_id)->assertOk()->assertSee('Sahkan e-mel anda');
    }

    public function test_without_smtp_nothing_is_sent_or_asked(): void
    {
        config(['mail.default' => 'log']);
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app['env'] = 'local';
        Notification::fake();
        $customer = $this->register();
        Notification::assertNothingSent();
        $this->get('/events')->assertOk()->assertDontSee('Sahkan e-mel anda');
        $this->post('/verify-email')->assertRedirect();
        Notification::assertNothingSent();

        // Selepas SMTP disambungkan, akaun lama boleh meminta pautannya sendiri.
        config(['mail.default' => 'smtp']);
        $this->get('/events')->assertOk()->assertSee('Hantar pautan');
        $this->post('/verify-email')->assertSessionHas('done');
        Notification::assertSentTo($customer, VerifyEmail::class);
    }

    public function test_a_link_opened_on_another_device_needs_one_press_and_does_not_log_in(): void
    {
        Notification::fake();
        $customer = $this->register();
        $url = $this->emailed($customer);
        $this->post('/logout');

        // Penapis e-mel yang membuka pautan tidak mengesahkan apa-apa.
        $this->get($url)->assertOk()->assertSee('Tekan butang ini');
        $this->assertNull($customer->refresh()->email_verified_at);

        $this->post($url)->assertRedirect($url);
        $this->get($url)->assertSee('E-mel sudah disahkan');
        $this->assertNotNull($customer->refresh()->email_verified_at);
        $this->assertGuest('customer');
    }

    public function test_links_that_are_expired_changed_or_for_an_old_address_do_nothing(): void
    {
        Notification::fake();
        $customer = $this->register();
        $url = $this->emailed($customer);
        [$id, $expires, $sign] = explode('-', basename($url));

        foreach (["$id-".($expires + 1)."-$sign", ($id + 1)."-$expires-$sign", "$id-$expires-".str_repeat('0', 64), 'apa-apa'] as $token) {
            $this->get("/verify-email/$token")->assertOk()->assertSee('Pautan ini tidak boleh digunakan lagi');
        }

        $this->travel(Customer::VERIFY_DAYS + 1)->days();
        $this->get($url)->assertSee('Pautan ini tidak boleh digunakan lagi');
        $this->travelBack();

        $customer->update(['email' => 'baharu@example.com']);
        $this->post($url)->assertRedirect();
        $this->assertNull($customer->refresh()->email_verified_at);
    }

    public function test_changing_the_email_asks_again_but_other_changes_do_not(): void
    {
        Notification::fake();
        $customer = $this->register();
        $customer->markEmailVerified();
        $form = ['name' => 'Nadia', 'phone' => '0125550142', 'email' => 'nadia@example.com', 'locale' => 'ms', 'locale_before' => 'ms'];

        $this->post('/account', $form)->assertSessionHasNoErrors();
        $this->assertNotNull($customer->refresh()->email_verified_at);
        Notification::assertSentToTimes($customer, VerifyEmail::class, 1);

        $this->post('/account', [...$form, 'email' => 'baharu@example.com', 'password' => 'rahsia-besar'])->assertSessionHasNoErrors();
        $this->assertNull($customer->refresh()->email_verified_at);
        Notification::assertSentToTimes($customer, VerifyEmail::class, 2);
        $this->get('/events')->assertSee('baharu@example.com');
        $this->get($this->emailed($customer));
        $this->assertNotNull($customer->refresh()->email_verified_at);
    }

    public function test_only_a_password_link_that_was_emailed_also_confirms_the_email(): void
    {
        Notification::fake();
        $customer = $this->register();
        $this->post('/logout');
        $this->post($customer->issueLink(24), ['password' => 'kata-daripada-staf'])->assertRedirect();
        $this->assertNull($customer->refresh()->email_verified_at);
        $this->post('/logout');

        $old = $customer->issueLink(2, emailed: true);
        $customer->update(['email' => 'baharu@example.com']);
        $this->assertNull(Customer::findByLink(basename($old)));

        $this->post($customer->issueLink(2, emailed: true), ['password' => 'kata-daripada-emel'])->assertRedirect();
        $this->assertNotNull($customer->refresh()->email_verified_at);
    }

    public function test_sending_again_is_limited_and_a_failure_is_shown(): void
    {
        Notification::fake();
        $customer = $this->register();

        for ($i = 0; $i < 4; $i++) {
            $this->post('/verify-email')->assertSessionHas('done');
        }

        $this->post('/verify-email')->assertSessionHas('verify_error', __('sah.limited'));
        Notification::assertSentToTimes($customer, VerifyEmail::class, 5);

        $this->travel(61)->minutes();
        Notification::shouldReceive('send')->andThrow(new RuntimeException('smtp'));
        $this->from('/events')->followingRedirects()->post('/verify-email')->assertOk()->assertSee('E-mel tidak dapat dihantar');
        $this->assertNull($customer->refresh()->verification_sent_at);
    }

    public function test_the_email_is_in_the_language_of_the_customer(): void
    {
        $customer = new Customer(['name' => 'Mei', 'email' => 'mei@example.com', 'locale' => 'zh']);
        $customer->save();
        app()->setLocale('zh');
        $html = (string) (new VerifyEmail)->toMail($customer)->render();
        $this->assertStringContainsString('/zh/verify-email/', $html);
        $this->assertStringContainsString('版权所有。', $html);
        $this->assertStringNotContainsString("If you're having trouble", $html);
    }

    public function test_staff_send_a_test_email_to_any_address(): void
    {
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        app(Settings::class)->save('smtp', ['host' => '127.0.0.1', 'port' => 9, 'username' => 'hello@contoh.my', 'password' => 'x']);
        $url = 'http://portal.localhost/integrations/smtp/test';

        $this->post($url, ['to' => 'bukan-emel'])->assertSessionHasErrors('to');
        $this->assertSame('untested', app(Settings::class)->status('smtp')['state']);

        $this->post($url, ['to' => 'saya@example.com'])->assertSessionHasNoErrors();
        $status = app(Settings::class)->status('smtp');
        $this->assertSame(['failed', 'port'], [$status['state'], $status['reason']]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'integration_tested', 'status' => 'bad']);
        $this->get('http://portal.localhost/logs?tab=security')->assertOk()->assertSee('saya@example.com');

        Notification::fake();
        $this->post($url, ['to' => 'saya@example.com'])->assertSessionHasNoErrors();
        $status = app(Settings::class)->status('smtp');
        $this->assertSame(['connected', 'saya@example.com', null], [$status['state'], $status['detail'], $status['reason']]);
        app(Settings::class)->forget('smtp');
    }

    public function test_staff_confirm_an_email_by_hand(): void
    {
        $customer = Customer::query()->create(['name' => 'Terence', 'email' => 'terence@example.com', 'locale' => 'en']);
        $url = "http://portal.localhost/customers/$customer->id/verify";

        $this->actingAs(Staff::factory()->can(['customers.view'])->create(), 'staff');
        $this->post($url, ['email' => 'terence@example.com'])->assertForbidden();

        $this->actingAs(Staff::factory()->can(['customers.view', 'customers.edit'])->create(), 'staff');
        $this->post($url, ['email' => 'lama@example.com'])->assertSessionHasErrors('verify');
        $this->assertNull($customer->refresh()->email_verified_at);

        $this->post($url, ['email' => 'terence@example.com'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post($url, ['email' => 'terence@example.com'])->assertSessionHasNoErrors();
        $this->assertNotNull($customer->refresh()->email_verified_at);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', ['event' => 'customer_verified', 'subject' => 'Terence']);
        $this->get("http://portal.localhost/customers/$customer->id")->assertInertia(fn ($page) => $page->where('customer.verified', true)->etc());

        // Alamat baharu perlu disahkan semula.
        $customer->update(['email' => 'baharu@example.com']);
        $this->assertNull($customer->refresh()->email_verified_at);
    }
}
