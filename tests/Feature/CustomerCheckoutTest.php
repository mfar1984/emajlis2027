<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Staff;
use App\Notifications\CustomerLink;
use App\Notifications\Receipt;
use App\Support\Chip;
use App\Support\ChipSimulator;
use App\Support\Sales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CustomerCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-28 09:00:00');
        Notification::fake();
        Http::preventStrayRequests();
        config(['services.chip.simulate' => true, 'services.chip.secret' => null, 'services.chip.brand_id' => null]);
    }

    private function customer(array $extra = []): Customer
    {
        $customer = new Customer(['name' => 'Nadia', 'email' => 'nadia@example.com', 'phone' => '0125550142', 'locale' => 'ms']);
        $customer->forceFill(['password' => 'rahsia-besar', ...$extra])->save();

        return $customer;
    }

    private function draft(array $changes = [], string $prefix = '')
    {
        return $this->post("$prefix/kad-digital/mawar-senja/tempah", ['type' => 'akad-nikah', 'name' => 'Hakim & Nadia', 'date' => '2027-02-20', 'time' => '11:30', 'venue' => 'Dewan Bunga', ...$changes]);
    }

    public function test_a_visitor_tries_a_card_registers_and_pays(): void
    {
        $this->draft()->assertRedirect(url('/daftar'));
        $this->get('/daftar')->assertOk()->assertSee('Hakim')->assertSee('20 Februari 2027');
        $this->assertDatabaseCount('events', 0);

        $this->post('/daftar', ['name' => 'Nadia Rosli', 'phone' => '012-555 0142', 'email' => ' Nadia@Example.com ', 'password' => 'rahsia-besar'])->assertRedirect(url('/tempah/pakej'));
        $this->get('/tempah/pakej')->assertOk()->assertSee(['RM25', 'RM99', 'RM149']);
        $this->assertNotSame('rahsia-besar', Customer::query()->sole()->password);

        $pay = $this->post('/tempah/pakej', ['plan' => 'basic'])->headers->get('Location');
        $event = Event::query()->sole();
        $order = Order::query()->sole();
        $this->assertSame([9900, 'akad-nikah', '2027-02-20 03:30', false], [$order->total, $event->type, $event->starts_at->format('Y-m-d H:i'), $event->active]);

        $this->get($pay)->assertOk()->assertSee('RM99');
        $this->post($pay, ['jawapan' => 'bayar'])->assertRedirect($order->url().'?kembali=1');
        $this->get($order->url())->assertSee('Bayaran diterima');
        $this->get('/majlis')->assertOk()->assertSee('Hakim')->assertSee('Sudah dibayar');

        $this->assertTrue($event->refresh()->active);
        $this->assertSame('basic', $event->plan);
        $this->assertTrue(Payment::query()->sole()->is_test);
        Notification::assertSentTo($order->customer, Receipt::class);
    }

    public function test_a_card_alone_costs_its_own_price_and_a_failed_payment_can_be_retried(): void
    {
        $this->actingAs($this->customer(), 'customer');
        $this->draft()->assertRedirect(url('/tempah/pakej'));
        $first = $this->post('/tempah/pakej', ['plan' => ''])->headers->get('Location');
        $order = Order::query()->sole();
        $this->assertSame(2500, $order->total);

        $this->post($first, ['jawapan' => 'gagal'])->assertRedirect();
        $this->get($order->url())->assertSee('Bayar RM25');
        $second = $this->post("/tempahan/$order->token/bayar")->headers->get('Location');
        $this->assertNotSame($first, $second);
        $this->post($first, ['jawapan' => 'bayar']);
        $this->assertSame(Order::PENDING, $order->refresh()->status);
        $this->post($second, ['jawapan' => 'bayar']);
        $this->assertSame(Order::PAID, $order->refresh()->status);
    }

    public function test_pressing_pay_twice_makes_one_order(): void
    {
        $this->actingAs($this->customer(), 'customer');
        $this->draft();
        $this->post('/tempah/pakej', ['plan' => 'basic']);
        $this->post('/tempah/pakej', ['plan' => 'basic'])->assertRedirect(url('/majlis'));
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_the_card_form_checks_its_fields_and_keeps_what_was_typed(): void
    {
        $this->from('/kad-digital/mawar-senja/tempah')->draft(['name' => '', 'date' => '2026-12-01', 'type' => 'salah'])->assertSessionHasErrors(['name', 'date', 'type']);
        $this->draft(['date' => '', 'time' => '', 'venue' => ''], '/en')->assertRedirect(url('/en/daftar'));
        $this->get('/kad-digital/mawar-senja/tempah')->assertOk()->assertSee('value="Hakim &amp; Nadia"', false);
        $this->post('/kad-digital/tiada/tempah')->assertNotFound();
        $this->get('/zh/kad-digital/mawar-senja/tempah')->assertOk()->assertSee('填写您的请柬');
    }

    public function test_plans_on_the_home_page_open_the_catalogue(): void
    {
        $this->get('/tempah?pakej=double')->assertRedirect(url('/kad-digital?pakej=double'));
        $this->get('/en/tempah?pakej=corporate')->assertRedirect(url('/en/kad-digital'));
    }

    public function test_login_is_limited_and_private_pages_ask_for_it(): void
    {
        $this->get('/en/majlis')->assertRedirect(url('/en/log-masuk'));
        $this->get('/tempah/pakej')->assertRedirect(url('/log-masuk'));
        $this->customer();

        $this->post('/log-masuk', ['email' => 'NADIA@example.com', 'password' => 'rahsia-besar'])->assertRedirect(url('/tempah/pakej'));
        $this->get('/tempah/pakej')->assertRedirect(url('/majlis'));
        $this->get('/log-masuk')->assertRedirect(url('/majlis'));
        $this->get('/majlis')->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertSee('Belum ada majlis');
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->post('/log-keluar')->assertRedirect();
        $this->get('/majlis')->assertRedirect(url('/log-masuk'));

        for ($i = 0; $i < 5; $i++) {
            $this->post('/log-masuk', ['email' => 'nadia@example.com', 'password' => 'salah'])->assertSessionHasErrors(['email' => 'E-mel atau kata laluan tidak betul.']);
        }
        $this->post('/log-masuk', ['email' => 'nadia@example.com', 'password' => 'rahsia-besar'])->assertSessionHasErrors('email');
        $this->assertGuest('customer');
    }

    public function test_a_customer_added_by_staff_cannot_be_claimed_without_the_private_link(): void
    {
        $customer = $this->customer(['password' => null]);
        $this->post('/daftar', ['name' => 'Orang lain', 'phone' => '0125550000', 'email' => 'nadia@example.com', 'password' => 'rahsia-besar'])->assertSessionHasErrors('email');
        $this->post('/log-masuk', ['email' => 'nadia@example.com', 'password' => ''])->assertSessionHasErrors('password');
        $this->post('/log-masuk', ['email' => 'nadia@example.com', 'password' => 'apa-apa'])->assertSessionHasErrors('email');

        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $this->post("/admin/customers/$customer->id/link")->assertRedirect();
        $url = null;
        Notification::assertSentTo($customer, CustomerLink::class, function (CustomerLink $mail) use ($customer, &$url) {
            return (bool) $url = $mail->toMail($customer)->actionUrl;
        });

        $this->get($url)->assertOk()->assertSee('nadia@example.com');
        $this->post($url, ['password' => 'pendek'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'kata-baharu'])->assertRedirect(url('/majlis'));
        $this->assertAuthenticatedAs($customer->refresh(), 'customer');
        $this->get($url)->assertSee('sudah digunakan');
    }

    public function test_a_forgotten_password_link_expires_and_does_not_reveal_who_has_an_account(): void
    {
        $customer = $this->customer();
        $this->post('/lupa-kata-laluan', ['email' => 'tiada@example.com'])->assertRedirect(url('/lupa-kata-laluan'));
        Notification::assertNothingSent();
        $this->post('/lupa-kata-laluan', ['email' => 'nadia@example.com'])->assertRedirect(url('/lupa-kata-laluan'));
        Notification::assertSentTo($customer, CustomerLink::class);

        $url = $customer->issueLink(2);
        $this->travel(3)->hours();
        $this->post($url, ['password' => 'kata-baharu'])->assertRedirect($url);
        $this->assertGuest('customer');
    }

    public function test_a_reset_link_ignores_a_forged_host_and_works_once(): void
    {
        $customer = $this->customer();
        $this->post('http://jahat.example/lupa-kata-laluan', ['email' => 'nadia@example.com']);
        $url = null;
        Notification::assertSentTo($customer, CustomerLink::class, function (CustomerLink $mail) use ($customer, &$url) {
            return (bool) $url = $mail->toMail($customer)->actionUrl;
        });
        $this->assertStringStartsWith(config('app.url').'/kata-laluan/', $url);

        $token = basename($url);
        $late = Customer::findByLink($token);
        $this->assertTrue(Customer::findByLink($token)->redeemLink($token, 'kata-pertama'));
        $this->assertFalse($late->redeemLink($token, 'kata-kedua'));
        $this->assertTrue(Hash::check('kata-pertama', $customer->refresh()->password));
    }

    public function test_one_account_gets_few_reset_links_and_the_last_one_keeps_working(): void
    {
        $customer = $this->customer();

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->post('/lupa-kata-laluan', ['email' => 'nadia@example.com'])->assertSessionHas('sent');
        }

        Notification::assertSentToTimes($customer, CustomerLink::class, 3);
        $url = Notification::sent($customer, CustomerLink::class)->last()->toMail($customer)->actionUrl;
        $this->assertNotNull(Customer::findByLink(basename($url)));
    }

    public function test_a_card_replaced_in_another_tab_is_not_charged_by_mistake(): void
    {
        $this->actingAs($this->customer(), 'customer');
        $this->draft();
        preg_match('/name="stamp" value="(\w+)"/', $this->get('/tempah/pakej')->getContent(), $first);
        $this->draft(['name' => 'Danial & Sofea']);
        $this->post('/tempah/pakej', ['plan' => 'basic', 'stamp' => $first[1]])->assertRedirect(url('/tempah/pakej'))->assertSessionHasErrors('plan');
        $this->assertDatabaseCount('orders', 0);

        preg_match('/name="stamp" value="(\w+)"/', $this->get('/tempah/pakej')->getContent(), $second);
        $this->post('/tempah/pakej', ['plan' => 'basic', 'stamp' => $second[1]]);
        $this->assertSame('Danial & Sofea', Event::query()->sole()->name);
    }

    public function test_a_blank_date_and_venue_do_not_show_the_sample_ones(): void
    {
        $this->actingAs($this->customer(), 'customer');
        $this->draft(['date' => '', 'time' => '', 'venue' => '']);
        $this->get('/tempah/pakej')->assertOk()->assertSee(__('jemput.date.later'));
        $this->draft();
        $this->get('/tempah/pakej')->assertOk()->assertDontSee(__('jemput.date.later'));
    }

    public function test_a_test_payment_left_open_does_not_block_real_chip(): void
    {
        $this->actingAs($this->customer(), 'customer');
        $this->draft();
        $this->post('/tempah/pakej', ['plan' => 'basic']);
        config(['services.chip.secret' => 'x', 'services.chip.brand_id' => 'y']);
        Http::fake(['*/purchases/' => Http::response(['id' => 'sebenar-1', 'checkout_url' => 'https://gate.example/1', 'is_test' => false])]);
        $this->assertSame('https://gate.example/1', app(Sales::class)->payUrl(Order::query()->sole()));
        $this->assertSame([Payment::CANCELLED, Payment::PENDING], Payment::query()->orderBy('id')->pluck('status')->all());
    }

    public function test_a_refunded_package_shows_on_the_events_it_covered(): void
    {
        $this->actingAs($this->customer(), 'customer');
        $this->draft();
        $this->post($this->post('/tempah/pakej', ['plan' => 'double'])->headers->get('Location'), ['jawapan' => 'bayar']);
        $this->draft(['name' => 'Majlis Kedua']);
        $this->post('/tempah/pakej', ['plan' => 'baki']);
        $payment = Payment::query()->sole();
        app(Sales::class)->refund($payment, $payment->amount, 'Ujian', Staff::factory()->administrator()->create());
        $this->get('/majlis')->assertOk()->assertSee('data-state="refunded"', false)->assertDontSee('data-state="pending"', false);
    }

    public function test_a_form_in_a_language_that_was_switched_off_leads_to_a_page(): void
    {
        config(['site.hidden_locales' => ['en']]);
        $this->post('/en/daftar')->assertRedirect(url('/daftar'));
        $this->actingAs($this->customer(), 'customer')->post('/en/log-keluar')->assertRedirect(url('/'));
    }

    public function test_a_blocked_customer_cannot_order_again(): void
    {
        $this->actingAs($this->customer(['blocked_at' => now()]), 'customer');
        $this->draft();
        $this->post('/tempah/pakej', ['plan' => ''])->assertSessionHasErrors('plan');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_customers_only_see_their_own_events(): void
    {
        $other = $this->customer(['email' => 'lain@example.com']);
        Event::query()->create(['customer_id' => $other->id, 'name' => 'Majlis Rahsia', 'type' => 'resepsi', 'card' => 'songket']);
        $this->actingAs($this->customer(), 'customer')->get('/majlis')->assertOk()->assertDontSee('Majlis Rahsia');
    }

    public function test_the_test_payment_page_never_exists_beside_real_chip_or_in_production(): void
    {
        $this->assertInstanceOf(ChipSimulator::class, app(Chip::class));

        $this->app['env'] = 'production';
        $this->assertFalse(app(Chip::class)->ready());
        $this->app['env'] = 'testing';

        config(['services.chip.secret' => 'x', 'services.chip.brand_id' => 'y']);
        $this->assertFalse(app(Chip::class)->simulated());
        $this->get('/bayaran-ujian/ujian-x')->assertNotFound();
    }

    public function test_without_chip_the_order_is_kept_and_the_customer_is_told_to_contact_us(): void
    {
        config(['services.chip.simulate' => false]);
        $this->actingAs($this->customer(), 'customer');
        $this->draft();
        $response = $this->post('/tempah/pakej', ['plan' => 'basic']);
        $response->assertRedirect(Order::query()->sole()->url());
        $this->get(Order::query()->sole()->url())->assertSee('Hubungi kami untuk membayar');
    }

    public function test_a_simulated_payment_can_be_refunded(): void
    {
        $this->actingAs($this->customer(), 'customer');
        $this->draft();
        $this->post($this->post('/tempah/pakej', ['plan' => 'basic'])->headers->get('Location'), ['jawapan' => 'bayar']);
        app(Sales::class)->refund(Payment::query()->sole(), 9900, 'Ujian', Staff::factory()->administrator()->create());
        $this->assertSame(Order::REFUNDED, Order::query()->sole()->status);
        $this->assertFalse(Event::query()->sole()->active);
    }
}
