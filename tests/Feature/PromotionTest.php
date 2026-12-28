<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Staff;
use App\Support\Sales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = 'http://portal.localhost/promotions';

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-28 09:00:00');
        Notification::fake();
        Http::preventStrayRequests();
        config(['services.chip.simulate' => true, 'services.chip.secret' => null, 'services.chip.brand_id' => null]);
        $this->customer = $this->person('nadia@contoh.my');
        $this->actingAs($this->customer, 'customer');
    }

    private function person(string $email): Customer
    {
        return Customer::query()->create(['name' => 'Nadia', 'email' => $email, 'phone' => '60125550142', 'locale' => 'ms']);
    }

    private function code(array $changes = []): Promotion
    {
        return Promotion::query()->create(['code' => 'RAYA20', 'kind' => 'percent', 'value' => 20, 'applies_to' => 'all', ...$changes]);
    }

    private function draft(string $type = 'akad-nikah'): void
    {
        $this->post('/cards/mawar-senja/book', ['type' => $type, 'name' => 'Hakim & Nadia', 'date' => '2027-02-20', 'time' => '11:30', 'venue' => 'Dewan Bunga'])->assertRedirect(url('/book/package'));
    }

    private function book(string $plan, ?string $code): TestResponse
    {
        $this->draft();

        return $this->from('/book/package')->post('/book/package', ['plan' => $plan, 'code' => $code]);
    }

    private function last(): Order
    {
        return Order::query()->latest('id')->first();
    }

    private function form(array $changes = []): array
    {
        return ['code' => 'raya 20', 'kind' => 'percent', 'value' => '20', 'applies_to' => 'all', 'occasion' => '', 'starts_on' => '', 'ends_on' => '', 'max_uses' => '', 'once' => true, 'active' => true, 'partner_kind' => null, 'partner' => '', 'reward' => '', ...$changes];
    }

    public function test_the_free_card_stays_free_and_the_code_only_takes_from_what_is_paid(): void
    {
        $this->code();
        $this->book('basic', ' raya20 ')->assertRedirectContains('/test-payment/');
        $order = $this->last();
        $this->assertSame([7920, 1980, 'RAYA20', 0], [$order->total, $order->promo_discount, $order->promo_code, $order->discount]);
        $this->assertSame(0, $order->items->firstWhere('kind', OrderItem::CARD)->price);
        $this->get($order->url())->assertSee(['Kod promo RAYA20', '-RM19.80', 'Bayar RM79.20', 'Percuma']);

        $pay = $this->post("/orders/$order->token/pay")->headers->get('Location');
        $this->post($pay, ['jawapan' => 'bayar']);
        $this->assertSame([Order::PAID, 7920], [$order->refresh()->status, Payment::query()->where('status', Payment::DONE)->sole()->amount]);
        $this->assertSame('basic', $order->event->plan);
        $this->get("/events/$order->event_id/payments")->assertOk()->assertSee('Kod promo RAYA20');
    }

    public function test_each_code_only_takes_from_what_it_is_for(): void
    {
        $this->code(['code' => 'KAD10', 'value' => 10, 'applies_to' => 'card']);
        $this->code(['code' => 'KAMERA200', 'kind' => 'amount', 'value' => 20000, 'applies_to' => 'plan']);

        $this->book('basic', 'KAD10')->assertRedirect('/book/package')->assertSessionHasErrors(['code' => 'Kod ini untuk kad yang dibeli tanpa kamera.']);
        $this->book('', 'KAMERA200')->assertSessionHasErrors(['code' => 'Kod ini untuk pakej kamera sahaja.']);
        $this->assertSame([0, 0], [Order::query()->count(), Event::query()->count()]);

        $this->postJson('/book/code', ['code' => 'kad10'])->assertOk()->assertJsonPath('options..off', 250)->assertJsonPath('options.basic.off', 0)->assertJsonPath('options.basic.note', 'Kod ini untuk kad yang dibeli tanpa kamera.');
        $this->book('', 'KAD10');
        $this->assertSame(2250, $this->last()->total);

        // Diskaun tidak pernah melebihi harga, dan tempahan percuma terus dibuka tanpa halaman bayaran.
        $this->book('basic', 'KAMERA200')->assertRedirect($this->last()->url());
        $this->assertSame([0, 9900, Order::PAID], [$this->last()->total, $this->last()->promo_discount, $this->last()->status]);
        $this->assertTrue($this->last()->event->active);
    }

    public function test_a_code_starts_and_ends_on_malaysian_days(): void
    {
        $this->code(['starts_on' => '2026-12-29', 'ends_on' => '2026-12-30']);
        $try = fn () => $this->book('basic', 'RAYA20');
        $try()->assertSessionHasErrors(['code' => 'Kod ini boleh digunakan mulai 29 Disember 2026.']);
        $this->travelTo('2026-12-28 16:01:00');
        $try()->assertSessionHasNoErrors();
        Order::query()->update(['status' => Order::CANCELLED]);
        $this->travelTo('2026-12-30 15:59:00');
        $try()->assertSessionHasNoErrors();
        $this->travelTo('2026-12-30 16:01:00');
        $try()->assertSessionHasErrors(['code' => 'Kod ini sudah tamat.']);
    }

    public function test_limits_count_unpaid_orders_until_they_are_cancelled(): void
    {
        $promotion = $this->code(['max_uses' => 1]);
        $this->book('basic', 'RAYA20')->assertSessionHasNoErrors();
        $first = $this->last();

        $this->actingAs($this->person('lain@contoh.my'), 'customer');
        $this->book('basic', 'RAYA20')->assertSessionHasErrors(['code' => 'Kod ini sudah mencapai had guna.']);
        app(Sales::class)->cancel($first);
        $this->book('basic', 'RAYA20')->assertSessionHasNoErrors();

        $promotion->update(['max_uses' => null]);
        $this->book('basic', 'RAYA20')->assertSessionHasErrors(['code' => 'Anda sudah menggunakan kod ini.']);
        $promotion->update(['once' => false]);
        $this->book('basic', 'RAYA20')->assertSessionHasNoErrors();
        $promotion->update(['active' => false]);
        $this->book('basic', 'RAYA20')->assertSessionHasErrors('code');
    }

    public function test_a_code_can_be_for_one_kind_of_event(): void
    {
        $promotion = $this->code(['occasion' => 'wedding']);
        $this->book('basic', 'RAYA20')->assertSessionHasNoErrors();
        $promotion->update(['occasion' => 'rumah-terbuka', 'once' => false]);
        $this->book('basic', 'RAYA20')->assertSessionHasErrors(['code' => 'Kod ini hanya untuk jenis majlis ini: '.__('occasions.rumah-terbuka').'.']);
        $this->draft('rumah-terbuka');
        $this->post('/book/package', ['plan' => 'basic', 'code' => 'RAYA20'])->assertSessionHasNoErrors();
        $this->assertSame(2, Order::query()->count());
    }

    public function test_adding_a_camera_later_only_credits_what_was_paid_for_the_card(): void
    {
        $this->code(['code' => 'KAD50', 'value' => 50, 'applies_to' => 'card']);
        $this->code();
        $this->post($this->book('', 'KAD50')->headers->get('Location'), ['jawapan' => 'bayar']);
        $event = $this->last()->event;
        $this->assertSame([1250, true], [$event->cardPaid(), $event->active]);

        $this->get("/events/$event->id/camera")->assertOk()->assertSee(['RM12.50', 'RM86.50', 'name="code"'], false);
        $this->post("/events/$event->id/camera", ['plan' => 'basic', 'code' => 'KAD50'])->assertSessionHasErrors('code');
        $this->post("/events/$event->id/camera", ['plan' => 'basic', 'code' => 'RAYA20'])->assertRedirect($this->last()->url());
        $order = $this->last();
        $this->assertSame([1250, 1730, 6920], [$order->discount, $order->promo_discount, $order->total]);

        // Menekan butang sekali lagi tanpa kod membuka tempahan yang sama, dengan diskaunnya.
        $this->post("/events/$event->id/camera", ['plan' => 'basic'])->assertRedirectContains('/test-payment/');
        $this->assertSame([$order->id, 6920], [$this->last()->id, $this->last()->total]);
    }

    public function test_a_wrong_code_keeps_the_unpaid_order_and_refunds_lower_the_card_credit(): void
    {
        $this->post($this->book('', null)->headers->get('Location'), ['jawapan' => 'bayar']);
        $event = $this->last()->event;
        $this->post("/events/$event->id/camera", ['plan' => 'basic']);
        $order = $this->last();
        $this->post("/events/$event->id/camera", ['plan' => 'double', 'code' => 'SALAH'])->assertSessionHasErrors('code');
        $this->assertSame([$order->id, Order::PENDING], [$this->last()->id, $order->refresh()->status]);

        app(Sales::class)->refund(Payment::query()->where('status', Payment::DONE)->sole(), 1000, 'Ujian', Staff::factory()->administrator()->create());
        $this->assertSame(1500, $event->cardPaid());
    }

    public function test_the_customer_returns_to_the_order_when_chip_does_not_answer(): void
    {
        $this->code();
        $event = $this->customer->events()->create(['name' => 'Majlis', 'type' => 'resepsi', 'card' => 'songket']);
        $event->forceFill(['active' => true])->save();
        $this->post("/events/$event->id/camera", ['plan' => 'basic']);
        $order = $this->last();
        $order->payments()->update(['reference' => 'sebenar-1']);
        config(['services.chip.secret' => 'x', 'services.chip.brand_id' => 'y']);
        Http::fake(['*' => Http::response([], 503)]);
        $this->post("/events/$event->id/camera", ['plan' => 'basic', 'code' => 'RAYA20'])->assertRedirect($order->url().'?error=1');
        $this->assertSame([9900, null], [$order->refresh()->total, $order->promo_code]);
    }

    public function test_the_hall_screen_takes_a_code_and_keeps_one_order(): void
    {
        config(['site.addons.hall' => ['price' => 50, 'on' => true]]);
        $this->code();
        $this->post($this->book('basic', null)->headers->get('Location'), ['jawapan' => 'bayar']);
        $event = $this->last()->event;
        $this->post("/events/$event->id/screen/buy")->assertRedirectContains('/test-payment/');
        $order = $this->last();
        $this->post("/events/$event->id/screen/buy", ['code' => 'SALAH'])->assertSessionHasErrors('code');
        $this->post("/events/$event->id/screen/buy", ['code' => 'raya20'])->assertRedirect($order->url());
        $this->post("/events/$event->id/screen/buy")->assertRedirectContains('/test-payment/');
        $this->assertSame([$order->id, 4000], [$this->last()->id, $this->last()->total]);
    }

    public function test_a_code_added_on_the_order_page_closes_the_old_payment_page(): void
    {
        $this->code();
        $old = $this->book('basic', null)->headers->get('Location');
        $order = $this->last();
        $this->get($order->url())->assertSee('Ada kod promo?');

        $reply = $this->post("/orders/$order->token/code", ['code' => 'salah']);
        $reply->assertRedirect($order->url().'?code=SALAH');
        $this->get($order->url().'?code=SALAH')->assertOk()->assertSee('Kod ini tidak sah');
        $this->assertSame(Payment::PENDING, $order->payments()->sole()->status);

        $this->post("/orders/$order->token/code", ['code' => 'raya20'])->assertRedirect($order->url());
        $this->assertSame([7920, Payment::CANCELLED], [$order->refresh()->total, $order->payments()->sole()->status]);
        $this->post($old, ['jawapan' => 'bayar']);
        $this->assertSame(Order::PENDING, $order->refresh()->status);
        $this->get($order->url())->assertDontSee('Ada kod promo?');

        $this->post("/orders/$order->token/code", ['code' => 'raya20']);
        $this->assertSame(7920, $order->refresh()->total);
        $this->post($this->post("/orders/$order->token/pay")->headers->get('Location'), ['jawapan' => 'bayar']);
        $this->assertSame(Order::PAID, $order->refresh()->status);
    }

    public function test_a_price_agreed_with_staff_is_not_discounted_again(): void
    {
        $this->code();
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $data = ['customer_id' => $this->customer->id, 'event_id' => null, 'event' => ['name' => 'Majlis', 'type' => 'resepsi', 'date' => '', 'time' => '', 'venue' => ''], 'card' => 'songket', 'plan' => 'basic', 'addons' => [], 'discount' => '10', 'note' => null];
        $this->post('http://portal.localhost/orders', $data)->assertSessionHasNoErrors();
        $order = $this->last();
        $this->post("http://localhost/orders/$order->token/code", ['code' => 'RAYA20']);
        $this->assertSame(8900, $order->refresh()->total);

        $this->post('http://portal.localhost/orders', [...$data, 'promo_code' => 'TIADA'])->assertSessionHasErrors('promo_code');
        $this->assertSame(1, Order::query()->count());
        $this->post('http://portal.localhost/orders', [...$data, 'promo_code' => 'raya20'])->assertSessionHasNoErrors();
        $this->assertSame([1000, 1780, 7120], [$this->last()->discount, $this->last()->promo_discount, $this->last()->total]);
        $this->get("http://portal.localhost/orders/{$this->last()->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('order.promoCode', 'RAYA20')->where('order.promoDiscount', 1780));
        $this->get('http://portal.localhost/orders?q=raya20')->assertInertia(fn (AssertableInertia $page) => $page->has('orders.rows', 1));
    }

    public function test_staff_manage_codes(): void
    {
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        $this->post(self::PANEL, $this->form(['ends_on' => '2027-01-31', 'max_uses' => '50']))->assertSessionHasNoErrors();
        $promotion = Promotion::query()->sole();
        $this->assertSame(['RAYA20', 20, 50, null, 0], [$promotion->code, $promotion->value, $promotion->max_uses, $promotion->partner, $promotion->reward]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'promotion_created', 'subject' => 'RAYA20']);

        $this->put(self::PANEL."/$promotion->id", $this->form(['code' => 'RAYA25', 'kind' => 'amount', 'value' => '12.50']))->assertSessionHasNoErrors();
        $this->assertSame(['RAYA25', 1250], [$promotion->refresh()->code, $promotion->value]);

        $this->post('http://localhost/cards/mawar-senja/book', ['type' => 'akad-nikah', 'name' => 'Hakim']);
        $this->post('http://localhost/book/package', ['plan' => 'basic', 'code' => 'RAYA25'])->assertSessionHasNoErrors();
        $this->put(self::PANEL."/$promotion->id", $this->form(['code' => 'LAIN']))->assertSessionHasErrors('code');
        $this->put(self::PANEL."/$promotion->id", $this->form(['code' => 'RAYA25', 'active' => false]))->assertSessionHasNoErrors();
        $this->assertSame(8650, $this->last()->total);
        $this->delete(self::PANEL."/$promotion->id")->assertSessionHasErrors('record');
        $this->get(self::PANEL)->assertInertia(fn (AssertableInertia $page) => $page->component('Promotions')->where('promotions.rows.0.state', 'paused')->where('promotions.rows.0.uses', 1)->where('promotions.rows.0.locked', true));

        $unused = $this->code(['code' => 'SALAH']);
        $this->delete(self::PANEL."/$unused->id")->assertSessionHasNoErrors();
        $this->assertModelMissing($unused);
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('mistakes')]
    public function test_a_code_with_a_mistake_is_not_saved(string $field, array $changes): void
    {
        $this->code(['code' => 'ADA']);
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff')->post(self::PANEL, $this->form($changes))->assertSessionHasErrors($field);
        $this->assertSame(1, Promotion::query()->count());
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function mistakes(): array
    {
        return [
            'more than everything' => ['value', ['value' => '101']],
            'nothing off' => ['value', ['value' => '0']],
            'half a percent' => ['value', ['value' => '12.5']],
            'symbols' => ['code', ['code' => 'RAYA%20']],
            'taken, in another case' => ['code', ['code' => 'ada']],
            'ends before it starts' => ['ends_on', ['starts_on' => '2027-02-01', 'ends_on' => '2027-01-01']],
            'unknown event type' => ['occasion', ['occasion' => 'entah']],
            'referral without a name' => ['partner', ['partner_kind' => 'customer', 'reward' => '10']],
            'referral without a reward' => ['reward', ['partner_kind' => 'customer', 'partner' => 'Aina']],
        ];
    }

    public function test_permissions_are_checked_for_every_action(): void
    {
        $promotion = $this->code();
        $this->actingAs(Staff::factory()->can(['promotions.view'])->create(), 'staff');
        $this->get(self::PANEL)->assertOk();
        $this->post(self::PANEL, $this->form(['code' => 'BAHARU']))->assertForbidden();
        $this->put(self::PANEL."/$promotion->id", $this->form())->assertForbidden();
        $this->post(self::PANEL."/$promotion->id/payouts", ['amount' => 1])->assertForbidden();
        $this->delete(self::PANEL."/$promotion->id")->assertForbidden();
        $this->actingAs(Staff::factory()->can(['orders.view'])->create(), 'staff')->get(self::PANEL)->assertForbidden();
    }

    public function test_referral_rewards_come_from_real_payments_and_are_paid_once(): void
    {
        $staff = Staff::factory()->administrator()->create();
        $this->actingAs($staff, 'staff');
        $this->post(self::PANEL, $this->form(['code' => 'BUTIKSERI', 'value' => '10', 'partner_kind' => 'business', 'partner' => 'Butik Seri', 'reward' => '15']))->assertSessionHasNoErrors();
        $promotion = Promotion::query()->sole();
        $owed = fn (int $sen) => $this->get(self::PANEL.'?tab=referrals')->assertInertia(fn (AssertableInertia $page) => $page->has('promotions.rows', 1)->where('promotions.rows.0.owed', $sen));

        // Bayaran ujian tidak memberi ganjaran.
        $this->post('http://localhost/cards/mawar-senja/book', ['type' => 'akad-nikah', 'name' => 'Hakim']);
        $test = $this->post('http://localhost/book/package', ['plan' => 'basic', 'code' => 'BUTIKSERI'])->headers->get('Location');
        $this->post($test, ['jawapan' => 'bayar']);
        $this->assertSame(Order::PAID, $this->last()->status);
        $owed(0);

        $sales = app(Sales::class);
        $order = function (string $email) use ($sales, $staff) {
            $customer = $this->person($email);
            $event = $customer->events()->create(['name' => 'Majlis', 'type' => 'resepsi', 'card' => 'songket']);
            $order = $sales->order($customer, $event, $sales->lines('songket', 'basic', []), code: 'BUTIKSERI');
            $sales->recordPayment($order, 'cash', null, $staff);

            return $order->refresh();
        };
        $order('a@contoh.my');
        $promotion->update(['reward' => 5000]);
        $second = $order('b@contoh.my');
        $owed(6500);

        $this->post(self::PANEL."/$promotion->id/payouts", ['amount' => '65.01', 'paid' => 0])->assertSessionHasErrors('amount');
        $this->post(self::PANEL."/$promotion->id/payouts", ['amount' => '15', 'reference' => 'DuitNow 1', 'paid' => 0])->assertSessionHasNoErrors();
        $this->post(self::PANEL."/$promotion->id/payouts", ['amount' => '15', 'reference' => 'DuitNow 1', 'paid' => 0])->assertSessionHasErrors('amount');
        $owed(5000);
        $sales->refund($second->payments()->sole(), $second->total, 'Batal', $staff);
        $owed(0);
        $this->post(self::PANEL."/$promotion->id/payouts", ['amount' => '1', 'paid' => 1500])->assertSessionHasErrors('amount');

        // Kod rujukan tidak boleh bertukar menjadi kod biasa.
        $this->put(self::PANEL."/$promotion->id", $this->form(['code' => 'BUTIKSERI']))->assertSessionHasErrors('partner_kind');
    }

    public function test_messages_follow_the_customers_language(): void
    {
        $this->code();
        $this->draft();
        $this->customer->update(['locale' => 'zh']);
        $this->postJson('/book/code', ['code' => 'TIADA'])->assertOk()->assertJsonPath('options.basic.note', '此优惠码无效，请检查拼写。');
        $this->get('/zh/book/package')->assertOk()->assertSee('有优惠码吗？');
    }
}
