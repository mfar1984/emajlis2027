<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Notifications\OrderLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class InfoPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['contact', 'corporate', 'partners', 'find-order', 'terms', 'privacy', 'refunds'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    private function order(string $email, string $event): Order
    {
        $customer = Customer::query()->firstOrCreate(['email' => $email], ['name' => 'Nadia', 'phone' => '0125550142', 'locale' => 'ms']);

        return Order::query()->create([
            'customer_id' => $customer->id, 'total' => 9900,
            'event_id' => Event::query()->create(['customer_id' => $customer->id, 'name' => $event, 'type' => 'resepsi'])->id,
        ]);
    }

    public function test_every_page_opens_in_every_language_without_a_session_or_leftover_keys(): void
    {
        $keys = '/\b(contact|corp|partner|lookup|policy|agree|polisi|footer|ticket)\.[a-z0-9]|:(name|company|terms|refund|privacy|[a-z]+_(days|url)|most|voices|seconds|grace|events)\b/';

        foreach (['', '/en', '/zh'] as $prefix) {
            foreach (self::PAGES as $page) {
                $html = $this->get("$prefix/$page")->assertOk()->assertDontSee('noindex')->assertCookieMissing(config('session.cookie'))->getContent();
                $this->assertDoesNotMatchRegularExpression($keys, strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $html)), "$prefix/$page");
            }
        }
    }

    public function test_policies_have_the_same_parts_in_every_language(): void
    {
        $shape = function (array $value) use (&$shape) {
            return array_map(fn ($item) => is_array($item) ? $shape($item) : collect(Str::matchAll('/:[a-z]+(?:_[a-z]+)?/', $item))->sort()->values()->all(), $value);
        };

        $this->assertSame($shape(__('polisi', locale: 'en')), $shape(__('polisi', locale: 'ms')));
        $this->assertSame($shape(__('polisi', locale: 'en')), $shape(__('polisi', locale: 'zh')));
    }

    public function test_policies_follow_the_settings(): void
    {
        config(['site.company' => 'Contoh <b>Sdn</b> Bhd', 'site.refund_days' => 11, 'site.order_days' => 5]);

        $this->get('/refunds')->assertSee('dalam tempoh 11 hari')->assertSee('selepas 5 hari');
        $this->get('/terms')->assertSee('Contoh &lt;b&gt;Sdn&lt;/b&gt; Bhd', false)->assertDontSee('<b>Sdn</b>', false)->assertSee('href="'.url('/refunds').'"', false);
        $this->get('/')->assertSee('dalam tempoh 11 hari');
    }

    public function test_corporate_and_partner_forms_reach_the_corporate_inbox(): void
    {
        foreach (['corporate', 'partners'] as $page) {
            $this->get("/$page")->assertSee('<input type="hidden" name="kind" value="corporate">', false);
        }

        $this->post('/tickets', ['kind' => 'corporate', 'subject' => 'Pertanyaan rakan niaga', 'body' => 'Kami pemilik dewan.', 'name' => 'Lim', 'email' => 'lim@contoh.my'])->assertRedirect(url('/tickets').'?sent=1');
        $this->assertSame(Ticket::CORPORATE, Ticket::query()->sole()->kind);
    }

    public function test_order_links_go_only_to_the_email_on_the_order(): void
    {
        $first = $this->order('nadia@contoh.my', 'Majlis Nadia');
        $second = $this->order('nadia@contoh.my', 'Aqiqah Zara');
        $other = $this->order('lain@contoh.my', 'Majlis Orang Lain');
        $sent = url('/find-order').'?sent=1';

        // Jawapannya sama bagi butiran yang betul, nombor milik orang lain dan e-mel yang tidak wujud.
        $this->post('/find-order', ['email' => ' Nadia@Contoh.my ', 'number' => $first->number])->assertRedirect($sent);
        $this->post('/find-order', ['email' => 'nadia@contoh.my', 'number' => $other->number])->assertRedirect($sent);
        $this->post('/find-order', ['email' => 'tiada@contoh.my', 'number' => $first->number])->assertRedirect($sent);
        $this->get('/find-order?sent=1')->assertOk()->assertDontSee('Majlis Nadia')->assertDontSee($first->token);

        Notification::assertCount(1);
        Notification::assertSentTo($first->customer, OrderLinks::class, function (OrderLinks $mail) use ($first) {
            $text = (string) $mail->toMail($first->customer)->render();

            return $mail->orders->modelKeys() === [$first->id] && str_contains($text, $first->url());
        });

        $this->post('/find-order', ['email' => 'nadia@contoh.my', 'number' => ''])->assertRedirect($sent);
        Notification::assertSentTo($first->customer, OrderLinks::class, fn (OrderLinks $mail) => $mail->orders->modelKeys() === [$second->id, $first->id]);
    }

    public function test_the_lookup_form_explains_mistakes_and_cannot_flood_an_inbox(): void
    {
        $order = $this->order('nadia@contoh.my', 'Majlis Nadia');

        $this->post('/find-order', ['email' => 'nadia', 'number' => 'abc'])->assertStatus(422)->assertSee('Nombor tempahan kelihatan seperti EM-1024.')->assertSee('value="nadia"', false);
        $this->post('/find-order', ['email' => ['x'], 'number' => ['x']])->assertStatus(422);

        for ($i = 0; $i < 4; $i++) {
            $this->post('/find-order', ['email' => 'nadia@contoh.my'])->assertRedirect();
        }

        Notification::assertSentToTimes($order->customer, OrderLinks::class, 3);
        $this->post('/find-order', ['email' => 'nadia@contoh.my'])->assertStatus(429);
    }

    public function test_a_forged_host_never_reaches_the_email(): void
    {
        $order = $this->order('nadia@contoh.my', 'Majlis Nadia');
        $this->post('http://jahat.example/find-order', ['email' => 'nadia@contoh.my']);

        Notification::assertSentTo($order->customer, OrderLinks::class, function (OrderLinks $mail) use ($order) {
            $text = (string) $mail->toMail($order->customer)->render();

            return str_contains($text, 'http://localhost/orders/'.$order->token) && ! str_contains($text, 'jahat.example');
        });
    }

    public function test_an_email_that_fails_does_not_use_up_the_limit(): void
    {
        $this->order('nadia@contoh.my', 'Majlis Nadia');
        Notification::shouldReceive('send')->times(4)->andThrow(new RuntimeException('SMTP'));

        for ($i = 0; $i < 4; $i++) {
            $this->post('/find-order', ['email' => 'nadia@contoh.my'])->assertRedirect();
        }
    }

    public function test_policies_are_linked_where_people_give_their_details(): void
    {
        $this->get('/register')->assertSee('href="'.url('/privacy').'"', false)->assertSee('href="'.url('/terms').'"', false);
    }

    public function test_the_policies_show_no_leftover_markdown(): void
    {
        foreach (['', '/en', '/zh'] as $prefix) {
            foreach (['terms', 'privacy', 'refunds'] as $page) {
                $this->get("$prefix/$page")->assertOk()->assertDontSee('**', false);
            }
        }
    }
}
