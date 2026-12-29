<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\WebhookCall;
use App\Notifications\Receipt;
use App\Support\Sales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://gate.chip-in.asia/api/v1';

    private mixed $key;

    /** @var array<string, mixed> Purchase yang "disimpan" oleh CHIP palsu. */
    private array $purchase = [];

    /** @var array{0: mixed, 1: int}|null Jawapan CHIP palsu untuk refund. */
    private ?array $refund = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.keys.confirm_password' => false]);
        $this->withoutVite();
        Notification::fake();
        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');

        $this->key = openssl_pkey_new(['private_key_bits' => 2048]);
        config([
            'services.chip.brand_id' => 'brand', 'services.chip.secret' => 'rahsia',
            'services.chip.webhook_key' => openssl_pkey_get_details($this->key)['key'],
        ]);

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $path = str_replace(self::API, '', $request->url());

            if ($path === '/purchases/') {
                $this->purchase = ['type' => 'purchase', 'id' => 'p'.(Payment::query()->count() + 1), 'status' => 'created', 'is_test' => true, 'checkout_url' => 'https://gate.chip-in.asia/p/x/', 'purchase' => ['total' => $request['purchase']['products'][0]['price'], 'currency' => 'MYR']];
            } elseif (str_ends_with($path, '/cancel/')) {
                $this->purchase['status'] = $this->purchase['status'] === 'created' ? 'cancelled' : $this->purchase['status'];
            } elseif (str_ends_with($path, '/refund/')) {
                return $this->refund ? Http::response(...$this->refund) : throw new ConnectionException('timeout');
            }

            return Http::response($this->purchase);
        });
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    private function data(array $changes = []): array
    {
        return [
            'customer_id' => null, 'customer' => ['name' => 'Sofea', 'email' => 'Sofea@Contoh.my', 'phone' => '012-345 6789', 'locale' => 'ms'],
            'event_id' => null, 'event' => ['name' => 'Danial & Sofea', 'type' => 'walimatulurus', 'date' => '2027-01-09', 'time' => '11:00', 'venue' => 'Dewan'],
            'card' => 'songket', 'plan' => 'basic', 'addons' => [], 'discount' => '0', 'note' => null, ...$changes,
        ];
    }

    private function order(array $changes = []): Order
    {
        $this->post('http://portal.localhost/orders', $this->data($changes))->assertSessionHasNoErrors();

        return Order::query()->latest('id')->first();
    }

    private function webhook(array $payload, ?string $signature = null): TestResponse
    {
        $body = json_encode($payload);
        openssl_sign($body, $signed, $this->key, OPENSSL_ALGO_SHA256);

        return $this->call('POST', '/chip/webhook', server: ['HTTP_X_SIGNATURE' => $signature ?? base64_encode($signed), 'CONTENT_TYPE' => 'application/json'], content: $body);
    }

    private function paid(Order $order): Payment
    {
        $this->post("/orders/$order->token/pay")->assertRedirect('https://gate.chip-in.asia/p/x/');
        $this->purchase = [...$this->purchase, 'status' => 'paid', 'refundable_amount' => $order->total, 'transaction_data' => ['payment_method' => 'fpx', 'attempts' => []]];
        $this->webhook([...$this->purchase, 'event_type' => 'purchase.paid'])->assertOk();

        return $order->payments()->sole();
    }

    public function test_staff_create_an_order_with_server_side_prices(): void
    {
        $order = $this->order(['discount' => '10.50', 'total' => 1]);

        $this->assertSame([8850, 1050, Order::PENDING, 'EM-'.(1000 + $order->id)], [$order->total, $order->discount, $order->status, $order->number]);
        $this->assertSame([9900, 0], $order->items->pluck('price')->all());
        $this->assertSame(['sofea@contoh.my', '60123456789'], [$order->customer->email, $order->customer->phone]);
        $this->assertSame('2027-01-09 03:00', $order->event->starts_at->format('Y-m-d H:i'));
        $this->assertFalse($order->event->active);
        $this->get("http://portal.localhost/orders/$order->id")->assertOk();
        $this->get('http://portal.localhost/orders?q='.$order->number)->assertOk()->assertInertia(fn ($page) => $page->has('orders.rows', 1));
        $this->get('http://portal.localhost/orders?q=nobody')->assertInertia(fn ($page) => $page->has('orders.rows', 0));
        $this->getJson('http://portal.localhost/orders/customers?q=sofe')->assertJsonPath('0.events.0.name', 'Danial & Sofea');

        $card = $this->order(['customer_id' => $order->customer_id, 'event_id' => $order->event_id, 'plan' => null]);
        $this->assertSame([1, 1, $card->items->sole()->list_price], [Customer::query()->count(), Event::query()->count(), $card->total]);
    }

    public function test_an_order_needs_something_to_sell_and_a_way_to_reach_the_customer(): void
    {
        $this->post('http://portal.localhost/orders', $this->data(['card' => null, 'plan' => null]))->assertSessionHasErrors('card');
        $this->post('http://portal.localhost/orders', $this->data(['addons' => ['hall']]))->assertSessionHasErrors('addons.0');
        $this->post('http://portal.localhost/orders', $this->data(['discount' => '100']))->assertSessionHasErrors('discount');
        $this->post('http://portal.localhost/orders', $this->data(['customer' => ['name' => 'A', 'locale' => 'ms']]))->assertSessionHasErrors('customer.email');

        $mine = $this->order();
        $other = Customer::query()->create(['name' => 'Lain', 'phone' => '0111234567']);
        $this->post('http://portal.localhost/orders', $this->data(['customer_id' => $other->id, 'event_id' => $mine->event_id]))->assertSessionHasErrors('event_id');
        $this->post('http://portal.localhost/orders', $this->data())->assertSessionHasErrors('customer.email');
    }

    public function test_the_customer_pays_through_chip_once(): void
    {
        $order = $this->order();
        $this->get("/orders/$order->token")->assertOk()->assertSee('RM99')->assertSee('Bayar');
        $this->get("/en/orders/$order->token")->assertOk()->assertSee('Pay RM99');
        $this->get('/orders/salah')->assertNotFound();

        $this->post("/orders/$order->token/pay");
        $payment = $this->paid($order);
        $order->refresh();

        $this->assertSame([Payment::DONE, 9900, 'fpx', true], [$payment->status, $payment->amount, $payment->method, $payment->is_test]);
        $this->assertSame([Order::PAID, true, 'basic', 90], [$order->status, $order->event->active, $order->event->plan, $order->event->album_days]);
        Notification::assertSentTimes(Receipt::class, 1);

        // Panggilan yang sama sekali lagi, dan panggilan lewat, tidak mengubah apa-apa.
        $this->webhook([...$this->purchase, 'event_type' => 'purchase.paid'])->assertOk();
        $this->webhook([...$this->purchase, 'status' => 'created', 'event_type' => 'purchase.viewed'])->assertOk();
        $this->assertSame([Order::PAID, 1], [$order->refresh()->status, $order->payments()->count()]);
        Notification::assertSentTimes(Receipt::class, 1);
        $this->get("/orders/$order->token")->assertSee('Bayaran diterima')->assertDontSee('Bayar RM99');
        $this->post("/orders/$order->token/pay")->assertRedirect($order->url());
    }

    public function test_the_order_is_confirmed_when_the_customer_returns_before_the_webhook(): void
    {
        $order = $this->order();
        $this->post("/orders/$order->token/pay");
        $this->purchase['status'] = 'paid';
        $this->get("/orders/$order->token?back=1")->assertSee('Bayaran diterima');
        $this->assertSame(Order::PAID, $order->refresh()->status);
    }

    public function test_webhook_calls_must_be_signed_and_match_the_order(): void
    {
        $order = $this->order();
        $this->post("/orders/$order->token/pay");
        $payload = [...$this->purchase, 'status' => 'paid', 'event_type' => 'purchase.paid'];

        $this->webhook($payload, base64_encode('palsu'))->assertUnauthorized();
        $this->webhook($payload, '')->assertUnauthorized();
        $this->assertSame(0, WebhookCall::query()->count());

        $this->webhook([...$payload, 'purchase' => ['total' => 100, 'currency' => 'MYR']])->assertServerError();
        $this->assertSame([Order::PENDING, WebhookCall::FAILED], [$order->refresh()->status, WebhookCall::query()->sole()->status]);

        $this->webhook([...$payload, 'id' => 'orang-lain'])->assertOk();
        $this->assertSame(WebhookCall::IGNORED, WebhookCall::query()->latest('id')->first()->status);

        config(['services.chip.webhook_key' => null]);
        $this->webhook($payload)->assertUnauthorized();

        foreach (['payments', 'refunds', 'webhook'] as $tab) {
            $this->get("http://portal.localhost/transactions?tab=$tab")->assertOk();
        }
    }

    public function test_refunds_cannot_exceed_what_was_paid(): void
    {
        $order = $this->order();
        $payment = $this->paid($order);
        $refund = fn (string $amount) => $this->post("http://portal.localhost/orders/payments/$payment->id/refund", ['amount' => $amount, 'reason' => 'Majlis ditangguhkan']);

        $refund('99.01')->assertSessionHasErrors('amount');

        $this->refund = [['type' => 'payment', 'id' => 'r1', 'payment' => ['amount' => 4000]], 200];
        $refund('40')->assertSessionHasNoErrors();
        $this->assertSame([Order::PAID, 5900], [$order->refresh()->status, $payment->refundable()]);

        // Webhook untuk pulangan yang sama tidak dikira dua kali.
        $this->webhook(['type' => 'payment', 'id' => 'r1', 'event_type' => 'payment.refunded', 'related_to' => ['type' => 'purchase', 'id' => $payment->reference], 'payment' => ['amount' => 4000]])->assertOk();
        $this->assertSame(1, $payment->refunds()->count());

        $this->refund = [['__all__' => [['message' => 'Not allowed', 'code' => 'x']]], 400];
        $refund('59')->assertSessionHasNoErrors();
        $this->assertSame([Payment::FAILED, 'CHIP: Not allowed'], array_values($payment->refunds()->latest('id')->first()->only(['status', 'detail'])));

        // Sambungan terputus: baki dikunci sehingga CHIP mengesahkannya.
        $this->refund = null;
        $refund('59')->assertSessionHasNoErrors();
        $this->assertSame(0, $payment->refundable());
        $refund('1')->assertSessionHasErrors('amount');

        $this->purchase['refundable_amount'] = 0;
        $this->purchase['status'] = 'refunded';
        $this->post('http://portal.localhost/orders/payments/'.$payment->refunds()->latest('id')->value('id').'/check')->assertSessionHasNoErrors();
        $this->assertSame([Order::REFUNDED, false, null], [$order->refresh()->status, $order->event->active, $order->event->plan]);
    }

    public function test_a_refund_made_in_the_chip_portal_is_recorded(): void
    {
        $order = $this->order();
        $payment = $this->paid($order);
        $this->webhook(['type' => 'payment', 'id' => 'r9', 'event_type' => 'payment.refunded', 'related_to' => ['type' => 'purchase', 'id' => $payment->reference], 'payment' => ['amount' => 9900]])->assertOk();
        $this->assertSame([Order::REFUNDED, 'r9'], [$order->refresh()->status, $payment->refunds()->sole()->reference]);
    }

    public function test_staff_record_a_payment_made_outside_chip(): void
    {
        $order = $this->order();
        $this->post("/orders/$order->token/pay");
        $this->post("http://portal.localhost/orders/$order->id/pay", ['method' => 'transfer', 'reference' => 'MBB 1'])->assertSessionHasNoErrors();

        $this->assertSame([Order::PAID, 'cancelled'], [$order->refresh()->status, $this->purchase['status']]);
        $this->post("http://portal.localhost/orders/$order->id/pay", ['method' => 'cash'])->assertSessionHasErrors('order');
        $this->post("http://portal.localhost/orders/$order->id/cancel")->assertSessionHasErrors('order');
        $this->post("http://portal.localhost/orders/$order->id/receipt")->assertSessionHasNoErrors();

        $payment = $order->payments()->where('provider', Payment::MANUAL)->sole();
        $this->post("http://portal.localhost/orders/payments/$payment->id/refund", ['amount' => '99', 'reason' => 'Silap'])->assertSessionHasNoErrors();
        $this->assertSame(Order::REFUNDED, $order->refresh()->status);
    }

    public function test_a_payment_that_arrives_while_cancelling_wins(): void
    {
        $order = $this->order();
        $this->post("/orders/$order->token/pay");
        $this->purchase['status'] = 'paid';
        $this->post("http://portal.localhost/orders/$order->id/cancel")->assertSessionHasErrors('order');
        $this->assertSame(Order::PAID, $order->refresh()->status);
    }

    public function test_unpaid_orders_are_cancelled_after_a_while(): void
    {
        $old = $this->order();
        $this->post("/orders/$old->token/pay");
        $this->travel(config('site.order_days') + 1)->days();
        $new = $this->order(['customer' => ['name' => 'Baru', 'phone' => '0123456780', 'locale' => 'en']]);

        $this->artisan('orders:cancel-stale')->assertSuccessful();
        $this->assertSame([Order::CANCELLED, Order::PENDING, 'cancelled'], [$old->refresh()->status, $new->refresh()->status, $this->purchase['status']]);
    }

    public function test_the_webhook_is_registered_with_one_click(): void
    {
        $this->post('http://portal.localhost/transactions/webhook')->assertSessionHasErrors('webhook');

        $this->purchase = ['id' => 'w1', 'public_key' => 'PEM'];
        config(['app.url' => 'https://contoh.my']);
        $this->post('https://portal.localhost/transactions/webhook')->assertSessionHasNoErrors();
        $this->assertSame(['w1', 'PEM'], [config('services.chip.webhook_id'), config('services.chip.webhook_key')]);
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/webhooks/' && $request['callback'] === 'https://contoh.my/chip/webhook');

        $this->delete('http://portal.localhost/integrations/chip');
        $this->assertNull(config('services.chip.webhook_key'));
    }

    public function test_a_webhook_made_in_the_chip_portal_is_connected_with_its_public_key(): void
    {
        $url = 'http://portal.localhost/integrations/chip/webhook';
        config(['services.chip.webhook_key' => null]);

        foreach (['', 'karut', "-----BEGIN PUBLIC KEY-----\nAAAA\n-----END PUBLIC KEY-----"] as $bad) {
            $this->put($url, ['public_key' => $bad])->assertSessionHasErrors('public_key');
        }
        $this->assertNull(config('services.chip.webhook_key'));

        // CHIP kadang-kadang memaparkan kunci sebagai satu baris JSON, dengan \\n dan tanda petik.
        $pem = openssl_pkey_get_details($this->key)['key'];
        $this->put($url, ['public_key' => json_encode($pem)])->assertSessionHasNoErrors();
        $this->assertSame(trim($pem), config('services.chip.webhook_key'));
        $this->webhook(['id' => 'x', 'event_type' => 'purchase.paid'])->assertOk();
        $this->get('http://portal.localhost/integrations?tab=chip')->assertInertia(fn ($page) => $page->where('webhook.connected', true)->where('webhook.byHand', true)->where('webhook.last.event', 'purchase.paid')->where('webhook.url', route('chip.webhook'))->etc());

        // Panggilan sebelum kunci ini disimpan tidak membuktikan apa-apa tentangnya.
        $this->travel(1)->minutes();
        $this->put($url, ['public_key' => $pem])->assertSessionHasNoErrors();
        $this->get('http://portal.localhost/integrations?tab=chip')->assertInertia(fn ($page) => $page->where('webhook.connected', true)->where('webhook.last', null)->where('webhook.savedAt', now()->startOfSecond()->toIso8601String())->etc());
    }

    public function test_permissions(): void
    {
        $order = $this->order();
        $payment = $this->paid($order);
        $this->actingAs(Staff::factory()->can(['orders.view', 'transactions.view'])->create(), 'staff');

        $this->get("http://portal.localhost/orders/$order->id")->assertOk();
        $this->get('http://portal.localhost/transactions')->assertOk();

        foreach (['http://portal.localhost/orders/create', 'http://portal.localhost/orders/export', 'http://portal.localhost/orders/customers?q=a', 'http://portal.localhost/transactions/export'] as $url) {
            $this->get($url)->assertForbidden();
        }

        foreach (['', "/$order->id/pay", "/$order->id/cancel", "/$order->id/receipt", "/payments/$payment->id/refund", "/payments/$payment->id/check"] as $path) {
            $this->post("http://portal.localhost/orders$path")->assertForbidden();
        }

        $this->post('http://portal.localhost/transactions/webhook')->assertForbidden();
        $this->put('http://portal.localhost/integrations/chip/webhook', ['public_key' => 'x'])->assertForbidden();
    }

    public function test_lists_can_be_exported(): void
    {
        $order = $this->order(['customer' => ['name' => '=cmd()', 'phone' => '0123456789', 'locale' => 'ms']]);
        $csv = $this->get('http://portal.localhost/orders/export')->assertOk()->streamedContent();
        $this->assertStringContainsString($order->number, $csv);
        $this->assertStringContainsString("'=cmd()", $csv);
        app(Sales::class)->recordPayment($order, 'cash', null, Staff::query()->first());
        $this->assertStringContainsString('99', $this->get('http://portal.localhost/transactions/export')->assertOk()->streamedContent());
    }
}
