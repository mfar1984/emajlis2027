<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ChipTest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\WebhookCall;
use App\Support\PaymentTester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentTestTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://portal.localhost/integrations';

    /** @var array<string, mixed> Purchase yang "disimpan" oleh CHIP palsu. */
    private array $purchase = [];

    private int $status = 200;

    private mixed $key;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.keys.confirm_password' => false]);
        $this->withoutVite();
        $this->actingAs(Staff::factory()->administrator()->create(['email' => 'staf@contoh.my']), 'staff');
        $this->key = openssl_pkey_new(['private_key_bits' => 2048]);
        config([
            'services.chip.brand_id' => 'brand', 'services.chip.secret' => 'rahsia',
            'services.chip.webhook_key' => openssl_pkey_get_details($this->key)['key'],
        ]);
        $this->purchase = ['type' => 'purchase', 'id' => 'p1', 'status' => 'created', 'is_test' => true, 'checkout_url' => 'https://gate.chip-in.asia/p/p1/'];

        Http::preventStrayRequests();
        Http::fake(fn () => Http::response($this->purchase, $this->status));
    }

    protected function tearDown(): void
    {
        File::delete(config('admin.settings_file'));
        parent::tearDown();
    }

    private function start(): ChipTest
    {
        $this->post(self::URL.'/chip/payment', ['amount' => '1.50'])->assertSessionHasNoErrors();

        return ChipTest::query()->latest('id')->first();
    }

    /** @return array<string, mixed> */
    private function shown(ChipTest $test): array
    {
        return $this->get(self::URL."?tab=chip&payment=$test->token")->assertOk()->inertiaProps('payment');
    }

    private function webhook(array $payload): void
    {
        $body = json_encode($payload);
        openssl_sign($body, $signed, $this->key, OPENSSL_ALGO_SHA256);
        $this->call('POST', '/chip/webhook', server: ['HTTP_X_SIGNATURE' => base64_encode($signed), 'CONTENT_TYPE' => 'application/json'], content: $body)->assertOk();
    }

    public function test_a_paid_test_shows_the_webhook_and_is_never_a_sale(): void
    {
        $test = $this->start();
        $back = self::URL."?tab=chip&payment=$test->token";
        Http::assertSent(fn (Request $request) => $request['purchase']['products'][0]['price'] === 150 && $request['client']['email'] === 'staf@contoh.my' && $request['success_redirect'] === $back && $request['due_strict']);

        $shown = $this->shown($test);
        $this->assertSame([true, true, 'pending', 'https://gate.chip-in.asia/p/p1/'], [$shown['open'], $shown['isTest'], $shown['status'], $shown['url']]);

        $this->purchase = [...$this->purchase, 'status' => 'paid', 'transaction_data' => ['payment_method' => 'fpx', 'attempts' => []]];
        $shown = $this->shown($test);
        $this->assertSame(['done', 'fpx', 'waiting'], [$shown['status'], $shown['method'], $shown['webhook']]);

        $this->webhook([...$this->purchase, 'event_type' => 'purchase.paid']);
        $this->assertSame('received', $this->shown($test)['webhook']);
        $this->assertSame([WebhookCall::IGNORED, 0, 0], [WebhookCall::query()->sole()->status, Payment::query()->count(), Order::query()->count()]);

        $last = $this->get(self::URL.'?tab=chip')->inertiaProps('payment');
        $this->assertSame([false, 'done'], [$last['open'], $last['status']]);
    }

    public function test_a_missing_webhook_is_reported(): void
    {
        $test = $this->start();
        $this->purchase = [...$this->purchase, 'status' => 'paid', 'payment' => ['paid_on' => now()->subMinutes(3)->timestamp]];
        $this->assertSame('missing', $this->shown($test)['webhook']);

        config(['services.chip.webhook_key' => null]);
        $this->assertSame('off', $this->shown($test)['webhook']);
    }

    public function test_a_live_key_and_a_failed_attempt_are_shown(): void
    {
        $this->purchase['is_test'] = false;
        $test = $this->start();
        $this->assertFalse($this->shown($test)['isTest']);

        $editor = auth('staff')->user();
        $this->actingAs(Staff::factory()->can(['integrations.view'])->create(), 'staff');
        $this->assertNull($this->shown($test)['url']);
        $this->actingAs($editor, 'staff');

        $this->purchase['transaction_data'] = ['attempts' => [['successful' => false, 'error' => ['code' => 'x', 'message' => 'Insufficient funds']]]];
        $shown = $this->shown($test);
        $this->assertSame(['pending', 'Insufficient funds'], [$shown['status'], $shown['detail']]);

        $this->purchase['status'] = 'expired';
        $this->assertSame('cancelled', $this->shown($test)['status']);
    }

    public function test_a_late_answer_does_not_undo_a_payment(): void
    {
        $test = $this->start();
        $stale = $test->fresh();
        $this->purchase['status'] = 'paid';
        $this->shown($test);

        $this->purchase['status'] = 'viewed';
        app(PaymentTester::class)->check($stale);
        $this->assertSame(Payment::DONE, $test->fresh()->status);
        $this->assertNotNull($test->fresh()->paid_at);
    }

    public function test_a_refusal_gives_the_reason_without_the_key(): void
    {
        [$this->status, $this->purchase] = [401, ['__all__' => [['message' => 'Bad key rahsia', 'code' => 'x']]]];

        $this->post(self::URL.'/chip/payment', ['amount' => '1'])->assertSessionHasErrors(['payment' => 'HTTP 401: Bad key ••••']);
        $this->assertSame(['bad', 0], [AuditLog::query()->where('event', 'payment_tested')->sole()->status, ChipTest::query()->count()]);
    }

    public function test_the_amount_is_small_and_only_editors_may_start(): void
    {
        foreach (['0.50', '50.01', '1.005', 'abc', ''] as $amount) {
            $this->post(self::URL.'/chip/payment', ['amount' => $amount])->assertSessionHasErrors('amount');
        }

        $this->actingAs(Staff::factory()->can(['integrations.view'])->create(), 'staff');
        $this->post(self::URL.'/chip/payment', ['amount' => '1'])->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs(Staff::factory()->administrator()->create(), 'staff');
        config(['services.chip.secret' => null]);
        $this->post(self::URL.'/chip/payment', ['amount' => '1'])->assertNotFound();
    }

    public function test_a_new_key_clears_old_results(): void
    {
        $this->start();
        $this->purchase['status'] = 'cancelled';
        $this->put(self::URL.'/chip', ['brand_id' => '11111111-52d4-4b8e-9a61-0d2c5b7f8e90', 'secret' => 'baharu'])->assertSessionHasNoErrors();
        $this->assertNull($this->get(self::URL.'?tab=chip')->inertiaProps('payment'));

        // Halaman bayaran yang masih terbuka ditutup dengan kunci lamanya.
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/purchases/p1/cancel/') && $request->hasHeader('Authorization', 'Bearer rahsia'));
        $this->assertSame('baharu', config('services.chip.secret'));
    }
}
